<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tamper-protection triggers for purchase tables.
 *
 * These lived in the core `21_triggers` migration, but the purchase tables are
 * provided by this module and their migrations run after the core set — so the
 * triggers must be created here, after the tables exist.
 *
 * MySQL/MariaDB only (matches the core tamper-trigger migration); guarded so
 * SQLite test databases skip it. MariaDB reports driver `mariadb`, so both must
 * be accepted or the triggers would be silently skipped on a MariaDB deploy
 * while the migration is still recorded as applied.
 */
return new class extends Migration
{
    private const TRIGGERS = [
        'trg_purchase_bills_prevent_delete',
        'trg_purchase_bills_prevent_update',
        'trg_purchase_bill_items_prevent_delete',
        'trg_supplier_payments_prevent_delete',
        'trg_supplier_payments_prevent_update',
        'trg_supplier_payment_allocations_prevent_delete',
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->addTriggersToPurchaseTables();
        $this->addTriggersToSupplierPayments();
        $this->addTriggersToSupplierPaymentAllocations();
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

    private function addTriggersToPurchaseTables(): void
    {
        $this->dropTriggerIfExists('trg_purchase_bills_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_purchase_bills_prevent_delete
            BEFORE DELETE ON purchase_bills
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'purchase_bills\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'bill_no\', OLD.bill_no, \'status\', OLD.status),
                    CURRENT_USER()
                );

                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Purchase bills cannot be deleted. Cancel instead.\';
            END
        ');

        $this->dropTriggerIfExists('trg_purchase_bills_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_purchase_bills_prevent_update
            BEFORE UPDATE ON purchase_bills
            FOR EACH ROW
            BEGIN
                IF OLD.status = \'posted\' AND (
                    NEW.grand_total <> OLD.grand_total OR
                    NEW.bill_no <> OLD.bill_no OR
                    NEW.status <> OLD.status
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'purchase_bills\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'bill_no\', OLD.bill_no, \'grand_total\', OLD.grand_total),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Core fields of a posted purchase bill cannot be modified.\';
                END IF;
            END
        ');

        $this->dropTriggerIfExists('trg_purchase_bill_items_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_purchase_bill_items_prevent_delete
            BEFORE DELETE ON purchase_bill_items
            FOR EACH ROW
            BEGIN
                DECLARE bill_status VARCHAR(20);

                SELECT status INTO bill_status
                FROM purchase_bills
                WHERE id = OLD.purchase_bill_id;

                IF bill_status = \'posted\' THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'purchase_bill_items\', OLD.id, \'DELETE_BLOCKED\',
                        JSON_OBJECT(\'purchase_bill_id\', OLD.purchase_bill_id),
                        CURRENT_USER()
                    );

                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Cannot delete items from a posted purchase bill.\';
                END IF;
            END
        ');
    }

    private function addTriggersToSupplierPayments(): void
    {
        $this->dropTriggerIfExists('trg_supplier_payments_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_supplier_payments_prevent_delete
            BEFORE DELETE ON supplier_payments
            FOR EACH ROW
            BEGIN
                INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                VALUES (\'supplier_payments\', OLD.id, \'DELETE_BLOCKED\',
                    JSON_OBJECT(\'payment_no\', OLD.payment_no, \'amount\', OLD.amount, \'status\', OLD.status),
                    CURRENT_USER()
                );
                SIGNAL SQLSTATE \'45000\'
                SET MESSAGE_TEXT = \'Supplier payments cannot be deleted.\';
            END
        ');

        $this->dropTriggerIfExists('trg_supplier_payments_prevent_update');

        DB::unprepared('
            CREATE TRIGGER trg_supplier_payments_prevent_update
            BEFORE UPDATE ON supplier_payments
            FOR EACH ROW
            BEGIN
                IF OLD.status = \'posted\' AND (
                    NEW.amount <> OLD.amount OR
                    NEW.status <> OLD.status
                ) THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'supplier_payments\', OLD.id, \'UPDATE_BLOCKED\',
                        JSON_OBJECT(\'payment_no\', OLD.payment_no, \'amount\', OLD.amount),
                        CURRENT_USER()
                    );
                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Posted supplier payments cannot be modified.\';
                END IF;
            END
        ');
    }

    private function addTriggersToSupplierPaymentAllocations(): void
    {
        $this->dropTriggerIfExists('trg_supplier_payment_allocations_prevent_delete');

        DB::unprepared('
            CREATE TRIGGER trg_supplier_payment_allocations_prevent_delete
            BEFORE DELETE ON supplier_payment_allocations
            FOR EACH ROW
            BEGIN
                DECLARE p_status VARCHAR(20);
                SELECT status INTO p_status FROM supplier_payments WHERE id = OLD.supplier_payment_id;
                IF p_status = \'posted\' THEN
                    INSERT INTO tamper_log (table_name, row_id, attempted_action, old_values, db_user)
                    VALUES (\'supplier_payment_allocations\', OLD.id, \'DELETE_BLOCKED\',
                        JSON_OBJECT(\'supplier_payment_id\', OLD.supplier_payment_id, \'purchase_bill_id\', OLD.purchase_bill_id),
                        CURRENT_USER()
                    );
                    SIGNAL SQLSTATE \'45000\'
                    SET MESSAGE_TEXT = \'Cannot delete allocations from a posted supplier payment.\';
                END IF;
            END
        ');
    }
};
