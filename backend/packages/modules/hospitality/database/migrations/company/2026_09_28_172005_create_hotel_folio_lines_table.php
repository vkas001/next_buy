<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A charge posted to a folio (room nights, F&B, services, minibar). Quantity
 * is a decimal(19,3); `unit_price_minor` and `amount_minor` are integer minor
 * units. Removing a folio cascades its lines (hard delete only).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_folio_lines')) {
            return;
        }

        Schema::create('hotel_folio_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('folio_id')->constrained('hotel_folios')->cascadeOnDelete();
            $table->string('description');
            $table->decimal('quantity', 19, 3)->default(1);
            $table->bigInteger('unit_price_minor')->default(0);
            $table->bigInteger('amount_minor')->default(0);
            $table->timestamps();

            $table->index(['folio_id'], 'hotel_folio_lines_folio_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_folio_lines');
    }
};
