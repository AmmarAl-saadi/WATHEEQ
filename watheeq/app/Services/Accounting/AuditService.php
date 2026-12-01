<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/** Append-only audit trail (FND-04). Secrets are redacted before storage. */
class AuditService
{
    private const SECRET_KEYS = ['password', 'secret', 'token', 'jofotara_secret_key', 'jofotara_client_id', 'api_key'];

    private static ?string $correlation = null;

    public static function correlationId(): string
    {
        return self::$correlation ??= (request()->header('X-Correlation-Id') ?: bin2hex(random_bytes(8)));
    }

    public static function log(string $action, ?string $type = null, ?int $id = null, mixed $before = null, mixed $after = null, ?string $reason = null, ?int $tenantId = null): void
    {
        $userId = session('active_user_id');
        $userName = null;
        if ($userId) {
            $userName = DB::table('users')->where('id', $userId)->value('name');
        }

        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId ?? DB::table('tenants')->value('id'),
            'user_id' => $userId,
            'user_name' => $userName,
            'action' => $action,
            'auditable_type' => $type,
            'auditable_id' => $id,
            'before_json' => $before === null ? null : json_encode(self::redact($before), JSON_UNESCAPED_UNICODE),
            'after_json' => $after === null ? null : json_encode(self::redact($after), JSON_UNESCAPED_UNICODE),
            'reason' => $reason,
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
            'correlation_id' => self::correlationId(),
            'created_at' => now(),
        ]);
    }

    private static function redact(mixed $data): mixed
    {
        if (is_object($data)) {
            $data = (array) $data;
        }
        if (!is_array($data)) {
            return $data;
        }
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), self::SECRET_KEYS, true)) {
                $data[$k] = '***REDACTED***';
            } elseif (is_array($v) || is_object($v)) {
                $data[$k] = self::redact($v);
            }
        }

        return $data;
    }
}
