<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Immutable tracking events per shipment. An event carries the shipment status
 * at the time it occurred; recording one advances the shipment's status through
 * the canonical lifecycle.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('log_shipment_events')) {
            return;
        }

        Schema::create('log_shipment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained('log_shipments')->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('location')->nullable();
            $table->timestamp('occurred_at');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['shipment_id', 'occurred_at'], 'log_shipment_events_shipment_occurred_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_shipment_events');
    }
};
