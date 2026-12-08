<?php

declare(strict_types=1);

namespace Tests\Feature;

use Ibiz\Modules\Masters\Http\Requests\UpsertCurrencySettingRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * The company currency setting owns the operational money precision (R58/R59):
 * the factor is explicit and may be 100, 1000, 10000 or any valid positive
 * integer, and invalid precision combinations are rejected server-side.
 */
class CurrencyPrecisionValidationTest extends TestCase
{
    public function test_the_factor_rule_accepts_valid_positive_integers(): void
    {
        $rules = (new UpsertCurrencySettingRequest)->rules();

        $this->assertSame('nullable|integer|min:1|max:1000000', $rules['calculation_factor']);

        foreach ([100, 1000, 10000, 7] as $factor) {
            $validator = Validator::make(
                ['calculation_factor' => $factor],
                ['calculation_factor' => $rules['calculation_factor']]
            );

            $this->assertTrue($validator->passes(), "factor [{$factor}] should be accepted");
        }
    }

    public function test_invalid_factors_are_rejected(): void
    {
        $rules = (new UpsertCurrencySettingRequest)->rules();

        foreach ([0, -100, 1000001] as $factor) {
            $validator = Validator::make(
                ['calculation_factor' => $factor],
                ['calculation_factor' => $rules['calculation_factor']]
            );

            $this->assertTrue($validator->fails(), "factor [{$factor}] should be rejected");
        }
    }

    public function test_invalid_precision_combinations_are_rejected(): void
    {
        // posting_scale / display_scale may never exceed calculation_scale.
        $request = UpsertCurrencySettingRequest::create('/test', 'POST', [
            'calculation_scale' => 2,
            'display_scale' => 2,
            'posting_scale' => 4,
        ]);

        $validator = Validator::make($request->all(), [
            'calculation_scale' => 'integer|min:0|max:6',
            'display_scale' => 'integer|min:0|max:6',
            'posting_scale' => 'integer|min:0|max:6',
        ]);

        foreach ($request->after() as $rule) {
            $rule($validator);
        }

        $this->assertTrue($validator->errors()->has('posting_scale'));
        $this->assertFalse($validator->errors()->has('display_scale'));
    }

    public function test_valid_precision_combination_passes(): void
    {
        $request = UpsertCurrencySettingRequest::create('/test', 'POST', [
            'calculation_scale' => 3,
            'display_scale' => 2,
            'posting_scale' => 2,
        ]);

        $validator = Validator::make($request->all(), [
            'calculation_scale' => 'integer|min:0|max:6',
            'display_scale' => 'integer|min:0|max:6',
            'posting_scale' => 'integer|min:0|max:6',
        ]);

        foreach ($request->after() as $rule) {
            $rule($validator);
        }

        $this->assertSame([], $validator->errors()->toArray());
    }
}
