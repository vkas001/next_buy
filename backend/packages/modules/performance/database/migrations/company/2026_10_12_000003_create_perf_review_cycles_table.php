<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An appraisal review cycle (plan §16 H10): `draft -> open -> closed`. A cycle
 * groups its participants (self/manager/peer 360) and the reviews they submit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perf_review_cycles', function (Blueprint $table): void {
            $table->id();

            $table->string('name');
            $table->text('description')->nullable();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 16)->default('draft'); // draft|open|closed
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status'], 'perf_review_cycles_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perf_review_cycles');
    }
};
