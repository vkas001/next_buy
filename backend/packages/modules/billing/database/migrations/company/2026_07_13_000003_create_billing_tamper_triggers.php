<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tamper-protection triggers for billing tables.
 *
 * These lived in the core `21_triggers` migration, but the bill_sundries table
 * is provided by this module — its migration runs after the core set, so the
 * trigger belongs here.
 *
 * The `tamper_log` table the trigger inserts into is created by the core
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
        'trg_bill_sundries_prevent_delete',
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->addTriggersToBillSundries();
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

    private function addTriggersToBillSundries(): void
    {
        $this->dropTriggerIfExists('trg_bill_sundries_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_bill_sundries_prevent_delete
            BEFORE DELETE ON bill_sundries
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'bill_sundries\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'document_type\', OLD.document_type, \'document_id\', OLD.document_id, \'label\', OLD.label),
                    CURRENT_USER()
                );
                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Bill sundries cannot be deleted.\';
            END
        ');
    }
};
