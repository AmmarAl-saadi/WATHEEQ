<?php

namespace App\Services\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * §14-04 — outbound events are signed, replay-resistant and logged.
 *
 * The receiver verifies `X-Watheeq-Signature: t=<unix>,v1=<hex hmac>`, where the
 * HMAC is SHA-256 over "<t>.<raw body>" with the endpoint secret. Because the
 * timestamp is inside the signed material, a captured body cannot be replayed
 * after the tolerance window without invalidating the signature.
 */
class WebhookService
{
    public const SIGNATURE_HEADER = 'X-Watheeq-Signature';
    public const TIMESTAMP_TOLERANCE = 300;
    public const MAX_ATTEMPTS = 5;

    public const EVENTS = [
        'invoice.created' => 'إصدار فاتورة',
        'invoice.reversed' => 'عكس فاتورة',
        'voucher.created' => 'إصدار سند',
        'journal.posted' => 'ترحيل قيد',
        'payment.received' => 'تحصيل دفعة',
        'payroll.posted' => 'ترحيل رواتب',
        'purchase_order.issued' => 'إصدار أمر شراء',
    ];

    public function sign(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    public function signatureHeader(string $secret, string $body, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't=' . $timestamp . ',v1=' . $this->sign($secret, $timestamp, $body);
    }

    /** Constant-time verification, including the replay window. */
    public function verify(string $secret, string $body, string $header, ?int $now = null): bool
    {
        if (!preg_match('/t=(\d+),v1=([a-f0-9]{64})/i', $header, $m)) {
            return false;
        }
        $timestamp = (int) $m[1];
        $expected = $this->sign($secret, $timestamp, $body);
        if (!hash_equals($expected, strtolower($m[2]))) {
            return false;
        }

        return abs(($now ?? time()) - $timestamp) <= self::TIMESTAMP_TOLERANCE;
    }

    /** @return array<int,int> delivery ids created (one per subscribed endpoint) */
    public function dispatch(int $tenantId, string $event, array $payload): array
    {
        if (!isset(self::EVENTS[$event])) {
            throw new \InvalidArgumentException("Unknown webhook event: {$event}");
        }

        $endpoints = DB::table('webhook_endpoints')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get()
            ->filter(function ($endpoint) use ($event) {
                $events = json_decode((string) ($endpoint->events ?? '[]'), true) ?: [];

                return $events === [] || in_array($event, $events, true);
            });

        $ids = [];
        foreach ($endpoints as $endpoint) {
            $ids[] = DB::table('webhook_deliveries')->insertGetId([
                'tenant_id' => $tenantId,
                'endpoint_id' => $endpoint->id,
                'event' => $event,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'status' => 'pending',
                'attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /** Send one stored delivery; record the outcome. Never throws at the caller. */
    public function deliver(int $deliveryId): bool
    {
        $delivery = DB::table('webhook_deliveries')->where('id', $deliveryId)->first();
        if (!$delivery || $delivery->status === 'delivered') {
            return false;
        }

        $endpoint = DB::table('webhook_endpoints')->where('id', $delivery->endpoint_id)->first();
        $attempts = (int) $delivery->attempts + 1;

        if (!$endpoint || !$endpoint->is_active) {
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'failed', 'attempts' => $attempts, 'error' => 'endpoint inactive or missing',
                'updated_at' => now(),
            ]);

            return false;
        }

        if (trim((string) $endpoint->secret) === '') {
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'failed', 'attempts' => $attempts, 'error' => 'missing signing secret',
                'updated_at' => now(),
            ]);

            return false;
        }

        $body = (string) $delivery->payload;
        $signature = $this->signatureHeader((string) $endpoint->secret, $body);

        try {
            $response = Http::withHeaders([
                self::SIGNATURE_HEADER => $signature,
                'X-Watheeq-Event' => (string) $delivery->event,
                'Content-Type' => 'application/json',
            ])->timeout(10)->withBody($body, 'application/json')->post((string) $endpoint->url);

            $ok = $response->successful();
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => $ok ? 'delivered' : 'failed',
                'attempts' => $attempts,
                'response_code' => $response->status(),
                'error' => $ok ? null : mb_substr($response->body(), 0, 500),
                'delivered_at' => $ok ? now() : null,
                'updated_at' => now(),
            ]);

            return $ok;
        } catch (\Throwable $e) {
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'failed', 'attempts' => $attempts,
                'error' => mb_substr($e->getMessage(), 0, 500), 'updated_at' => now(),
            ]);

            return false;
        }
    }

    /** Retry everything that is still inside the attempt budget. */
    public function retryFailed(int $limit = 50): int
    {
        $ids = DB::table('webhook_deliveries')
            ->whereIn('status', ['pending', 'failed'])
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $sent = 0;
        foreach ($ids as $id) {
            if ($this->deliver((int) $id)) {
                $sent++;
            }
        }

        return $sent;
    }

    public function createEndpoint(int $tenantId, array $data): int
    {
        $url = trim((string) ($data['url'] ?? ''));
        if (!preg_match('#^https?://#i', $url)) {
            throw new \InvalidArgumentException('Webhook URL must be absolute http(s).');
        }
        $secret = (string) ($data['secret'] ?? '');
        if (strlen($secret) < 24) {
            throw new \InvalidArgumentException('Webhook signing secret must be at least 24 characters.');
        }

        $events = array_values(array_intersect((array) ($data['events'] ?? []), array_keys(self::EVENTS)));

        return (int) DB::table('webhook_endpoints')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => trim((string) ($data['name'] ?? 'Webhook')) ?: 'Webhook',
            'url' => $url,
            'secret' => $secret,
            'events' => json_encode($events, JSON_UNESCAPED_UNICODE),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function toggleEndpoint(int $tenantId, int $id): bool
    {
        $endpoint = DB::table('webhook_endpoints')->where('id', $id)->where('tenant_id', $tenantId)->first();
        if (!$endpoint) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Webhook endpoint not found.');
        }
        $next = !(bool) $endpoint->is_active;
        DB::table('webhook_endpoints')->where('id', $id)->update(['is_active' => $next, 'updated_at' => now()]);

        return $next;
    }
}
