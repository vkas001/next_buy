<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fee head (Tuition, Transport, Exam, …) that fee structures are built from.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_fee_heads')) {
            return;
        }

        Schema::create('school_fee_heads', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_fee_heads');
    }
};
