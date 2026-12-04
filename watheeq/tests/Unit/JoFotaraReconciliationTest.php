<?php

namespace Tests\Unit;

use App\Services\JoFotaraService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * §04-04 / §04-05 / W-24 / GC-10 — a timed-out submission is never resent until
 * JoFotara has confirmed whether it holds the invoice.
 */
class JoFotaraReconciliationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('jofotara_client_id')->nullable();
            $t->string('jofotara_secret_key')->nullable();
            $t->string('jofotara_environment')->default('sandbox');
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('invoice_no')->nullable();
            $t->string('jofotara_status')->default('PENDING');
            $t->string('jofotara_uuid')->nullable();
            $t->text('jofotara_qr')->nullable();
            $t->text('jofotara_message')->nullable();
            $t->timestamp('jofotara_submitted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('jofotara_outbox', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('invoice_id');
            $t->string('status')->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamp('next_retry_at')->nullable();
            $t->timestamps();
        });

        DB::table('tenants')->insert(['id' => 1, 'name' => 'Test']);
    }

    private function invoice(string $status = 'CONNECTION_FAILED'): int
    {
        return DB::table('invoices')->insertGetId([
            'tenant_id' => 1,
            'invoice_no' => 'INV-1',
            'jofotara_status' => $status,
            'jofotara_uuid' => '11111111-2222-3333-4444-555555555555',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function configureCredentials(): void
    {
        DB::table('tenants')->where('id', 1)->update([
            'jofotara_client_id' => 'client',
            'jofotara_secret_key' => 'secret',
            'jofotara_environment' => 'sandbox',
        ]);
    }

    public function test_without_credentials_nothing_is_claimed_to_be_live(): void
    {
        $id = $this->invoice();

        $result = app(JoFotaraService::class)->fetchSubmissionStatus($id, 1);

        $this->assertSame('simulated', $result['outcome']);
        $this->assertSame('CONNECTION_FAILED', DB::table('invoices')->where('id', $id)->value('jofotara_status'));
    }

    public function test_a_confirmed_absence_upstream_makes_a_resend_safe(): void
    {
        $this->configureCredentials();
        $id = $this->invoice();
        Http::fake(['*' => Http::response([], 404)]);

        $result = app(JoFotaraService::class)->fetchSubmissionStatus($id, 1);

        $this->assertSame('not_found', $result['outcome']);
    }

    public function test_an_upstream_acceptance_is_recorded_on_the_invoice(): void
    {
        $this->configureCredentials();
        $id = $this->invoice();
        Http::fake(['*' => Http::response([
            'EINV_STATUS' => 'SUBMITTED',
            'EINV_INV_UUID' => '99999999-2222-3333-4444-555555555555',
            'EINV_QR' => 'qr-data',
        ], 200)]);

        $result = app(JoFotaraService::class)->fetchSubmissionStatus($id, 1);

        $this->assertSame('accepted', $result['outcome']);
        $this->assertSame('SUBMITTED', DB::table('invoices')->where('id', $id)->value('jofotara_status'));
    }

    public function test_an_unreachable_portal_stays_unknown_and_must_not_be_resent(): void
    {
        $this->configureCredentials();
        $id = $this->invoice();
        Http::fake(['*' => Http::response('gateway down', 503)]);

        $result = app(JoFotaraService::class)->fetchSubmissionStatus($id, 1);

        $this->assertSame('unknown', $result['outcome']);
        $this->assertFalse($result['success']);
    }

    public function test_an_unknown_uuid_is_never_queried(): void
    {
        $this->configureCredentials();
        $id = $this->invoice();
        DB::table('invoices')->where('id', $id)->update(['jofotara_uuid' => null]);
        Http::fake();

        $result = app(JoFotaraService::class)->fetchSubmissionStatus($id, 1);

        $this->assertSame('unknown', $result['outcome']);
        Http::assertNothingSent();
    }

    public function test_another_tenant_cannot_reconcile_the_invoice(): void
    {
        $id = $this->invoice();

        $result = app(JoFotaraService::class)->fetchSubmissionStatus($id, 2);

        $this->assertSame('not_found', $result['outcome']);
    }
}
