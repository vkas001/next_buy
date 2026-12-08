<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

class AuditLogger
{
    public static function logModelChange(
        Model $model,
        string $action,
        string $domain,
        array $before = [],
        array $after = [],
        array $meta = []
    ): void {
        if ($model instanceof AuditLog) {
            return;
        }

        self::write([
            'domain' => $domain,
            'action' => $action,
            'auditable_type' => $model::class,
            'auditable_id' => $model->getKey(),
            'before_data' => $before ?: null,
            'after_data' => $after ?: null,
            'meta' => $meta ?: null,
        ]);
    }

    public static function logEvent(
        string $domain,
        string $action,
        ?string $auditableType = null,
        ?int $auditableId = null,
        array $before = [],
        array $after = [],
        array $meta = []
    ): void {
        self::write([
            'domain' => $domain,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'before_data' => $before ?: null,
            'after_data' => $after ?: null,
            'meta' => $meta ?: null,
        ]);
    }

    protected static function write(array $payload): void
    {
        try {
            $user = Auth::guard('api')->user() ?? Auth::user();
            $request = request();
            $meta = $payload['meta'] ?? [];

            // Preserve central actor identity during impersonation
            $impersonatedBy = $request?->attributes?->get('impersonated_by_central_user_id');
            if ($impersonatedBy) {
                $meta['impersonated_by_central_user_id'] = $impersonatedBy;
            }

            AuditLog::create(array_merge($payload, [
                'meta' => $meta ?: null,
                'user_id' => $user?->id,
                'username' => $user?->username ?? $user?->email ?? $user?->name,
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
            ]));
        } catch (Throwable $exception) {
            // Never block the primary request flow due to audit logging.
        }
    }
}
