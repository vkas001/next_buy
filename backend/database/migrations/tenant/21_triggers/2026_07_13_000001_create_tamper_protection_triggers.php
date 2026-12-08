<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createTamperLog();

        $this->addTriggersToIrdTables();
        $this->addTriggersToAuditLogs();
    }

    public function down(): void
    {
        $names = [
            'trg_audit_logs_prevent_update',
            'trg_audit_logs_prevent_delete',
            'trg_cbms_logs_prevent_update',
            'trg_cbms_logs_prevent_delete',
            'trg_ird_bills_prevent_update',
            'trg_ird_bills_prevent_delete',
            'trg_tamper_log_prevent_delete',
        ];

        foreach ($names as $name) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$name);
        }

        Schema::dropIfExists('tamper_log');
    }

    private function createTamperLog(): void
    {
        DB::unprepared('
            CREATE TABLE IF NOT EXISTS tamper_log (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                table_name VARCHAR(100) NOT NULL,
                row_id BIGINT UNSIGNED NOT NULL,
                attempted_action VARCHAR(50) NOT NULL,
                old_values JSON DEFAULT NULL,
                attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                db_user VARCHAR(100) NOT NULL,
                INDEX idx_tamper_log_lookup (table_name, row_id)
            ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');

        DB::unprepared('ALTER TABLE tamper_log ENGINE = MyISAM');

        $this->dropTriggerIfExists('trg_tamper_log_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_tamper_log_prevent_delete
            BEFORE DELETE ON tamper_log
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'tamper_log\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'id\', OLD.id, \'table_name\', OLD.table_name, \'action\', OLD.attempted_action),
                    CURRENT_USER()
                );

                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Tamper log records cannot be deleted. They are permanent audit evidence.\';
            END
        ');
    }

    private function addTriggersToIrdTables(): void
    {
        $this->dropTriggerIfExists('trg_ird_bills_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_ird_bills_prevent_delete
            BEFORE DELETE ON ird_bills
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'ird_bills\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'bill_no\', OLD.bill_no, \'is_sync_with_ird\', OLD.is_sync_with_ird),
                    CURRENT_USER()
                );

                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'IRD bills cannot be deleted.\';
            END
        ');

        $this->dropTriggerIfExists('trg_ird_bills_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_ird_bills_prevent_update
            BEFORE UPDATE ON ird_bills
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'ird_bills\', OLD.id, \'UPDATE_BLOCKED\',
                    JSON_OBJECT(\'bill_no\', OLD.bill_no, \'total_amount\', OLD.total_amount),
                    CURRENT_USER()
                );

                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'IRD bills cannot be modified.\';
            END
        ');

        $this->dropTriggerIfExists('trg_cbms_logs_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_cbms_logs_prevent_delete
            BEFORE DELETE ON cbms_logs
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'cbms_logs\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'id\', OLD.id),
                    CURRENT_USER()
                );

                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'CBMS audit logs cannot be deleted.\';
            END
        ');

        $this->dropTriggerIfExists('trg_cbms_logs_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_cbms_logs_prevent_update
            BEFORE UPDATE ON cbms_logs
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'cbms_logs\', OLD.id, \'UPDATE_BLOCKED\',
                    JSON_OBJECT(\'id\', OLD.id),
                    CURRENT_USER()
                );

                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'CBMS audit logs cannot be modified.\';
            END
        ');
    }

    private function addTriggersToAuditLogs(): void
    {
        $this->dropTriggerIfExists('trg_audit_logs_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_audit_logs_prevent_delete
            BEFORE DELETE ON audit_logs
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'audit_logs\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'domain\', OLD.domain, \'action\', OLD.action, \'auditable_id\', OLD.auditable_id),
                    CURRENT_USER()
                );
                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Audit log records cannot be deleted.\';
            END
        ');

        $this->dropTriggerIfExists('trg_audit_logs_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_audit_logs_prevent_update
            BEFORE UPDATE ON audit_logs
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'audit_logs\', OLD.id, \'UPDATE_BLOCKED\',
                    JSON_OBJECT(\'domain\', OLD.domain, \'action\', OLD.action),
                    CURRENT_USER()
                );
                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Audit log records cannot be modified.\';
            END
        ');
    }

    private function dropTriggerIfExists(string $name): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.$name);
    }
};
