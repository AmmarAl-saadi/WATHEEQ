<?php

namespace App\Services\Platform;

use App\Http\Middleware\ApiTokenMiddleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * FR-E1 — token authentication for the write API.
 *
 * Deliberately separate from the session middleware: an integration has no
 * cookie, no CSRF token and no ERP permission row. Its authority is the token's
 * tenant scope plus the abilities recorded on the token.
 */
class ApiWriteService
{
    public function __construct(
        private readonly ApiTokenService $tokens,
        private readonly \App\Services\Accounting\JournalService $journals,
    ) {
    }

    public function tokenFrom(Request $request): ?object
    {
        return $request->attributes->get(ApiTokenMiddleware::ATTRIBUTE);
    }

    /** A token-authenticated caller, or the JSON 401 the caller must see. */
    public function guard(Request $request, string $ability = 'write'): ?JsonResponse
    {
        $token = $this->tokenFrom($request);

        if (! $token) {
            return response()->json(['error' => 'unauthenticated', 'message' => 'A bearer token is required.'], 401);
        }

        if (! $this->tokens->can($token, $ability)) {
            return response()->json(['error' => 'forbidden', 'message' => "This token does not carry the {$ability} ability."], 403);
        }

        return null;
    }

    public function tenantId(Request $request): int
    {
        $token = $this->tokenFrom($request);

        return (int) ($token->tenant_id ?? 0);
    }

    public function createCustomer(Request $request): JsonResponse
    {
        if ($denied = $this->guard($request)) {
            return $denied;
        }

        $payload = $request->all();
        $name = trim((string) ($payload['name'] ?? ''));

        if ($name === '') {
            return response()->json(['error' => 'validation', 'message' => 'name is required.'], 422);
        }

        $tenantId = $this->tenantId($request);

        $id = \Illuminate\Support\Facades\DB::table('contacts')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => (string) ($payload['code'] ?? $this->nextCode($tenantId)),
            'name' => $name,
            'type' => 'customer',
            'phone' => $payload['phone'] ?? null,
            'email' => $payload['email'] ?? null,
            'balance' => 0,
            'credit_limit' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'data' => ['id' => (int) $id, 'name' => $name],
            'tenant_id' => $tenantId,
        ], 201)->header('X-Correlation-Id', \App\Services\Accounting\AuditService::correlationId());
    }

    public function postJournal(Request $request): JsonResponse
    {
        if ($denied = $this->guard($request)) {
            return $denied;
        }

        $key = trim((string) $request->header('Idempotency-Key', ''));

        if ($key === '' || strlen($key) > 120) {
            return response()->json([
                'error' => 'idempotency_key_required',
                'message' => 'Every posting must carry an Idempotency-Key header.',
            ], 422);
        }

        $payload = $request->all();
        $lines = $payload['lines'] ?? null;

        if (! is_array($lines) || count($lines) < 2) {
            return response()->json(['error' => 'validation', 'message' => 'lines must contain at least two entries.'], 422);
        }

        $tenantId = $this->tenantId($request);
        $postingKey = 'api:' . $tenantId . ':' . $key;

        $existing = \Illuminate\Support\Facades\DB::table('journal_entries')
            ->where('source_posting_key', $postingKey)
            ->value('id');

        if ($existing) {
            return response()->json(['data' => ['id' => (int) $existing], 'replayed' => true], 200);
        }

        try {
            $id = $this->journals->post(
                $tenantId,
                (string) ($payload['date'] ?? now()->toDateString()),
                (string) ($payload['narration'] ?? 'API journal'),
                $lines,
                [
                    'source_type' => 'api',
                    'source_id' => null,
                    'posting_key' => $postingKey,
                    'created_by' => 'API',
                ]
            );
        } catch (\App\Services\Accounting\AccountingException $e) {
            return response()->json(['error' => 'rejected', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => ['id' => (int) $id], 'replayed' => false], 201);
    }

    private function nextCode(int $tenantId): string
    {
        $next = (int) \Illuminate\Support\Facades\DB::table('contacts')->where('tenant_id', $tenantId)->max('id') + 1;

        return 'C' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
