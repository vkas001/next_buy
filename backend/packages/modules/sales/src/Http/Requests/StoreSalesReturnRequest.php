<?php

declare(strict_types=1);

namespace Ibiz\Modules\Sales\Http\Requests;

use Ibiz\Modules\Sales\Models\SalesDocumentItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSalesReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Return lines key on `sales_document_item_id` (never item_id) so the cap
     * is enforced per original line (A20).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.sales_document_item_id' => ['required', 'integer', Rule::exists(SalesDocumentItem::class, 'id')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'return_date' => ['nullable', 'date'],
            'reference_no' => ['nullable', 'string', 'max:255'],
            'series' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
