<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * User sessions for the single-active-session rule. One row per active
     * login, is_current marks the latest.
     *
     * MySQL 8 has no partial index support, so the "at most one current row
     * per (user_id, tenant_id)" guarantee is enforced with a generated column
     * (`current_key` = user_id:tenant_id only when is_current=TRUE, NULL
     * otherwise) plus a unique index on it. NULL values never collide, so a
     * row is only "claimed" while it is current.
     */
    public function up(): void
    {
        Schema::create('user_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index();
            $table->string('tenant_id')->nullable(); // NULL = central realm
            $table->unsignedBigInteger('company_id')->nullable(); // NULL = cross-company/management
            $table->char('token_id', 80)->nullable(); // oauth_access_tokens.id
            $table->string('device_label')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'tenant_id', 'company_id']);

            // Generated column: NULL unless this row is the current session.
            // The key spans (tenant_id, company_id, user_id) so the
            // single-active-session rule is enforced per (user, tenant, company)
            // realm — an employee session and a management session for the same
            // user/tenant must not collide on the unique index.
            $table->string('current_key', 120)
                ->nullable()
                ->storedAs('CASE WHEN is_current = TRUE THEN CONCAT(COALESCE(tenant_id, ""), ":", COALESCE(company_id, ""), ":", user_id) ELSE NULL END');

            $table->unique('current_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_sessions');
    }

    public function getConnection(): ?string
    {
        return config('passport.connection');
    }
};
