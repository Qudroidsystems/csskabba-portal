<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A subject teacher letting another staff member enter scores for one of
 * their subject classes. subjectclass rows belong to one term, so a
 * permission never carries over into the next term by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('score_entry_delegations')) return;

        Schema::create('score_entry_delegations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subjectclass_id')->index();
            $table->unsignedBigInteger('owner_id');               // the subject teacher who gave it
            $table->unsignedBigInteger('delegate_id')->index();   // the staff member who may enter scores
            $table->date('expires_on')->nullable();               // last day it works; null = until removed
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('score_entry_delegations');
    }
};
