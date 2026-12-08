<?php

namespace Tests\Unit;

use App\Models\AppModule;
use App\Support\Modules\ModuleCompatibility;
use Tests\TestCase;

class ModuleCompatibilityTest extends TestCase
{
    public function test_compatible_returns_null(): void
    {
        $module = $this->makeModule(['min_kernel_version' => '1.0.0', 'min_app_version' => null]);
        $this->assertNull(ModuleCompatibility::check($module));
    }

    public function test_kernel_version_too_low_returns_error(): void
    {
        $module = $this->makeModule(['min_kernel_version' => '99.0.0']);
        $error = ModuleCompatibility::check($module);
        $this->assertNotNull($error);
        $this->assertStringContainsString('99.0.0', $error);
    }

    public function test_app_version_too_low_returns_error(): void
    {
        $module = $this->makeModule(['min_app_version' => '99.0.0']);
        $error = ModuleCompatibility::check($module);
        $this->assertNotNull($error);
        $this->assertStringContainsString('99.0.0', $error);
    }

    public function test_no_version_requirements_returns_null(): void
    {
        $module = $this->makeModule([]);
        $this->assertNull(ModuleCompatibility::check($module));
    }

    protected function makeModule(array $overrides): AppModule
    {
        return new AppModule(array_merge([
            'key' => 'test-module',
        ], $overrides));
    }
}
