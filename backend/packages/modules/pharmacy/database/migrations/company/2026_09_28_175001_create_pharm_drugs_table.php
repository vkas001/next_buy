<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drug catalog. `tax_category_id` is a soft reference to the tax module — the
 * pharmacy module is self-contained at the database level and declares no
 * cross-module foreign keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pharm_drugs')) {
            return;
        }

        Schema::create('pharm_drugs', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('generic_name')->nullable();
            $table->string('form', 80)->nullable();
            $table->string('strength', 80)->nullable();
            $table->boolean('is_controlled')->default(false);
            $table->unsignedBigInteger('tax_category_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('is_active', 'pharm_drugs_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharm_drugs');
    }
};
