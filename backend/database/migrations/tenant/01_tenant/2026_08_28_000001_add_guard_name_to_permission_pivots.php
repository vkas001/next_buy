<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The original tenant/company permission-tables migration omitted Spatie's
 * `guard_name` column from the `model_has_roles` and `model_has_permissions`
 * pivots, which breaks role/permission attachment for tenant and company
 * users (Spatie writes the guard into the pivot). Add the column to existing
 * databases; fresh databases get it from the (now fixed) foundation migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['model_has_roles', 'model_has_permissions'] as $table) {
            if (! Schema::hasColumn($table, 'guard_name')) {
                Schema::table($table, static function (Blueprint $t) {
                    $t->string('guard_name')->nullable()->after('model_type');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['model_has_roles', 'model_has_permissions'] as $table) {
            if (Schema::hasColumn($table, 'guard_name')) {
                Schema::table($table, static function (Blueprint $t) {
                    $t->dropColumn('guard_name');
                });
            }
        }
    }
};
