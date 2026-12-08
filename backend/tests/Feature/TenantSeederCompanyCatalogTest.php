<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\TenantSeeder;
use ReflectionClass;
use Tests\TestCase;

/**
 * tenant1 is the full-coverage demo tenant: it must carry a company for every
 * industry category, and every category with a vertical module package must be
 * represented so the seeder installs the related package for that company.
 */
class TenantSeederCompanyCatalogTest extends TestCase
{
    /**
     * Every category seeded by CompanyCategorySeeder.
     *
     * @var array<int, string>
     */
    private const CATEGORIES = [
        'hospital',
        'school',
        'factory',
        'consultancy',
        'retail',
        'logistics',
        'manufacturing',
        'pharmacy',
        'hospitality',
        'cafe',
        'bar',
        'gaming_zone',
    ];

    public function test_tenant1_covers_every_company_category(): void
    {
        $categories = array_column($this->tenant1()['companies'], 'category');

        foreach (self::CATEGORIES as $category) {
            $this->assertContains($category, $categories, "tenant1 has no company for category [{$category}].");
        }
    }

    public function test_every_bundled_category_has_a_company_and_an_installable_package(): void
    {
        $categories = array_column($this->tenant1()['companies'], 'category');

        foreach (TenantSeeder::CATEGORY_MODULES as $category => $modules) {
            $this->assertContains($category, $categories, "No tenant1 company exercises bundled category [{$category}].");

            foreach ($modules as $moduleKey) {
                $this->assertDirectoryExists(
                    base_path("packages/modules/{$moduleKey}"),
                    "Module package [{$moduleKey}] for category [{$category}] is missing.",
                );
                $this->assertFileExists(
                    base_path("packages/modules/{$moduleKey}/payloads/module.yaml"),
                    "Module package [{$moduleKey}] has no manifest.",
                );
            }
        }
    }

    public function test_module_keys_are_only_returned_for_known_categories(): void
    {
        $this->assertSame([], TenantSeeder::moduleKeysForCategory(null));
        $this->assertSame([], TenantSeeder::moduleKeysForCategory(''));
        $this->assertSame([], TenantSeeder::moduleKeysForCategory('retail'));
        $this->assertSame(['hospital'], TenantSeeder::moduleKeysForCategory('hospital'));
        $this->assertSame(['gaming-zone'], TenantSeeder::moduleKeysForCategory('gaming_zone'));
    }

    public function test_progress_step_count_matches_the_work_the_seeder_performs(): void
    {
        $expected = 0;

        foreach ($this->definitions() as $definition) {
            $expected += 1 + count($definition['companies']); // tenant DB + company DBs

            $modules = [];

            foreach ($definition['companies'] as $company) {
                foreach (TenantSeeder::moduleKeysForCategory($company['category'] ?? null) as $moduleKey) {
                    $modules[$moduleKey] = true;
                }
            }

            $expected += count($modules); // one module:install per distinct package
        }

        $this->assertSame($expected, $this->invoke('countProvisioningSteps'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function definitions(): array
    {
        return $this->invoke('definitions');
    }

    /**
     * @return array{companies: array<int, array{category: string}>}
     */
    private function tenant1(): array
    {
        foreach ($this->definitions() as $definition) {
            if (($definition['id'] ?? null) === 'tenant1') {
                return $definition;
            }
        }

        $this->fail('tenant1 definition not found.');
    }

    private function invoke(string $method): mixed
    {
        $reflection = new ReflectionClass(TenantSeeder::class);

        /** @var TenantSeeder $seeder */
        $seeder = $reflection->newInstanceWithoutConstructor();

        $reflectionMethod = $reflection->getMethod($method);
        $reflectionMethod->setAccessible(true);

        return $reflectionMethod->invoke($seeder);
    }
}
