<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discrepancy / shrinkage reason taxonomy (design §15 additions #2, §6). Count
 * variance lines and write-offs reference one of these reasons so shrinkage is
 * reportable by cause (damage, theft, expiry, sample, miscount, other).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_shrinkage_reasons')) {
            return;
        }

        Schema::create('wh_shrinkage_reasons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name');
            $table->string('category', 20)->default('other'); // damage|theft|expiry|sample|miscount|other
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category', 'is_active'], 'wh_shrinkage_reasons_category_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_shrinkage_reasons');
    }
};
