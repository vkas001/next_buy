<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Tenant\CompanyCategory;
use App\Services\Vocabulary\VocabularyResolver;
use Database\Seeders\CompanyCategorySeeder;
use Database\Seeders\CompanyTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

/**
 * D5 — vocabulary breadth: the label resolver merges canonical defaults with
 * each category's stored overrides, and the category seeder covers every
 * vertical.
 */
class VocabularyResolverTest extends TenantTestCase
{
    use RefreshDatabase;

    public function test_central_company_type_vocabulary_is_canonical(): void
    {
        // Canonical labels live centrally; no tenant category rows are seeded.
        $this->seed(CompanyTypeSeeder::class);

        $this->withinTenant(function (): void {
            $vocabulary = app(VocabularyResolver::class)->forCategory('school');

            $this->assertSame('Student', $vocabulary['party:customer']);
            $this->assertSame('Fee Receipt', $vocabulary['document:invoice']);
        });
    }

    public function test_tenant_override_wins_over_the_canonical(): void
    {
        $this->seed(CompanyTypeSeeder::class);

        $this->withinTenant(function (): void {
            CompanyCategory::query()->updateOrCreate(
                ['key' => 'school'],
                ['display_name' => 'School', 'vocabulary' => ['party:customer' => 'Pupil']],
            );

            $vocabulary = app(VocabularyResolver::class)->forCategory('school');

            $this->assertSame('Pupil', $vocabulary['party:customer']);
            // Canonical survives where the tenant has no override.
            $this->assertSame('Fee Receipt', $vocabulary['document:invoice']);
        });
    }

    public function test_defaults_are_returned_when_no_category_is_active(): void
    {
        $vocabulary = app(VocabularyResolver::class)->forCategory(null);

        $this->assertSame('Customer', $vocabulary['party:customer']);
        $this->assertSame('Customers', $vocabulary['party:customer:plural']);
        $this->assertSame('Sales', $vocabulary['module:sales']);
        $this->assertSame('Invoice', $vocabulary['document:invoice']);
    }

    public function test_category_overrides_merge_over_defaults(): void
    {
        $this->withinTenant(function (): void {
            $this->seed(CompanyCategorySeeder::class);

            $vocabulary = app(VocabularyResolver::class)->forCategory('school');

            // Overridden by the category.
            $this->assertSame('Student', $vocabulary['party:customer']);
            $this->assertSame('Students', $vocabulary['party:customer:plural']);
            $this->assertSame('Fee Receipt', $vocabulary['document:invoice']);

            // The launcher's party-app menu label follows the same rename.
            $this->assertSame('Students', $vocabulary['menu:tenant-parties-customers']);

            // Default survives where the category has no override.
            $this->assertSame('Sales', $vocabulary['module:sales']);
        });
    }

    public function test_get_resolves_a_single_key(): void
    {
        $this->withinTenant(function (): void {
            $this->seed(CompanyCategorySeeder::class);

            $resolver = app(VocabularyResolver::class);

            $this->assertSame('Patient', $resolver->get('hospital', 'party:customer'));
            $this->assertSame('Supplier', $resolver->get('retail', 'party:supplier'));
            $this->assertNull($resolver->get(null, 'does:not:exist'));
        });
    }

    public function test_seeder_creates_every_category(): void
    {
        $this->withinTenant(function (): void {
            $this->seed(CompanyCategorySeeder::class);

            foreach ([
                'hospital', 'school', 'factory', 'consultancy', 'retail',
                'logistics', 'manufacturing', 'pharmacy', 'hospitality',
                'cafe', 'bar', 'gaming_zone',
            ] as $key) {
                $this->assertDatabaseHas('company_categories', ['key' => $key, 'is_active' => true]);
            }

            $pharmacy = CompanyCategory::query()->where('key', 'pharmacy')->firstOrFail();
            $this->assertSame('Distributor', $pharmacy->vocabulary['party:supplier']);
        });
    }
}
