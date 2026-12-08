<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_devices', function (Blueprint $table) {
            $table->id();
            $table->string('definition_key');
            $table->string('name');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('external_id');
            $table->string('serial_number')->nullable();
            $table->string('device_model_key')->nullable();
            $table->string('mode', 16)->default('push');
            $table->string('status', 16)->default('active');
            $table->string('timezone', 64)->nullable();
            $table->json('config')->nullable();
            $table->text('secret_encrypted');
            $table->string('key_prefix', 16)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->string('firmware')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['definition_key', 'external_id'], 'integration_devices_def_external_unique');
            $table->index(['branch_id', 'status']);
            $table->index(['definition_key', 'serial_number'], 'integration_devices_def_serial_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_devices');
    }
};
