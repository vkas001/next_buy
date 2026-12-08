<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Effective-dated commission rules. A rule targets exactly one of
 * `employee_id` (a seller user), `role_id` (every seller holding the role) or
 * `item_group_id` (an item category) — or none, in which case it is a global
 * fallback. `commission_type` is `percentage` (uses `rate_bps`, basis points so
 * 500 = 5.00%, float-free) or `flat` (uses `flat_minor`). Money and rates are
 * integers: `flat_minor` is integer minor units (NPR paisa).
 *
 * Targets are soft references (no cross-tier FK): employee/role live in the
 * tenant-facing user/RBAC tables and item groups live in the inventory module.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commission_rules')) {
            return;
        }

        Schema::create('commission_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');

            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('item_group_id')->nullable();

            $table->string('commission_type', 20)->default('percentage'); // percentage|flat
            $table->unsignedInteger('rate_bps')->default(0);
            $table->bigInteger('flat_minor')->default(0);

            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->unsignedInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'effective_from'], 'commission_rules_active_from_index');
            $table->index(['employee_id'], 'commission_rules_employee_index');
            $table->index(['role_id'], 'commission_rules_role_index');
            $table->index(['item_group_id'], 'commission_rules_group_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_rules');
    }
};
