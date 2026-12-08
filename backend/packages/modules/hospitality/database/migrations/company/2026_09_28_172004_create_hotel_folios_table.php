<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A guest folio — the running bill for a stay. The guest party profile, the
 * originating reservation and the posted sales document are SOFT references
 * (no cross-module FK); `room_id` is an in-module reference. `total_minor` is
 * recomputed from the folio lines when the folio is closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_folios')) {
            return;
        }

        Schema::create('hotel_folios', function (Blueprint $table): void {
            $table->id();

            // Soft references (no FK): party profile (D6/D7) + reservations
            // module (D11) + the sales document a folio is posted to.
            $table->unsignedBigInteger('guest_party_profile_id')->nullable();
            $table->unsignedBigInteger('reservation_id')->nullable();
            $table->unsignedBigInteger('sales_document_id')->nullable();

            $table->foreignId('room_id')->nullable()->constrained('hotel_rooms')->nullOnDelete();

            $table->string('folio_no', 60)->unique();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('status', 20)->default('open');
            $table->bigInteger('total_minor')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status'], 'hotel_folios_status_index');
            $table->index(['guest_party_profile_id'], 'hotel_folios_guest_index');
            $table->index(['reservation_id'], 'hotel_folios_reservation_index');
            $table->index(['sales_document_id'], 'hotel_folios_sales_document_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_folios');
    }
};
