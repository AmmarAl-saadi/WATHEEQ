<?php

namespace Tests\Feature;

use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Module1AccountingRemediationTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/m1_accounting_remediation_' . uniqid() . '.sqlite');
        copy($src, $this->tempDb);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->tempDb]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'watheeq_locale' => 'ar']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        @unlink($this->tempDb);
        parent::tearDown();
    }

    public function test_acc01_reports_cheques_returns_200_with_real_filtered_data_and_tenant_isolation(): void
    {
        if (!DB::table('voucher_cheques')->where('cheque_no', 'CHQ-13124')->exists()) {
            $vId = DB::table('vouchers')->where('tenant_id', 1)->value('id');
            if ($vId) {
                DB::table('voucher_cheques')->insert([
                    'voucher_id' => $vId,
                    'cheque_no' => 'CHQ-13124',
                    'bank_name' => 'البنك العربي',
                    'due_date' => date('Y-m-d', strtotime('+15 days')),
                    'amount' => 150.000,
                    'amount_base' => 150.000,
                    'status' => 'under_collection',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $res = $this->get('/reports/cheques');
        $res->assertOk();
        $res->assertSee('CHQ-88201');
        $res->assertSee('CHQ-13124');
        $res->assertDontSee('عميل تجاري');
        $res->assertDontSee('دفعة فاتورة');

        $filtered = $this->get('/reports/cheques?type=issued&status=cleared');
        $filtered->assertOk();
        $filtered->assertSee('CHQ-55102');
        $filtered->assertDontSee('CHQ-88201');

        // Tenant #2 must not see Tenant #1 cheques
        $t2Id = (int) DB::table('tenants')->insertGetId([
            'name' => 'شركة معزولة 2', 'currency' => 'JOD', 'tax_rate' => 16,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u2Id = (int) DB::table('users')->insertGetId([
            'tenant_id' => $t2Id, 'name' => 'T2 Admin', 'username' => 't2_' . uniqid(),
            'email' => 't2_' . uniqid() . '@test.local', 'password' => Hash::make('Secret123!'),
            'role' => 'admin', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $resT2 = $this->flushSession()
            ->withSession(['active_user_id' => $u2Id, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar'])
            ->get('/reports/cheques');
        $resT2->assertOk();
        $resT2->assertDontSee('CHQ-88201');
        $resT2->assertDontSee('CHQ-13124');
    }

    public function test_acc02_reports_customer_statement_uses_real_data_with_3_decimals(): void
    {
        $blank = $this->get('/reports/customer-statement');
        $blank->assertOk();
        $blank->assertDontSee('RCT-2026-088');
        $blank->assertDontSee('1,500.00');
        $blank->assertSee('0.000');

        // CUST-102 has INV-2026-002 (1,597.200) - RV-2026-002 (1,000.000) = 597.200
        $cust2 = $this->get('/reports/customer-statement?contact_id=2&from=2026-01-01&to=2026-12-31&include_opening=1&show_invoices=1&show_vouchers=1');
        $cust2->assertOk();
        $cust2->assertSee('INV-2026-002');
        $cust2->assertSee('RV-2026-002');
        $cust2->assertSee('597.200');
    }

    public function test_acc03_four_way_customer_balance_reconciliation_and_purchase_bill_classification(): void
    {
        // 1. Seeded CUST-101: excludes reversed invoices and classifies purchase bills as Credit (-)
        $purchaseBill = DB::table('invoices')->where('tenant_id', 1)->where('contact_id', 1)->where('type', 'purchase')->whereNull('reversed_at')->first();
        if (!$purchaseBill) {
            $product = DB::table('products')->where('tenant_id', 1)->first();
            $billId = app(PostingService::class)->createInvoice(
                DB::table('tenants')->where('id', 1)->first(),
                [
                    'contact_id' => 1, 'type' => 'purchase', 'payment_method' => 'credit',
                    'date' => date('Y-m-d'), 'items' => [
                        ['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 250.000],
                    ],
                ]
            );
            $purchaseBill = DB::table('invoices')->where('id', $billId)->first();
        }
        $stmt1 = $this->get('/contacts/1/statement');
        $stmt1->assertOk();
        $stmt1->assertSee($purchaseBill->invoice_no);
        $stmt1->assertSee('فاتورة مشتريات');

        // 2. Seeded CUST-102 aging deducts RV-2026-002 (1,000.000) from INV-2026-002 (1,597.200) => 597.200
        $aging = $this->get('/reports/aging?type=customer');
        $aging->assertOk();
        $aging->assertSee('597.200');
        $aging->assertDontSee('1,597.200');

        // 3. Clean fresh customer lifecycle reconciles across all 4 surfaces
        $posting = app(PostingService::class);
        $tenant = DB::table('tenants')->where('id', 1)->first();
        $product = DB::table('products')->where('tenant_id', 1)->first();
        DB::table('products')->where('id', $product->id)->update(['quantity' => 500]);

        $freshCustId = (int) DB::table('contacts')->insertGetId([
            'tenant_id' => 1, 'code' => 'CUST-RECON', 'name' => 'عميل مطابقة رباعية',
            'type' => 'customer', 'phone' => '0790001122', 'credit_limit' => 50000,
            'balance' => 0.000, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Credit sale: 500.000 net + 80.000 tax = 580.000
        $posting->createInvoice($tenant, [
            'contact_id' => $freshCustId, 'type' => 'sale', 'payment_method' => 'credit',
            'date' => date('Y-m-d'), 'items' => [
                ['product_id' => $product->id, 'name' => $product->name, 'qty' => 5, 'price' => 100.000, 'tax_rate' => 16],
            ],
        ]);
        // Immediate cash sale: 116.000 (self-settled, should not add open receivable)
        $posting->createInvoice($tenant, [
            'contact_id' => $freshCustId, 'type' => 'sale', 'payment_method' => 'cash',
            'date' => date('Y-m-d'), 'items' => [
                ['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 100.000, 'tax_rate' => 16],
            ],
        ]);
        // Credit purchase bill from same customer: 100.000 net + 16.000 tax = 116.000 (reduces net AR)
        $posting->createInvoice($tenant, [
            'contact_id' => $freshCustId, 'type' => 'purchase', 'payment_method' => 'credit',
            'date' => date('Y-m-d'), 'items' => [
                ['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 100.000, 'tax_rate' => 16],
            ],
        ]);
        // Receipt voucher: 200.000 (reduces net AR)
        $posting->createVoucher($tenant, [
            'type' => 'receipt', 'contact_id' => $freshCustId, 'contact_name' => 'عميل مطابقة رباعية',
            'amount' => 200.000, 'payment_type' => 'cash', 'statement' => 'دفعة مطابقة', 'date' => date('Y-m-d'),
        ]);

        // Expected net balance: 580.000 - 116.000 - 200.000 = 264.000
        $expectedBal = 264.000;
        $storedBal = (float) DB::table('contacts')->where('id', $freshCustId)->value('balance');
        $this->assertEqualsWithDelta($expectedBal, $storedBal, 0.0005);

        $this->get("/contacts/{$freshCustId}/statement")->assertOk()->assertSee('264.000');
        $this->get("/reports/customer-statement?contact_id={$freshCustId}&from=" . date('Y-01-01') . '&to=' . date('Y-m-d') . '&include_opening=1&show_invoices=1&show_vouchers=1')
            ->assertOk()->assertSee('264.000');
        $this->get('/reports/aging?type=customer')->assertOk()->assertSee('264.000');
        $this->get('/invoices/create-editor')->assertOk()->assertSee('264.000');
    }

    public function test_acc04_coa_rejects_duplicate_account_code_per_tenant(): void
    {
        $countBefore = DB::table('accounts')->where('tenant_id', 1)->where('code', '101')->count();
        $res = $this->post('/accounts', [
            'code' => '101',
            'name' => 'حساب مكرر اختبار',
            'type' => 'asset',
            'balance' => 0,
        ]);
        $res->assertSessionHasErrors('code');
        $this->assertSame($countBefore, DB::table('accounts')->where('tenant_id', 1)->where('code', '101')->count());

        // Another tenant MAY use code '101'
        $t2Id = (int) DB::table('tenants')->insertGetId([
            'name' => 'منشأة أخرى COA', 'currency' => 'JOD', 'tax_rate' => 16,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u2Id = (int) DB::table('users')->insertGetId([
            'tenant_id' => $t2Id, 'name' => 'T2 COA', 'username' => 't2coa_' . uniqid(),
            'email' => 't2coa_' . uniqid() . '@test.local', 'password' => Hash::make('Secret123!'),
            'role' => 'admin', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $res2 = $this->flushSession()
            ->withSession(['active_user_id' => $u2Id, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar'])
            ->post('/accounts', ['code' => '101', 'name' => 'صندوق 2', 'type' => 'asset']);
        $res2->assertRedirect();
        $res2->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('accounts')->where('tenant_id', $t2Id)->where('code', '101')->exists());
    }

    public function test_acc05_taxes_page_shows_real_jofotara_status_real_customers_and_no_hardcoded_tin(): void
    {
        $res = $this->get('/taxes');
        $res->assertOk();
        $res->assertSee('بانتظار الإرسال (PENDING)');
        $res->assertSee('شركة الأفق للاستشارات الهندسية');
        $res->assertDontSee('عميل تجاري نقدي');
        $res->assertDontSee('معتمدة ضريبياً');

        // A tenant with null tax_number / commercial_register must NOT see fallback '1004829103' / 'CR-29381'
        $t2Id = (int) DB::table('tenants')->insertGetId([
            'name' => 'شركة بلا رقم ضريبي', 'currency' => 'JOD', 'tax_rate' => 16,
            'tax_number' => null, 'commercial_register' => null, 'commercial_record' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $u2Id = (int) DB::table('users')->insertGetId([
            'tenant_id' => $t2Id, 'name' => 'T2 Tax', 'username' => 't2tax_' . uniqid(),
            'email' => 't2tax_' . uniqid() . '@test.local', 'password' => Hash::make('Secret123!'),
            'role' => 'admin', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $resT2 = $this->withSession(['active_user_id' => $u2Id, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar'])
            ->get('/taxes');
        $resT2->assertOk();
        $resT2->assertDontSee('1004829103');
        $resT2->assertDontSee('CR-29381');
    }

    public function test_acc06_invoice_reversal_status_payment_method_and_print_labels(): void
    {
        // Ensure at least one reversed invoice exists, then verify reversed badge
        $product = DB::table('products')->where('tenant_id', 1)->first();
        $this->post('/invoices', [
            'contact_id' => 1,
            'type' => 'sale',
            'payment_method' => 'credit',
            'date' => date('Y-m-d'),
            'items' => [['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 10.000]],
        ])->assertRedirect();
        $revInv = DB::table('invoices')->where('tenant_id', 1)->orderByDesc('id')->first();
        $this->post('/invoices/' . $revInv->id . '/reverse', ['reason' => 'Test reversal badge'])
            ->assertRedirect();

        $list = $this->get('/invoices');
        $list->assertOk();
        $list->assertSee('ملغاة / معكوسة');

        // Submitting payment_method=cash saves cash & paid
        $this->post('/invoices', [
            'contact_id' => 1,
            'type' => 'sale',
            'payment_method' => 'cash',
            'date' => date('Y-m-d'),
            'items' => [['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 10.000]],
        ])->assertRedirect();

        $latest = DB::table('invoices')->where('tenant_id', 1)->orderByDesc('id')->first();
        $this->assertSame('cash', $latest->payment_method);
        $this->assertSame('paid', $latest->status);

        // Purchase print shows supplier labels instead of customer labels
        $purchaseId = DB::table('invoices')->where('tenant_id', 1)->where('type', 'purchase')->value('id');
        if (!$purchaseId) {
            $purchaseId = app(PostingService::class)->createInvoice(
                DB::table('tenants')->where('id', 1)->first(),
                [
                    'contact_id' => 1, 'type' => 'purchase', 'payment_method' => 'credit',
                    'date' => date('Y-m-d'), 'items' => [
                        ['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 10.000],
                    ],
                ]
            );
        }
        $billPrint = $this->get('/invoices/' . $purchaseId . '/print');
        $billPrint->assertOk();
        $billPrint->assertSee('رقم المورد:');
        $billPrint->assertDontSee('رقم العميل:');

        // Card payment print displays card label instead of credit
        $cardId = app(PostingService::class)->createInvoice(
            DB::table('tenants')->where('id', 1)->first(),
            [
                'contact_id' => 1, 'type' => 'sale', 'payment_method' => 'card',
                'date' => date('Y-m-d'), 'items' => [
                    ['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 10.000],
                ],
            ]
        );
        $cardPrint = $this->get("/invoices/{$cardId}/print");
        $cardPrint->assertOk();
        $cardPrint->assertSee('بطاقة / فيزا');
    }

    public function test_pos05_reversing_pos_invoice_reverts_open_shift_totals(): void
    {
        $openShift = DB::table('pos_shifts')->where('tenant_id', 1)->where('status', 'open')->first();
        $this->assertNotNull($openShift);
        $cashBefore = (float) $openShift->cash_sales;
        $cardBefore = (float) $openShift->card_sales;
        $expectedBefore = (float) $openShift->expected_cash;

        $product = DB::table('products')->where('tenant_id', 1)->first();
        $this->post('/pos/checkout', [
            'payment_method' => 'card',
            'items' => [['product_id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'qty' => 1, 'price' => 20.000]],
        ])->assertRedirect();

        $posCardInv = DB::table('invoices')->where('tenant_id', 1)->orderByDesc('id')->first();
        $shiftAfterCheckout = DB::table('pos_shifts')->where('id', $openShift->id)->first();
        $this->assertEqualsWithDelta(Money::round($cardBefore + (float) $posCardInv->grand_total), (float) $shiftAfterCheckout->card_sales, 0.0005);

        // Reverse the POS card invoice
        $this->post("/invoices/{$posCardInv->id}/reverse", ['reason' => 'إلغاء فاتورة كاشير اختبار POS-05'])
            ->assertRedirect();

        $shiftAfterReverse = DB::table('pos_shifts')->where('id', $openShift->id)->first();
        $this->assertEqualsWithDelta($cardBefore, (float) $shiftAfterReverse->card_sales, 0.0005);
        $this->assertEqualsWithDelta($cashBefore, (float) $shiftAfterReverse->cash_sales, 0.0005);
        $this->assertEqualsWithDelta($expectedBefore, (float) $shiftAfterReverse->expected_cash, 0.0005);
    }

    public function test_acc07_vouchers_journal_preview_and_3_decimal_excel_export(): void
    {
        $vouchersRes = $this->get('/vouchers');
        $vouchersRes->assertOk();
        $vouchersRes->assertSee('مرحّل');

        $seqNext = (int) (DB::table('document_sequences')
            ->where('tenant_id', 1)->where('doc_type', 'journal')->where('year', (int) date('Y'))
            ->value('next_number') ?? 1);
        $expectedPreview = sprintf('JV-%d-%06d', (int) date('Y'), $seqNext);
        $this->get('/journals/create-editor')->assertOk()->assertSee($expectedPreview);

        $excelRes = $this->get('/reports/export-excel');
        $excelRes->assertOk();
        $csv = $excelRes->streamedContent();
        $this->assertMatchesRegularExpression('/\d+\.\d{3}/', $csv);
        $this->assertDoesNotMatchRegularExpression('/,\d+\.\d{1,2}(?:,|\r|\n)/', $csv);
    }
}
