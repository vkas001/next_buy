<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service points / queues that bookings are grouped under — a hospital OPD
 * department, a hotel floor, a restaurant section. Generic across verticals.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appt_departments')) {
            return;
        }

        Schema::create('appt_departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->foreignId('parent_id')->nullable()->constrained('appt_departments')->nullOnDelete();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appt_departments');
    }
};
