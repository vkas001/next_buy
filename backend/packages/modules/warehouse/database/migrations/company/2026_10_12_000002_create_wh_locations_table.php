<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hierarchical warehouse locations: company → warehouse → zone → aisle → rack
 * → shelf → bin (design §15 additions #1). `parent_id` self-references so the
 * tree has no fixed depth; `branch_id` binds a location tree to a branch.
 * Bin-level stock is optional — the branch-level stock master stays the default,
 * so nothing here is required for existing flows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_locations')) {
            return;
        }

        Schema::create('wh_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('wh_locations')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('type', 20)->default('warehouse'); // company|warehouse|zone|aisle|rack|shelf|bin
            $table->string('code', 80)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['parent_id', 'type'], 'wh_locations_parent_type_index');
            $table->index(['branch_id', 'is_active'], 'wh_locations_branch_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_locations');
    }
};
