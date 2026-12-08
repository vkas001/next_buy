<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-company SMTP settings. The password is stored encrypted (R8).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ntf_smtp_settings')) {
            return;
        }

        Schema::create('ntf_smtp_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('host', 190);
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('username', 190)->nullable();
            $table->text('password')->nullable(); // encrypted
            $table->string('encryption', 20)->nullable(); // tls|ssl|null
            $table->string('from_address', 190)->nullable();
            $table->string('from_name', 190)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_smtp_settings');
    }
};
