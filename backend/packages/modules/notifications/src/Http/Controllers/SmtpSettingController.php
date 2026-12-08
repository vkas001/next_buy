<?php

declare(strict_types=1);

namespace Ibiz\Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Notifications\Models\NtfSmtpSetting;
use Ibiz\Modules\Notifications\Services\CompanySmtpConfigurator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Per-company SMTP settings. The password is write-only: it is stored encrypted
 * and never returned (R8).
 */
class SmtpSettingController extends Controller
{
    public function __construct(private readonly CompanySmtpConfigurator $configurator) {}

    public function show(): JsonResponse
    {
        $setting = NtfSmtpSetting::query()->where('is_active', true)->latest('id')->first();

        return response()->json([
            'success' => true,
            'data' => [
                'host' => $setting?->host,
                'port' => $setting?->port !== null ? (int) $setting->port : null,
                'username' => $setting?->username,
                'encryption' => $setting?->encryption,
                'from_address' => $setting?->from_address,
                'from_name' => $setting?->from_name,
                'is_active' => (bool) ($setting?->is_active ?? true),
                'has_password' => $setting !== null && (string) $setting->password !== '',
                'available_encryptions' => ['tls', 'ssl', 'starttls'],
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'host' => ['required', 'string', 'max:190'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:500'],
            'encryption' => ['nullable', Rule::in(['tls', 'ssl', 'starttls', 'none'])],
            'from_address' => ['nullable', 'email', 'max:190'],
            'from_name' => ['nullable', 'string', 'max:190'],
            'is_active' => ['boolean'],
        ]);

        $encryption = $validated['encryption'] ?? null;

        $setting = NtfSmtpSetting::query()->updateOrCreate(
            ['id' => NtfSmtpSetting::query()->where('is_active', true)->latest('id')->value('id')],
            [
                'host' => $validated['host'],
                'port' => $validated['port'] ?? 587,
                'username' => $validated['username'] ?? null,
                'password' => $validated['password'] ?? null,
                'encryption' => $encryption === 'none' ? null : $encryption,
                'from_address' => $validated['from_address'] ?? null,
                'from_name' => $validated['from_name'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'SMTP settings saved',
            'data' => [
                'host' => $setting->host,
                'port' => (int) $setting->port,
                'from_address' => $setting->from_address,
                'is_active' => (bool) $setting->is_active,
            ],
        ]);
    }

    public function test(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to' => ['required', 'email', 'max:190'],
            'subject' => ['nullable', 'string', 'max:190'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $mailer = $this->configurator->configure();
            $pending = $mailer !== null ? Mail::mailer($mailer) : Mail::mailer();

            $pending->raw(
                $validated['message'] ?? 'iBIZ test email',
                function ($mail) use ($validated): void {
                    $mail->to($validated['to'])->subject($validated['subject'] ?? 'iBIZ test email');
                },
            );

            return response()->json([
                'success' => true,
                'data' => ['mailer' => $mailer ?? (string) config('mail.default')],
            ]);
        } catch (\Throwable $e) {
            // Never leak SMTP internals/secrets (R8).
            return response()->json([
                'success' => false,
                'message' => 'SMTP test failed.',
            ], 422);
        }
    }
}
