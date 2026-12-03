<?php

namespace Tests\Unit;

use App\Http\Middleware\EnforcePermission;
use App\Services\Accounting\ApprovalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DocumentLifecycleAndOutboxTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('role')->default('staff');
            $t->boolean('is_active')->default(true);
        });

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('وثيق');
            $t->string('tax_number')->nullable();
            $t->string('address')->nullable();
            $t->string('currency')->default('JOD');
            $t->decimal('tax_rate', 5, 2)->default(16);
            $t->string('jofotara_client_id')->nullable();
            $t->string('jofotara_secret_key')->nullable();
            $t->string('jofotara_environment')->default('sandbox');
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('invoice_no')->default('INV-1');
            $t->date('date')->nullable();
            $t->string('type')->default('sale');
            $t->string('payment_method')->default('cash');
            $t->string('contact_name')->nullable();
            $t->decimal('subtotal', 15, 3)->default(0);
            $t->decimal('tax_total', 15, 3)->default(0);
            $t->decimal('grand_total', 15, 3)->default(0);
            // Payment status — deliberately narrow, as in production.
            $t->string('status', 20)->default('unpaid');
            // Lifecycle status — the column approval must write to.
            $t->string('document_status', 20)->default('draft');
            $t->string('jofotara_uuid')->nullable();
            $t->string('jofotara_status')->nullable();
            $t->text('jofotara_qr')->nullable();
            $t->text('jofotara_message')->nullable();
            $t->timestamp('jofotara_submitted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id');
            $t->string('item_name')->default('بضاعة');
            $t->decimal('quantity', 15, 3)->default(1);
            $t->decimal('unit_price', 15, 3)->default(0);
            $t->decimal('tax', 15, 3)->default(0);
            $t->decimal('total', 15, 3)->default(0);
            $t->decimal('tax_rate', 5, 2)->nullable();
            $t->string('unit')->default('PCE');
        });

        Schema::create('approval_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('document_type');
            $t->unsignedBigInteger('document_id');
            $t->string('action');
            $t->unsignedBigInteger('actor_id');
            $t->string('material_hash')->nullable();
            $t->text('reason')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('jofotara_outbox', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('invoice_id');
            $t->string('status', 30)->default('pending');
            $t->unsignedInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamp('next_retry_at')->nullable();
            $t->timestamps();
        });
    }

    private function seedInvoice(array $tenantOverrides = []): int
    {
        DB::table('tenants')->insert(array_merge([
            'id' => 1,
            'name' => 'وثيق',
            'tax_number' => '1004829103',
            'currency' => 'JOD',
            'tax_rate' => 16,
        ], $tenantOverrides));

        $invoiceId = DB::table('invoices')->insertGetId([
            'tenant_id' => 1,
            'invoice_no' => 'INV-1',
            'date' => '2026-12-01',
            'subtotal' => 1000.000,
            'tax_total' => 160.000,
            'grand_total' => 1160.000,
            'status' => 'unpaid',
            'document_status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoice_items')->insert([
            'invoice_id' => $invoiceId,
            'item_name' => 'بضاعة',
            'quantity' => 1,
            'unit_price' => 1000,
            'tax' => 160,
            'total' => 1160,
            'tax_rate' => 16,
        ]);

        return $invoiceId;
    }

    private function queueOutbox(int $invoiceId): int
    {
        return DB::table('jofotara_outbox')->insertGetId([
            'tenant_id' => 1,
            'invoice_id' => $invoiceId,
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_approval_writes_lifecycle_status_and_leaves_payment_status_untouched(): void
    {
        $invoiceId = $this->seedInvoice();
        $fields = ['total' => 1160.0, 'customer_id' => 5];

        ApprovalService::submit(1, 'invoice', $invoiceId, 1, $fields);
        $this->assertSame('submitted', DB::table('invoices')->where('id', $invoiceId)->value('document_status'));

        ApprovalService::approve(1, 'invoice', $invoiceId, 2, $fields);

        $row = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertSame('approved', $row->document_status);
        // The payment status is a different concern and must not be overwritten.
        $this->assertSame('unpaid', $row->status);
    }

    public function test_outbox_marks_item_accepted_after_successful_submission(): void
    {
        $invoiceId = $this->seedInvoice();
        $outboxId = $this->queueOutbox($invoiceId);

        $this->artisan('jofotara:process-outbox')->assertExitCode(0);

        $row = DB::table('jofotara_outbox')->where('id', $outboxId)->first();
        $this->assertSame('accepted', $row->status);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertNull($row->next_retry_at);
    }

    public function test_accepted_item_is_never_resubmitted(): void
    {
        $invoiceId = $this->seedInvoice();
        $outboxId = $this->queueOutbox($invoiceId);

        $this->artisan('jofotara:process-outbox')->assertExitCode(0);
        $this->artisan('jofotara:process-outbox')->assertExitCode(0);

        $row = DB::table('jofotara_outbox')->where('id', $outboxId)->first();
        $this->assertSame('accepted', $row->status);
        $this->assertSame(1, (int) $row->attempts, 'A second run must not re-send an accepted item.');
    }

    public function test_transient_failure_is_retried_with_backoff_not_accepted(): void
    {
        $invoiceId = $this->seedInvoice([
            'jofotara_client_id' => 'client-1',
            'jofotara_secret_key' => 'secret-1',
        ]);
        $outboxId = $this->queueOutbox($invoiceId);

        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $this->artisan('jofotara:process-outbox')->assertExitCode(0);

        $row = DB::table('jofotara_outbox')->where('id', $outboxId)->first();
        $this->assertSame('retry_scheduled', $row->status);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertNotNull($row->next_retry_at);
    }

    public function test_permanent_rejection_is_terminal(): void
    {
        $invoiceId = $this->seedInvoice([
            'jofotara_client_id' => 'client-1',
            'jofotara_secret_key' => 'secret-1',
        ]);
        $outboxId = $this->queueOutbox($invoiceId);

        Http::fake(['*' => Http::response(['error' => 'invalid schema'], 400)]);

        $this->artisan('jofotara:process-outbox')->assertExitCode(0);

        $row = DB::table('jofotara_outbox')->where('id', $outboxId)->first();
        $this->assertSame('rejected', $row->status);
        $this->assertNull($row->next_retry_at);
    }

    public function test_permission_middleware_denies_when_tenant_context_is_missing(): void
    {
        DB::table('users')->insert(['id' => 1, 'name' => 'Admin', 'role' => 'admin', 'is_active' => true]);
        $this->useArraySession(['active_user_id' => 1]);

        $this->expectException(HttpException::class);

        (new EnforcePermission())->handle(Request::create('/crm'), fn () => response('ok'), 'crm.view');
    }

    public function test_permission_middleware_allows_admin_with_tenant_context(): void
    {
        DB::table('users')->insert(['id' => 1, 'name' => 'Admin', 'role' => 'admin', 'is_active' => true]);
        $this->useArraySession(['active_user_id' => 1, 'active_tenant_id' => 1]);

        $response = (new EnforcePermission())->handle(Request::create('/crm'), fn () => response('ok'), 'crm.view');

        $this->assertSame(200, $response->getStatusCode());
    }

    private function useArraySession(array $data = []): void
    {
        $store = new Store('testing', new ArraySessionHandler(120));
        $store->start();

        foreach ($data as $key => $value) {
            $store->put($key, $value);
        }

        $this->app->instance('session', $store);
        $this->app->instance('session.store', $store);
    }
}
