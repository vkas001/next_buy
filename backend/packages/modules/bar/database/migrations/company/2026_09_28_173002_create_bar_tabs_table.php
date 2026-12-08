<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An open tab (a running bill for a table or a walk-in guest). `terminal_id`
 * and `reservation_id` are SOFT references (no cross-module FK) — the terminal
 * belongs to the sales/POS infrastructure and the reservation to the shared
 * appointments capability.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bar_tabs')) {
            return;
        }

        Schema::create('bar_tabs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('table_id')->nullable()->constrained('bar_tables')->nullOnDelete();
            $table->string('name');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('status', 20)->default('open');

            // Soft references (no FK): POS terminal + appointments reservation.
            $table->unsignedBigInteger('terminal_id')->nullable();
            $table->unsignedBigInteger('reservation_id')->nullable();

            $table->bigInteger('total_minor')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status'], 'bar_tabs_status_index');
            $table->index(['table_id', 'status'], 'bar_tabs_table_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bar_tabs');
    }
};
