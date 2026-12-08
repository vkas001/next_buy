<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Masters\Http\Resources\CompanyCurrencySettingResource;
use Ibiz\Modules\Masters\Models\CompanyCurrencySetting;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * The currency-settings form is a singleton read/modify cycle: it hydrates from
 * the resource and PUTs back to `currency-settings/{id}`. That contract needs
 * the row id and the raw currency ids in the payload — without them the client
 * cannot address the row and falls back to creating duplicates.
 */
class CompanyCurrencySettingResourceTest extends TestCase
{
    public function test_resource_exposes_id_and_currency_ids(): void
    {
        $setting = new CompanyCurrencySetting([
            'base_currency_id' => 7,
            'display_currency_id' => 9,
        ]);
        // Avoid lazy-loading relations (no company DB in this test).
        $setting->setRelation('baseCurrency', null);
        $setting->setRelation('displayCurrency', null);

        $payload = (new CompanyCurrencySettingResource($setting))->toArray(Request::create('/'));

        $this->assertArrayHasKey('id', $payload);
        $this->assertSame(7, $payload['base_currency_id']);
        $this->assertSame(9, $payload['display_currency_id']);
        $this->assertArrayHasKey('base_currency', $payload);
        $this->assertArrayHasKey('display_currency', $payload);
    }

    public function test_resource_keeps_a_null_display_currency(): void
    {
        $setting = new CompanyCurrencySetting([
            'base_currency_id' => 7,
            'display_currency_id' => null,
        ]);
        $setting->setRelation('baseCurrency', null);
        $setting->setRelation('displayCurrency', null);

        $payload = (new CompanyCurrencySettingResource($setting))->toArray(Request::create('/'));

        $this->assertNull($payload['display_currency_id']);
    }
}
