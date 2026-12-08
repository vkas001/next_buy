<?php

namespace App\Http\Requests;

use App\Models\Tenant\CompanyCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        try {
            // Permission-first: the new `company:create` permission is the
            // canonical gate. Legacy role/permission checks are kept for
            // backward compatibility during the migration (see RBAC plan P7).
            return $user->can('company:create') ||
                $user->hasAnyRole(['Super Admin', 'Tenant Admin', 'Admin', 'Owner']) ||
                $user->hasAnyPermission(['companies:manage', 'manage-companies']);
        } catch (\Exception $e) {
            Log::warning('Permission check failed in StoreCompanyRequest, falling back to true: '.$e->getMessage());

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
        return [
            'name' => 'required|string|max:255|unique:companies,name',
            'alias' => 'nullable|string|max:255|unique:companies,alias',
            'print_name' => 'nullable|string|max:255',
            'short_name' => 'nullable|string|max:255',
            'date_type' => 'sometimes|required|in:AD,BS',
            // Company type drives the module bundle, vocabulary and party
            // types. Validated against the tenant's active category catalog so
            // an unknown key cannot be stored.
            'category' => [
                'nullable',
                'string',
                'max:100',
                Rule::exists(CompanyCategory::class, 'key')->where('is_active', true),
            ],
            'country' => 'nullable|string|max:255',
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
            // Optional branch data — created along with the company
            'branch' => 'nullable|array',
            'branch.name' => 'required_with:branch|string|max:255',
            'branch.code' => 'nullable|string|max:50',
            'branch.country' => 'nullable|string|max:255',
            'branch.state' => 'nullable|string|max:255',
            'branch.city' => 'nullable|string|max:255',
            'branch.phone_number' => 'nullable|string|max:20',
            'branch.is_main' => 'boolean',
            'branch.is_active' => 'boolean',
        ];
    }
}
