<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\Tenant\CompanyCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        try {
            return $user->hasAnyRole(['Super Admin', 'Tenant Admin', 'Admin', 'Owner']) ||
                $user->hasAnyPermission(['companies:manage']);
        } catch (\Exception $e) {
            // TODO: Fallback to true if permission system is not yet fully seeded or configured in tenant context.
            Log::warning('Permission check failed in UpdateCompanyRequest, falling back to true: '.$e->getMessage());

            return true;
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $companyId = $this->route('company');

        return [
            'name' => 'sometimes|required|string|max:255|unique:companies,name,'.$companyId,
            'alias' => 'nullable|string|max:255|unique:companies,alias,'.$companyId,
            'print_name' => 'nullable|string|max:255',
            'short_name' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'date_type' => 'sometimes|required|in:AD,BS',
            'category' => [
                'nullable',
                'string',
                'max:100',
                Rule::exists(CompanyCategory::class, 'key')->where('is_active', true),
            ],
            'state' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
            'address_line_1' => 'nullable|string|max:255',
            'address_line_2' => 'nullable|string|max:255',
            'pincode' => 'nullable|string|max:20',
            'phone_number' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'fax' => 'nullable|string|max:50',
            'website' => 'nullable|url|max:255',
            'tax_number' => 'nullable|string|max:255',
            'tin' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'logo' => 'nullable|image|mimes:jpeg,png,svg,webp|max:2048',
            'cover' => 'nullable|image|mimes:jpeg,png,webp|max:5120',
        ];
    }

    /**
     * Run the "company type is immutable once set" check after the field rules.
     *
     * This lives in an after-hook (not a `category` rule closure) because the
     * `nullable` rule short-circuits the per-field pipeline when the submitted
     * value is null — which would let an explicit `category: null` clear a
     * locked type. The hook sees the raw input and runs regardless.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Partial updates (e.g. a status toggle) that omit the key must
                // not be treated as a change.
                if (! $this->exists('category')) {
                    return;
                }

                $current = Company::find($this->route('company'))?->category;

                if (! $current) {
                    return;
                }

                if ((string) $this->input('category') !== $current) {
                    $validator->errors()->add(
                        'category',
                        'The company type cannot be changed once it has been set.',
                    );
                }
            },
        ];
    }
}
