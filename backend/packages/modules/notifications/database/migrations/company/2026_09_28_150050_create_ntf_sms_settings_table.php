<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-company SMS provider settings. Credentials are stored encrypted (R8).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ntf_sms_settings')) {
            return;
        }

        Schema::create('ntf_sms_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40)->default('log');
            $table->string('sender_id', 40)->nullable();
            $table->text('credentials')->nullable(); // encrypted JSON
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_sms_settings');
    }
};
