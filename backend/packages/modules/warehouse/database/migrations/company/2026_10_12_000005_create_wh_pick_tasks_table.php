<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Picklist lines for a wave (design §15 additions #2). Each task points at an
 * item (optionally a reservation) and the location to pick from; picking is
 * warehouse-ops only — the actual quantity leaves stock through
 * StockMovementService when the source document posts.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_pick_tasks')) {
            return;
        }

        Schema::create('wh_pick_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pick_wave_id')->constrained('wh_pick_waves')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('item_variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
            $table->foreignId('item_unit_id')->nullable()->constrained('item_units')->nullOnDelete();
            $table->foreignId('from_location_id')->nullable()->constrained('wh_locations')->nullOnDelete();
            $table->foreignId('stock_reservation_id')->nullable()->constrained('stock_reservations')->nullOnDelete();

            $table->decimal('quantity', 15, 3);
            $table->decimal('picked_quantity', 15, 3)->default(0);

            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();

            $table->string('status', 20)->default('pending'); // pending|picked|short|cancelled
            // Actor id in the tenant-tier users table; no FK (see wh_pick_waves).
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('picked_at')->nullable();
            $table->timestamps();

            $table->index(['pick_wave_id', 'status'], 'wh_pick_tasks_wave_status_index');
            $table->index(['reference_type', 'reference_id'], 'wh_pick_tasks_ref_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_pick_tasks');
    }
};
