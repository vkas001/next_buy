<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Tenant\CompanyCategory;
use Illuminate\Database\Seeder;

/**
 * Seeds the industry category vocabulary (hospital, school, pharmacy, ...).
 *
 * Runs against the tenant database so every tenant starts with the full
 * category catalog. Only *overrides* are stored here — the shell's label
 * resolver (`App\Services\Vocabulary\VocabularyResolver`) supplies the
 * canonical defaults and merges these on top, so a category only lists the
 * labels it actually renames (D5). Use `php artisan db:seed` to apply.
 */
class CompanyCategorySeeder extends Seeder
{
    /**
     * key => [display_name, description, vocabulary overrides].
     *
     * Public so {@see CompanyTypeSeeder} can seed the central canonical
     * catalog from the same list (single source).
     *
     * @var array<string, array{display_name: string, description: string, vocabulary: array<string, string>}>
     */
    public const CATEGORIES = [
        'hospital' => [
            'display_name' => 'Hospital',
            'description' => 'Hospitals, clinics, and healthcare providers',
            'vocabulary' => [
                'party:customer' => 'Patient',
                'party:customer:plural' => 'Patients',
                'party:supplier' => 'Vendor',
                'party:supplier:plural' => 'Vendors',
                'document:invoice' => 'Bill',
                'document:prescription' => 'Prescription',
                'document:admission' => 'Admission Record',
                'field:ward' => 'Ward',
                'field:consultant' => 'Doctor',
                'module:appointment' => 'OPD Schedule',
            ],
        ],
        'school' => [
            'display_name' => 'School',
            'description' => 'Schools, colleges, and educational institutions',
            'vocabulary' => [
                'party:customer' => 'Student',
                'party:customer:plural' => 'Students',
                'party:supplier' => 'Vendor',
                'party:supplier:plural' => 'Vendors',
                'document:invoice' => 'Fee Receipt',
                'document:admission' => 'Admission Form',
                'field:consultant' => 'Teacher',
                'module:appointment' => 'Class Schedule',
            ],
        ],
        'factory' => [
            'display_name' => 'Factory',
            'description' => 'Manufacturing and production facilities',
            'vocabulary' => [
                'party:customer' => 'Buyer',
                'party:customer:plural' => 'Buyers',
                'party:supplier' => 'Supplier',
                'field:consultant' => 'Supervisor',
                'module:appointment' => 'Production Schedule',
            ],
        ],
        'consultancy' => [
            'display_name' => 'Consultancy',
            'description' => 'Consulting, professional services, and agencies',
            'vocabulary' => [
                'party:customer' => 'Client',
                'party:customer:plural' => 'Clients',
                'party:supplier' => 'Vendor',
                'party:supplier:plural' => 'Vendors',
                'document:invoice' => 'Invoice',
                'module:appointment' => 'Appointment',
            ],
        ],
        'retail' => [
            'display_name' => 'Retail',
            'description' => 'Retail stores and trading businesses',
            'vocabulary' => [
                'party:customer' => 'Customer',
                'party:customer:plural' => 'Customers',
                'party:supplier' => 'Supplier',
                'document:invoice' => 'Invoice',
                'module:appointment' => 'Appointment',
            ],
        ],
        'logistics' => [
            'display_name' => 'Logistics',
            'description' => 'Logistics, transport, and distribution',
            'vocabulary' => [
                'party:customer' => 'Shipper',
                'party:customer:plural' => 'Shippers',
                'party:supplier' => 'Carrier',
                'party:supplier:plural' => 'Carriers',
                'field:ward' => 'Route',
                'module:appointment' => 'Dispatch Schedule',
            ],
        ],
        'manufacturing' => [
            'display_name' => 'Manufacturing',
            'description' => 'Manufacturing businesses (distinct from factory-floor operations)',
            'vocabulary' => [
                'party:customer' => 'Customer',
                'party:customer:plural' => 'Customers',
                'party:supplier' => 'Supplier',
                'field:consultant' => 'Supervisor',
                'module:appointment' => 'Production Schedule',
            ],
        ],
        'pharmacy' => [
            'display_name' => 'Pharmacy',
            'description' => 'Pharmacies and medicine distributors',
            'vocabulary' => [
                'party:customer' => 'Customer',
                'party:customer:plural' => 'Customers',
                'party:supplier' => 'Distributor',
                'party:supplier:plural' => 'Distributors',
                'document:invoice' => 'Tax Invoice',
                'module:inventory' => 'Drug Inventory',
            ],
        ],
        'hospitality' => [
            'display_name' => 'Hospitality',
            'description' => 'Hotels, resorts, and lodging',
            'vocabulary' => [
                'party:customer' => 'Guest',
                'party:customer:plural' => 'Guests',
                'document:invoice' => 'Folio',
                'module:appointment' => 'Bookings',
            ],
        ],
        'cafe' => [
            'display_name' => 'Cafe & Restaurant',
            'description' => 'Cafes, restaurants, and food service',
            'vocabulary' => [
                'party:customer' => 'Guest',
                'party:customer:plural' => 'Guests',
                'document:invoice' => 'Bill',
                'module:appointment' => 'Reservations',
            ],
        ],
        'bar' => [
            'display_name' => 'Bar & Lounge',
            'description' => 'Bars, lounges, and nightclubs',
            'vocabulary' => [
                'party:customer' => 'Guest',
                'party:customer:plural' => 'Guests',
                'document:invoice' => 'Bill',
                'module:appointment' => 'Reservations',
            ],
        ],
        'gaming_zone' => [
            'display_name' => 'Gaming Zone',
            'description' => 'Gaming arcades, esports, and entertainment venues',
            'vocabulary' => [
                'party:customer' => 'Member',
                'party:customer:plural' => 'Members',
                'document:invoice' => 'Bill',
                'module:appointment' => 'Slot Booking',
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $key => $category) {
            $vocabulary = $category['vocabulary'];

            // Menu labels (D5): the launcher's party apps follow the same
            // renames as the party vocabulary, so the sidebar agrees with the
            // pages it opens (school → Students, hospital → Patients, …).
            if (isset($vocabulary['party:customer:plural'])) {
                $vocabulary['menu:tenant-parties-customers'] = $vocabulary['party:customer:plural'];
            }
            if (isset($vocabulary['party:supplier:plural'])) {
                $vocabulary['menu:tenant-parties-suppliers'] = $vocabulary['party:supplier:plural'];
            }

            CompanyCategory::updateOrCreate(
                ['key' => $key],
                [
                    'display_name' => $category['display_name'],
                    'description' => $category['description'],
                    'vocabulary' => $vocabulary,
                    'is_active' => true,
                ],
            );
        }
    }
}
