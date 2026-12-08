<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_device_health', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('integration_devices')->cascadeOnDelete();
            $table->timestamp('checked_at');
            $table->string('status', 16);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->json('detail')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_device_health');
    }
};
