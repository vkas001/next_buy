<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('definition_key');
            $table->string('name');
            $table->text('credentials_encrypted');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->unique(['definition_key', 'name'], 'integration_credentials_def_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_credentials');
    }
};
