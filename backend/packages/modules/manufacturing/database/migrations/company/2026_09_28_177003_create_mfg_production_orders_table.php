<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A production order produced from a bill of materials. `order_no` is gapless
 * via the masters numbering catalog; `quantity_produced` is incremented by the
 * record-production workflow.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mfg_production_orders')) {
            return;
        }

        Schema::create('mfg_production_orders', function (Blueprint $table): void {
            $table->id();

            $table->string('order_no', 60)->unique();
            $table->foreignId('bom_id')->constrained('mfg_boms')->restrictOnDelete();

            $table->decimal('quantity_planned', 19, 3);
            $table->decimal('quantity_produced', 19, 3)->default(0);
            $table->string('status', 20)->default('draft');

            $table->date('planned_start')->nullable();
            $table->date('planned_end')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['bom_id', 'status'], 'mfg_production_orders_bom_status_index');
            $table->index('status', 'mfg_production_orders_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mfg_production_orders');
    }
};
