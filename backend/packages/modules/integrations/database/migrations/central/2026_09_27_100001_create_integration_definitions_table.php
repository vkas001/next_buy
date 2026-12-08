<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('display_name');
            $table->string('family')->default('attendance_device');
            $table->string('protocol')->nullable();
            $table->string('vendor')->nullable();
            $table->json('capabilities')->nullable();
            $table->string('auth_type')->default('hmac');
            $table->json('config_schema')->nullable();
            $table->json('default_config')->nullable();
            $table->string('version')->default('1.0.0');
            $table->string('min_kernel_version')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_definitions');
    }
};
