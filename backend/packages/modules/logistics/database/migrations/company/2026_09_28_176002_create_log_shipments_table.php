<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A consignment / shipment. The shipper is a SOFT reference to a party profile
 * (no cross-module FK); the carrier is a same-module FK. `freight_minor` is
 * signed integer minor units (money policy). Status advances through the
 * canonical lifecycle enforced by LogisticsService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('log_shipments')) {
            return;
        }

        Schema::create('log_shipments', function (Blueprint $table): void {
            $table->id();
            $table->string('shipment_no', 60)->unique();

            // Soft reference (no FK): party profile acting as the shipper.
            $table->unsignedBigInteger('shipper_party_profile_id')->nullable();

            $table->foreignId('carrier_id')->nullable()->constrained('log_carriers')->nullOnDelete();

            $table->string('consignee_name');
            $table->string('origin');
            $table->string('destination');

            $table->string('status', 20)->default('draft');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->bigInteger('freight_minor')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status'], 'log_shipments_status_index');
            $table->index(['shipper_party_profile_id'], 'log_shipments_shipper_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_shipments');
    }
};
