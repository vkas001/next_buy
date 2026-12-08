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
        Schema::create('promotion_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();  // BOGO, BUY_X_GET_Y, SPEND_GET, COMBO
            $table->string('name');                 // "Buy One Get One", "Buy X Get Y Free"
            $table->text('description')->nullable();
            $table->string('calculation_class')->nullable(); // PHP class for complex logic
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotion_types');
    }
};
