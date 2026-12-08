<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('discount_rules')) {
            return;
        }

        Schema::create('discount_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discount_structure_id')->constrained('discount_structures')->cascadeOnDelete();
            $table->decimal('min_quantity', 15, 3)->nullable();
            $table->decimal('max_quantity', 15, 3)->nullable();
            $table->decimal('discount_value', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_rules');
    }
};
