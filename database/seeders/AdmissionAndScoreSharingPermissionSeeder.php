<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions for online admissions and shared score entry.
 *
 * The migrations of both features already add these, so this is for installs
 * where they are missing. Safe to run again: a permission that some role
 * already holds keeps exactly the roles the school has given it.
 */
class AdmissionAndScoreSharingPermissionSeeder extends Seeder
{
    private const ADMIN_ROLES = ['Super Admin', 'Admin', 'Administrator', 'super-admin', 'admin'];

    public function run(): void
    {
        $permissions = [
            'View admissions'            => 'Admissions',
            'Manage admissions'          => 'Admissions',
            'View score-delegations'     => 'Score Entry Sharing',
            'Approve score-delegations'  => 'Score Entry Sharing',
            'Create score-delegations'   => 'Score Entry Sharing',
            'Delete score-delegations'   => 'Score Entry Sharing',
            'Request score-delegations'  => 'Score Entry Sharing',
        ];

        $adminRoles = Role::where('guard_name', 'web')->whereIn('name', self::ADMIN_ROLES)->get();

        // Teachers ask for a colleague: every role that can open My Result Room.
        $teacherRoles = Role::where('guard_name', 'web')
            ->whereHas('permissions', fn ($q) => $q->where('name', 'View myresult-room'))->get();

        foreach ($permissions as $name => $title) {
            $permission = Permission::updateOrCreate(
                ['name' => $name, 'guard_name' => 'web'], // Match by name and guard
                ['title' => $title] // Update or set the title
            );

            if ($permission->roles()->exists()) continue; // the school has already decided

            $roles = $name === 'Request score-delegations' ? $adminRoles->merge($teacherRoles) : $adminRoles;
            $permission->roles()->syncWithoutDetaching($roles->pluck('id')->unique()->all());
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
