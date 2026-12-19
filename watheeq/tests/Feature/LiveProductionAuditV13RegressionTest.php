<?php

namespace Tests\Feature;

use App\Services\Accounting\FinancialStatementService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\TaxDeclarationService;
use App\Services\JoFotaraService;
use App\Services\Platform\InsightService;
use App\Services\Platform\PrintTemplateService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Permanent v13.0 regression suite verifying all P0/P1/P2 fixes discovered
 * during the live production Chrome QA & UI/UX audit.
 */
class LiveProductionAuditV13RegressionTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/v13_live_audit_' . uniqid() . '.sqlite');
        copy($src, $this->tempDb);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->tempDb]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        @unlink($this->tempDb);
        parent::tearDown();
    }

    private function actAsAdmin(): self
    {
        return $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'ar']);
    }

    public function test_guest_locale_switch_works_for_login_and_register(): void
    {
        $res = $this->from('/login')->get('/locale/en');
        $res->assertRedirect('/login');
        $res->assertSessionHas('locale', 'en');

        $loginHtml = $this->withSession(['locale' => 'en'])->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('/locale/ar', $loginHtml);

        $regHtml = $this->withSession(['locale' => 'en'])->get('/register')->assertOk()->getContent();
        $this->assertStringContainsString('/locale/ar', $regHtml);
        $this->assertStringNotContainsString('placeholder="1004829103"', $regHtml);
    }

    public function test_reversed_invoices_are_excluded_from_taxes_sales_profit_insights_and_ai(): void
    {
        $tenant = DB::table('tenants')->where('id', 1)->first();
        $posting = app(PostingService::class);

        $custId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'C-V13-1',
            'name' => 'V13 Test Customer',
            'type' => 'customer',
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $beforeDecl = (new TaxDeclarationService())->build(1, '2026-01-01', '2026-12-31');
        $beforeInsights = collect((new InsightService())->insights(1))->firstWhere('key', 'sales_trend');

        // Create and reverse a 1,000 + 160 = 1,160 JOD sale invoice
        $revInvId = $posting->createInvoice($tenant, [
            'type' => 'sale',
            'date' => date('Y-m-d'),
            'contact_id' => $custId,
            'contact_name' => 'V13 Test Customer',
            'payment_method' => 'credit',
            'items' => [
                ['name' => 'V13 Reversed Item', 'qty' => 1, 'price' => 1000.000, 'tax_rate' => 16],
            ],
        ]);
        $posting->reverseInvoice($revInvId, 'QA v13 reversal verification', 'QA');

        // TaxDeclarationService MUST NOT change after a reversed invoice
        $afterDecl = (new TaxDeclarationService())->build(1, '2026-01-01', '2026-12-31');
        $this->assertEqualsWithDelta((float) $beforeDecl['output_tax'], (float) $afterDecl['output_tax'], 0.001);

        // InsightService MUST NOT inflate sales_trend after a reversed invoice
        $afterInsights = collect((new InsightService())->insights(1))->firstWhere('key', 'sales_trend');
        $this->assertEqualsWithDelta((float) ($beforeInsights['value'] ?? 0), (float) ($afterInsights['value'] ?? 0), 0.001);

        // /reports/sales-profit must exclude the reversed invoice
        $revNo = DB::table('invoices')->where('id', $revInvId)->value('invoice_no');
        $this->actAsAdmin()->get('/reports/sales-profit')
            ->assertOk()
            ->assertDontSee((string) $revNo);

        // /ai/assistant must render cleanly with zero Section 16 leak
        $this->actAsAdmin()->get('/ai/assistant')
            ->assertOk()
            ->assertDontSee('Section 16');
    }

    public function test_opening_capital_cash_flow_is_classified_under_financing(): void
    {
        $cashId = DB::table('accounts')->where('tenant_id', 1)->where('code', '101')->value('id');
        $capId = DB::table('accounts')->where('tenant_id', 1)->where('code', '301')->value('id');

        $jeId = DB::table('journal_entries')->insertGetId([
            'tenant_id' => 1,
            'entry_no' => 'JV-OPEN-V13',
            'date' => '2027-01-01',
            'narration' => 'Opening Capital',
            'total_debit' => 25000,
            'total_credit' => 25000,
            'status' => 'posted',
            'source_type' => 'opening',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('journal_entry_lines')->insert([
            ['journal_entry_id' => $jeId, 'account_id' => $cashId, 'debit' => 25000, 'credit' => 0, 'description' => 'Cash', 'created_at' => now(), 'updated_at' => now()],
            ['journal_entry_id' => $jeId, 'account_id' => $capId, 'debit' => 0, 'credit' => 25000, 'description' => 'Capital', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $cf = (new FinancialStatementService())->cashFlow(1, '2027-01-01', '2027-12-31');
        $this->assertEqualsWithDelta(25000.0, (float) $cf['totals']['financing'], 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $cf['totals']['operating'], 0.001);
    }

    public function test_jofotara_qr_is_offline_svg_and_print_template_sanitizes_legacy_header(): void
    {
        $tenant = DB::table('tenants')->where('id', 1)->first();

        $qr = (new JoFotaraService())->generateQrDataUri(
            $tenant,
            (object) ['created_at' => now()->toDateTimeString(), 'grand_total' => 116.0, 'tax_total' => 16.0],
            '00000000-0000-4000-8000-000000000001'
        );
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qr);
        $this->assertStringNotContainsString('api.qrserver.com', $qr);

        DB::table('print_templates')->updateOrInsert(
            ['document_type' => 'sales_invoice'],
            [
                'document_name_ar' => 'فاتورة مبيعات',
                'header_html' => 'شركة الوثيق لأنظمة المحاسبة - الترويسة المعتمدة',
                'header_color' => '#1F2E4A',
                'header_fields' => json_encode(['company_logo' => 1]),
                'content_fields' => json_encode([]),
                'footer_fields' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $tpl = PrintTemplateService::forDocument('sales_invoice');
        $this->assertSame('[COMPANY_NAME]', $tpl->header_html);
    }

    public function test_price_adjustment_updates_product_sale_prices(): void
    {
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => 1,
            'code' => 'PRD-ADJ-V13',
            'name' => 'Adjustable Item V13',
            'category' => 'إلكترونيات',
            'unit' => 'قطعة',
            'cost_price' => 50.000,
            'sale_price' => 100.000,
            'quantity' => 5,
            'min_quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actAsAdmin()
            ->post('/inventory/price-adjustment', [
                'voucher_no' => 'PRC-ADJ-9999',
                'from_date' => date('Y-m-d'),
                'to_date' => date('Y-m-d', strtotime('+30 days')),
                'product_id' => $prodId,
                'price_target' => 'sale_price',
                'adjustment_mode' => 'percent_increase',
                'adjustment_value' => 10,
                'notes' => '10% uplift',
            ])
            ->assertRedirect(route('erp.price_adjustment.editor'));

        $updatedPrice = (float) DB::table('products')->where('id', $prodId)->value('sale_price');
        $this->assertEqualsWithDelta(110.0, $updatedPrice, 0.001);
    }

    public function test_key_production_screens_have_no_js_crashes_autofill_leaks_or_competitor_brands(): void
    {
        $invEditor = $this->actAsAdmin()->get('/invoices/create-editor')->assertOk()->getContent();
        $this->assertStringContainsString('function openAttachmentsModal()', $invEditor);
        $this->assertStringNotContainsString('16.000000%', $invEditor);
        $this->assertStringNotContainsString('حساباتي', $invEditor);

        $payEditor = $this->actAsAdmin()->get('/vouchers/payment-editor')->assertOk()->getContent();
        $this->assertStringNotContainsString('ILS - شيكل', $payEditor);
        $this->assertStringContainsString('BASE_PAY_CURRENCY', $payEditor);

        $jofotara = $this->actAsAdmin()->get('/jofotara')->assertOk()->getContent();
        $this->assertStringContainsString('autocomplete="off"', $jofotara);
        $this->assertStringContainsString('autocomplete="new-password"', $jofotara);

        $hr = $this->actAsAdmin()->get('/hr')->assertOk()->getContent();
        $this->assertStringNotContainsString('حساباتي', $hr);

        $pos = $this->actAsAdmin()->get('/pos')->assertOk()->getContent();
        $this->assertStringNotContainsString('api.qrserver.com', $pos);
        $this->assertStringNotContainsString('م. العلي', $pos);

        // English approvals page must translate modules & hide HostGator brand
        $approvalsEn = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/platform/approvals')->assertOk()->getContent();
        $this->assertStringContainsString('Accounting, Finance, Invoicing &amp; Tax', $approvalsEn);
        $this->assertStringNotContainsString('HostGator', $approvalsEn);
        $this->assertStringNotContainsString('5 Used', $approvalsEn);
    }

    public function test_v13_1_pos_campaigns_scheduled_badge_and_active_today_kpi_consistency(): void
    {
        DB::table('pos_campaigns')->where('tenant_id', 1)->delete();

        DB::table('pos_campaigns')->insert([
            [
                'tenant_id' => 1,
                'title' => 'Active Today Campaign',
                'type' => 'general',
                'discount_rate' => 10,
                'points_multiplier' => 2,
                'start_date' => date('Y-m-d', strtotime('-5 days')),
                'end_date' => date('Y-m-d', strtotime('+10 days')),
                'status' => 'active',
                'notes' => 'Live now',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => 1,
                'title' => 'Expired Past Campaign',
                'type' => 'general',
                'discount_rate' => 15,
                'points_multiplier' => 1,
                'start_date' => date('Y-m-d', strtotime('-30 days')),
                'end_date' => date('Y-m-d', strtotime('-5 days')),
                'status' => 'active',
                'notes' => 'Ended',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => 1,
                'title' => 'Future Scheduled Campaign',
                'type' => 'general',
                'discount_rate' => 20,
                'points_multiplier' => 2,
                'start_date' => date('Y-m-d', strtotime('+7 days')),
                'end_date' => date('Y-m-d', strtotime('+25 days')),
                'status' => 'scheduled',
                'notes' => 'Upcoming',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $campaignsRes = $this->actAsAdmin()->get('/pos/campaigns')->assertOk();
        $campaignsRes->assertViewHas('activeCount', 1);
        $html = $campaignsRes->getContent();
        $this->assertStringContainsString('سارية ونشطة', $html);
        $this->assertStringContainsString('مجدولة / قادمة', $html);
        $this->assertStringContainsString('منتهية', $html);

        $this->actAsAdmin()->get('/pos/hub')->assertOk()->assertViewHas('campaignsCount', 1);
    }

    public function test_v13_1_taxes_kpi_uses_three_decimal_jod_precision(): void
    {
        $res = $this->actAsAdmin()->get('/taxes')->assertOk();
        $netTaxPayable = (float) $res->viewData('netTaxPayable');
        $expected3Dec = number_format(abs($netTaxPayable), 3);

        $html = $res->getContent();
        $this->assertStringContainsString($expected3Dec, $html);
        $this->assertStringNotContainsString('>0.00</td>', $html);
    }

    public function test_v13_1_hr_kpi_reconciles_with_active_table_rows_and_payslip(): void
    {
        // Ensure Jordan SSC 7.5% / 14.25% rule is active for Tenant 1
        if (!\App\Services\Accounting\PayrollRules::configuredFor(1, date('Y-m'))) {
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => 1, 'key' => 'ssc_employee_rate'],
                ['value' => '7.5', 'created_at' => now(), 'updated_at' => now()]
            );
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => 1, 'key' => 'ssc_employer_rate'],
                ['value' => '14.25', 'created_at' => now(), 'updated_at' => now()]
            );
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => 1, 'key' => 'ssc_ceiling'],
                ['value' => '3000', 'created_at' => now(), 'updated_at' => now()]
            );
        }

        $res = $this->actAsAdmin()->get('/hr')->assertOk();
        $totalPayroll = (float) $res->viewData('totalPayroll');
        $payrollByEmployee = (array) $res->viewData('payrollByEmployee');

        $this->assertNotEmpty($payrollByEmployee);
        $sumActiveRowsNet = round(array_sum(array_map(fn ($l) => (float) $l['net'], $payrollByEmployee)), 3);
        $this->assertEqualsWithDelta($totalPayroll, $sumActiveRowsNet, 0.001);

        $html = $res->getContent();
        foreach ($payrollByEmployee as $empId => $line) {
            $this->assertStringContainsString(number_format((float) $line['net'], 3), $html);
            $this->assertStringContainsString(number_format((float) $line['ssc_employee'], 3), $html);

            // Printed payslip must also use the exact same SSC & Net formula
            $payslipRes = $this->actAsAdmin()->get("/hr/payslip/{$empId}")->assertOk();
            $this->assertEqualsWithDelta((float) $line['ssc_employee'], (float) $payslipRes->viewData('empSsc'), 0.001);
            $this->assertEqualsWithDelta((float) $line['net'], (float) $payslipRes->viewData('netPay'), 0.001);
        }
    }

    public function test_v13_1_journal_editor_shows_neutral_empty_state_badge(): void
    {
        $arHtml = $this->actAsAdmin()->get('/journals/create-editor')->assertOk()->getContent();
        $this->assertStringContainsString('أدخل مبالغ القيد', $arHtml);
        $this->assertStringContainsString('const isEmpty =', $arHtml);
        $this->assertStringNotContainsString('bg-rose-500 text-white font-bold rounded text-[11px]', $arHtml);

        $enHtml = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/journals/create-editor')->assertOk()->getContent();
        $this->assertStringContainsString('Enter journal amounts', $enHtml);
    }

    public function test_v13_2_strict_tenant_isolation_no_cross_tenant_switch_and_pending_signup_bell_alert(): void
    {
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'شركة معزولة تماماً',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'pending',
            'subscribed_modules' => json_encode(['accounting']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Even Platform Admin CANNOT switch into another company's workspace or impersonate its users
        $this->actAsAdmin()
            ->get("/tenants/switch/{$t2Id}")
            ->assertRedirect(route('erp.dashboard'))
            ->assertSessionHas('error');
        $this->assertEquals(1, (int) session('active_tenant_id', 1));

        $t2UserId = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'Other Company Owner',
            'username' => 'otherowner_' . uniqid(),
            'email' => 'other_' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actAsAdmin()->get("/users/switch/{$t2UserId}")->assertStatus(403);

        // Header must NOT show cross-tenant company switcher or other-company users, and bell MUST show important pending signup alert
        $html = $this->actAsAdmin()->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('tenantSwitchMenu', $html);
        $this->assertStringNotContainsString('Other Company Owner', $html);
        $this->assertStringContainsString('طلبات تسجيل شركات جديدة', $html);
        $this->assertStringContainsString('هام', $html);
    }
}
