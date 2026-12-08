<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A time-boxed assignment of a resource to a subject (guest, patient, student,
 * customer, …). `subject_type`/`subject_id` are a soft reference — no FK, so any
 * vertical can point at its own subject without this module depending on it.
 * `allocated_on`..`released_on` is the booking period (null `released_on` = the
 * allocation is still held open-ended, not yet released). Active rows overlap-
 * check against the resource's capacity to prevent double-booking.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resource_allocations')) {
            return;
        }

        Schema::create('resource_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_id')->constrained('resources')->cascadeOnDelete();
            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id', 100)->nullable();
            $table->dateTime('allocated_on');
            $table->dateTime('released_on')->nullable();
            $table->string('status', 20)->default('active'); // active|released|cancelled
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['resource_id', 'status'], 'resource_allocations_resource_status_index');
            $table->index(['subject_type', 'subject_id'], 'resource_allocations_subject_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_allocations');
    }
};
