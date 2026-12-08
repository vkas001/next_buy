<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A certification held by an employee: issued date, expiry and renewal.
 * Auto-issued on an assessment pass when the course carries `validity_months`;
 * can also be recorded manually. `hrm_employee_id` is a soft reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('learn_certifications')) {
            return;
        }

        Schema::create('learn_certifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('hrm_employee_id')->nullable();
            $table->foreignId('course_id')->nullable()->constrained('learn_courses')->nullOnDelete();

            $table->string('title');
            $table->string('certificate_no', 60)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->boolean('renewal_required')->default(false);
            $table->date('renewed_on')->nullable();
            $table->string('status', 20)->default('active'); // active|expired|revoked

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['hrm_employee_id', 'status'], 'learn_certifications_employee_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learn_certifications');
    }
};
