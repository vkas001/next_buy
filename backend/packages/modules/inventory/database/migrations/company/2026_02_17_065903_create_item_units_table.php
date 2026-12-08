<?php

use Ibiz\Modules\Inventory\Models\Item\Item;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_units', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('short_name', 50)->nullable();
            $table->decimal('conversion_factor', 15, 10)->default(1);
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true)->index();

            $table->enum('category', [
                'count',
                'weight',
                'volume',
                'length',
                'area',
                'time',
            ])->default('count');

            $table->unique(['item_id', 'name']);
            $table->unique(['item_id', 'short_name']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_units');
    }
};
