<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_device_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('integration_devices')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('subject_type', 16)->default('employee');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('device_user_ref');
            $table->string('status', 16)->default('active');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'device_user_ref'], 'integration_device_users_ref_unique');
            $table->index(['subject_type', 'subject_id'], 'integration_device_users_subject_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_device_users');
    }
};
