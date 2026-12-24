<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hybrid subjects: one report-card subject worked out from two or more taught
 * subjects, e.g. Prevocational Studies = (Home Economics + Agric. Science) / 2.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Marks the behind-the-scenes assignment rows that belong to a hybrid
        // subject, so they are never mistaken for a teacher's own subject.
        foreach (['subjectteacher', 'subjectclass'] as $name) {
            if (!Schema::hasColumn($name, 'hybrid_subject_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->unsignedBigInteger('hybrid_subject_id')->nullable()->index();
                });
            }
        }

        if (!Schema::hasTable('hybrid_subjects')) {
            Schema::create('hybrid_subjects', function (Blueprint $table) {
                $table->id();
                $table->foreignId('subject_id')->constrained('subject')->cascadeOnDelete();
                $table->unsignedBigInteger('session_id')->index();
                $table->unsignedBigInteger('term_id')->nullable();   // null = every term of the session
                $table->decimal('divisor', 6, 2);
                $table->boolean('show_tag')->default(true);          // print "Hybrid" beside the subject
                $table->string('report_display', 10)->default('scores'); // none | names | scores
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('hybrid_subject_sources')) {
            Schema::create('hybrid_subject_sources', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hybrid_subject_id')->constrained('hybrid_subjects')->cascadeOnDelete();
                $table->foreignId('subject_id')->constrained('subject')->cascadeOnDelete();
                $table->unique(['hybrid_subject_id', 'subject_id']);
            });
        }

        if (!Schema::hasTable('hybrid_subject_classes')) {
            Schema::create('hybrid_subject_classes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('hybrid_subject_id')->constrained('hybrid_subjects')->cascadeOnDelete();
                $table->foreignId('schoolclass_id')->constrained('schoolclass')->cascadeOnDelete();
                $table->unique(['hybrid_subject_id', 'schoolclass_id']);
            });
        }
    }

    public function down(): void
    {
        // Hybrid results are calculated copies; the teachers' own scores stay.
        if (Schema::hasColumn('subjectclass', 'hybrid_subject_id')) {
            \Illuminate\Support\Facades\DB::table('subjectclass')->whereNotNull('hybrid_subject_id')->delete();
            \Illuminate\Support\Facades\DB::table('subjectteacher')->whereNotNull('hybrid_subject_id')->delete();
        }

        Schema::dropIfExists('hybrid_subject_classes');
        Schema::dropIfExists('hybrid_subject_sources');
        Schema::dropIfExists('hybrid_subjects');

        foreach (['subjectteacher', 'subjectclass'] as $name) {
            if (Schema::hasColumn($name, 'hybrid_subject_id')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('hybrid_subject_id'));
            }
        }
    }
};
