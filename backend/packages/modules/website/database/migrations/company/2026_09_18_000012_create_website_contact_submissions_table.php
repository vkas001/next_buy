<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public contact submissions + management inbox (plan §4.8).
 *
 * Abuse metadata is stored only as hashes (`ip_hash`, `user_agent_hash`) so
 * raw IP/user-agent values are never persisted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_contact_submissions', function (Blueprint $table) {
            $table->id();
            $table->string('form_key', 64)->default('contact');
            $table->string('name');
            $table->string('email');
            $table->string('phone', 32)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('message');
            $table->timestamp('consent_at')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('status', 20)->default('new');
            $table->text('internal_notes')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent_hash', 64)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
            $table->index('form_key');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_contact_submissions');
    }
};
