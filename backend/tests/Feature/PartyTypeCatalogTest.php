<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PartyType;
use App\Models\PartyTypeField;
use App\Services\Parties\PartyTypeCatalog;
use Database\Seeders\PartyTypeSeeder;
use Ibiz\Modules\Parties\Http\Controllers\PartyProfileController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TenantTestCase;

/**
 * D6/D7 — party types + per-category field config: the central catalog, the
 * vocabulary payload the UI renders from, server-side validation of the party
 * `attributes` JSON, and the category-scoped party-type endpoint.
 */
class PartyTypeCatalogTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PartyTypeSeeder::class);
    }

    public function test_seeder_registers_universal_and_category_types(): void
    {
        $this->assertDatabaseHas('party_types', ['category_key' => PartyType::UNIVERSAL, 'key' => 'customer']);
        $this->assertDatabaseHas('party_types', ['category_key' => 'school', 'key' => 'student']);
        $this->assertDatabaseHas('party_types', ['category_key' => 'hospital', 'key' => 'patient']);

        $catalog = app(PartyTypeCatalog::class);

        $school = $catalog->allowedKeys('school');
        $this->assertContains('student', $school);
        $this->assertContains('customer', $school);

        // A null category sees only the universal types.
        $universal = $catalog->allowedKeys(null);
        $this->assertContains('customer', $universal);
        $this->assertNotContains('student', $universal);
    }

    public function test_vocabulary_exposes_field_config(): void
    {
        $types = collect(app(PartyTypeCatalog::class)->vocabulary('school'));
        $student = $types->firstWhere('key', 'student');

        $this->assertNotNull($student);
        $this->assertSame('Student', $student['label']);
        $this->assertSame('Students', $student['plural']);

        $grade = collect($student['fields'])->firstWhere('key', 'grade');
        $this->assertNotNull($grade);
        $this->assertSame('select', $grade['type']);
        $this->assertTrue($grade['required']);
        $this->assertNotEmpty($grade['options']);
    }

    public function test_field_config_maps_to_validation_rules(): void
    {
        $grades = PartyTypeField::query()->where('key', 'grade')->firstOrFail();
        $this->assertContains('required', $grades->validationRules());

        $rollNo = PartyTypeField::query()->where('key', 'roll_no')->firstOrFail();
        $this->assertContains('string', $rollNo->validationRules());
        $this->assertContains('max:30', $rollNo->validationRules());
    }

    public function test_validate_attributes_enforces_config_and_drops_unknown_keys(): void
    {
        $catalog = app(PartyTypeCatalog::class);

        try {
            $catalog->validateAttributes('school', 'student', ['roll_no' => 'A1']);
            $this->fail('Expected required grade to fail validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('grade', $e->errors());
        }

        $clean = $catalog->validateAttributes('school', 'student', [
            'grade' => '5',
            'roll_no' => 'A1',
            'guardian_name' => 'Ram',
            'bogus' => 'nope',
        ]);

        $this->assertSame('5', $clean['grade']);
        $this->assertSame('A1', $clean['roll_no']);
        $this->assertSame('Ram', $clean['guardian_name']);
        $this->assertArrayNotHasKey('bogus', $clean);
    }

    public function test_validate_attributes_rejects_select_outside_options(): void
    {
        $this->expectException(ValidationException::class);

        app(PartyTypeCatalog::class)->validateAttributes('school', 'student', [
            'grade' => '99',
            'roll_no' => 'A1',
            'guardian_name' => 'Ram',
        ]);
    }

    public function test_controller_rules_scope_party_type_and_attributes_to_category(): void
    {
        $this->withinTenant(function (): void {
            $this->company->update(['category' => 'school']);
            config(['tenant.company_id' => $this->company->id]);

            // Simulate a create payload's party_type so the field rules resolve.
            request()->merge(['party_type' => 'student']);

            $rules = $this->controllerRules();

            // `student` is a school type; `patient` is not.
            $partyTypeRules = ['party_type' => $rules['party_type']];
            $this->assertFalse(Validator::make(['party_type' => 'patient'], $partyTypeRules)->passes());
            $this->assertTrue(Validator::make(['party_type' => 'student'], $partyTypeRules)->passes());

            // Attributes are validated against the student field config.
            $attributeRules = collect($rules)
                ->filter(fn (mixed $_, string $key): bool => str_starts_with($key, 'attributes.'))
                ->all();

            $this->assertFalse(Validator::make([
                'attributes' => ['roll_no' => 'A1'],
            ], $attributeRules)->passes());

            $this->assertTrue(Validator::make([
                'attributes' => ['grade' => '5', 'roll_no' => 'A1', 'guardian_name' => 'Ram'],
            ], $attributeRules)->passes());
        });
    }

    public function test_party_types_route_is_registered(): void
    {
        $response = $this->getJson('/api/company/parties/party-types');

        $this->assertNotEquals(404, $response->getStatusCode());
    }

    /**
     * @return array<string, mixed>
     */
    private function controllerRules(): array
    {
        $method = new ReflectionMethod(PartyProfileController::class, 'rules');
        $method->setAccessible(true);

        return $method->invoke(new PartyProfileController);
    }
}
