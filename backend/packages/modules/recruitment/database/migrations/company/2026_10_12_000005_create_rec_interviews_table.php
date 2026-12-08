<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An interview scheduled for an applicant, with the scorecard the interviewer
 * fills in (technical / communication / culture scores and a recommendation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rec_interviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('applicant_id')->constrained('rec_applicants')->cascadeOnDelete();

            $table->string('round', 60)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->string('mode', 24)->default('in_person'); // in_person|phone|video
            $table->unsignedBigInteger('interviewer_id')->nullable();

            // Scorecard (0-10 each; null = not yet scored).
            $table->unsignedTinyInteger('technical_score')->nullable();
            $table->unsignedTinyInteger('communication_score')->nullable();
            $table->unsignedTinyInteger('culture_score')->nullable();
            $table->string('recommendation', 24)->nullable(); // strong_hire|hire|no_hire|strong_no_hire
            $table->text('comments')->nullable();

            $table->string('status', 24)->default('scheduled'); // scheduled|completed|cancelled|no_show
            $table->timestamps();
            $table->softDeletes();

            $table->index(['applicant_id', 'status'], 'rec_interviews_applicant_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rec_interviews');
    }
};
