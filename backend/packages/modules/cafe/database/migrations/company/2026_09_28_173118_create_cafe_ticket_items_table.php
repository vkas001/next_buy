<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lines on a KOT. `order_line_id` is a soft reference; the item name is
 * snapshotted so the chit stays readable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cafe_ticket_items')) {
            return;
        }

        Schema::create('cafe_ticket_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('cafe_tickets')->cascadeOnDelete();

            // Soft reference (no FK): the cafe order line.
            $table->unsignedBigInteger('order_line_id')->nullable();

            $table->string('name');
            $table->decimal('quantity', 19, 3)->default(1);
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['ticket_id'], 'cafe_ticket_items_ticket_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cafe_ticket_items');
    }
};
