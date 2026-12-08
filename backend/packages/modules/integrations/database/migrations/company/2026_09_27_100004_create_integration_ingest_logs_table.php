<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_ingest_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained('integration_devices')->nullOnDelete();
            $table->string('definition_key');
            $table->string('external_punch_id')->nullable();
            $table->string('employee_reference')->nullable();
            $table->string('payload_hash', 64);
            $table->timestamp('received_at');
            $table->string('status', 16)->default('accepted');
            $table->string('reason')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['status', 'received_at']);
            // Dedupe claim: a punch's hash is unique per device, so a replayed
            // punch can never create a second log row (concurrent-safe).
            $table->unique(['device_id', 'payload_hash'], 'integration_ingest_logs_device_hash_unique');
            $table->index(['device_id', 'external_punch_id'], 'integration_ingest_logs_device_external_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_ingest_logs');
    }
};
