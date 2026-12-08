<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's assignment to a transport route and (optionally) a boarding stop.
 * UNIQUE(student_id, route_id) — a student rides a route once. Both the student
 * and stop are in-module, so real FKs are used.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_transport_assignments')) {
            return;
        }

        Schema::create('school_transport_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('school_students')->cascadeOnDelete();
            $table->foreignId('route_id')->constrained('school_transport_routes')->cascadeOnDelete();
            $table->foreignId('stop_id')->nullable()->constrained('school_transport_stops')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['student_id', 'route_id'], 'school_transport_assignments_student_route_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_transport_assignments');
    }
};
