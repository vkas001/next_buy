<?php

namespace App\Services\AccessControl;

class PermissionRegistry
{
    private const DOMAINS = [
        'Company' => [
            'label' => 'Company & Organization',
            'permissions' => [
                'company' => ['create', 'view', 'edit', 'delete'],
                'branch' => ['create', 'view', 'edit', 'delete'],
                'fiscal_year' => ['create', 'view', 'edit', 'delete'],
                'document_number_sequence' => ['create', 'view', 'edit', 'delete'],
                'party_profile' => ['create', 'view', 'edit', 'delete'],
                'tax_setting' => ['view', 'edit'],
            ],
        ],
        'Masters' => [
            'label' => 'Masters (Core Reference Data)',
            'permissions' => [
                'currency' => ['create', 'view', 'edit', 'delete'],
                'company_currency_setting' => ['create', 'view', 'edit', 'delete'],
                'tax_category' => ['create', 'view', 'edit', 'delete'],
                'payment_method' => ['create', 'view', 'edit', 'delete'],
                'cash_denomination' => ['create', 'view', 'edit', 'delete'],
                'lookup_value' => ['create', 'view', 'edit', 'delete'],
                'document_template' => ['create', 'view', 'edit', 'delete'],
            ],
        ],
        'Accounting' => [
            'label' => 'Accounting',
            'permissions' => [
                'account_group' => ['create', 'view', 'edit', 'delete'],
                'account' => ['create', 'view', 'edit', 'delete'],
                'company_account' => ['create', 'view', 'edit', 'delete'],
                'account_balance' => ['view'],
                'bank_account' => ['create', 'view', 'edit', 'delete'],
                'item_account_mapping' => ['create', 'view', 'edit', 'delete'],
                'item_serial' => ['view'],
            ],
        ],
        'Ird' => [
            'label' => 'IRD / CBMS (Nepal)',
            'permissions' => [
                'ird' => ['view', 'refresh'],
            ],
        ],
        'Sales' => [
            'label' => 'Sales',
            'permissions' => [
                'sales_document_type' => ['create', 'view', 'edit', 'delete'],
                'sales_document' => ['create', 'view', 'edit', 'delete', 'post', 'cancel'],
                'sales_payment' => ['create', 'view', 'edit', 'delete', 'post', 'cancel'],
                'sales_terminal' => ['view', 'manage'],
            ],
        ],
        'Purchase' => [
            'label' => 'Purchase',
            'permissions' => [
                'purchase_type' => ['create', 'view', 'edit', 'delete'],
                'purchase_order' => ['create', 'view', 'edit', 'delete', 'submit', 'cancel'],
                'good_receipt_note' => ['create', 'view', 'edit', 'delete', 'confirm', 'cancel'],
                'purchase_bill' => ['create', 'view', 'edit', 'delete', 'post', 'cancel'],
                'supplier_payment' => ['create', 'view', 'edit', 'delete', 'post', 'cancel'],
                'purchase_return' => ['create', 'view', 'edit', 'delete', 'post', 'cancel', 'reverse'],
            ],
        ],
        // Payment Gateway module (ibiz/payment-gateway-module). Its Spatie
        // permissions are three-segment (`payment-gateway:settings:view`), so
        // the entity keys carry the module prefix — the composed strings match
        // packages/modules/payment-gateway/payloads/permissions.yaml exactly.
        'Payment Gateway' => [
            'label' => 'Payment Gateway',
            'permissions' => [
                'payment-gateway:settings' => ['view', 'manage'],
                'payment-gateway:payment' => ['create', 'view', 'refund'],
                'payment-gateway:module' => ['purchase'],
            ],
        ],
        'Stock' => [
            'label' => 'Stock Management',
            'permissions' => [
                'stock_master' => ['view', 'edit'],
                'stock_transaction' => ['create', 'view', 'reverse'],
                'stock_batch' => ['view'],
                'stock_transfer' => ['create', 'view', 'edit', 'delete', 'post', 'cancel'],
                'stock_adjustment' => ['create', 'view', 'edit', 'delete', 'approve', 'cancel'],
                'stock_period_balance' => ['view'],
                'stock_reservation' => ['view', 'release'],
            ],
        ],
        'Inventory' => [
            'label' => 'Inventory & Items',
            'permissions' => [
                'item_type' => ['create', 'view', 'edit', 'delete'],
                'transaction_type' => ['create', 'view', 'edit', 'delete'],
                'item_variant' => ['create', 'view', 'edit', 'delete'],
                'variant_attribute' => ['create', 'view', 'edit', 'delete'],
                'item_group' => ['create', 'view', 'edit', 'delete'],
                'item' => ['create', 'view', 'edit', 'delete'],
                'item_unit' => ['create', 'view', 'edit', 'delete'],
                'item_variant' => ['create', 'view', 'edit', 'delete'],
                'item_price' => ['create', 'view', 'edit', 'delete'],
                'price_tier' => ['create', 'view', 'edit', 'delete'],
                'price_list' => ['create', 'view', 'edit', 'delete'],
                'customer_special_price' => ['create', 'view', 'edit', 'delete'],
                'opening_stock' => ['create', 'view', 'edit', 'delete'],
                'brand' => ['create', 'view', 'edit', 'delete'],
            ],
        ],
        'Voucher' => [
            'label' => 'Vouchers & Accounting Entries',
            'permissions' => [
                'voucher_type' => ['create', 'view', 'edit', 'delete'],
                'voucher' => ['create', 'view', 'edit', 'delete', 'post', 'cancel'],
                'tds_entry' => ['create', 'view', 'edit', 'delete'],
            ],
        ],
        'BillSundry' => [
            'label' => 'Bill Sundry & Discounts',
            'permissions' => [
                'discount_structure' => ['create', 'view', 'edit', 'delete'],
                'bill_sundry_type' => ['create', 'view', 'edit', 'delete'],
                'bill_sundry' => ['create', 'view', 'edit', 'delete'],
            ],
        ],
        'Tax' => [
            'label' => 'Tax Management',
            'permissions' => [
                'tax_rate_change' => ['create', 'view'],
                'local_tax' => ['create', 'view', 'edit', 'delete'],
                'tax_return_period' => ['create', 'view', 'edit', 'delete'],
                'tds_category' => ['create', 'view', 'edit', 'delete'],
            ],
        ],
        // Website module (ibiz/website-module). Public website content is
        // company-owned (company DB); these permissions gate the management
        // API only — public routes never use them.
        'Website' => [
            'label' => 'Website',
            'permissions' => [
                'website_settings' => ['view', 'edit'],
                'website_category' => ['create', 'view', 'edit', 'delete'],
                'website_tag' => ['create', 'view', 'edit', 'delete'],
                'website_post' => ['create', 'view', 'edit', 'delete', 'publish'],
                'website_project' => ['create', 'view', 'edit', 'delete', 'publish'],
                'website_testimonial' => ['create', 'view', 'edit', 'delete', 'publish'],
                'website_contact_submission' => ['view', 'edit', 'delete'],
            ],
        ],
        // Integrations module (ibiz/integrations-module). Three-segment
        // permissions (`integration:device:view`); the entity keys carry the
        // module prefix so composed strings match
        // packages/modules/integrations/payloads/permissions.yaml exactly.
        'Integrations' => [
            'label' => 'Integrations',
            'permissions' => [
                'integration:definition' => ['view', 'manage'],
                'integration:device' => ['view', 'manage', 'command', 'rotate_key', 'sync'],
                'integration:credential' => ['view', 'manage'],
                'integration:biometric' => ['view', 'manage'],
                'integration:log' => ['view'],
            ],
        ],
        // HRM module (ibiz/hrm-module). Three-segment permissions
        // (`hrm:employee:view`); the entity keys carry the module prefix so
        // composed strings match packages/modules/hrm/payloads/permissions.yaml
        // exactly. Self-service permissions (`hrm:attendance:self`,
        // `hrm:leave_request:self`, `hrm:payslip:self`) are distinct from the
        // admin actions on the same resource.
        'HRM' => [
            'label' => 'Human Resource Management',
            'permissions' => [
                'hrm:department' => ['view', 'create', 'edit', 'delete'],
                'hrm:designation' => ['view', 'manage'],
                'hrm:grade' => ['view', 'manage'],
                'hrm:employment_type' => ['view', 'manage'],
                'hrm:document_type' => ['view', 'manage'],
                'hrm:employee' => ['view', 'create', 'edit', 'delete', 'terminate', 'import', 'export'],
                'hrm:attendance' => ['view', 'record', 'regularize', 'approve_regularization', 'approve_overtime', 'bulk_mark', 'import', 'export', 'lock', 'unlock', 'self'],
                'hrm:attendance_policy' => ['view', 'manage'],
                'hrm:shift' => ['view', 'manage'],
                'hrm:shift_schedule' => ['view', 'manage'],
                'hrm:roster' => ['view', 'manage', 'publish', 'approve_swap'],
                'hrm:leave_type' => ['view', 'manage'],
                'hrm:leave_policy' => ['view', 'manage'],
                'hrm:leave_request' => ['view', 'create', 'approve', 'reject', 'cancel', 'adjust', 'self'],
                'hrm:holiday' => ['view', 'manage', 'import'],
                'hrm:salary_structure' => ['view', 'manage'],
                'hrm:pay_component' => ['view', 'manage'],
                'hrm:employee_salary' => ['view', 'manage'],
                'hrm:loan' => ['view', 'manage'],
                'hrm:payroll_run' => ['view', 'create', 'compute', 'approve', 'post', 'pay', 'close', 'reverse'],
                'hrm:payslip' => ['view', 'manage', 'send', 'self'],
                'hrm:report' => ['view', 'export'],
            ],
        ],
        // Appointments module (ibiz/appointments-module). Shared bookings
        // capability (D11); composed strings match
        // packages/modules/appointments/payloads/permissions.yaml exactly.
        'Appointments' => [
            'label' => 'Appointments & Bookings',
            'permissions' => [
                'appointment' => ['create', 'view', 'edit', 'delete', 'check_in', 'complete', 'cancel'],
                'appt_department' => ['create', 'view', 'edit', 'delete'],
                'appt_resource' => ['create', 'view', 'edit', 'delete'],
                'appt_slot' => ['create', 'view', 'edit', 'delete'],
                'appt_visit_type' => ['create', 'view', 'edit', 'delete'],
            ],
        ],
        // Notifications module (ibiz/notifications-module). In-app feed +
        // delivery provider framework; composed strings match
        // packages/modules/notifications/payloads/permissions.yaml exactly.
        'Notifications' => [
            'label' => 'Notifications',
            'permissions' => [
                'notification' => ['view', 'manage'],
                'notification_setting' => ['view', 'manage'],
                'notification_sms_setting' => ['view', 'manage'],
                'notification_push_setting' => ['view', 'manage'],
                'notification_webhook_setting' => ['view', 'manage'],
                'notification_smtp_setting' => ['view', 'manage'],
                'device_token' => ['manage'],
            ],
        ],
        // Vertical domain modules — one domain per vertical, matching the
        // module's payloads/permissions.yaml exactly.
        'School' => [
            'label' => 'School',
            'permissions' => [
                'school:academic_year' => ['create', 'view', 'edit', 'delete'],
                'school:class' => ['create', 'view', 'edit', 'delete'],
                'school:section' => ['create', 'view', 'edit', 'delete'],
                'school:subject' => ['create', 'view', 'edit', 'delete'],
                'school:section_subject' => ['create', 'view', 'edit', 'delete'],
                'school:student' => ['create', 'view', 'edit', 'delete', 'enroll'],
                'school:attendance' => ['view', 'record', 'bulk_mark'],
                'school:examination' => ['create', 'view', 'edit', 'delete'],
                'school:exam_subject' => ['create', 'view', 'edit', 'delete'],
                'school:exam_mark' => ['view', 'record'],
                'school:fee_head' => ['create', 'view', 'edit', 'delete'],
                'school:fee_structure' => ['create', 'view', 'delete'],
                'school:fee_invoice' => ['create', 'view', 'record_payment', 'cancel'],
                'school:timetable' => ['create', 'view', 'edit', 'delete'],
                'school:transport' => ['create', 'view', 'edit', 'delete', 'assign'],
                'school:hostel' => ['create', 'view', 'edit', 'delete', 'allocate'],
            ],
        ],
        'Hospital' => [
            'label' => 'Hospital',
            'permissions' => [
                'hosp_department' => ['create', 'view', 'edit', 'delete'],
                'hosp_practitioner' => ['create', 'view', 'edit', 'delete'],
                'hosp_patient' => ['create', 'view', 'edit', 'delete'],
                'hosp_visit_type' => ['create', 'view', 'edit', 'delete'],
                'hosp_encounter' => ['create', 'view', 'edit'],
                'hosp_prescription' => ['create', 'view'],
                'hosp_lab_test' => ['create', 'view', 'edit', 'delete'],
                'hosp_lab_order' => ['create', 'view', 'edit', 'result'],
                'hosp_ward' => ['create', 'view', 'edit', 'delete'],
                'hosp_bed' => ['create', 'view', 'edit', 'delete'],
                'hosp_admission' => ['create', 'view', 'edit', 'discharge'],
            ],
        ],
        'Hospitality' => [
            'label' => 'Hospitality',
            'permissions' => [
                'hotel_room_type' => ['create', 'view', 'edit', 'delete'],
                'hotel_room' => ['create', 'view', 'edit', 'delete'],
                'hotel_rate_plan' => ['create', 'view', 'edit', 'delete'],
                'hotel_folio' => ['create', 'view', 'add_line', 'close', 'post_invoice'],
            ],
        ],
        'Bar' => [
            'label' => 'Bar',
            'permissions' => [
                'bar_table' => ['create', 'view', 'edit', 'delete'],
                'bar_tab' => ['create', 'view', 'edit', 'delete', 'close'],
                'bar_order' => ['create', 'view', 'edit', 'delete', 'complete'],
                'bar_order_line' => ['create', 'view', 'delete'],
            ],
        ],
        'Cafe' => [
            'label' => 'Cafe & Restaurant',
            'permissions' => [
                'cafe_table' => ['create', 'view', 'edit', 'delete'],
                'cafe_order' => ['create', 'view', 'edit', 'delete', 'complete'],
                'cafe_order_line' => ['create', 'view', 'delete'],
            ],
        ],
        'Gaming Zone' => [
            'label' => 'Gaming Zone',
            'permissions' => [
                'gz_station' => ['create', 'view', 'edit', 'delete'],
                'gz_member' => ['create', 'view', 'edit', 'delete', 'topup'],
                'gz_session' => ['view', 'start', 'end', 'cancel'],
            ],
        ],
        'Pharmacy' => [
            'label' => 'Pharmacy',
            'permissions' => [
                'pharm_drug' => ['create', 'view', 'edit', 'delete'],
                'pharm_batch' => ['create', 'view', 'edit', 'delete'],
                'pharm_dispense' => ['create', 'view', 'dispense', 'return'],
                'pharm_report' => ['expiry', 'controlled'],
            ],
        ],
        'Logistics' => [
            'label' => 'Logistics',
            'permissions' => [
                'log_carrier' => ['create', 'view', 'edit', 'delete'],
                'log_shipment' => ['create', 'view', 'dispatch', 'event', 'deliver', 'cancel'],
            ],
        ],
        'Manufacturing' => [
            'label' => 'Manufacturing',
            'permissions' => [
                'mfg_bom' => ['create', 'view', 'edit', 'delete'],
                'mfg_production_order' => ['create', 'view', 'start', 'produce', 'complete', 'cancel'],
            ],
        ],
        'Terminal' => [
            'label' => 'POS Terminal',
            'permissions' => [
                'terminal_type' => ['create', 'view', 'edit', 'delete'],
                'terminal' => ['create', 'view', 'edit', 'delete'],
                'terminal_session' => ['view', 'open', 'close', 'transfer'],
                'terminal_heartbeat' => ['view'],
                'terminal_print_job' => ['create', 'view', 'edit', 'delete'],
            ],
        ],
        'Reports' => [
            'label' => 'Reports',
            'permissions' => [
                'reports' => ['view'],
            ],
        ],
        'Settings' => [
            'label' => 'System Settings',
            'permissions' => [
                'users' => ['create', 'view', 'edit', 'delete', 'assign_roles', 'assign_permissions'],
                'roles' => ['create', 'view', 'edit', 'delete', 'assign_permissions'],
                'permissions' => ['view'],
                'integration' => ['manage'],
                'system_settings' => ['view', 'edit'],
            ],
        ],
    ];

    public static function all(): array
    {
        $flat = [];

        foreach (self::DOMAINS as $domain => $config) {
            foreach ($config['permissions'] as $entity => $actions) {
                foreach ($actions as $action) {
                    $flat[] = "$entity:$action";
                }
            }
        }

        sort($flat);

        return $flat;
    }

    public static function grouped(): array
    {
        return self::DOMAINS;
    }

    public static function superAdminPermissions(): array
    {
        return self::all();
    }

    public static function adminPermissions(): array
    {
        $excluded = [
            'users:delete',
            'roles:delete',
            'system_settings:edit',
            'integration:manage',
            'terminal_session:transfer',
            // Payroll posting/reversal are high-privilege and audit-logged
            // (HRM plan §7, §13) — reserved for a Super Admin bundle.
            'hrm:payroll_run:post',
            'hrm:payroll_run:reverse',
        ];

        return array_values(array_filter(self::all(), fn ($p) => ! in_array($p, $excluded)));
    }

    public static function userPermissions(): array
    {
        $viewOnly = [];

        foreach (self::DOMAINS as $domain => $config) {
            foreach ($config['permissions'] as $entity => $actions) {
                foreach ($actions as $action) {
                    if ($action === 'view') {
                        $viewOnly[] = "$entity:$action";
                    }
                }
            }
        }

        return $viewOnly;
    }
}
