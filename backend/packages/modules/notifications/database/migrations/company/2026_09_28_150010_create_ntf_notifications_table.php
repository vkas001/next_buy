<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-app notification feed rows (company tier). `data` carries a sanitized
 * payload (never credentials/tokens — R8).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ntf_notifications')) {
            return;
        }

        Schema::create('ntf_notifications', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 120);
            $table->string('category', 40)->default('operational');
            $table->string('priority', 20)->default('default');
            // Notifiable is a soft reference to a user (tenant DB) — no cross-tier FK.
            $table->string('notifiable_type', 120)->nullable();
            $table->unsignedBigInteger('notifiable_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('title', 200)->nullable();
            $table->text('body')->nullable();
            $table->json('data')->nullable();
            $table->string('dedupe_key', 190)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'ntf_notifications_recipient_index');
            $table->index(['type', 'created_at'], 'ntf_notifications_type_index');
            $table->index('dedupe_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_notifications');
    }
};
