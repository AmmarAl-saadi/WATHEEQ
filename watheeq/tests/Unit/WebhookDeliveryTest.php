<?php

namespace Tests\Unit;

use App\Services\Integration\WebhookService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WebhookDeliveryTest extends TestCase
{
    private WebhookService $webhooks;
    private const SECRET = 'a-very-long-signing-secret-123456';

    protected function setUp(): void
    {
        parent::setUp();
        $this->webhooks = new WebhookService();

        Schema::create('webhook_endpoints', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('name');
            $t->string('url');
            $t->string('secret');
            $t->json('events')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('webhook_deliveries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('endpoint_id');
            $t->string('event', 60);
            $t->longText('payload');
            $t->string('status', 20)->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->unsignedInteger('response_code')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
        });

        $this->endpoint(1, ['invoice.created']);
    }

    private function endpoint(int $tenantId, array $events, string $url = 'https://example.test/hook'): int
    {
        return (int) DB::table('webhook_endpoints')->insertGetId([
            'tenant_id' => $tenantId, 'name' => 'Test hook', 'url' => $url,
            'secret' => self::SECRET, 'events' => json_encode($events), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_signature_verifies_only_for_the_exact_body_and_secret(): void
    {
        $body = '{"id":7}';
        $header = $this->webhooks->signatureHeader(self::SECRET, $body, 1_800_000_000);

        $this->assertTrue($this->webhooks->verify(self::SECRET, $body, $header, 1_800_000_010));
        $this->assertFalse($this->webhooks->verify(self::SECRET, '{"id":8}', $header, 1_800_000_010));
        $this->assertFalse($this->webhooks->verify('another-secret-that-is-long', $body, $header, 1_800_000_010));
    }

    public function test_a_replayed_signature_older_than_the_tolerance_window_is_rejected(): void
    {
        $body = '{"id":7}';
        $header = $this->webhooks->signatureHeader(self::SECRET, $body, 1_800_000_000);

        $this->assertFalse($this->webhooks->verify(self::SECRET, $body, $header, 1_800_000_000 + WebhookService::TIMESTAMP_TOLERANCE + 1));
        $this->assertFalse($this->webhooks->verify(self::SECRET, $body, 'garbage'));
    }

    public function test_dispatch_only_queues_endpoints_subscribed_to_the_event(): void
    {
        $this->endpoint(1, ['voucher.created']);

        $ids = $this->webhooks->dispatch(1, 'invoice.created', ['invoice_id' => 1]);

        $this->assertCount(1, $ids);
        $this->assertSame('invoice.created', DB::table('webhook_deliveries')->value('event'));

        // A tenant with no endpoint at all gets nothing.
        $this->assertCount(0, $this->webhooks->dispatch(9, 'invoice.created', []));
    }

    public function test_an_unknown_event_cannot_be_dispatched(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->webhooks->dispatch(1, 'made.up.event', []);
    }

    public function test_delivery_sends_a_valid_signature_and_is_recorded(): void
    {
        Http::fake(['example.test/*' => Http::response(['ok' => true], 200)]);
        $id = $this->webhooks->dispatch(1, 'invoice.created', ['invoice_id' => 7])[0];

        $this->assertTrue($this->webhooks->deliver($id));

        $row = DB::table('webhook_deliveries')->where('id', $id)->first();
        $this->assertSame('delivered', $row->status);
        $this->assertSame(200, (int) $row->response_code);
        $this->assertSame(1, (int) $row->attempts);

        Http::assertSent(function ($request) {
            $header = $request->header(WebhookService::SIGNATURE_HEADER)[0] ?? '';

            return $this->webhooks->verify(self::SECRET, $request->body(), $header)
                && $request->hasHeader('X-Watheeq-Event', 'invoice.created');
        });
    }

    public function test_a_failed_response_is_recorded_without_throwing(): void
    {
        Http::fake(['example.test/*' => Http::response('boom', 500)]);
        $id = $this->webhooks->dispatch(1, 'invoice.created', ['invoice_id' => 8])[0];

        $this->assertFalse($this->webhooks->deliver($id));

        $row = DB::table('webhook_deliveries')->where('id', $id)->first();
        $this->assertSame('failed', $row->status);
        $this->assertSame(500, (int) $row->response_code);
        $this->assertSame('HTTP 500 delivery failed', $row->error);
    }

    public function test_a_delivered_event_is_never_sent_twice(): void
    {
        Http::fake(['example.test/*' => Http::response('', 200)]);
        $id = $this->webhooks->dispatch(1, 'invoice.created', [])[0];
        $this->webhooks->deliver($id);

        $this->assertFalse($this->webhooks->deliver($id));
        Http::assertSentCount(1);
    }

    public function test_retry_resends_failures_and_respects_the_attempt_budget(): void
    {
        Http::fake(['example.test/*' => Http::sequence()
            ->push('down', 503)
            ->push('', 200)]);
        $failed = $this->webhooks->dispatch(1, 'invoice.created', [])[0];
        $this->webhooks->deliver($failed);

        $sent = $this->webhooks->retryFailed(10);

        $this->assertSame(1, $sent);
        $this->assertSame('delivered', DB::table('webhook_deliveries')->where('id', $failed)->value('status'));

        DB::table('webhook_deliveries')->where('id', $failed)->update(['status' => 'failed', 'attempts' => WebhookService::MAX_ATTEMPTS]);
        $this->assertSame(0, $this->webhooks->retryFailed(10));
    }

    public function test_a_delivery_without_a_secret_is_recorded_as_failed(): void
    {
        DB::table('webhook_endpoints')->update(['secret' => '']);
        $id = $this->webhooks->dispatch(1, 'invoice.created', [])[0];

        $this->assertFalse($this->webhooks->deliver($id));
        $this->assertSame('missing signing secret', DB::table('webhook_deliveries')->where('id', $id)->value('error'));
    }
}
