<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A timed gaming session on a station. `rate_per_hour_minor` is snapshotted
 * from the station at start so later rate changes never retro-bill. On end the
 * server computes `amount_minor` from elapsed time (integer minor units) and
 * debits the linked member's balance.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gz_sessions')) {
            return;
        }

        Schema::create('gz_sessions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('station_id')->nullable()->constrained('gz_stations')->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('gz_members')->nullOnDelete();

            $table->string('session_no', 60)->unique();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->bigInteger('rate_per_hour_minor')->default(0);
            $table->bigInteger('amount_minor')->default(0);
            $table->string('status', 20)->default('active'); // active|ended|cancelled
            $table->timestamps();
            $table->softDeletes();

            $table->index(['station_id', 'status'], 'gz_sessions_station_status_index');
            $table->index(['member_id'], 'gz_sessions_member_index');
            $table->index(['started_at'], 'gz_sessions_started_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gz_sessions');
    }
};
