<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cross-docking records (design §15 additions #2). An inbound receipt line is
 * flagged to flow straight out to an outbound document without putaway; the
 * record tracks the in/out locations and lifecycle.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_cross_dock_records')) {
            return;
        }

        Schema::create('wh_cross_dock_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('item_variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
            $table->foreignId('item_unit_id')->nullable()->constrained('item_units')->nullOnDelete();
            $table->foreignId('inbound_location_id')->nullable()->constrained('wh_locations')->nullOnDelete();
            $table->foreignId('outbound_location_id')->nullable()->constrained('wh_locations')->nullOnDelete();

            $table->decimal('quantity', 15, 3);

            // Source receipt + destination outbound document (purchase GRN → sales/transfer).
            $table->string('inbound_reference_type', 50)->nullable();
            $table->unsignedBigInteger('inbound_reference_id')->nullable();
            $table->string('outbound_reference_type', 50)->nullable();
            $table->unsignedBigInteger('outbound_reference_id')->nullable();

            $table->string('status', 20)->default('pending'); // pending|scheduled|completed|cancelled
            $table->text('notes')->nullable();
            // Actor id in the tenant-tier users table; no FK (see wh_pick_waves).
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status'], 'wh_cross_dock_branch_status_index');
            $table->index(['outbound_reference_type', 'outbound_reference_id'], 'wh_cross_dock_out_ref_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_cross_dock_records');
    }
};
