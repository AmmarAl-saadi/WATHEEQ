<?php

namespace App\Services\Platform;

use App\Services\Accounting\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * FR-E1 — hashed bearer tokens for the write API.
 *
 * The plaintext token exists once, at issue time. Only its SHA-256 digest is
 * stored, so a database read cannot recover a working credential.
 */
class ApiTokenService
{
    /** @return array{id:int,token:string} */
    public function issue(int $tenantId, string $name, array $abilities = ['read', 'write'], ?int $userId = null, ?int $ttlDays = null): array
    {
        $plain = 'wq_' . bin2hex(random_bytes(20));

        $id = DB::table('api_tokens')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'abilities_json' => json_encode(array_values($abilities)),
            'expires_at' => $ttlDays ? now()->addDays($ttlDays) : null,
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        AuditService::log('api_token.issued', 'api_token', (int) $id, null,
            ['name' => $name, 'abilities' => $abilities], null, $tenantId);

        return ['id' => (int) $id, 'token' => $plain];
    }

    public function authenticate(string $plain): ?object
    {
        if ($plain === '') {
            return null;
        }

        $token = DB::table('api_tokens')
            ->where('token_hash', hash('sha256', $plain))
            ->whereNull('revoked_at')
            ->first();

        if (! $token) {
            return null;
        }

        if ($token->expires_at && $token->expires_at < now()->toDateTimeString()) {
            return null;
        }

        DB::table('api_tokens')->where('id', $token->id)->update(['last_used_at' => now()]);

        return $token;
    }

    public function can(?object $token, string $ability): bool
    {
        if (! $token) {
            return false;
        }

        $abilities = json_decode((string) ($token->abilities_json ?? '[]'), true);

        return is_array($abilities) && in_array($ability, $abilities, true);
    }

    public function revoke(int $tenantId, int $id): bool
    {
        $affected = DB::table('api_tokens')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);

        if ($affected) {
            AuditService::log('api_token.revoked', 'api_token', $id, null, null, null, $tenantId);
        }

        return $affected > 0;
    }

    public function tokens(int $tenantId): array
    {
        return DB::table('api_tokens')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get()
            ->all();
    }
}
