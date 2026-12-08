<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Push device tokens (company tier). Unique per (platform, device_token); a
 * reinstall upserts and replaces the old row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ntf_device_tokens')) {
            return;
        }

        Schema::create('ntf_device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('platform', 20); // android|ios
            $table->string('device_token', 255);
            $table->string('device_name', 120)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['platform', 'device_token'], 'ntf_device_tokens_platform_token_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_device_tokens');
    }
};
