<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Requests;

use Ibiz\Modules\Website\Http\Requests\Concerns\ValidatesWebsiteInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Public contact form submission (plan §3.5 / §9).
 *
 * Bounded lengths, normalized email/phone, explicit consent, a honeypot field
 * (`website`) that the controller silently discards, and an https-only
 * `source_url`. Nothing that identifies the submitting device is accepted
 * directly — the controller derives hashes.
 */
class StoreContactSubmissionRequest extends FormRequest
{
    use ValidatesWebsiteInput;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'form_key' => is_string($this->input('form_key')) ? trim($this->input('form_key')) : null,
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : null,
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : null,
            'phone' => $this->normalizePhone($this->input('phone')),
            'subject' => is_string($this->input('subject')) ? trim($this->input('subject')) : null,
            'message' => is_string($this->input('message')) ? trim($this->input('message')) : null,
            'source_url' => is_string($this->input('source_url')) ? trim($this->input('source_url')) : null,
        ], static fn (mixed $value): bool => $value !== null));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'form_key' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-() ]+$/'],
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
            'consent' => ['required', 'accepted'],
            'source_url' => ['nullable', 'string', 'max:500', $this->safeHttpsUrl()],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function normalizePhone(mixed $phone): ?string
    {
        if (! is_string($phone)) {
            return null;
        }

        $phone = preg_replace('/[^0-9+\-() ]+/', '', trim($phone)) ?? '';

        return $phone === '' ? null : $phone;
    }
}
