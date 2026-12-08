<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A published job posting for a requisition (careers page or an external
 * board). Lifecycle: draft -> published -> closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rec_job_postings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requisition_id')->constrained('rec_job_requisitions')->cascadeOnDelete();
            $table->string('title');
            $table->string('channel', 24)->default('careers_page'); // careers_page|external_board|referral|internal
            $table->string('external_url', 500)->nullable();
            $table->string('status', 24)->default('draft'); // draft|published|closed
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['requisition_id', 'status'], 'rec_job_postings_req_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rec_job_postings');
    }
};
