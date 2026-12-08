<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Device-model catalog (central). Provider modules seed their supported models
 * here; clients pick one when registering a device. Some provider APIs are
 * model/version specific, so each row advertises the capabilities, protocol
 * versions and auth/biometric modes it supports (plan §3.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_device_models', function (Blueprint $table) {
            $table->id();
            $table->string('definition_key');
            $table->string('key');
            $table->string('name');
            $table->string('series')->nullable();
            $table->json('capabilities')->nullable();
            $table->json('push_versions')->nullable();
            $table->json('auth_modes')->nullable();
            $table->json('config_schema')->nullable();
            $table->json('default_config')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['definition_key', 'key'], 'integration_device_models_def_key_unique');
            $table->index(['definition_key', 'is_active', 'sort_order'], 'integration_device_models_active_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_device_models');
    }
};
