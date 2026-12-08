<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pick waves (design §15 additions #2). A wave groups outbound reservation work
 * for a branch into a picking run with a strategy (discrete/batch/zone) and a
 * lifecycle: draft → released → picking → picked (or cancelled).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_pick_waves')) {
            return;
        }

        Schema::create('wh_pick_waves', function (Blueprint $table): void {
            $table->id();
            $table->string('wave_number', 50)->unique();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('wh_locations')->nullOnDelete();
            $table->string('strategy', 20)->default('discrete'); // discrete|batch|zone
            $table->string('status', 20)->default('draft'); // draft|released|picking|picked|cancelled
            $table->text('notes')->nullable();
            // Actor id in the tenant-tier users table (the company DB holds a
            // separate users table); no FK so the tenant user id stays valid.
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('picked_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status'], 'wh_pick_waves_branch_status_index');
            $table->index(['status', 'strategy'], 'wh_pick_waves_status_strategy_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_pick_waves');
    }
};
