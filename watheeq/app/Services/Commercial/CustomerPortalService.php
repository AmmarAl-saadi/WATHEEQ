<?php

namespace App\Services\Commercial;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * FR-B5: Outbound message delivery log and signed single-use customer portal tokens.
 */
class CustomerPortalService
{
    public function logDelivery(int $tenantId, string $channel, string $to, string $docType, int $docId, string $status = 'sent', ?string $error = null): int
    {
        return DB::table('message_deliveries')->insertGetId([
            'tenant_id' => $tenantId,
            'channel' => $channel,
            'to_address' => $to,
            'document_type' => $docType,
            'document_id' => $docId,
            'status' => $status,
            'error' => $error,
            'attempts' => 1,
            'sent_at' => $status === 'sent' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function issuePortalToken(int $tenantId, int $customerId, int $ttlHours = 48): string
    {
        $raw = Str::random(48);
        DB::table('portal_tokens')->insert([
            'tenant_id' => $tenantId,
            'customer_id' => $customerId,
            'token_hash' => hash('sha256', $raw),
            'expires_at' => now()->addHours($ttlHours),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return $raw;
    }

    public function consumePortalToken(string $rawToken): ?object
    {
        $hash = hash('sha256', $rawToken);
        $row = DB::table('portal_tokens')
            ->where('token_hash', $hash)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $row) {
            return null;
        }

        $claimed = DB::table('portal_tokens')
            ->where('id', $row->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);
        if ($claimed !== 1) {
            return null;
        }

        return $row;
    }
}
