<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which modifier groups are offered on which menu items. A modifier is only
 * valid on a line when its group is attached to the line's menu item.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_menu_item_modifier_group')) {
            return;
        }

        Schema::create('cafe_menu_item_modifier_group', function (Blueprint $table): void {
            $table->foreignId('menu_item_id')->constrained('cafe_menu_items')->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained('cafe_modifier_groups')->cascadeOnDelete();

            $table->primary(['menu_item_id', 'modifier_group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_menu_item_modifier_group');
    }
};
