<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An offer extended to an applicant. Status-only in this slice (e-signature is
 * deferred, plan §16 H9). Compensation is a free-text summary — this module
 * carries no money columns (the offered amount lives in HRM payroll).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rec_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('applicant_id')->constrained('rec_applicants')->cascadeOnDelete();
            $table->foreignId('requisition_id')->nullable()->constrained('rec_job_requisitions')->nullOnDelete();

            $table->string('compensation_summary')->nullable();
            $table->string('status', 24)->default('draft'); // draft|sent|accepted|declined|expired|withdrawn
            $table->date('offered_on')->nullable();
            $table->date('responded_on')->nullable();
            $table->date('expires_on')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['applicant_id', 'status'], 'rec_offers_applicant_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rec_offers');
    }
};
