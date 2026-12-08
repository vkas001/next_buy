<?php

use App\Models\Tenant\Terminal\Terminal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_heartbeat_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Terminal::class)->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->decimal('cpu_usage', 5, 2)->nullable();
            $table->decimal('memory_usage', 5, 2)->nullable();
            $table->decimal('disk_usage', 5, 2)->nullable();
            $table->decimal('battery_level', 5, 2)->nullable();
            $table->string('ip_address')->nullable();
            $table->json('additional_data')->nullable();
            $table->dateTime('logged_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_heartbeat_logs');
    }
};
