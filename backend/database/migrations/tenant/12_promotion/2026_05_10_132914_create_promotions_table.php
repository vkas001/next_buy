<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_type_id')->constrained('promotion_types')->restrictOnDelete();

            // Basic info
            $table->string('name');
            $table->string('code', 50)->unique();
            $table->text('description')->nullable();

            // Date ranges
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone', 50)->default('UTC');

            // Scheduling (recurring promotions)
            $table->enum('recurrence', ['none', 'daily', 'weekly', 'monthly', 'yearly'])->default('none');
            $table->string('days_of_week')->nullable(); // "1,3,5" for Monday, Wednesday, Friday

            // Applicability
            $table->boolean('apply_to_all_items')->default(false);
            $table->boolean('apply_to_all_customers')->default(true);
            $table->boolean('apply_to_all_branches')->default(true);

            // Stacking rules
            $table->boolean('stackable')->default(false);  // Can combine with other promotions?
            $table->integer('stack_priority')->default(0); // Higher = applied first

            // Usage limits
            $table->integer('usage_limit_per_customer')->nullable();
            $table->integer('usage_limit_total')->nullable();
            $table->integer('min_cart_quantity')->nullable();
            $table->bigInteger('min_cart_value')->nullable();

            // Status
            $table->enum('status', ['draft', 'active', 'paused', 'expired'])->default('draft');

            // Audit
            $table->foreignId('created_by_user_id');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['starts_at', 'ends_at']);
            $table->index(['status', 'starts_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }
};
