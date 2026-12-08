<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tamper-protection triggers for sales tables.
 *
 * These lived in the core `21_triggers` migration, but the sales_documents,
 * sales_document_items and sales_payments tables are provided by this module —
 * their migrations run after the core set, so the triggers belong here.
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
        'trg_sales_documents_prevent_delete',
        'trg_sales_documents_prevent_update',
        'trg_sales_document_items_prevent_delete',
        'trg_sales_payments_prevent_delete',
        'trg_sales_payments_prevent_update',
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->addTriggersToSalesDocuments();
        $this->addTriggersToSalesPayments();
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

    private function addTriggersToSalesDocuments(): void
    {
        $this->dropTriggerIfExists('trg_sales_documents_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_sales_documents_prevent_delete
            BEFORE DELETE ON sales_documents
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'sales_documents\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'document_number\', OLD.document_number, \'status\', OLD.document_status),
                    CURRENT_USER()
                );

                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Sales documents cannot be deleted. Cancel the document instead.\';
            END
        ');

        $this->dropTriggerIfExists('trg_sales_documents_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_sales_documents_prevent_update
            BEFORE UPDATE ON sales_documents
            FOR EACH ROW
            BEGIN
                -- A posted document\'s financial core is immutable. The one
                -- permitted transition is posted -> cancelled: SalesPostingService::cancel()
                -- posts the reversal voucher and restores stock first, then flips the
                -- status. Blocking every status change made cancellation impossible.
                IF OLD.document_status = \'posted\' AND (
                    NEW.total_amount <> OLD.total_amount OR
                    NEW.document_number <> OLD.document_number OR
                    (NEW.document_status <> OLD.document_status AND NEW.document_status <> \'cancelled\')
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'sales_documents\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'document_number\', OLD.document_number, \'total\', OLD.total_amount),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Core fields of a posted document cannot be modified. Cancel and recreate instead.\';
                END IF;
            END
        ');

        $this->dropTriggerIfExists('trg_sales_document_items_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_sales_document_items_prevent_delete
            BEFORE DELETE ON sales_document_items
            FOR EACH ROW
            BEGIN
                DECLARE doc_status VARCHAR(20);

                SELECT document_status INTO doc_status
                FROM sales_documents
                WHERE id = OLD.sales_document_id;

                IF doc_status IN (\'posted\', \'cancelled\') THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'sales_document_items\', OLD.id, \'DELETE_BLOCKED\',
                        JSON_OBJECT(\'sales_document_id\', OLD.sales_document_id),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Cannot delete items from a posted or cancelled document.\';
                END IF;
            END
        ');
    }

    private function addTriggersToSalesPayments(): void
    {
        $this->dropTriggerIfExists('trg_sales_payments_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_sales_payments_prevent_delete
            BEFORE DELETE ON sales_payments
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'sales_payments\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'payment_number\', OLD.payment_number, \'amount\', OLD.amount, \'status\', OLD.payment_status),
                    CURRENT_USER()
                );
                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Sales payments cannot be deleted.\';
            END
        ');

        $this->dropTriggerIfExists('trg_sales_payments_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_sales_payments_prevent_update
            BEFORE UPDATE ON sales_payments
            FOR EACH ROW
            BEGIN
                IF OLD.payment_status = \'completed\' AND (
                    NEW.amount <> OLD.amount OR
                    NEW.payment_status <> OLD.payment_status
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'sales_payments\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'payment_number\', OLD.payment_number, \'amount\', OLD.amount),
                        CURRENT_USER()
                    );
                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Completed sales payments cannot be modified.\';
                END IF;
            END
        ');
    }
};
