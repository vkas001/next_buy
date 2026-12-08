<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A redeemable loyalty reward: a points cost and the monetary value (integer
 * minor units) it is worth when redeemed as a discount/credit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('loyalty_rewards')) {
            return;
        }

        Schema::create('loyalty_rewards', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->nullable()->unique();
            $table->bigInteger('points_cost')->default(0);
            $table->bigInteger('discount_minor')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_rewards');
    }
};
