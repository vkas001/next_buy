<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('os_personalization_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id')->default('central');
            $table->string('user_id');
            $table->string('auth_mode')->default('central');
            $table->json('settings');
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'auth_mode'], 'os_personalization_scope_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('os_personalization_settings');
    }
};
