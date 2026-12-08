<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tamper-protection triggers for accounting tables.
 *
 * These lived in the core `21_triggers` migration, but the vouchers,
 * voucher_details and account_balances tables are provided by this module —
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
        'trg_vouchers_prevent_delete',
        'trg_vouchers_prevent_update',
        'trg_voucher_details_prevent_delete',
        'trg_voucher_details_prevent_update',
        'trg_account_balances_prevent_delete',
        'trg_account_balances_prevent_update',
        'trg_tds_entries_prevent_delete',
        'trg_tds_entries_prevent_update',
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->addTriggersToVouchers();
        $this->addTriggersToVoucherDetails();
        $this->addTriggersToAccountBalances();
        $this->addTriggersToTdsEntries();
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

    private function addTriggersToVouchers(): void
    {
        $this->dropTriggerIfExists('trg_vouchers_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_vouchers_prevent_delete
            BEFORE DELETE ON vouchers
            FOR EACH ROW
            BEGIN
                IF OLD.is_locked = 1 THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'vouchers\', OLD.id, \'DELETE_BLOCKED\',
                        JSON_OBJECT(\'number\', OLD.number, \'date\', OLD.date, \'is_locked\', OLD.is_locked),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Locked vouchers cannot be deleted.\';
                END IF;
            END
        ');

        $this->dropTriggerIfExists('trg_vouchers_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_vouchers_prevent_update
            BEFORE UPDATE ON vouchers
            FOR EACH ROW
            BEGIN
                IF OLD.is_locked = 1 AND (
                    NEW.number <> OLD.number OR
                    NEW.date <> OLD.date OR
                    NEW.voucher_type_id <> OLD.voucher_type_id
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'vouchers\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'number\', OLD.number, \'date\', OLD.date, \'is_locked\', OLD.is_locked),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Core fields of a locked voucher cannot be modified.\';
                END IF;
            END
        ');
    }

    private function addTriggersToVoucherDetails(): void
    {
        $this->dropTriggerIfExists('trg_voucher_details_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_voucher_details_prevent_delete
            BEFORE DELETE ON voucher_details
            FOR EACH ROW
            BEGIN
                DECLARE v_is_locked TINYINT DEFAULT 0;
                SELECT is_locked INTO v_is_locked FROM vouchers WHERE id = OLD.voucher_id;
                IF v_is_locked = 1 THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'voucher_details\', OLD.id, \'DELETE_BLOCKED\',
                        JSON_OBJECT(\'voucher_id\', OLD.voucher_id, \'company_account_id\', OLD.company_account_id, \'amount\', OLD.amount),
                        CURRENT_USER()
                    );
                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Cannot delete details from a locked voucher.\';
                END IF;
            END
        ');

        $this->dropTriggerIfExists('trg_voucher_details_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_voucher_details_prevent_update
            BEFORE UPDATE ON voucher_details
            FOR EACH ROW
            BEGIN
                DECLARE v_is_locked TINYINT DEFAULT 0;
                SELECT is_locked INTO v_is_locked FROM vouchers WHERE id = OLD.voucher_id;
                IF v_is_locked = 1 AND (
                    NEW.amount <> OLD.amount OR
                    NEW.company_account_id <> OLD.company_account_id OR
                    NEW.type <> OLD.type
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'voucher_details\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'voucher_id\', OLD.voucher_id, \'company_account_id\', OLD.company_account_id, \'amount\', OLD.amount),
                        CURRENT_USER()
                    );
                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Core fields of a locked voucher detail cannot be modified.\';
                END IF;
            END
        ');
    }

    private function addTriggersToAccountBalances(): void
    {
        $this->dropTriggerIfExists('trg_account_balances_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_account_balances_prevent_delete
            BEFORE DELETE ON account_balances
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'account_balances\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'company_account_id\', OLD.company_account_id, \'fiscal_year_id\', OLD.fiscal_year_id),
                    CURRENT_USER()
                );
                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Account balances cannot be deleted.\';
            END
        ');

        $this->dropTriggerIfExists('trg_account_balances_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_account_balances_prevent_update
            BEFORE UPDATE ON account_balances
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'account_balances\', OLD.id, \'UPDATE_BLOCKED\',
                    JSON_OBJECT(\'company_account_id\', OLD.company_account_id, \'opening\', OLD.opening_balance),
                    CURRENT_USER()
                );
                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Account balances cannot be modified.\';
            END
        ');
    }

    private function addTriggersToTdsEntries(): void
    {
        $this->dropTriggerIfExists('trg_tds_entries_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_tds_entries_prevent_delete
            BEFORE DELETE ON tds_entries
            FOR EACH ROW
            BEGIN
                IF OLD.status = \'posted\' THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'tds_entries\', OLD.id, \'DELETE_BLOCKED\',
                        JSON_OBJECT(\'tds_category_id\', OLD.tds_category_id, \'tds_amount\', OLD.tds_amount),
                        CURRENT_USER()
                    );
                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Posted TDS entries cannot be deleted.\';
                END IF;
            END
        ');

        $this->dropTriggerIfExists('trg_tds_entries_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_tds_entries_prevent_update
            BEFORE UPDATE ON tds_entries
            FOR EACH ROW
            BEGIN
                IF OLD.status = \'posted\' AND (
                    NEW.tds_amount <> OLD.tds_amount OR
                    NEW.base_amount <> OLD.base_amount
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'tds_entries\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'tds_category_id\', OLD.tds_category_id, \'tds_amount\', OLD.tds_amount),
                        CURRENT_USER()
                    );
                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Posted TDS entries cannot be modified.\';
                END IF;
            END
        ');
    }
};
