<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The append-only loyalty points ledger. Every accrual/redemption is a row; the
 * account's points are the running result of these rows. There is deliberately
 * no `updated_at` — a row is never mutated. `source_type`/`source_id` are soft
 * references to the originating record (e.g. a sales document).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loyalty_entries')) {
            return;
        }

        Schema::create('loyalty_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('loyalty_account_id');
            $table->string('type', 20);
            $table->bigInteger('points');
            $table->bigInteger('points_after');
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('narration')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['loyalty_account_id', 'id'], 'loyalty_entries_account_index');
            $table->index(['source_type', 'source_id'], 'loyalty_entries_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_entries');
    }
};
