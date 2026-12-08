<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only gift-card movements (issue / reload / redeem / expire). Each row
 * is the auditable source of a gift-card-liability voucher, so the card's
 * `balance_minor` is always the running sum of its movements rather than a
 * directly-mutated number. Rows are never updated or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gift_card_transactions')) {
            return;
        }

        Schema::create('gift_card_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('gift_card_id')->constrained('gift_cards')->cascadeOnDelete();
            $table->string('type', 20);
            $table->bigInteger('amount_minor');
            $table->bigInteger('balance_after_minor');
            $table->string('reference', 120)->nullable();
            $table->string('narration')->nullable();
            $table->timestamps();

            $table->index(['gift_card_id', 'type'], 'gift_card_transactions_card_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_transactions');
    }
};
