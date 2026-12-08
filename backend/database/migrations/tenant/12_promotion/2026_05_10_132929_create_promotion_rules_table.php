<?php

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
        Schema::create('promotion_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();

            // Condition (what triggers the promotion)
            $table->enum('condition_type', [
                'quantity',           // Buy X quantity
                'value',              // Spend ₹X
                'item_count',         // Buy X distinct items
                'combination',         // X of item A + Y of item B
            ])->default('quantity');

            $table->decimal('condition_quantity', 15, 3)->nullable();    // Buy X units
            $table->bigInteger('condition_value')->nullable();       // Spend ₹X

            // For combo deals (X of item A + Y of item B)
            $table->json('condition_items')->nullable();  // [{"item_id": 1, "quantity": 2}, {"item_id": 2, "quantity": 1}]

            // Action (what happens when condition is met)
            $table->enum('action_type', [
                'free_item',          // Get Y free
                'percentage_discount', // Y% off
                'fixed_amount_off',    // ₹Y off
                'fixed_price',         // Everything for ₹Y
                'free_shipping',        // Free shipping
            ])->default('percentage_discount');

            $table->decimal('action_quantity', 15, 3)->nullable();       // Get Y free
            $table->decimal('action_percentage', 5, 2)->nullable();      // Y% off
            $table->bigInteger('action_amount')->nullable();         // ₹Y off or fixed price

            // Which items receive the benefit
            $table->enum('benefit_applies_to', ['cheapest', 'most_expensive', 'all', 'specific_item'])->default('cheapest');
            $table->foreignId('benefit_item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->integer('max_applications_per_order')->nullable();    // Apply at most X times per order

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotion_rules');
    }
};
