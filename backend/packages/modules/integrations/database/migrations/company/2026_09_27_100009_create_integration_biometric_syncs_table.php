<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_biometric_syncs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_id')->constrained('integration_biometrics')->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('integration_devices')->cascadeOnDelete();
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['biometric_id', 'device_id'], 'integration_biometric_syncs_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_biometric_syncs');
    }
};
