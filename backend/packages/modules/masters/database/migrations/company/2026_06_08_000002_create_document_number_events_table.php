<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Immutable issuance ledger.
 *
 * Every allocated number appends one row; numbers are never updated or deleted.
 * Cancellations and credit notes append new rows referencing the original, so
 * the register (and Annex 5) is reconstructible and the unique
 * (sequence_id, number_value) index is the last line of defence against a
 * double-issue under concurrency or offline sync replay.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('document_number_events')) {
            return;
        }

        Schema::create('document_number_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sequence_id')->constrained('document_number_sequences')->cascadeOnDelete();
            $table->unsignedBigInteger('number_value');
            // Double-issue guard, set ONLY on `issued` rows ("<sequence>:<number>").
            // Cancellations / credit notes / reprints reference the same number
            // and leave this NULL (NULLs are distinct in a unique index), so the
            // guard blocks a duplicate issuance without blocking reversals.
            $table->string('issue_guard')->nullable();
            $table->string('invoice_number');
            $table->string('numbering_type_key')->nullable();
            $table->string('document_type')->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->string('status')->default('issued')->comment('issued | cancelled | credit_note | reprinted');
            $table->string('refund_of')->nullable()->comment('Original invoice_number for credit/debit notes');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('device_issued_at')->nullable()->comment('Terminal clock for offline bills');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique('issue_guard', 'dne_issue_guard_uq');
            $table->index(['sequence_id', 'number_value'], 'dne_number_idx');
            $table->index(['document_type', 'document_id'], 'dne_document_idx');
            $table->index('invoice_number', 'dne_invoice_no_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_number_events');
    }
};
