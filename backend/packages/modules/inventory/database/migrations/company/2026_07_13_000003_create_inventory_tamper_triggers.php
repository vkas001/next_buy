<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tamper-protection triggers for inventory tables.
 *
 * These lived in the core `21_triggers` migration, but the stock_transactions
 * table is provided by this module — its migration runs after the core set, so
 * the triggers belong here.
 *
 * The `tamper_log` table every trigger inserts into is created by the core
 * `2026_07_13_000001_create_tamper_protection_triggers` migration. That
 * filename sorts before this one, so `tamper_log` already exists when these
 * migrations run (even though they execute across different paths).
 *
 * MySQL/MariaDB only (matches the core tamper-trigger migration); guarded so
 * SQLite test databases skip it. MariaDB reports driver `mariadb`, so both must
 * be accepted or the triggers would be silently skipped on a MariaDB deploy
 * while the migration is still recorded as applied.
 */
return new class extends Migration
{
    private const TRIGGERS = [
        'trg_stock_transactions_prevent_delete',
        'trg_stock_transactions_prevent_update',
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->addTriggersToStockTransactions();
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            $this->dropTriggerIfExists($trigger);
        }
    }

    private function dropTriggerIfExists(string $name): void
    {
        DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
    }

    private function addTriggersToStockTransactions(): void
    {
        $this->dropTriggerIfExists('trg_stock_transactions_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_stock_transactions_prevent_delete
            BEFORE DELETE ON stock_transactions
            FOR EACH ROW
            BEGIN
                IF OLD.status = \'confirmed\' THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'stock_transactions\', OLD.id, \'DELETE_BLOCKED\',
                        JSON_OBJECT(\'transaction_number\', OLD.transaction_number, \'status\', OLD.status),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Confirmed stock transactions cannot be deleted. Reverse via a reversal entry instead.\';
                END IF;
            END
        ');

        $this->dropTriggerIfExists('trg_stock_transactions_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_stock_transactions_prevent_update
            BEFORE UPDATE ON stock_transactions
            FOR EACH ROW
            BEGIN
                IF OLD.status = \'confirmed\' AND (
                    NEW.quantity <> OLD.quantity OR
                    NEW.unit_cost <> OLD.unit_cost OR
                    NEW.status <> OLD.status
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'stock_transactions\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'transaction_number\', OLD.transaction_number, \'quantity\', OLD.quantity),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Core fields of a confirmed stock transaction cannot be modified.\';
                END IF;
            END
        ');
    }
};
