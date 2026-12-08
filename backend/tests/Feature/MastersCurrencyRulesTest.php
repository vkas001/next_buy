<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Masters\Http\Requests\StoreOrUpdateCurrencyRequest;
use Ibiz\Modules\Masters\Http\Requests\UpsertCurrencySettingRequest;
use Ibiz\Modules\Masters\Services\CashDenominationService;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Tests\TestCase;

/**
 * `currencies` is a company-tier table, so validation rules referencing it must
 * be model-based (`Rule::unique(Currency::class, …)` / `Rule::exists(…, 'id')`).
 * The string forms (`unique:currencies,code` / `exists:currencies,id`) run on
 * the default (tenant) connection and fail with "Table '…currencies' doesn't
 * exist". These tests lock in the model-based form.
 */
class MastersCurrencyRulesTest extends TestCase
{
    public function test_currency_code_uniqueness_is_model_based(): void
    {
        $rules = (new StoreOrUpdateCurrencyRequest)->rules();

        $rule = $this->firstRuleOfType($rules['code'], Unique::class);

        $this->assertInstanceOf(
            Unique::class,
            $rule,
            'Currency code must use Rule::unique(Currency::class, ...) so it resolves on the company connection.'
        );
    }

    public function test_currency_setting_currency_ids_are_model_based(): void
    {
        $rules = (new UpsertCurrencySettingRequest)->rules();

        $this->assertInstanceOf(
            Exists::class,
            $this->firstRuleOfType($rules['base_currency_id'], Exists::class),
            'base_currency_id must use Rule::exists(Currency::class, ...).'
        );

        $this->assertInstanceOf(
            Exists::class,
            $this->firstRuleOfType($rules['display_currency_id'], Exists::class),
            'display_currency_id must use Rule::exists(Currency::class, ...).'
        );
    }

    public function test_cash_denomination_currency_id_is_model_based(): void
    {
        $rules = app(CashDenominationService::class)->rules();

        $this->assertInstanceOf(
            Exists::class,
            $this->firstRuleOfType($rules['currency_id'], Exists::class),
            'currency_id must use Rule::exists(Currency::class, ...).'
        );
    }

    /**
     * @param  array<int, mixed>|string  $rules
     * @param  class-string  $type
     */
    private function firstRuleOfType(array|string $rules, string $type): mixed
    {
        foreach ((array) $rules as $rule) {
            if ($rule instanceof $type) {
                return $rule;
            }
        }

        return null;
    }
}
