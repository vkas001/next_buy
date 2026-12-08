<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fee-head amount within a structure. `amount_minor` is signed integer minor
 * units.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_fee_structure_lines')) {
            return;
        }

        Schema::create('school_fee_structure_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('structure_id')->constrained('school_fee_structures')->cascadeOnDelete();
            $table->foreignId('fee_head_id')->constrained('school_fee_heads')->cascadeOnDelete();
            $table->bigInteger('amount_minor')->default(0);
            $table->timestamps();

            $table->unique(['structure_id', 'fee_head_id'], 'school_fee_structure_lines_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_fee_structure_lines');
    }
};
