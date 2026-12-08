<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use App\Models\Tenant\Terminal\Terminal;
use App\Models\Tenant\Terminal\TerminalType;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePosTerminalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Route params resolve to the bare id string, never a bound model.
        $id = $this->route('id');

        return [
            'terminal_type_id' => ['sometimes', 'required', 'integer', Rule::exists(TerminalType::class, 'id')],
            'terminal_code' => ['sometimes', 'required', 'string', 'max:255', Rule::unique(Terminal::class, 'terminal_code')->ignore($id)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'mac_address' => ['nullable', 'string', 'max:255'],
            'ip_address' => ['nullable', 'string', 'max:45'],
            'status' => ['nullable', 'string', Rule::in(StorePosTerminalRequest::STATUSES)],
            'is_active' => ['sometimes', 'boolean'],
            'default_company_account_id' => ['nullable', 'integer', Rule::exists(CompanyAccount::class, 'id')],
            'document_template_id' => ['nullable', 'integer', Rule::exists(DocumentTemplate::class, 'id')],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedWithDefaults(): array
    {
        $validated = $this->validated();

        if (isset($validated['status']) && ! array_key_exists('is_active', $validated)) {
            $validated['is_active'] = ! in_array($validated['status'], ['inactive', 'offline'], true);
        }

        return $validated;
    }
}
