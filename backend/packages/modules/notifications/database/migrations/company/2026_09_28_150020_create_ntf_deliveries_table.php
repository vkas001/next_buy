<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery log: one row per channel attempt for a notification (the audit trail
 * that proves what was sent where — R8 keeps secrets out of `error`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ntf_deliveries')) {
            return;
        }

        Schema::create('ntf_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notification_id')->constrained('ntf_notifications')->cascadeOnDelete();
            $table->string('channel', 40);
            $table->string('provider', 60)->nullable();
            $table->string('status', 20)->default('pending'); // pending|sent|failed|skipped
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['notification_id', 'channel'], 'ntf_deliveries_notification_channel_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_deliveries');
    }
};
