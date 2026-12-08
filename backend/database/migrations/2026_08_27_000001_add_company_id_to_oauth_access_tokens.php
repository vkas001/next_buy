<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee tokens carry a `company_id` claim (design D2): employee login
 * issues tokens with tenant_id + company_id; management tokens keep
 * company_id NULL. The tiered Passport guard uses this claim to resolve the
 * correct company-DB user (the tenant DB may hold a same-numeric-id row).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('passport.connection'))->table('oauth_access_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->nullable()->after('tenant_id');
            $table->index('company_id');
        });
    }

    public function down(): void
    {
        Schema::connection(config('passport.connection'))->table('oauth_access_tokens', function (Blueprint $table) {
            $table->dropIndex(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};
