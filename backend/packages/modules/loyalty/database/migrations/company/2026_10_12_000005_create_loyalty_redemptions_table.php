<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A points redemption. `sales_document_id` is a SOFT reference to the sale the
 * redemption was applied to (nullable). `voucher_id` links the ledger voucher
 * posted through the accounting kernel (no parallel ledger).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loyalty_redemptions')) {
            return;
        }

        Schema::create('loyalty_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('loyalty_account_id');
            $table->unsignedBigInteger('loyalty_reward_id')->nullable();
            $table->bigInteger('points_spent');
            $table->bigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('sales_document_id')->nullable();
            $table->string('status', 20)->default('posted');
            $table->unsignedBigInteger('voucher_id')->nullable();
            $table->timestamps();

            $table->index(['loyalty_account_id'], 'loyalty_redemptions_account_index');
            $table->index(['sales_document_id'], 'loyalty_redemptions_document_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_redemptions');
    }
};
