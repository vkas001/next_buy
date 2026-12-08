<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A loyalty account for a customer (party). `party_profile_id` is a SOFT
 * reference to a party profile (no cross-module FK). `lifetime_points` and
 * `current_points` are server-maintained projections of the append-only
 * `loyalty_entries` ledger; `tier` is derived from `lifetime_points`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loyalty_accounts')) {
            return;
        }

        Schema::create('loyalty_accounts', function (Blueprint $table): void {
            $table->id();

            // Soft reference (no FK): party profile.
            $table->unsignedBigInteger('party_profile_id')->nullable();

            $table->string('account_no', 60)->unique();
            $table->string('name')->nullable();
            $table->string('tier', 20)->default('bronze');
            $table->bigInteger('lifetime_points')->default(0);
            $table->bigInteger('current_points')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['party_profile_id'], 'loyalty_accounts_party_index');
            $table->index(['tier'], 'loyalty_accounts_tier_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_accounts');
    }
};
