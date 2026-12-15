<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Append-only audit trail (FND-04) with a tamper-evident hash chain (FR-E3). */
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

        $now = now();

        $row = [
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
            'created_at' => $now->toDateTimeString(),
        ];

        if (Schema::hasColumn('audit_logs', 'row_hash')) {
            $prev = DB::table('audit_logs')->orderByDesc('id')->value('row_hash');
            $row['prev_hash'] = $prev;
            $row['row_hash'] = hash('sha256', ($prev ?? '0') . '|' . self::canonical($row));
        }

        DB::table('audit_logs')->insert($row);
    }

    /**
     * The canonical serialisation hashed on write and re-hashed on verify.
     * Field order is fixed; readers must not reorder it.
     *
     * @param array<string,mixed> $row
     */
    public static function canonical(array $row): string
    {
        return json_encode([
            'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
            'user_id' => $row['user_id'] === null ? null : (int) $row['user_id'],
            'user_name' => $row['user_name'] ?? null,
            'action' => $row['action'] ?? null,
            'auditable_type' => $row['auditable_type'] ?? null,
            'auditable_id' => $row['auditable_id'] === null ? null : (int) $row['auditable_id'],
            'before_json' => $row['before_json'] ?? null,
            'after_json' => $row['after_json'] ?? null,
            'reason' => $row['reason'] ?? null,
            'ip' => $row['ip'] ?? null,
            'user_agent' => $row['user_agent'] ?? null,
            'correlation_id' => $row['correlation_id'] ?? null,
            'created_at' => (string) $row['created_at'],
        ], JSON_UNESCAPED_UNICODE);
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
