<?php

namespace App\Services\Security;

class AiReadOnlyGuardService
{
    private const FORBIDDEN_SQL = ['INSERT', 'UPDATE', 'DELETE', 'DROP', 'ALTER', 'TRUNCATE', 'EXEC', 'GRANT', 'REVOKE'];

    public static function isSafeQuery(string $sql): bool
    {
        $upper = strtoupper(trim($sql));
        if (!str_starts_with($upper, 'SELECT')) {
            return false;
        }
        foreach (self::FORBIDDEN_SQL as $kw) {
            if (preg_match('/\b' . $kw . '\b/i', $upper)) {
                return false;
            }
        }
        return true;
    }

    public static function redactSensitive(array $data): array
    {
        $sensitive = ['password', 'mfa_otp_hash', 'client_secret', 'api_key', 'token'];
        foreach ($data as $k => $v) {
            if (in_array(strtolower((string) $k), $sensitive, true)) {
                $data[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $data[$k] = self::redactSensitive($v);
            }
        }
        return $data;
    }
}
