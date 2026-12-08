<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-notifiable channel opt-out. A row disables one channel for a category;
 * absence means "use the type catalog's defaults" (opt-in).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ntf_settings')) {
            return;
        }

        Schema::create('ntf_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('notifiable_type', 120)->nullable();
            $table->unsignedBigInteger('notifiable_id')->nullable();
            $table->string('category', 40);
            $table->string('channel', 40);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(
                ['notifiable_type', 'notifiable_id', 'category', 'channel'],
                'ntf_settings_scope_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_settings');
    }
};
