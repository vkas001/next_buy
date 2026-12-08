<?php

use Ibiz\Modules\Inventory\Models\Item\PriceTier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(PriceTier::class)->constrained()->cascadeOnDelete();

            $table->string('name');                 // "Summer Sale 2025", "Diwali Special"
            $table->string('code', 50);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['valid_from', 'valid_to']);
            $table->unique(['price_tier_id', 'name']);
            $table->unique(['price_tier_id', 'code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('price_lists');
    }
};
