<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commission entries: a read-only projection derived from posted sales. One
 * entry per sales document (unique `sales_document_id`), snapshotting the rule
 * applied (type/rate/flat) and the base it was computed on. The seller is the
 * document's `created_by_user_id`. All money columns are integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commission_entries')) {
            return;
        }

        Schema::create('commission_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sales_document_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('commission_rule_id')->nullable();

            $table->string('commission_type', 20)->default('percentage');
            $table->unsignedInteger('rate_bps')->default(0);
            $table->bigInteger('flat_minor')->default(0);

            $table->bigInteger('base_amount_minor')->default(0);
            $table->bigInteger('commission_minor')->default(0);
            $table->date('document_date')->nullable();

            $table->timestamps();

            $table->unique('sales_document_id', 'commission_entries_document_unique');
            $table->index(['employee_id', 'document_date'], 'commission_entries_employee_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_entries');
    }
};
