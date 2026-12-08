<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A line on a kitchen/bar ticket. Quantities are decimal(19,3) (no monetary
 * columns — KDS is operational only). Lines are bumped individually; the
 * ticket status is the slowest line's status.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kds_ticket_items')) {
            return;
        }

        Schema::create('kds_ticket_items', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('ticket_id')->constrained('kds_tickets')->cascadeOnDelete();

            $table->string('name');
            $table->decimal('quantity', 19, 3)->default(1);
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('pending'); // pending|in_progress|ready|served
            $table->timestamp('fired_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();

            $table->index(['ticket_id', 'status'], 'kds_ticket_items_ticket_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kds_ticket_items');
    }
};
