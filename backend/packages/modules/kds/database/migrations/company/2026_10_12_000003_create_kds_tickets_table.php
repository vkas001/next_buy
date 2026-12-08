<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A kitchen/bar ticket (KOT). `source_type`/`source_id` are a soft reference to
 * the originating document (cafe order, sale, …) — no cross-module FK. The
 * `fired_at`/`ready_at`/`served_at` timestamps back the display timers.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kds_tickets')) {
            return;
        }

        Schema::create('kds_tickets', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('station_id')->nullable()->constrained('kds_stations')->nullOnDelete();

            $table->string('ticket_no', 60)->unique();
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status', 20)->default('pending'); // pending|in_progress|ready|served
            $table->string('notes', 500)->nullable();
            $table->timestamp('fired_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['station_id', 'status'], 'kds_tickets_station_status_index');
            $table->index(['status'], 'kds_tickets_status_index');
            $table->index(['source_type', 'source_id'], 'kds_tickets_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kds_tickets');
    }
};
