<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sharing score entry needs an admin's approval, with its own permissions.
 * Anything already shared goes back to waiting for approval.
 */
return new class extends Migration
{
    private const ADMIN = [
        'View score-delegations',
        'Approve score-delegations',
        'Create score-delegations',
        'Delete score-delegations',
    ];

    private const TEACHER = 'Request score-delegations';

    public function up(): void
    {
        if (!Schema::hasColumn('score_entry_delegations', 'status')) {
            Schema::table('score_entry_delegations', function (Blueprint $table) {
                $table->string('status', 20)->default('pending')->index()->after('delegate_id'); // pending | approved | declined
                $table->unsignedBigInteger('requested_by')->nullable()->after('status');
                $table->unsignedBigInteger('decided_by')->nullable()->after('requested_by');
                $table->timestamp('decided_at')->nullable()->after('decided_by');
                $table->string('decline_reason', 500)->nullable()->after('decided_at');
            });
            DB::table('score_entry_delegations')->update(['requested_by' => DB::raw('owner_id')]);
        }

        $adminRoles = DB::table('roles')->whereIn('name', ['Super Admin', 'Admin', 'Administrator', 'super-admin', 'admin'])->pluck('id');

        // Teachers keep the Share button: every role that can open My Result Room may ask.
        $teacherRoles = DB::table('role_has_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.name', 'View myresult-room')->pluck('rp.role_id');

        foreach (self::ADMIN as $name) $this->grant($name, $adminRoles);
        $this->grant(self::TEACHER, $teacherRoles->merge($adminRoles)->unique());

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grant(string $name, $roleIds): void
    {
        $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id')
            ?? DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        if (Schema::hasColumn('permissions', 'title')) {
            DB::table('permissions')->where('id', $id)->update(['title' => 'Score Entry Sharing']);
        }

        foreach ($roleIds as $roleId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
        }
    }

    public function down(): void
    {
        // role_has_permissions and model_has_permissions rows go with the permission.
        DB::table('permissions')->whereIn('name', [...self::ADMIN, self::TEACHER])->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('score_entry_delegations', function (Blueprint $table) {
            $table->dropColumn(['status', 'requested_by', 'decided_by', 'decided_at', 'decline_reason']);
        });
    }
};
