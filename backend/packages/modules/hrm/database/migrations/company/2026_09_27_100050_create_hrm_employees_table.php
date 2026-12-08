<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hrm_employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code');
            // Optional 1:1 login link to the company-DB users row. Nullable and
            // unique-when-set (plan §3.3); an employee need never log in.
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('gender', 32)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('date_of_birth_bs', 16)->nullable();
            $table->string('marital_status', 32)->nullable();
            $table->string('blood_group', 16)->nullable();

            $table->string('work_email')->nullable();
            $table->string('personal_email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('alternate_phone', 32)->nullable();

            $table->string('address_permanent')->nullable();
            $table->string('address_temporary')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();
            $table->string('postal_code', 16)->nullable();

            $table->foreignId('department_id')->nullable()->constrained('hrm_departments')->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('hrm_designations')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('hrm_grades')->nullOnDelete();
            $table->foreignId('employment_type_id')->nullable()->constrained('hrm_employment_types')->nullOnDelete();
            $table->foreignId('primary_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('reporting_manager_id')->nullable()->constrained('hrm_employees')->nullOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('hrm_cost_centres')->nullOnDelete();

            $table->date('joined_on')->nullable();
            $table->string('joined_on_bs', 16)->nullable();
            $table->date('confirmed_on')->nullable();
            $table->date('exited_on')->nullable();
            $table->string('exited_on_bs', 16)->nullable();

            $table->string('status', 24)->default('draft');

            $table->string('pan_number', 32)->nullable();
            $table->string('ssf_number', 32)->nullable();
            $table->string('citizenship_number', 64)->nullable();
            $table->string('national_id', 64)->nullable();
            $table->text('notes')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('employee_code');
            $table->index(['primary_branch_id', 'status']);
            $table->index(['department_id', 'designation_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hrm_employees');
    }
};
