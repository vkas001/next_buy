<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A serialized gift card or store-credit account. `balance_minor` is a signed
 * integer in minor units and is only ever changed server-side by the module
 * service (issue/reload/redeem/expire) — never set directly. `party_profile_id`
 * is a SOFT reference to a party profile (no cross-module FK), used when store
 * credit is issued to a known customer.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gift_cards')) {
            return;
        }

        Schema::create('gift_cards', function (Blueprint $table): void {
            $table->id();

            $table->string('card_no', 60)->unique();
            // Soft reference (no FK): party profile that owns a store credit.
            $table->unsignedBigInteger('party_profile_id')->nullable();

            $table->string('type', 20)->default('gift_card');
            $table->bigInteger('balance_minor')->default(0);
            $table->date('expires_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['party_profile_id'], 'gift_cards_party_index');
            $table->index(['is_active'], 'gift_cards_active_index');
            $table->index(['type'], 'gift_cards_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
    }
};
