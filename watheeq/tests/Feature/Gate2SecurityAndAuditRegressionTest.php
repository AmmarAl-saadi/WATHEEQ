<?php

namespace Tests\Feature;

use App\Services\Accounting\AgingAndCreditService;
use App\Services\Accounting\PayrollService;
use App\Services\Accounting\PostingService;
use App\Services\Commercial\CustomerPortalService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Gate2SecurityAndAuditRegressionTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/gate2_regression_' . uniqid('', true) . '.sqlite');
        copy($src, $this->tempDb);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->tempDb);
        Config::set('database.connections.sqlite.busy_timeout', 5000);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement('PRAGMA busy_timeout = 5000');
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                $path = $this->tempDb ? ($this->tempDb . $suffix) : '';
                if ($path && file_exists($path)) {
                    @unlink($path);
                }
            }
            parent::tearDown();
        }
    }

    public function test_bank_transfer_invoice_stores_mysql_safe_enum_and_prints_bank_transfer(): void
    {
        $tenant = DB::table('tenants')->where('id', 1)->first();
        $contact = DB::table('contacts')->where('tenant_id', 1)->first();
        $product = DB::table('products')->where('tenant_id', 1)->first();

        $invoiceId = app(PostingService::class)->createInvoice($tenant, [
            'contact_id' => $contact->id,
            'type' => 'sale',
            'payment_method' => 'bank_transfer',
            'date' => date('Y-m-d'),
            'items' => [[
                'product_id' => $product->id,
                'name' => $product->name,
                'unit' => $product->unit ?? 'قطعة',
                'qty' => 1,
                'price' => 50.000,
            ]],
        ]);

        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertContains($inv->payment_method, ['cash', 'credit', 'cheque', 'card', 'mixed']);
        $this->assertSame('card', $inv->payment_method);
        $this->assertSame('bank_transfer', $inv->settlement_type);
        $this->assertSame('paid', $inv->status);

        // Immediate settlement reconciles in AgingAndCreditService
        $stmt = AgingAndCreditService::statementForContact(1, $contact);
        $hasImmediate = collect($stmt['rows'])->contains(fn ($r) => $r->type === 'immediate_settlement' && $r->ref === $inv->invoice_no);
        $this->assertTrue($hasImmediate);

        // Print template renders Bank transfer label (not Credit or Card)
        $res = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/invoices/' . $invoiceId . '/print');
        $res->assertOk();
        $res->assertSee('Bank transfer');
    }

    public function test_cross_tenant_invoice_voucher_and_portal_token_isolation(): void
    {
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other Tenant Gate2',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherUserId = DB::table('users')->insertGetId([
            'tenant_id' => $otherTenantId,
            'name' => 'Tenant B Admin',
            'email' => 'tenantb_gate2@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenant1Invoice = DB::table('invoices')->where('tenant_id', 1)->whereNull('reversed_at')->first();
        $tenant1Voucher = DB::table('vouchers')->where('tenant_id', 1)->whereNull('reversed_at')->first();
        $tenant1Contact = DB::table('contacts')->where('tenant_id', 1)->first();

        $this->assertNotNull($tenant1Invoice);
        $this->assertNotNull($tenant1Voucher);
        $this->assertNotNull($tenant1Contact);

        // Tenant B cannot reverse Tenant A's invoice or voucher
        $this->withSession(['active_user_id' => $otherUserId, 'active_tenant_id' => $otherTenantId])
            ->post('/invoices/' . $tenant1Invoice->id . '/reverse', ['reason' => 'Cross tenant attempt'])
            ->assertStatus(404);

        $this->withSession(['active_user_id' => $otherUserId, 'active_tenant_id' => $otherTenantId])
            ->post('/vouchers/' . $tenant1Voucher->id . '/reverse', ['reason' => 'Cross tenant attempt'])
            ->assertStatus(404);

        $this->assertNull(DB::table('invoices')->where('id', $tenant1Invoice->id)->value('reversed_at'));
        $this->assertNull(DB::table('vouchers')->where('id', $tenant1Voucher->id)->value('reversed_at'));

        // Tenant B cannot mint a customer portal token for Tenant A's customer
        $this->withSession(['active_user_id' => $otherUserId, 'active_tenant_id' => $otherTenantId])
            ->post('/customer-portal/tokens', ['customer_id' => $tenant1Contact->id, 'ttl_hours' => 24])
            ->assertStatus(404);

        // Single-use portal token consumes atomically once
        $rawToken = app(CustomerPortalService::class)->issuePortalToken(1, (int) $tenant1Contact->id);
        $first = app(CustomerPortalService::class)->consumePortalToken($rawToken);
        $second = app(CustomerPortalService::class)->consumePortalToken($rawToken);
        $this->assertNotNull($first);
        $this->assertNull($second);
    }

    public function test_hotel_folio_source_entry_endpoint_and_strict_integer_floor(): void
    {
        $session = ['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'ar'];

        // Non-integer floor is rejected (prevents MySQL strict 1366 crash)
        $this->withSession($session)
            ->post('/hotels/rooms', [
                'room_number' => 'G2-BAD-FLOOR',
                'room_type' => 'مفردة',
                'floor' => 'Ground',
                'nightly_rate' => 50.000,
            ])
            ->assertSessionHasErrors('floor');

        // Empty floor defaults cleanly to integer 1
        $this->withSession($session)
            ->post('/hotels/rooms', [
                'room_number' => 'G2-901',
                'room_type' => 'مفردة',
                'floor' => '',
                'nightly_rate' => 75.000,
            ])
            ->assertRedirect(route('erp.hotels'));

        $room = DB::table('hotel_rooms')->where('tenant_id', 1)->where('room_number', 'G2-901')->first();
        $this->assertNotNull($room);
        $this->assertSame(1, (int) $room->floor);

        // Create booking -> source-entry/hotel_booking/{id} returns 200 (not 422)
        $this->withSession($session)
            ->post('/hotels/bookings', [
                'room_id' => $room->id,
                'guest_name' => 'Gate2 Hotel Guest',
                'guest_phone' => '0790001122',
                'check_in' => date('Y-m-d'),
                'check_out' => date('Y-m-d', strtotime('+2 days')),
                'paid_amount' => 50.000,
            ])
            ->assertRedirect(route('erp.hotels'));

        $booking = DB::table('hotel_bookings')->where('tenant_id', 1)->where('room_id', $room->id)->orderByDesc('id')->first();
        $this->assertNotNull($booking);

        $entryRes = $this->withSession($session)
            ->getJson('/accounting/source-entry/hotel_booking/' . $booking->id);
        $entryRes->assertOk();
        $entryRes->assertJson(['found' => true]);
    }

    public function test_pos_credit_sale_does_not_inflate_shift_cash_or_double_count_zreport(): void
    {
        $session = ['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'];

        // Ensure a fresh open shift
        DB::table('invoices')->where('tenant_id', 1)->update(['created_at' => now()->subHours(2)]);
        DB::table('pos_shifts')->where('tenant_id', 1)->where('status', 'open')->update([
            'status' => 'closed',
            'closed_at' => now()->subMinutes(5),
        ]);

        $shiftId = DB::table('pos_shifts')->insertGetId([
            'tenant_id' => 1,
            'shift_no' => 'SHF-G2-TEST',
            'cashier_name' => 'Cashier G2',
            'opening_cash' => 100.000,
            'cash_sales' => 0.000,
            'card_sales' => 0.000,
            'expected_cash' => 100.000,
            'status' => 'open',
            'opened_at' => now()->subMinute(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = DB::table('products')->where('tenant_id', 1)->first();
        $this->assertNotNull($product);

        $this->withSession($session)
            ->post('/pos/checkout', [
                'payment_method' => 'credit',
                'items' => [[
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'unit' => $product->unit ?? 'piece',
                    'price' => 20.000,
                    'qty' => 1,
                ]],
            ])
            ->assertRedirect(route('erp.pos'));

        $shift = DB::table('pos_shifts')->where('id', $shiftId)->first();
        $this->assertEqualsWithDelta(0.0, (float) $shift->cash_sales, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $shift->card_sales, 0.001);
        $this->assertEqualsWithDelta(100.0, (float) $shift->expected_cash, 0.001);

        $zRes = $this->withSession($session)->get('/pos/shifts/' . $shiftId . '/zreport');
        $zRes->assertOk();
        $metrics = $zRes->viewData('shiftMetrics');
        $this->assertEqualsWithDelta((float) $metrics['grand_total'], (float) $metrics['total_sales'], 0.001);
    }

    public function test_frontend_blockers_accounts_payroll_print_options_and_procurement_redirect(): void
    {
        $session = ['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'];

        // Named & gated /procurement/three-way-matching alias
        $this->withSession($session)
            ->get('/procurement/three-way-matching')
            ->assertRedirect('/procurement/matching');

        // /accounts uses openJournalEntryModal (not undefined viewJournalEntryModal)
        $accountsHtml = $this->withSession($session)->get('/accounts')->assertOk()->getContent();
        $this->assertStringNotContainsString('viewJournalEntryModal', $accountsHtml);

        // /settings/print-options contains no hardcoded 1004829103 fallback
        $printOptHtml = $this->withSession($session)->get('/settings/print-options')->assertOk()->getContent();
        $this->assertStringNotContainsString("'1004829103'", $printOptHtml);

        // /hr/payroll hides unconfigured SSC banner when tenant rates are configured
        $this->withSession($session)
            ->post('/hr/payroll/rates', [
                'ssc_employee_rate' => 7.5,
                'ssc_employer_rate' => 14.25,
                'ssc_ceiling' => 3612.0,
                'income_tax_monthly_exemption' => 750.0,
            ])
            ->assertRedirect();
        $this->assertTrue(PayrollService::configured(1));
        $payrollHtml = $this->withSession($session)->get('/hr/payroll')->assertOk()->getContent();
        $this->assertStringNotContainsString('Payroll will not run until employee and employer SSC rates are entered.', $payrollHtml);
    }
}
