<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Module3PosRemediationTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/m3_pos_remediation_' . uniqid('', true) . '.sqlite');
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

    public function test_pos_checkout_applies_active_campaign_releases_table_and_updates_open_shift(): void
    {
        $tenantId = 1;
        $product = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where('quantity', '>=', 5)
            ->first();
        $this->assertNotNull($product, 'Expected seeded product with stock >= 5');

        $campaignId = DB::table('pos_campaigns')->insertGetId([
            'tenant_id' => $tenantId,
            'title' => 'M3_QA_CAMP_10',
            'type' => 'period_discount',
            'discount_rate' => 10.00,
            'points_multiplier' => 3,
            'start_date' => date('Y-m-d', strtotime('-1 day')),
            'end_date' => date('Y-m-d', strtotime('+7 days')),
            'status' => 'active',
            'notes' => 'Test active campaign',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tableId = DB::table('pos_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'table_number' => 'M3-T88',
            'section' => 'Main Hall',
            'capacity' => 4,
            'status' => 'occupied',
            'current_order_total' => 25.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Ensure an open shift exists
        $openShift = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
        if (!$openShift) {
            $openShiftId = DB::table('pos_shifts')->insertGetId([
                'tenant_id' => $tenantId,
                'shift_no' => 'SHF-M3-001',
                'cashier_name' => 'Test Cashier',
                'opening_cash' => 50.000,
                'cash_sales' => 0.000,
                'card_sales' => 0.000,
                'expected_cash' => 50.000,
                'actual_cash' => null,
                'difference' => 0.000,
                'opened_at' => now()->subHour(),
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $openShift = DB::table('pos_shifts')->where('id', $openShiftId)->first();
        }
        $initialCardSales = (float) $openShift->card_sales;

        // Verify /pos/tables renders ?table_id= link (not ?table=)
        $tablesPage = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
            ->get('/pos/tables')
            ->assertOk();
        $tablesPage->assertSee('table_id=' . $tableId);

        // Verify /pos loads active table banner, hidden table_id, active campaign, and dynamic category filter
        $posPage = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
            ->get('/pos?table_id=' . $tableId)
            ->assertOk();
        $posPage->assertSee('M3-T88');
        $posPage->assertSee('name="table_id" value="' . $tableId . '"', false);
        $posPage->assertSee('M3_QA_CAMP_10');
        if (!empty($product->category)) {
            $posPage->assertSee('value="' . e($product->category) . '"', false);
        }

        // Submit POS checkout with card & table_id
        $checkoutRes = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
            ->post('/pos/checkout', [
                'payment_method' => 'card',
                'campaign_id' => (string) $campaignId,
                'table_id' => $tableId,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'unit' => $product->unit ?? 'قطعة',
                        'qty' => 2,
                        'price' => 10.000,
                    ],
                ],
            ]);

        $checkoutRes->assertRedirect(route('erp.pos'));
        $checkoutRes->assertSessionHas('last_pos_invoice_id');
        $invoiceId = (int) session('last_pos_invoice_id');

        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertNotNull($invoice);
        // Gross 20.000, 10% discount = 2.000, net = 18.000
        $this->assertEqualsWithDelta(2.000, (float) $invoice->discount_total, 0.001);
        $this->assertEqualsWithDelta(18.000, (float) $invoice->subtotal, 0.001);

        $meta = json_decode((string) $invoice->custom_data, true);
        $this->assertIsArray($meta);
        $this->assertSame('pos', $meta['source'] ?? null);
        $this->assertSame('POS-01', $meta['terminal'] ?? null);
        $this->assertSame(1, $meta['cashier_user_id'] ?? null);
        $this->assertSame($campaignId, $meta['campaign_id'] ?? null);
        $this->assertSame(3, $meta['points_multiplier'] ?? null);
        $this->assertGreaterThan(0, (int) ($meta['loyalty_points_earned'] ?? 0));
        $this->assertSame($tableId, $meta['table_id'] ?? null);

        // Table must be released to available with 0 current_order_total
        $updatedTable = DB::table('pos_tables')->where('id', $tableId)->first();
        $this->assertSame('available', $updatedTable->status);
        $this->assertEqualsWithDelta(0.000, (float) $updatedTable->current_order_total, 0.001);

        // Open shift card_sales updated live
        $updatedShift = DB::table('pos_shifts')->where('id', $openShift->id)->first();
        $this->assertEqualsWithDelta($initialCardSales + (float) $invoice->grand_total, (float) $updatedShift->card_sales, 0.001);
    }

    public function test_camera_scanner_modal_and_js_state_guards_are_safe(): void
    {
        $posHtml = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/pos')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('function closeCameraScannerModal()', $posHtml);
        $this->assertStringContainsString("modal.classList.add('hidden')", $posHtml);
        $this->assertStringContainsString("WatheeqScanner.stopCamera('cameraVideo')", $posHtml);
        $this->assertStringContainsString('finally {', $posHtml);

        $scannerJs = file_get_contents(public_path('js/watheeq-scanner.js'));
        $this->assertIsString($scannerJs);
        $this->assertStringContainsString('typeof instance.getState', $scannerJs);
        $this->assertStringContainsString('state === 2 || state === 3', $scannerJs);
        $this->assertStringContainsString('stopHtml5QrCodeInstance()', $scannerJs);
    }

    public function test_z_report_and_pos_shifts_render_zero_cash_and_isolate_tenants(): void
    {
        $tenantId = 1;
        // Close any existing open shift so we control test shift state cleanly
        DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->update([
            'status' => 'closed',
            'closed_at' => now()->subHours(2),
            'actual_cash' => 100.000,
            'difference' => 0.000,
        ]);

        $zeroShiftId = DB::table('pos_shifts')->insertGetId([
            'tenant_id' => $tenantId,
            'shift_no' => 'SHF-ZERO-001',
            'cashier_name' => 'Zero Drawer Cashier',
            'opening_cash' => 0.000,
            'cash_sales' => 0.000,
            'card_sales' => 25.500,
            'expected_cash' => 0.000,
            'actual_cash' => 0.000,
            'difference' => 0.000,
            'opened_at' => now()->subHour(),
            'closed_at' => now()->subMinutes(10),
            'status' => 'closed',
            'notes' => 'Exact zero cash handover',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Shifts listing must show 0.000 (not '-') and link to dedicated Z-Report
        $shiftsRes = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
            ->get('/pos/shifts')
            ->assertOk();
        $shiftsHtml = $shiftsRes->getContent();
        $this->assertStringContainsString('/pos/shifts/' . $zeroShiftId . '/zreport', $shiftsHtml);
        $this->assertStringContainsString("watheeqPrint('printableA4Area', 'a4')", $shiftsHtml);
        $shiftsRes->assertSee('0.000');
        $shiftsRes->assertSee('SHF-ZERO-001');

        // Dedicated Z-Report page (EN & AR)
        $zEn = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
            ->get('/pos/shifts/' . $zeroShiftId . '/zreport')
            ->assertOk();
        $zEnHtml = $zEn->getContent();
        $this->assertStringContainsString('id="printableZReportA4"', $zEnHtml);
        $this->assertStringContainsString('id="printableZReportThermal"', $zEnHtml);
        $this->assertStringContainsString("watheeqPrint('printableZReportA4', 'a4')", $zEnHtml);
        $this->assertStringContainsString("watheeqPrint('printableZReportThermal', 'thermal')", $zEnHtml);
        $this->assertStringContainsString('/pos/shifts', $zEnHtml);
        $zEn->assertSee('SHF-ZERO-001');
        $zEn->assertSee('Zero Drawer Cashier');
        $zEn->assertSee('25.500');
        $zEn->assertSee('0.000');
        $zEn->assertSee('Exact zero cash handover');

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'ar'])
            ->get('/pos/shifts/' . $zeroShiftId . '/zreport')
            ->assertOk()
            ->assertSee('dir="rtl"', false);

        // Cross-tenant isolation: another tenant's shift must 404
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Other POS Co',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherShiftId = DB::table('pos_shifts')->insertGetId([
            'tenant_id' => $otherTenantId,
            'shift_no' => 'SHF-OTHER-999',
            'cashier_name' => 'Other Cashier',
            'opening_cash' => 10.000,
            'cash_sales' => 0.000,
            'card_sales' => 0.000,
            'expected_cash' => 10.000,
            'actual_cash' => 10.000,
            'difference' => 0.000,
            'opened_at' => now()->subHour(),
            'closed_at' => now(),
            'status' => 'closed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
            ->get('/pos/shifts/' . $otherShiftId . '/zreport')
            ->assertStatus(404);
    }

    public function test_pos_reports_shows_real_cashier_terminal_print_links_dynamic_tax_and_analytics(): void
    {
        $tenantId = 1;
        DB::table('tenants')->where('id', $tenantId)->update(['tax_rate' => 8]);

        $otherCashierId = DB::table('users')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Issuing Cashier Sara',
            'username' => 'sara_pos_' . uniqid(),
            'email' => 'sara_pos_' . uniqid() . '@example.com',
            'password' => bcrypt('Pass1234!'),
            'role' => 'cashier',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invId = DB::table('invoices')->insertGetId([
            'tenant_id' => $tenantId,
            'invoice_no' => 'INV-2026-999001',
            'type' => 'sale',
            'contact_name' => 'Walk-In POS',
            'date' => date('Y-m-d'),
            'status' => 'paid',
            'payment_method' => 'card',
            'subtotal' => 100.000,
            'tax_total' => 8.000,
            'discount_total' => 0.000,
            'grand_total' => 108.000,
            'notes' => 'POS fast sale',
            'custom_data' => json_encode([
                'source' => 'pos',
                'terminal' => 'POS-02',
                'cashier_user_id' => $otherCashierId,
                'cashier_name' => 'Issuing Cashier Sara',
                'loyalty_points_earned' => 216,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Logged in as user #1 (Admin), NOT Sara, to verify Cashier column shows Sara (issuing cashier)
        $rep = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
            ->get('/pos/reports')
            ->assertOk();
        $html = $rep->getContent();

        $rep->assertSee('INV-2026-999001');
        $rep->assertSee('POS-02');
        $rep->assertSee('Issuing Cashier Sara');
        $rep->assertSee('(8%)');
        $this->assertStringContainsString('/invoices/' . $invId . '/print', $html);
        $this->assertStringContainsString('format=thermal', $html);

        // Exercise analytical report modes from POS Hub
        foreach (['item_totals', 'invoice_times', 'pending_tables', 'cash_drawer', 'staff_times', 'monthly_sales', 'points_earned', 'credit_cards'] as $type) {
            $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'en'])
                ->get('/pos/reports?report=' . $type)
                ->assertOk();
        }
    }

    public function test_pos_hub_reflects_real_shift_status_and_distinct_report_links(): void
    {
        $tenantId = 1;
        // 1. All shifts closed -> Hub must show Closed, not Open
        DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->update([
            'status' => 'closed',
            'closed_at' => now(),
            'actual_cash' => 50.000,
            'difference' => 0.000,
        ]);

        $closedHub = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'ar'])
            ->get('/pos/hub')
            ->assertOk();
        $closedHub->assertSee('مغلقة');
        $closedHubHtml = $closedHub->getContent();
        $this->assertStringContainsString('report=item_totals', $closedHubHtml);
        $this->assertStringContainsString('report=credit_cards', $closedHubHtml);
        $this->assertStringContainsString('/currencies', $closedHubHtml);
        $this->assertStringContainsString('/pos/options', $closedHubHtml);

        // 2. Open a shift -> Hub must show Open + shift_no
        DB::table('pos_shifts')->insert([
            'tenant_id' => $tenantId,
            'shift_no' => 'SHF-HUB-OPEN-1',
            'cashier_name' => 'Hub Cashier',
            'opening_cash' => 50.000,
            'cash_sales' => 0.000,
            'card_sales' => 0.000,
            'expected_cash' => 50.000,
            'actual_cash' => null,
            'difference' => 0.000,
            'opened_at' => now(),
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $openHub = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => $tenantId, 'locale' => 'ar'])
            ->get('/pos/hub')
            ->assertOk();
        $openHub->assertSee('مفتوحة');
        $openHub->assertSee('SHF-HUB-OPEN-1');
    }
}
