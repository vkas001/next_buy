<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Directed putaway rules (design §15 additions #2). A rule maps an incoming
 * item (or item group) to a target location; the highest-priority active match
 * wins. `strategy` is `directed` (fixed target) or `nearest` (first active
 * location of the target's type, resolved by WarehouseService).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_putaway_rules')) {
            return;
        }

        Schema::create('wh_putaway_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('priority')->default(100);
            $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignId('item_group_id')->nullable()->constrained('item_groups')->nullOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('wh_locations')->nullOnDelete();
            $table->string('strategy', 20)->default('directed'); // directed|nearest
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'priority'], 'wh_putaway_rules_active_priority_index');
            $table->index(['item_id', 'item_group_id'], 'wh_putaway_rules_target_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_putaway_rules');
    }
};
