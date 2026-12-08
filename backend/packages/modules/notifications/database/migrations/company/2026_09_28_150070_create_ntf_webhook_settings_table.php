<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-company webhook endpoint. The HMAC secret is stored encrypted (R8).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ntf_webhook_settings')) {
            return;
        }

        Schema::create('ntf_webhook_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('url', 500);
            $table->text('secret')->nullable(); // encrypted
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_webhook_settings');
    }
};
