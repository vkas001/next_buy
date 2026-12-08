<?php

use Ibiz\Modules\Masters\Models\Currency;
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
        Schema::create('cash_denominations', function (Blueprint $table) {
            $table->id();

            $table->string('name', 50);              // "Two Thousand Rupees", "Fifty Cents"
            $table->string('code', 10);    // "2000", "100", "50", "0.50"
            $table->bigInteger('value');         // 200000, 10000, 50 (in paisa)
            $table->enum('type', ['note', 'coin'])->default('note');

            // Physical characteristics
            $table->foreignIdFor(Currency::class)->constrained()->cascadeOnDelete();  // INR, USD, EUR, GBP
            $table->string('color')->nullable();             // For visual identification
            $table->string('image_path')->nullable();        // Image of note/coin

            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);

            $table->timestamps();

            $table->unique(['currency_id', 'code']);
            $table->unique(['value', 'currency_id']);
            $table->index(['currency_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_denominations');
    }
};
