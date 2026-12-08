<?php

declare(strict_types=1);

namespace App\Services\Vocabulary;

use App\Models\CompanyType;
use App\Models\Tenant\CompanyCategory;

/**
 * Resolves the label vocabulary the shell renders from (D5).
 *
 * Every generic label — party types, documents, module/menu names, field
 * captions — is expressed as a `domain:key` vocabulary entry. The canonical
 * defaults below give every category a complete, consistent map in English;
 * a category's stored `vocabulary` overrides only the keys it renames. A
 * category rename therefore never touches code — it changes one JSON blob.
 *
 * Key convention:
 *   party:<type>          e.g. party:patient  → "Patient"
 *   party:<type>:plural   e.g. party:patient:plural → "Patients"
 *   document:<key>        e.g. document:invoice → "Bill"
 *   module:<key>          e.g. module:appointment → "OPD Schedule"
 *   menu:<key>            e.g. menu:students → "Students"
 *   field:<key>           e.g. field:consultant → "Doctor"
 */
class VocabularyResolver
{
    /**
     * Baseline labels shared by every category. Category overrides are merged
     * on top; nothing here is category-specific.
     *
     * @var array<string, string>
     */
    public const DEFAULTS = [
        // Party types
        'party:customer' => 'Customer',
        'party:customer:plural' => 'Customers',
        'party:supplier' => 'Supplier',
        'party:supplier:plural' => 'Suppliers',
        'party:both' => 'Customer & Supplier',
        'party:both:plural' => 'Customers & Suppliers',
        'party:lead' => 'Lead',
        'party:lead:plural' => 'Leads',
        'party:employee' => 'Employee',
        'party:employee:plural' => 'Employees',

        // Party-type roles used by verticals (generic fallbacks)
        'party:student' => 'Student',
        'party:student:plural' => 'Students',
        'party:patient' => 'Patient',
        'party:patient:plural' => 'Patients',
        'party:client' => 'Client',
        'party:client:plural' => 'Clients',
        'party:guest' => 'Guest',
        'party:guest:plural' => 'Guests',
        'party:member' => 'Member',
        'party:member:plural' => 'Members',
        'party:guardian' => 'Guardian',
        'party:guardian:plural' => 'Guardians',

        // Documents
        'document:invoice' => 'Invoice',
        'document:quotation' => 'Quotation',
        'document:order' => 'Order',
        'document:challan' => 'Delivery Challan',
        'document:grn' => 'Goods Receipt Note',
        'document:bill' => 'Bill',
        'document:receipt' => 'Receipt',
        'document:credit_note' => 'Credit Note',
        'document:debit_note' => 'Debit Note',

        // Modules / menu
        'module:masters' => 'Masters',
        'module:setup' => 'Setup',
        'module:parties' => 'Parties',
        'module:sales' => 'Sales',
        'module:purchase' => 'Purchase',
        'module:inventory' => 'Inventory',
        'module:reports' => 'Reports',
        'module:accounting' => 'Accounting',
        'module:billing' => 'Billing',
        'module:tax' => 'Tax',
        'module:hrm' => 'HRM',
        'module:website' => 'Website',
        'module:crm' => 'CRM',
        'module:appointment' => 'Appointments',
        'module:payment-gateway' => 'Payments',
        'module:integrations' => 'Integrations',
        'module:documents' => 'Documents',
    ];

    /**
     * The full vocabulary for a category after applying the category's stored
     * overrides on top of the defaults. `null` returns the defaults.
     *
     * @return array<string, string>
     */
    public function forCategory(?string $categoryKey): array
    {
        if (! $categoryKey) {
            return self::DEFAULTS;
        }

        // Canonical labels live centrally (company_types); a tenant may store
        // only the labels it renames (company_categories.vocabulary overrides).
        /** @var array<string, string>|null $canonical */
        $canonical = CompanyType::query()
            ->where('key', $categoryKey)
            ->value('vocabulary');

        /** @var array<string, string>|null $overrides */
        $overrides = CompanyCategory::query()
            ->where('key', $categoryKey)
            ->value('vocabulary');

        return array_merge(
            self::DEFAULTS,
            is_array($canonical) ? $canonical : [],
            is_array($overrides) ? $overrides : [],
        );
    }

    /**
     * Merge explicit overrides over the defaults (no tenant lookup). Used when
     * the category row is already loaded, or in tests.
     *
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public function merge(array $overrides): array
    {
        return array_merge(self::DEFAULTS, $overrides);
    }

    /**
     * Resolve a single key for a category (defaults → overrides), or null.
     */
    public function get(?string $categoryKey, string $key): ?string
    {
        return $this->forCategory($categoryKey)[$key] ?? null;
    }
}
