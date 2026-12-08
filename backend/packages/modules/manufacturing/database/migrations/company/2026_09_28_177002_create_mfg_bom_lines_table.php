<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A component line on a bill of materials. `component_item_id` is a SOFT
 * reference to an inventory item (no cross-module FK); `unit_cost_minor` is an
 * integer minor-unit money column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mfg_bom_lines')) {
            return;
        }

        Schema::create('mfg_bom_lines', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('bom_id')->constrained('mfg_boms')->cascadeOnDelete();

            // Soft reference to inventory.items (never a cross-module FK).
            $table->unsignedBigInteger('component_item_id')->nullable();
            $table->string('description')->nullable();
            $table->decimal('quantity', 19, 3)->default(0);
            $table->bigInteger('unit_cost_minor')->nullable();

            $table->timestamps();

            $table->index('component_item_id', 'mfg_bom_lines_component_item_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mfg_bom_lines');
    }
};
