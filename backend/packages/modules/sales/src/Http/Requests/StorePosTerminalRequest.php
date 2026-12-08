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

/**
 * Registers a POS terminal for the active company. `company_id` is never
 * accepted: company isolation is by database (CompanyScoped), so the company is
 * implied by the connection, not by a payload field.
 */
class StorePosTerminalRequest extends FormRequest
{
    /** Lifecycle vocabulary for a terminal, shared with the update request. */
    public const STATUSES = ['active', 'inactive', 'maintenance', 'offline'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'terminal_type_id' => ['required', 'integer', Rule::exists(TerminalType::class, 'id')],
            'terminal_code' => ['required', 'string', 'max:255', Rule::unique(Terminal::class, 'terminal_code')],
            'name' => ['required', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', Rule::exists(Branch::class, 'id')],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'mac_address' => ['nullable', 'string', 'max:255'],
            'ip_address' => ['nullable', 'string', 'max:45'],
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'is_active' => ['sometimes', 'boolean'],
            'default_company_account_id' => ['nullable', 'integer', Rule::exists(CompanyAccount::class, 'id')],
            'document_template_id' => ['nullable', 'integer', Rule::exists(DocumentTemplate::class, 'id')],
        ];
    }

    /**
     * Normalise the payload so the model's casts own the types. A `status` of
     * `inactive`/`offline` implies `is_active = false` rather than leaving a
     * contradictory active-but-inactive row behind.
     *
     * @return array<string, mixed>
     */
    public function validatedWithDefaults(): array
    {
        $validated = $this->validated();

        $validated['status'] = $validated['status'] ?? 'active';

        if (! array_key_exists('is_active', $validated)) {
            $validated['is_active'] = ! in_array($validated['status'], ['inactive', 'offline'], true);
        }

        return $validated;
    }
}
