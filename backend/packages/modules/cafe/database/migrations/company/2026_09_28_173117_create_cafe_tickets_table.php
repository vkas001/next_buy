<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kitchen / bar order tickets (KOT/BOT). One ticket per (order, station); its
 * status drives the KDS colour-coded timer from fired_at to served_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_tickets')) {
            return;
        }

        Schema::create('cafe_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('cafe_orders')->cascadeOnDelete();
            $table->foreignId('station_id')->nullable()->constrained('cafe_stations')->nullOnDelete();
            $table->string('ticket_no', 60)->unique();
            $table->string('status', 20)->default('pending');
            $table->timestamp('fired_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamps();

            $table->index(['station_id', 'status'], 'cafe_tickets_station_status_index');
            $table->index(['order_id'], 'cafe_tickets_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_tickets');
    }
};
