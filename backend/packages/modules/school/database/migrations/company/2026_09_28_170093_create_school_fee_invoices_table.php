<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fee invoice for a student for a period. `total_minor` is snapshotted from
 * the structure at generation; `paid_minor` is the sum of receipts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_fee_invoices')) {
            return;
        }

        Schema::create('school_fee_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('school_students')->cascadeOnDelete();
            $table->foreignId('structure_id')->nullable()->constrained('school_fee_structures')->nullOnDelete();
            $table->string('invoice_no', 60)->unique();
            $table->string('period', 40);
            $table->date('issued_on');
            $table->date('due_on')->nullable();
            $table->bigInteger('total_minor')->default(0);
            $table->bigInteger('paid_minor')->default(0);
            $table->string('status', 20)->default('unpaid'); // unpaid|partial|paid|cancelled
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status'], 'school_fee_invoices_student_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_fee_invoices');
    }
};
