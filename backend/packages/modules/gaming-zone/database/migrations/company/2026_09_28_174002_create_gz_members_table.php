<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A gaming-zone member. `party_profile_id` is a SOFT reference to a party
 * profile (no cross-module FK). `balance_minor` is a signed integer in minor
 * units; it is only ever changed server-side by top-up and session debit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gz_members')) {
            return;
        }

        Schema::create('gz_members', function (Blueprint $table): void {
            $table->id();

            // Soft reference (no FK): party profile.
            $table->unsignedBigInteger('party_profile_id')->nullable();

            $table->string('membership_no', 60)->unique();
            $table->string('name')->nullable();
            $table->bigInteger('balance_minor')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['party_profile_id'], 'gz_members_party_index');
            $table->index(['is_active'], 'gz_members_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gz_members');
    }
};
