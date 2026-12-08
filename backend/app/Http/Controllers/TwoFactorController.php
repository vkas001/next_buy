<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\TwoFactorCode;
use App\Services\Auth\AssignedCompaniesResolver;
use App\Services\Auth\SessionService;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class TwoFactorController extends Controller
{
    public function __construct(
        protected TwoFactorService $twoFactor,
        protected SessionService $sessions,
        protected AssignedCompaniesResolver $assignedCompanies
    ) {}

    /**
     * Complete a login that requires 2FA: verify the emailed code, then issue
     * the Passport token + session (reusing the single-active-session rule).
     */
    public function verify(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'two_factor_token' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $challenge = $this->twoFactor->verify(
            (string) $request->string('two_factor_token'),
            (string) $request->string('code')
        );

        if ($challenge === null) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid or has expired.'],
            ]);
        }

        $user = User::find($challenge->user_id);
        if ($user === null) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid or has expired.'],
            ]);
        }

        // The challenge is bound to a realm (tenant or central); the verify
        // request must be in the same realm before any token is issued.
        $tenantId = $challenge->tenant_id;
        if ($this->currentTenantId() !== $tenantId) {
            return response()->json([
                'success' => false,
                'error' => 'token_tenant_mismatch',
                'message' => 'The verification request does not match the login context.',
            ], 403);
        }

        $existing = $this->sessions->currentSession((int) $user->id, $tenantId);
        if ($existing) {
            return response()->json([
                'success' => false,
                'error' => 'active_session_exists',
                'message' => 'You are already signed in on another device.',
                'existing' => [
                    'device_label' => $existing->device_label,
                    'ip_address' => $existing->ip_address,
                    'last_active_at' => $existing->last_active_at,
                ],
                'allow_replace' => true,
            ], 409);
        }

        $token = $this->sessions->issueToken($user, $tenantId, [
            'device_label' => $request->userAgent(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'requires_2fa' => false,
            'token' => $token,
            'token_type' => 'Bearer',
            'tenant_id' => $tenantId,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            // Same contract as login/confirm-session so 2FA logins don't need
            // an extra /me round-trip to learn the enterable companies.
            'assigned_companies' => $this->assignedCompanies->forUser($user),
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Send a fresh 2FA code to the authenticated user (used to enable or to
     * obtain a code before disabling). Fails if 2FA is already enabled.
     */
    public function sendCode(Request $request)
    {
        $user = $request->user();

        if ($user->two_factor_enabled) {
            return response()->json([
                'success' => false,
                'message' => 'Two-factor authentication is already enabled.',
            ], 422);
        }

        $challenge = $this->twoFactor->createChallenge((int) $user->id, $this->currentTenantId(), [
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $this->notifySafely($user, new TwoFactorCode($challenge['code']));

        return response()->json([
            'success' => true,
            'message' => 'Verification code sent to your email.',
            'two_factor_token' => $challenge['token'],
        ]);
    }

    /**
     * Confirm a fresh code and enable 2FA for the authenticated user.
     */
    public function confirm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'two_factor_token' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $challenge = $this->twoFactor->verify(
            (string) $request->string('two_factor_token'),
            (string) $request->string('code')
        );

        if ($challenge === null || (int) $challenge->user_id !== (int) $request->user()->id) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid or has expired.'],
            ]);
        }

        $request->user()->forceFill([
            'two_factor_enabled' => true,
            'two_factor_confirmed_at' => now(),
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Two-factor authentication enabled.',
        ]);
    }

    /**
     * Disable 2FA for the authenticated user after confirming their password.
     */
    public function disable(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = $request->user();

        if (! Hash::check((string) $request->string('password'), $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['The provided password is incorrect.'],
            ]);
        }

        $user->forceFill([
            'two_factor_enabled' => false,
            'two_factor_confirmed_at' => null,
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Two-factor authentication disabled.',
        ]);
    }

    protected function currentTenantId(): ?string
    {
        return tenancy()->initialized ? tenant('id') : null;
    }

    protected function notifySafely(User $user, object $notification): void
    {
        if (empty($user->email)) {
            return;
        }

        try {
            $user->notify($notification);
        } catch (Throwable $exception) {
            Log::warning('Failed to send 2FA code email.', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
