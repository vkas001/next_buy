<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cycle-count / stock-take sessions (design §6 + §15 additions #3). A count is
 * optionally scoped to an ABC class and a location; `blind` hides expected
 * quantities from the counter until approval. Lifecycle: draft → counting →
 * pending_approval → approved | rejected | cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('wh_stock_counts')) {
            return;
        }

        Schema::create('wh_stock_counts', function (Blueprint $table): void {
            $table->id();
            $table->string('count_number', 50)->unique();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('wh_locations')->nullOnDelete();
            $table->string('abc_class', 1)->nullable(); // A|B|C
            $table->boolean('blind')->default(true);
            $table->string('status', 20)->default('draft'); // draft|counting|pending_approval|approved|rejected|cancelled
            $table->date('count_date');
            $table->text('notes')->nullable();
            // Actor ids in the tenant-tier users table; no FK (see wh_pick_waves).
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejected_reason')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status'], 'wh_stock_counts_branch_status_index');
            $table->index(['abc_class', 'status'], 'wh_stock_counts_abc_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wh_stock_counts');
    }
};
