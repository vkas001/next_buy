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
        Schema::create('price_tiers', function (Blueprint $table) {
            $table->id();

            $table->string('name');                 // Retail, Wholesale, Bulk, Distributor, VIP
            $table->string('code', 50);   // RETAIL, WHOLESALE, BULK, DIST, VIP
            $table->text('description')->nullable();
            $table->integer('priority')->default(0); // Higher priority = better price
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('name');
            $table->unique('code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('price_tiers');
    }
};
