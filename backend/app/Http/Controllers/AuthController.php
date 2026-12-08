<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\UserSession;
use App\Notifications\AccountRegistered;
use App\Notifications\FailedLoginAttempt;
use App\Notifications\LoginAlert;
use App\Notifications\PasswordChanged;
use App\Notifications\TwoFactorCode;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AssignedCompaniesResolver;
use App\Services\Auth\SessionService;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function __construct(
        protected SessionService $sessions,
        protected TwoFactorService $twoFactor
    ) {}

    /**
     * Register a new central user.
     *
     * Tenant management users are NOT self-registered — tenant admins create
     * them via the management-user endpoints (see ManagementUserController).
     * Self-registration can be disabled entirely via AUTH_SELF_REGISTRATION
     * (invite-only deployments); registered accounts never receive roles or
     * permissions — admins grant access explicitly.
     */
    public function register(Request $request)
    {
        if (! config('auth.self_registration')) {
            return response()->json([
                'success' => false,
                'error' => 'registration_disabled',
                'message' => 'Registration is currently disabled. Please contact a platform administrator.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        AuditLogger::logEvent('auth', 'register', User::class, $user->id, [], [
            'email' => $user->email,
        ]);
        $this->notifySafely($user, new AccountRegistered);

        ['token' => $token] = $this->issueToken($user, $this->currentTenantId());

        return response()->json([
            'success' => true,
            'message' => 'User registered successfully',
            'token' => $token,
            'token_type' => 'Bearer',
            'tenant_id' => $this->currentTenantId(),
            'user' => new UserResource($user),
        ], 201);
    }

    /**
     * Login user and create token.
     */
    public function login(LoginRequest $request)
    {
        $user = $this->resolveUser($request);

        $tenantId = $this->currentTenantId();

        if ($user->two_factor_enabled) {
            $challenge = $this->twoFactor->createChallenge((int) $user->id, $tenantId, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $this->notifySafely($user, new TwoFactorCode($challenge['code']));

            return response()->json([
                'success' => true,
                'requires_2fa' => true,
                'two_factor_token' => $challenge['token'],
                'message' => 'Enter the verification code sent to your email.',
            ]);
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

        ['token' => $token] = $this->issueToken($user, $tenantId);

        AuditLogger::logEvent('auth', 'login', User::class, $user->id);
        $this->notifyLoginAlertSafely($user, $request);

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'requires_2fa' => false,
            'token' => $token,
            'token_type' => 'Bearer',
            'tenant_id' => $tenantId,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'assigned_companies' => $this->assignedCompaniesFor($user),
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Confirm sign-in on a new device, replacing the existing active session.
     */
    public function confirmSession(LoginRequest $request)
    {
        $user = $this->resolveUser($request);

        $tenantId = $this->currentTenantId();

        if ($user->two_factor_enabled) {
            $challenge = $this->twoFactor->createChallenge((int) $user->id, $tenantId, [
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            $this->notifySafely($user, new TwoFactorCode($challenge['code']));

            return response()->json([
                'success' => true,
                'requires_2fa' => true,
                'two_factor_token' => $challenge['token'],
                'message' => 'Enter the verification code sent to your email.',
            ]);
        }

        $this->sessions->revokeAllForUser((int) $user->id, $tenantId);

        ['token' => $token] = $this->issueToken($user, $tenantId);

        AuditLogger::logEvent('auth', 'confirm_session', User::class, $user->id);

        return response()->json([
            'success' => true,
            'message' => 'Session replaced.',
            'requires_2fa' => false,
            'token' => $token,
            'token_type' => 'Bearer',
            'tenant_id' => $tenantId,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'assigned_companies' => $this->assignedCompaniesFor($user),
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Verify the authenticated user's password to release the OS lock screen.
     *
     * This must NOT issue a token or touch the single-active-session rule:
     * re-authenticating through login() while the current session is live
     * returns 409 active_session_exists, and confirm-session() broadcasts a
     * `revoked` event that force-signs the client out. The lock is a local
     * identity check over the existing session.
     */
    public function verifyPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_password',
                'message' => 'Incorrect password.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Unlocked.',
        ]);
    }

    /**
     * Resolve and authenticate a user from login credentials.
     *
     * Tenant realm: username OR email — no company_id (company context is
     * resolved from company_assignments after authentication).
     *
     * @throws ValidationException
     */
    protected function resolveUser(LoginRequest $request): User
    {
        $isTenantRequest = tenancy()->initialized;

        if ($isTenantRequest && $request->filled('username')) {
            // The tenant login field accepts either value; an email-shaped
            // identifier that matched no username falls back to the email
            // column (users created centrally get a synthetic email, and
            // management users may sign in with theirs).
            $identifier = $request->username;
            $user = User::where('username', $identifier)->first();

            if (! $user && filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                $user = User::where('email', $identifier)->first();
            }
        } else {
            $user = User::where('email', $request->email)->first();
        }

        if (! $user || ! Hash::check($request->password, $user->password)) {
            if ($user instanceof User) {
                $this->notifyFailedLoginAttemptSafely($user, $request);
            }

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        // Deactivated accounts keep valid credentials — reject them with the
        // same generic message so account state is not leaked.
        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        return $user;
    }

    /**
     * Active companies the authenticated management user may enter, with the
     * Spatie role held in each (via company_assignments).
     *
     * Delegates to the shared resolver so login, confirm-session, and 2FA
     * verify all return the same contract.
     *
     * @return array<int, array{id: int, name: string, role_id: int|null, role: string}>
     */
    protected function assignedCompaniesFor(User $user): array
    {
        return app(AssignedCompaniesResolver::class)->forUser($user);
    }

    /**
     * List active sessions for the authenticated user.
     */
    public function sessions(Request $request)
    {
        $user = $request->user();
        $tenantId = $this->currentTenantId();

        return response()->json([
            'success' => true,
            'data' => $this->sessions->listSessions((int) $user->id, $tenantId),
        ]);
    }

    /**
     * Revoke a specific session belonging to the authenticated user.
     */
    public function revokeSession(Request $request, string $sessionId)
    {
        $session = UserSession::where('id', $sessionId)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $session) {
            return response()->json([
                'success' => false,
                'message' => 'Session not found.',
            ], 404);
        }

        $this->sessions->revokeToken($session->token_id);
        $session->delete();

        return response()->json([
            'success' => true,
            'message' => 'Session revoked.',
        ]);
    }

    /**
     * Get authenticated user details
     */
    public function me(Request $request)
    {
        $tenantId = tenancy()->initialized ? tenant()->id : null;

        return response()->json([
            'success' => true,
            'data' => [
                'user' => new UserResource($request->user()),
                'tenant_id' => $tenantId,
                'assigned_companies' => $this->assignedCompaniesFor($request->user()),
            ],
        ]);
    }

    /**
     * Forgot password
     *
     * The response is identical whether or not the email exists so the
     * endpoint cannot be used for account enumeration.
     */
    public function forgotPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT) {
            $user = User::where('email', $request->email)->first();
            AuditLogger::logEvent('auth', 'forgot_password', User::class, $user?->id ?? null, [], ['email' => $request->email]);
        }

        return response()->json([
            'success' => true,
            'message' => 'If that email address is registered, a password reset link has been sent.',
        ]);
    }

    /**
     * Reset password
     */
    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:users,email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $resetUser = null;

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) use (&$resetUser) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->setRememberToken(Str::random(60));

                $user->save();
                $resetUser = $user;

                if ($resetUser) {
                    $this->sessions->revokeAllForUser((int) $user->id, null, true);
                }
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            AuditLogger::logEvent('auth', 'reset_password', User::class, null, [], ['email' => $request->email]);
            if ($resetUser instanceof User) {
                $this->notifySafely($resetUser, new PasswordChanged);
            }

            return response()->json([
                'success' => true,
                'message' => 'Password has been reset successfully.',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Invalid token or email.',
        ], 400);
    }

    /**
     * Logout user (Revoke token)
     */
    public function logout(Request $request)
    {
        AuditLogger::logEvent('auth', 'logout', User::class, $request->user()?->id);
        $request->user()->token()->revoke();

        $token = $request->user()->token();

        if ($token) {
            UserSession::where('token_id', $token->id)->update([
                'is_current' => false,
                'superseded_at' => now(),
            ]);

            $this->sessions->notifySessionChanged(
                $this->currentTenantId(),
                (int) $request->user()->id,
                'revoked',
                'You signed out on another device.',
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Successfully logged out',
        ]);
    }

    /**
     * Refresh token
     */
    public function refresh(Request $request)
    {
        $user = $request->user();

        // A deactivated account must not be able to mint a new token even if
        // its current one is still valid — revocation on deactivation is
        // best-effort, so this check cannot rely on the revoked source token.
        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'error' => 'account_deactivated',
                'message' => 'This account has been deactivated.',
            ], 403);
        }

        $tenantId = $this->currentTenantId();

        $oldTokenId = $user->token()?->id;
        $user->token()?->revoke();

        $token = $this->sessions->rotateToken($user, $tenantId, $oldTokenId, [
            'device_label' => request()->userAgent(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Token refreshed successfully',
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    protected function currentTenantId(): ?string
    {
        return tenancy()->initialized ? tenant('id') : null;
    }

    /**
     * Issue a Passport personal access token bound to the tenant and create its session row.
     *
     * @return array{token: string, tenant_id: string|null}
     */
    protected function issueToken(User $user, ?string $tenantId): array
    {
        $token = $this->sessions->issueToken($user, $tenantId, [
            'device_label' => request()->userAgent(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return ['token' => $token, 'tenant_id' => $tenantId];
    }

    protected function notifySafely(User $user, object $notification): void
    {
        if (empty($user->email)) {
            return;
        }

        try {
            $user->notify($notification);
        } catch (Throwable $exception) {
            Log::warning('Failed to send auth notification email.', [
                'user_id' => $user->id,
                'email' => $user->email,
                'notification' => get_class($notification),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    protected function notifyLoginAlertSafely(User $user, Request $request): void
    {
        $fingerprint = sha1(($request->ip() ?: 'unknown').'|'.($request->userAgent() ?: 'unknown'));
        $key = "notify:login-success:{$user->id}:{$fingerprint}";

        try {
            if (Cache::has($key)) {
                return;
            }

            Cache::put($key, true, now()->addHours(24));
        } catch (Throwable $exception) {
            Log::warning('Unable to throttle login alert notification.', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);
        }

        $this->notifySafely(
            $user,
            new LoginAlert(
                $request->ip(),
                $request->userAgent(),
                now()
            )
        );
    }

    protected function notifyFailedLoginAttemptSafely(User $user, Request $request): void
    {
        $fingerprint = sha1(($request->ip() ?: 'unknown').'|'.($request->userAgent() ?: 'unknown'));
        $key = "notify:login-failed:{$user->id}:{$fingerprint}";

        try {
            if (Cache::has($key)) {
                return;
            }

            Cache::put($key, true, now()->addMinutes(15));
        } catch (Throwable $exception) {
            Log::warning('Unable to throttle failed login notification.', [
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);
        }

        $this->notifySafely(
            $user,
            new FailedLoginAttempt(
                $request->ip(),
                $request->userAgent(),
                now()
            )
        );
    }
}
