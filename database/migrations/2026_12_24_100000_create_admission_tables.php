<?php

use App\Services\Admission\AdmissionDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online admissions: the application form the admin designs (sections and
 * fields), the applications received, their files and history, the e-mails
 * sent at each stage, and the "Manage admissions" permission.
 */
return new class extends Migration
{
    private array $permissions = ['View admissions', 'Manage admissions'];

    public function up(): void
    {
        if (!Schema::hasTable('admission_settings')) {
            Schema::create('admission_settings', function (Blueprint $t) {
                $t->id();
                $t->string('key', 80)->unique();
                $t->text('value')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('admission_sections')) {
            Schema::create('admission_sections', function (Blueprint $t) {
                $t->id();
                $t->string('title', 150);
                $t->string('description', 500)->nullable();
                $t->unsignedInteger('sort')->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('admission_fields')) {
            Schema::create('admission_fields', function (Blueprint $t) {
                $t->id();
                $t->foreignId('section_id')->constrained('admission_sections')->cascadeOnDelete();
                $t->string('key', 60)->unique();
                $t->string('label', 200);
                $t->string('type', 20);
                $t->json('options')->nullable();
                $t->string('help', 300)->nullable();
                $t->string('width', 10)->default('half'); // half | full
                $t->boolean('enabled')->default(true);
                $t->boolean('required')->default(false);
                $t->boolean('is_system')->default(false); // copied to the student record on enrolment
                $t->unsignedInteger('sort')->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('admission_applications')) {
            Schema::create('admission_applications', function (Blueprint $t) {
                $t->id();
                $t->string('number', 40)->nullable()->unique();
                $t->string('token', 64)->unique();
                $t->string('submission_id', 64)->nullable()->unique(); // stops a double click creating two
                $t->string('status', 20)->default('submitted')->index();
                $t->string('name', 200)->nullable()->index();
                $t->string('class_sought', 150)->nullable()->index();
                $t->string('email', 150)->nullable()->index();
                $t->string('phone', 40)->nullable();
                $t->unsignedBigInteger('session_id')->nullable()->index();
                $t->json('answers');               // [{key,label,type,section,value}]
                $t->json('requested')->nullable(); // {fields:[key], note} while more information is needed
                $t->string('public_note', 2000)->nullable();
                $t->date('exam_date')->nullable();
                $t->string('exam_time', 40)->nullable();
                $t->string('exam_venue', 200)->nullable();
                $t->decimal('exam_score', 6, 2)->nullable();
                $t->string('offered_class', 150)->nullable();
                $t->date('offer_deadline')->nullable();
                $t->decimal('fee_amount', 12, 2)->nullable();
                $t->string('payment_status', 20)->default('none'); // none | unpaid | submitted | paid
                $t->string('payment_reference', 120)->nullable();
                $t->unsignedBigInteger('student_id')->nullable()->index();
                $t->string('site_url', 200)->nullable(); // website the applicant used (for links in e-mails)
                $t->string('ip', 45)->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->timestamp('seen_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('admission_files')) {
            Schema::create('admission_files', function (Blueprint $t) {
                $t->id();
                $t->foreignId('application_id')->constrained('admission_applications')->cascadeOnDelete();
                $t->string('field_key', 60);
                $t->string('label', 200);
                $t->string('path', 255);
                $t->string('original_name', 200);
                $t->string('mime', 100)->nullable();
                $t->unsignedInteger('size')->default(0);
                $t->timestamps();
                $t->index(['application_id', 'field_key']);
            });
        }

        if (!Schema::hasTable('admission_events')) {
            Schema::create('admission_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('application_id')->constrained('admission_applications')->cascadeOnDelete();
                $t->string('type', 20); // status | email | note | payment | applicant
                $t->string('title', 200);
                $t->text('body')->nullable();
                $t->string('email_result', 20)->nullable(); // sent | failed | skipped | logged
                $t->boolean('is_public')->default(false);   // shown to the applicant
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('admission_templates')) {
            Schema::create('admission_templates', function (Blueprint $t) {
                $t->id();
                $t->string('key', 30)->unique();
                $t->boolean('enabled')->default(true);
                $t->string('subject', 200);
                $t->text('body');
                $t->timestamps();
            });
        }

        AdmissionDefaults::seed();
        $this->addPermissions();
    }

    private function addPermissions(): void
    {
        if (!Schema::hasTable('permissions')) return;
        $now = now();
        $roles = DB::table('roles')->whereIn('name', ['Super Admin', 'Admin', 'Administrator', 'super-admin', 'admin'])->pluck('id');
        foreach ($this->permissions as $name) {
            $id = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
            if (!$id) {
                $row = ['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now];
                if (Schema::hasColumn('permissions', 'title')) $row['title'] = 'Admissions';
                $id = DB::table('permissions')->insertGetId($row);
            }
            foreach ($roles as $rid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $id, 'role_id' => $rid]);
            }
        }
        try { app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions(); } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        foreach (['admission_templates', 'admission_events', 'admission_files', 'admission_applications', 'admission_fields', 'admission_sections', 'admission_settings'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', $this->permissions)->pluck('id');
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
            try { app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions(); } catch (\Throwable $e) {}
        }
    }
};
