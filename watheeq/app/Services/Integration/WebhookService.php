<?php

namespace App\Services\Integration;

use App\Support\ErrorSanitizer;
use Illuminate\Support\Facades\Crypt;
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

    /**
     * Check whether an IPv4 or IPv6 address is publicly routable (blocks loopback,
     * RFC 1918 private ranges, CGNAT, link-local/metadata, ULA, and multicast).
     */
    public static function isPublicIp(string $ip): bool
    {
        $ip = trim($ip, '[]');
        if ($ip === '') {
            return false;
        }

        // Unwrap IPv4-mapped IPv6 addresses (e.g. ::ffff:127.0.0.1, ::ffff:169.254.169.254)
        if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m)) {
            $ip = $m[1];
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            $u = (float) sprintf('%u', $long);
            $blockedRanges = [
                ['0.0.0.0', '0.255.255.255'],
                ['100.64.0.0', '100.127.255.255'],
                ['127.0.0.0', '127.255.255.255'],
                ['169.254.0.0', '169.254.255.255'],
                ['192.0.0.0', '192.0.0.255'],
                ['198.18.0.0', '198.19.255.255'],
                ['224.0.0.0', '255.255.255.255'],
            ];
            foreach ($blockedRanges as [$start, $end]) {
                $s = (float) sprintf('%u', ip2long($start));
                $e = (float) sprintf('%u', ip2long($end));
                if ($u >= $s && $u <= $e) {
                    return false;
                }
            }

            return true;
        }

        $bin = @inet_pton($ip);
        if ($bin === false || strlen($bin) !== 16) {
            return false;
        }

        // Reject :: (unspecified) and ::1 (loopback)
        if ($bin === str_repeat("\0", 16) || $bin === str_repeat("\0", 15) . "\x01") {
            return false;
        }

        $b0 = ord($bin[0]);
        $b1 = ord($bin[1]);

        // Reject fc00::/7 (IPv6 ULA), fe80::/10 (link-local), fec0::/10 (site-local), ff00::/8 (multicast)
        if (($b0 & 0xFE) === 0xFC) {
            return false;
        }
        if ($b0 === 0xFE && (($b1 & 0xC0) === 0x80 || ($b1 & 0xC0) === 0xC0)) {
            return false;
        }
        if ($b0 === 0xFF) {
            return false;
        }
        // Reject ::ffff:0:0/96 IPv4-mapped IPv6
        if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xFF\xFF") {
            $mappedV4 = @inet_ntop(substr($bin, 12, 4));

            return $mappedV4 !== false && self::isPublicIp($mappedV4);
        }

        return true;
    }

    /**
     * Validate webhook URL and verify every resolved DNS A/AAAA record is publicly routable.
     */
    public function assertSafeWebhookUrl(string $url): void
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            throw new \InvalidArgumentException('Invalid webhook URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Webhook URL must be absolute http(s).');
        }
        if (! empty($parts['user']) || ! empty($parts['pass'])) {
            throw new \InvalidArgumentException('Webhook URL must not contain credentials.');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            throw new \InvalidArgumentException('Webhook URL must contain a valid host.');
        }

        if (
            $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || $host === 'metadata.google.internal'
            || $host === 'metadata'
        ) {
            throw new \InvalidArgumentException('Webhook target host is blocked by SSRF policy.');
        }

        // Direct IP literal check
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! self::isPublicIp($host)) {
                throw new \InvalidArgumentException('Webhook target IP address is blocked by SSRF policy.');
            }

            return;
        }

        // Resolve A & AAAA records
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $rec) {
                if (! empty($rec['ip']) && is_string($rec['ip'])) {
                    $ips[] = $rec['ip'];
                }
                if (! empty($rec['ipv6']) && is_string($rec['ipv6'])) {
                    $ips[] = $rec['ipv6'];
                }
            }
        }
        if ($ips === []) {
            $v4List = @gethostbynamel($host);
            if (is_array($v4List)) {
                $ips = $v4List;
            }
        }

        if ($ips === []) {
            // Allow RFC 2606 reserved *.test domains ONLY inside automated unit tests (e.g. Http::fake)
            if (app()->environment('testing') && str_ends_with($host, '.test')) {
                return;
            }

            throw new \InvalidArgumentException('Webhook host could not be resolved to a public IP address.');
        }

        foreach (array_unique($ips) as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new \InvalidArgumentException('Webhook host resolves to a private or reserved IP address.');
            }
        }
    }

    private function decryptSecret(string $stored): string
    {
        $trimmed = trim($stored);
        if ($trimmed === '') {
            return '';
        }

        try {
            return Crypt::decryptString($trimmed);
        } catch (\Throwable) {
            // Graceful plaintext read fallback for legacy rows
            return $trimmed;
        }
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

        $plainSecret = $this->decryptSecret((string) $endpoint->secret);
        if ($plainSecret === '') {
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'failed', 'attempts' => $attempts, 'error' => 'missing signing secret',
                'updated_at' => now(),
            ]);

            return false;
        }

        try {
            $this->assertSafeWebhookUrl((string) $endpoint->url);
        } catch (\InvalidArgumentException $e) {
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'failed',
                'attempts' => $attempts,
                'error' => 'blocked by SSRF policy',
                'updated_at' => now(),
            ]);

            return false;
        }

        $body = (string) $delivery->payload;
        $signature = $this->signatureHeader($plainSecret, $body);

        try {
            $response = Http::withHeaders([
                self::SIGNATURE_HEADER => $signature,
                'X-Watheeq-Event' => (string) $delivery->event,
                'Content-Type' => 'application/json',
            ])->withoutRedirecting()->timeout(10)->withBody($body, 'application/json')->post((string) $endpoint->url);

            $ok = $response->successful();
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => $ok ? 'delivered' : 'failed',
                'attempts' => $attempts,
                'response_code' => $response->status(),
                'error' => $ok ? null : ('HTTP ' . $response->status() . ' delivery failed'),
                'delivered_at' => $ok ? now() : null,
                'updated_at' => now(),
            ]);

            return $ok;
        } catch (\Throwable $e) {
            ErrorSanitizer::report($e, 'webhook.deliver');
            DB::table('webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'failed', 'attempts' => $attempts,
                'error' => 'Webhook delivery failed', 'updated_at' => now(),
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
        $this->assertSafeWebhookUrl($url);

        $secret = (string) ($data['secret'] ?? '');
        if (strlen($secret) < 24) {
            throw new \InvalidArgumentException('Webhook signing secret must be at least 24 characters.');
        }

        $events = array_values(array_intersect((array) ($data['events'] ?? []), array_keys(self::EVENTS)));

        return (int) DB::table('webhook_endpoints')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => trim((string) ($data['name'] ?? 'Webhook')) ?: 'Webhook',
            'url' => $url,
            'secret' => Crypt::encryptString($secret),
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
