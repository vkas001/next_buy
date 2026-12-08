<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hospital departments — a small tree (parent_id self-reference) used to group
 * practitioners and encounters (e.g. OPD, Cardiology, Radiology).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_departments')) {
            return;
        }

        Schema::create('hosp_departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('hosp_departments')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_departments');
    }
};
