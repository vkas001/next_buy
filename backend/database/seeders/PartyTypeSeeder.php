<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PartyType;
use App\Models\PartyTypeField;
use Illuminate\Database\Seeder;

/**
 * Seeds the central party-type catalog and each type's field config.
 *
 * The universal `*` category holds the base commercial roles every company
 * gets (customer/supplier/both). Each industry category adds its own roles
 * (school → student/guardian, hospital → patient, …) with a category-scoped
 * field schema. The schema drives both the dynamic party form and server-side
 * validation of the party `attributes` JSON — presentation + validation only,
 * never business logic.
 */
class PartyTypeSeeder extends Seeder
{
    /**
     * Universal party types (category `*`), with their extra fields.
     *
     * @var array<string, array<string, mixed>>
     */
    private const UNIVERSAL = [
        'customer' => ['label' => 'Customer', 'plural' => 'Customers', 'fields' => []],
        'supplier' => ['label' => 'Supplier', 'plural' => 'Suppliers', 'fields' => []],
        'both' => ['label' => 'Customer & Supplier', 'plural' => 'Customers & Suppliers', 'fields' => []],
    ];

    /**
     * Category-specific party types.
     *
     * @var array<string, array<string, array<string, mixed>>>
     */
    private const CATEGORIES = [
        'school' => [
            'student' => ['label' => 'Student', 'plural' => 'Students', 'fields' => [
                ['grade', 'Grade', 'select', true, ['1' => 'Grade 1', '2' => 'Grade 2', '3' => 'Grade 3', '4' => 'Grade 4', '5' => 'Grade 5', '6' => 'Grade 6', '7' => 'Grade 7', '8' => 'Grade 8', '9' => 'Grade 9', '10' => 'Grade 10', '11' => 'Grade 11', '12' => 'Grade 12']],
                ['roll_no', 'Roll No', 'text', true, [], ['maxLength' => 30]],
                ['guardian_name', 'Guardian Name', 'text', true, [], ['maxLength' => 150]],
                ['guardian_phone', 'Guardian Phone', 'phone', false, [], []],
                ['blood_group', 'Blood Group', 'select', false, ['A+' => 'A+', 'A-' => 'A-', 'B+' => 'B+', 'B-' => 'B-', 'AB+' => 'AB+', 'AB-' => 'AB-', 'O+' => 'O+', 'O-' => 'O-'], []],
                ['admission_date', 'Admission Date', 'date', false, [], []],
            ]],
            'guardian' => ['label' => 'Guardian', 'plural' => 'Guardians', 'fields' => [
                ['relation', 'Relation', 'select', true, ['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian'], []],
                ['occupation', 'Occupation', 'text', false, [], ['maxLength' => 150]],
                ['mobile', 'Mobile', 'phone', false, [], []],
            ]],
        ],
        'hospital' => [
            'patient' => ['label' => 'Patient', 'plural' => 'Patients', 'fields' => [
                ['blood_group', 'Blood Group', 'select', false, ['A+' => 'A+', 'A-' => 'A-', 'B+' => 'B+', 'B-' => 'B-', 'AB+' => 'AB+', 'AB-' => 'AB-', 'O+' => 'O+', 'O-' => 'O-'], []],
                ['date_of_birth', 'Date of Birth', 'date', false, [], []],
                ['emergency_contact', 'Emergency Contact', 'phone', false, [], []],
                ['allergies', 'Allergies', 'textarea', false, [], ['maxLength' => 1000]],
                ['insurance_no', 'Insurance No', 'text', false, [], ['maxLength' => 100]],
            ]],
        ],
        'retail' => [
            'customer' => ['label' => 'Customer', 'plural' => 'Customers', 'fields' => [
                ['loyalty_no', 'Loyalty No', 'text', false, [], ['maxLength' => 60]],
                ['date_of_birth', 'Date of Birth', 'date', false, [], []],
                ['gender', 'Gender', 'select', false, ['male' => 'Male', 'female' => 'Female', 'other' => 'Other'], []],
            ]],
        ],
        'pharmacy' => [
            'customer' => ['label' => 'Customer', 'plural' => 'Customers', 'fields' => [
                ['doctor_name', 'Doctor Name', 'text', false, [], ['maxLength' => 150]],
                ['prescription_no', 'Prescription No', 'text', false, [], ['maxLength' => 60]],
            ]],
            'distributor' => ['label' => 'Distributor', 'plural' => 'Distributors', 'fields' => [
                ['drug_license_no', 'Drug License No', 'text', true, [], ['maxLength' => 100]],
            ]],
        ],
        'consultancy' => [
            'client' => ['label' => 'Client', 'plural' => 'Clients', 'fields' => [
                ['organization', 'Organization', 'text', false, [], ['maxLength' => 200]],
                ['engagement_type', 'Engagement Type', 'select', false, ['retainer' => 'Retainer', 'project' => 'Project', 'hourly' => 'Hourly'], []],
                ['gstin', 'GSTIN', 'text', false, [], ['maxLength' => 30]],
            ]],
        ],
        'hospitality' => [
            'guest' => ['label' => 'Guest', 'plural' => 'Guests', 'fields' => [
                ['id_proof_type', 'ID Proof Type', 'select', false, ['passport' => 'Passport', 'citizenship' => 'Citizenship', 'driving_license' => 'Driving License'], []],
                ['id_proof_no', 'ID Proof No', 'text', false, [], ['maxLength' => 60]],
            ]],
        ],
        'cafe' => [
            'guest' => ['label' => 'Guest', 'plural' => 'Guests', 'fields' => [
                ['loyalty_no', 'Loyalty No', 'text', false, [], ['maxLength' => 60]],
            ]],
        ],
        'bar' => [
            'guest' => ['label' => 'Guest', 'plural' => 'Guests', 'fields' => [
                ['membership_no', 'Membership No', 'text', false, [], ['maxLength' => 60]],
                ['date_of_birth', 'Date of Birth', 'date', false, [], []],
            ]],
        ],
        'gaming_zone' => [
            'member' => ['label' => 'Member', 'plural' => 'Members', 'fields' => [
                ['membership_no', 'Membership No', 'text', true, [], ['maxLength' => 60]],
                ['date_of_birth', 'Date of Birth', 'date', false, [], []],
            ]],
        ],
        'factory' => [
            'buyer' => ['label' => 'Buyer', 'plural' => 'Buyers', 'fields' => [
                ['gstin', 'GSTIN', 'text', false, [], ['maxLength' => 30]],
                ['payment_terms', 'Payment Terms', 'select', false, ['cod' => 'Cash on Delivery', 'net15' => 'Net 15', 'net30' => 'Net 30', 'net60' => 'Net 60'], []],
            ]],
        ],
        'logistics' => [
            'shipper' => ['label' => 'Shipper', 'plural' => 'Shippers', 'fields' => [
                ['pickup_address', 'Pickup Address', 'textarea', false, [], ['maxLength' => 1000]],
            ]],
            'carrier' => ['label' => 'Carrier', 'plural' => 'Carriers', 'fields' => [
                ['vehicle_no', 'Vehicle No', 'text', false, [], ['maxLength' => 40]],
                ['license_no', 'License No', 'text', false, [], ['maxLength' => 60]],
            ]],
        ],
        'manufacturing' => [
            'buyer' => ['label' => 'Buyer', 'plural' => 'Buyers', 'fields' => [
                ['gstin', 'GSTIN', 'text', false, [], ['maxLength' => 30]],
            ]],
        ],
    ];

    public function run(): void
    {
        $sort = 0;

        foreach (self::UNIVERSAL as $key => $type) {
            $this->seedType(PartyType::UNIVERSAL, $key, $type, $sort++);
        }

        foreach (self::CATEGORIES as $categoryKey => $types) {
            $sort = 100;
            foreach ($types as $key => $type) {
                $this->seedType($categoryKey, (string) $key, $type, $sort++);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $type
     */
    private function seedType(string $categoryKey, string $key, array $type, int $sort): void
    {
        $partyType = PartyType::updateOrCreate(
            ['category_key' => $categoryKey, 'key' => $key],
            [
                'label' => $type['label'],
                'plural' => $type['plural'],
                'is_system' => true,
                'is_active' => true,
                'sort_order' => $sort,
            ],
        );

        $fieldSort = 0;
        foreach ($type['fields'] as $field) {
            [$fieldKey, $label, $fieldType, $required] = $field;
            $options = $field[4] ?? [];
            $validation = $field[5] ?? [];

            PartyTypeField::updateOrCreate(
                ['party_type_id' => $partyType->id, 'key' => $fieldKey],
                [
                    'label' => $label,
                    'type' => $fieldType,
                    'is_required' => $required,
                    'options' => $this->options($options),
                    'validation' => $validation === [] ? null : $validation,
                    'sort_order' => $fieldSort++,
                    'is_active' => true,
                ],
            );
        }
    }

    /**
     * Normalise an ordered value => label map into `options` rows.
     *
     * @param  array<string, string>  $options
     * @return array<int, array{value: string, label: string}>|null
     */
    private function options(array $options): ?array
    {
        if ($options === []) {
            return null;
        }

        return array_values(array_map(
            static fn (string $label, string $value): array => ['value' => $value, 'label' => $label],
            $options,
            array_keys($options),
        ));
    }
}
