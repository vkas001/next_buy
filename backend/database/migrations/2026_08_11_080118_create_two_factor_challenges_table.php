<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One-time 2FA verification challenges (email OTP). Lives on the central
     * connection (like `user_sessions`) so both central and tenant logins can
     * be verified against a single store. A challenge is single-use and
     * short-lived (`expires_at`).
     */
    public function up(): void
    {
        Schema::create('two_factor_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index();
            $table->string('tenant_id')->nullable(); // NULL = central realm
            $table->unsignedBigInteger('company_id')->nullable(); // NULL = cross-company/management
            $table->string('token', 64)->unique(); // lookup token returned to the client
            $table->string('code_hash'); // bcrypt of the 6-digit code
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('two_factor_challenges');
    }

    public function getConnection(): ?string
    {
        return config('passport.connection');
    }
};
