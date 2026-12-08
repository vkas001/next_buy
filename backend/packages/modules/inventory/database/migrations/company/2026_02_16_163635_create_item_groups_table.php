<?php

use Ibiz\Modules\Masters\Models\TaxCategory;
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
        Schema::create('item_groups', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('alias')->nullable();
            $table->string('print_name')->nullable();
            $table->string('code')->nullable();
            $table->text('description')->nullable();

            // Hierarchy fields
            $table->foreignId('parent_id')->nullable()
                ->references('id')->on('item_groups')
                ->nullOnDelete();
            $table->string('path', 512)->nullable()->index();
            $table->integer('depth')->default(0)->index();
            $table->integer('display_order')->default(0);

            // Status flags
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true)->index();

            $table->foreignIdFor(TaxCategory::class)->nullable()->constrained()->nullOnDelete();

            $table->json('metadata')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Unique constraints
            $table->unique('name');
            $table->unique('alias');
            $table->unique('code')->whereNotNull('code');

            // Indexes
            $table->index(['parent_id', 'display_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_groups');
    }
};
