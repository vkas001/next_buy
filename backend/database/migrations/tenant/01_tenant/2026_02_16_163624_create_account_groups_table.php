<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_groups', function (Blueprint $table) {
            $table->id();

            $table->string('name')->unique();
            $table->string('alias')->nullable()->unique();
            $table->string('code')->nullable()->unique();
            $table->text('description')->nullable();

            $table->enum('group_nature', ['asset', 'liability', 'equity', 'income', 'expense'])
                ->index()->comment('Determines financial statement placement');
            $table->enum('normal_balance_type', ['D', 'C'])->default('D')->comment('Debit or Credit normal balance');

            $table->foreignId('parent_id')->nullable()->references('id')->on('account_groups')->nullOnDelete();

            // Materialized path: e.g., "001/005/012/" or "1/5/12/"
            $table->string('path', 512)->nullable()->index();
            $table->integer('depth')->default(0);
            $table->integer('display_order')->default(0);

            $table->boolean('is_system')->default(false)->index();
            $table->boolean('is_default')->default(false);

            $table->timestamps();

            $table->index(['parent_id', 'display_order']);
            $table->index('display_order');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_groups');
    }
};
