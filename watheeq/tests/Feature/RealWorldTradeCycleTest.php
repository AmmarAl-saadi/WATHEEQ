<?php

namespace Tests\Feature;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\FinancialStatementService;
use App\Services\Accounting\InsufficientStockException;
use App\Services\Accounting\PeriodClosedException;
use App\Services\Accounting\PayrollService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\TaxDeclarationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Real trading scenarios, not page checks.
 *
 * Each test builds a clean company (chart of accounts, one customer, one
 * supplier, one product, opening capital), then walks a business flow a real
 * accountant would run and asserts the exact figures that must appear in the
 * documents, the stock ledger, the customer/supplier balances, the general
 * ledger and the financial statements.
 */
class RealWorldTradeCycleTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId;
    private object $tenant;
    private int $customerId;
    private int $supplierId;
    private int $productId;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->date = now()->toDateString();

        $this->tenantId = (int) DB::table('tenants')->insertGetId([
            'name' => 'شركة الوثيق التجارية',
            'name_en' => 'Watheeq Trading Co.',
            'currency' => 'JOD',
            'tax_rate' => 16.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->tenant = DB::table('tenants')->where('id', $this->tenantId)->first();

        AccountResolver::ensureDefaults($this->tenantId);

        $this->customerId = (int) DB::table('contacts')->insertGetId([
            'tenant_id' => $this->tenantId, 'code' => 'C-001', 'name' => 'شركة الأفق التجارية',
            'type' => 'customer', 'credit_limit' => 10000.00, 'balance' => 0.00,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->supplierId = (int) DB::table('contacts')->insertGetId([
            'tenant_id' => $this->tenantId, 'code' => 'S-001', 'name' => 'مؤسسة الإمداد للتوريدات',
            'type' => 'supplier', 'credit_limit' => 0.00, 'balance' => 0.00,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->productId = (int) DB::table('products')->insertGetId([
            'tenant_id' => $this->tenantId, 'code' => 'P-001', 'name' => 'جهاز قياس رقمي',
            'unit' => 'قطعة', 'cost_price' => 0.00, 'sale_price' => 25.00, 'quantity' => 0,
            'warehouse' => 'المستودع الرئيسي', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Opening capital: 10,000.000 in the cash box, paid-in capital on the other side.
        app(\App\Services\Accounting\JournalService::class)->post(
            $this->tenantId,
            $this->date,
            'رأس المال الافتتاحي',
            [
                ['role' => 'cash', 'debit' => 10000.000, 'description' => 'إيداع رأس المال'],
                ['account_code' => '301', 'credit' => 10000.000, 'description' => 'رأس المال المدفوع'],
            ],
            ['source_type' => 'capital', 'posting_key' => 'opening:capital']
        );
    }

    // ------------------------------------------------------------------ helpers

    private function buy(int $qty, float $price): int
    {
        return app(PostingService::class)->createInvoice($this->tenant, [
            'type' => 'purchase', 'payment_method' => 'credit', 'date' => $this->date,
            'contact_id' => $this->supplierId,
            'items' => [['product_id' => $this->productId, 'name' => 'جهاز قياس رقمي',
                'qty' => $qty, 'price' => $price, 'tax_rate' => 16, 'unit' => 'قطعة']],
        ]);
    }

    private function sell(int $qty, float $price, string $method = 'credit', ?int $contactId = null, array $extra = []): int
    {
        return app(PostingService::class)->createInvoice($this->tenant, array_merge([
            'type' => 'sale', 'payment_method' => $method, 'date' => $this->date,
            'contact_id' => $contactId ?? $this->customerId,
            'items' => [['product_id' => $this->productId, 'name' => 'جهاز قياس رقمي',
                'qty' => $qty, 'price' => $price, 'tax_rate' => 16, 'unit' => 'قطعة']],
        ], $extra));
    }

    private function voucher(string $type, string $name, float $amount): int
    {
        return app(PostingService::class)->createVoucher($this->tenant, [
            'type' => $type, 'contact_name' => $name, 'amount' => $amount,
            'payment_type' => 'cash', 'statement' => 'سداد تجاري', 'date' => $this->date,
        ]);
    }

    private function accountBalance(string $code): float
    {
        return (float) DB::table('accounts')->where('tenant_id', $this->tenantId)->where('code', $code)->value('balance');
    }

    private function contactBalance(int $id): float
    {
        return (float) DB::table('contacts')->where('id', $id)->value('balance');
    }

    private function ledgerTotals(): array
    {
        $rows = app(FinancialStatementService::class)->movements($this->tenantId);
        $debit = array_sum(array_map(fn ($r) => (float) $r->debit, $rows));
        $credit = array_sum(array_map(fn ($r) => (float) $r->credit, $rows));

        return [round($debit, 3), round($credit, 3)];
    }

    // ------------------------------------------------------------------ scenarios

    public function test_a_full_purchase_sale_collection_and_payment_cycle_reconciles_to_the_fils(): void
    {
        $this->buy(100, 8.000);   // 800.000 + 128.000 VAT = 928.000 payable
        $this->sell(40, 25.000);  // 1,000.000 + 160.000 VAT = 1,160.000 receivable, COGS 320.000

        $sale = DB::table('invoices')->where('type', 'sale')->first();
        $this->assertSame('posted', $sale->document_status);
        $this->assertEqualsWithDelta(1000.000, (float) $sale->subtotal, 0.0005);
        $this->assertEqualsWithDelta(160.000, (float) $sale->tax_total, 0.0005);
        $this->assertEqualsWithDelta(1160.000, (float) $sale->grand_total, 0.0005);

        // Stock and weighted-average cost
        $product = DB::table('products')->where('id', $this->productId)->first();
        $this->assertEqualsWithDelta(60, (float) $product->quantity, 0.0005);
        $this->assertEqualsWithDelta(8.000, (float) $product->cost_price, 0.0005);

        // Open balances after the credit documents
        $this->assertEqualsWithDelta(1160.000, $this->contactBalance($this->customerId), 0.0005);
        $this->assertEqualsWithDelta(928.000, $this->contactBalance($this->supplierId), 0.0005);
        $this->assertEqualsWithDelta(1160.000, $this->accountBalance('104'), 0.0005);
        $this->assertEqualsWithDelta(928.000, $this->accountBalance('201'), 0.0005);

        // Settle both sides in cash
        $this->voucher('receipt', 'شركة الأفق التجارية', 1160.000);
        $this->voucher('payment', 'مؤسسة الإمداد للتوريدات', 928.000);

        $this->assertEqualsWithDelta(0.000, $this->contactBalance($this->customerId), 0.0005);
        $this->assertEqualsWithDelta(0.000, $this->contactBalance($this->supplierId), 0.0005);
        $this->assertEqualsWithDelta(10232.000, $this->accountBalance('101'), 0.0005); // 10,000 + 1,160 - 928
        $this->assertEqualsWithDelta(480.000, $this->accountBalance('105'), 0.0005);   // 60 × 8
        $this->assertEqualsWithDelta(128.000, $this->accountBalance('106'), 0.0005);   // input VAT
        $this->assertEqualsWithDelta(160.000, $this->accountBalance('203'), 0.0005);   // output VAT

        // The ledger balances and the statements agree with it
        [$debit, $credit] = $this->ledgerTotals();
        $this->assertEqualsWithDelta($debit, $credit, 0.0005, 'total debits must equal total credits');

        $sheet = app(FinancialStatementService::class)->balanceSheet($this->tenantId, $this->date);
        $this->assertTrue($sheet['balanced'], 'the balance sheet must balance');
        $this->assertEqualsWithDelta(10840.000, $sheet['totals']['assets'], 0.0005);
        $this->assertEqualsWithDelta(160.000, $sheet['totals']['liabilities'], 0.0005);
        $this->assertEqualsWithDelta(10680.000, $sheet['totals']['equity'], 0.0005);

        $income = app(FinancialStatementService::class)->incomeStatement($this->tenantId, $this->date, $this->date);
        $this->assertEqualsWithDelta(1000.000, $income['totals']['revenue'], 0.0005);
        $this->assertEqualsWithDelta(320.000, $income['totals']['expenses'], 0.0005);
        $this->assertEqualsWithDelta(680.000, $income['totals']['net'], 0.0005);

        // The VAT return the accountant files
        $vat = app(TaxDeclarationService::class)->build($this->tenantId, $this->date, $this->date);
        $this->assertEqualsWithDelta(1000.000, $vat['sales']['taxable_base'], 0.0005);
        $this->assertEqualsWithDelta(800.000, $vat['purchases']['taxable_base'], 0.0005);
        $this->assertEqualsWithDelta(160.000, $vat['output_tax'], 0.0005);
        $this->assertEqualsWithDelta(128.000, $vat['input_tax'], 0.0005);
        $this->assertEqualsWithDelta(32.000, $vat['net_vat'], 0.0005);

        // Every account balance equals what its ledger lines say
        foreach (DB::table('accounts')->where('tenant_id', $this->tenantId)->get() as $acc) {
            $net = (float) DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'l.journal_entry_id', '=', 'e.id')
                ->where('l.account_id', $acc->id)->where('e.tenant_id', $this->tenantId)
                ->sum(DB::raw('l.debit - l.credit'));
            $expected = in_array($acc->type, ['asset', 'expense'], true) ? $net : -$net;
            $this->assertEqualsWithDelta($expected, (float) $acc->balance, 0.0005, "account {$acc->code} balance drifted from its ledger");
        }
    }

    public function test_a_credit_sale_over_the_customer_limit_is_refused_and_writes_nothing(): void
    {
        DB::table('contacts')->where('id', $this->customerId)->update(['credit_limit' => 500.00]);
        $this->buy(10, 8.000);

        $invoicesBefore = DB::table('invoices')->count();

        try {
            $this->sell(40, 25.000);
            $this->fail('a credit invoice above the limit must be refused');
        } catch (AccountingException $e) {
            $this->assertNotSame('', trim($e->getMessage()), 'the refusal must explain itself to the user');
        }

        $this->assertSame($invoicesBefore, DB::table('invoices')->count(), 'a refused invoice must leave no document behind');
        $this->assertEqualsWithDelta(0.000, $this->contactBalance($this->customerId), 0.0005);
        $this->assertEqualsWithDelta(10, (float) DB::table('products')->where('id', $this->productId)->value('quantity'), 0.0005);
    }

    public function test_a_sale_beyond_stock_is_refused_and_rolls_the_document_back(): void
    {
        $this->buy(10, 8.000);

        try {
            $this->sell(11, 25.000);
            $this->fail('a sale above on-hand stock must be refused');
        } catch (InsufficientStockException $e) {
            $this->assertNotSame('', trim($e->getMessage()), 'the refusal must explain itself to the user');
        }

        $this->assertSame(1, DB::table('invoices')->where('tenant_id', $this->tenantId)->count(), 'only the purchase invoice may exist');
        $this->assertEqualsWithDelta(10, (float) DB::table('products')->where('id', $this->productId)->value('quantity'), 0.0005, 'stock must not move for a refused sale');
        $this->assertSame(0, DB::table('journal_entries')->where('source_type', 'invoice')->where('source_id', '!=', DB::table('invoices')->where('type', 'purchase')->value('id'))->count());
    }

    public function test_reversing_a_sale_restores_stock_customer_balance_and_ledger(): void
    {
        $this->buy(100, 8.000);
        $saleId = $this->sell(40, 25.000);

        app(PostingService::class)->reverseInvoice($saleId, 'أعاد العميل البضاعة كاملة');

        $this->assertEqualsWithDelta(100, (float) DB::table('products')->where('id', $this->productId)->value('quantity'), 0.0005);
        $this->assertEqualsWithDelta(0.000, $this->contactBalance($this->customerId), 0.0005);
        $this->assertEqualsWithDelta(0.000, $this->accountBalance('104'), 0.0005);
        $this->assertEqualsWithDelta(800.000, $this->accountBalance('105'), 0.0005);
        $this->assertEqualsWithDelta(0.000, $this->accountBalance('401'), 0.0005);

        $this->assertSame('reversed', DB::table('journal_entries')->where('source_type', 'invoice')->where('source_id', $saleId)->value('status'));
        $reversal = DB::table('journal_entries')->where('reversal_of_id', DB::table('journal_entries')->where('source_id', $saleId)->value('id'))->first();
        $this->assertNotNull($reversal, 'reversal must create its own entry');
        $this->assertEqualsWithDelta((float) $reversal->total_debit, (float) $reversal->total_credit, 0.0005);

        try {
            app(PostingService::class)->reverseInvoice($saleId, 'محاولة عكس ثانية');
            $this->fail('an invoice may only be reversed once');
        } catch (AccountingException $e) {
            $this->assertNotSame('', trim($e->getMessage()));
        }
    }

    public function test_a_tax_inclusive_invoice_with_discount_rounds_to_three_decimals(): void
    {
        $this->buy(10, 8.000);

        $invoiceId = app(PostingService::class)->createInvoice($this->tenant, [
            'type' => 'sale', 'payment_method' => 'cash', 'date' => $this->date,
            'contact_id' => $this->customerId, 'is_tax_inclusive' => true, 'discount_total' => 4.500,
            'items' => [['product_id' => $this->productId, 'name' => 'جهاز قياس رقمي',
                'qty' => 2, 'price' => 17.250, 'tax_rate' => 16, 'unit' => 'قطعة']],
        ]);

        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        // 30.000 inclusive at 16% -> net 25.862, tax 4.138
        $this->assertEqualsWithDelta(25.862, (float) $invoice->subtotal, 0.0005);
        $this->assertEqualsWithDelta(4.138, (float) $invoice->tax_total, 0.0005);
        $this->assertEqualsWithDelta(30.000, (float) $invoice->grand_total, 0.0005);
        $this->assertSame('paid', $invoice->status);
        $this->assertEqualsWithDelta(0.000, $this->contactBalance($this->customerId), 0.0005, 'a cash sale must not open a receivable');

        $entry = DB::table('journal_entries')->where('source_type', 'invoice')->where('source_id', $invoiceId)->first();
        $lines = DB::table('journal_entry_lines')->where('journal_entry_id', $entry->id)->get();
        $this->assertEqualsWithDelta((float) $lines->sum('debit'), (float) $lines->sum('credit'), 0.0005);
    }

    public function test_a_closed_fiscal_year_refuses_new_documents_until_it_is_reopened(): void
    {
        $year = (int) date('Y');
        $fyId = (int) DB::table('fiscal_years')->insertGetId([
            'tenant_id' => $this->tenantId,
            'title' => 'السنة المالية ' . $year,
            'start_date' => $year . '-01-01',
            'end_date' => $year . '-12-31',
            'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->buy(10, 8.000);
        DB::table('fiscal_years')->where('id', $fyId)->update(['status' => 'closed']);

        try {
            $this->sell(1, 25.000);
            $this->fail('a posting into a closed year must be refused');
        } catch (PeriodClosedException $e) {
            $this->assertNotSame('', trim($e->getMessage()), 'the refusal must explain itself to the user');
        }
        $this->assertSame(0, DB::table('invoices')->where('type', 'sale')->count());

        DB::table('fiscal_years')->where('id', $fyId)->update(['status' => 'open']);
        $this->sell(1, 25.000);
        $this->assertSame(1, DB::table('invoices')->where('type', 'sale')->count(), 'reopening the year must allow the corrected posting');
    }

    public function test_a_payroll_run_posts_the_statutory_split_in_one_balanced_entry(): void
    {
        foreach ([
            'ssc_employee_rate' => '5',
            'ssc_employer_rate' => '10',
            'ssc_ceiling' => '0',
            'income_tax_monthly_exemption' => '0',
            'income_tax_brackets' => json_encode([['upto' => 500, 'rate' => 5], ['upto' => null, 'rate' => 10]]),
        ] as $key => $value) {
            DB::table('system_preferences')->insert([
                'tenant_id' => $this->tenantId, 'key' => $key, 'value' => $value,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('employees')->insert([
            'tenant_id' => $this->tenantId, 'emp_code' => 'E-001', 'name' => 'سالم المحاسب',
            'job_title' => 'محاسب', 'basic_salary' => 500.00, 'allowances' => 100.00,
            'deductions' => 0.00, 'net_salary' => 600.00, 'hire_date' => '2024-01-01',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $runId = app(PayrollService::class)->post($this->tenantId, $this->date);
        $run = DB::table('payroll_runs')->where('id', $runId)->first();

        // 600 gross -> SSC 25 employee + 50 employer, taxable 575 -> 32.500 tax, net 542.500
        $this->assertEqualsWithDelta(600.000, (float) $run->gross, 0.0005);
        $this->assertEqualsWithDelta(25.000, (float) $run->employee_ssc, 0.0005);
        $this->assertEqualsWithDelta(50.000, (float) $run->employer_ssc, 0.0005);
        $this->assertEqualsWithDelta(32.500, (float) $run->income_tax, 0.0005);
        $this->assertEqualsWithDelta(542.500, (float) $run->net, 0.0005);

        $entry = DB::table('journal_entries')->where('id', $run->journal_entry_id)->first();
        $lines = DB::table('journal_entry_lines')->where('journal_entry_id', $entry->id)->get();
        $this->assertEqualsWithDelta(650.000, (float) $lines->sum('debit'), 0.0005);
        $this->assertEqualsWithDelta(650.000, (float) $lines->sum('credit'), 0.0005);
        $this->assertEqualsWithDelta(542.500, $this->accountBalance('204'), 0.0005);
        $this->assertEqualsWithDelta(75.000, $this->accountBalance('205'), 0.0005);
        $this->assertEqualsWithDelta(32.500, $this->accountBalance('206'), 0.0005);

        // A second run for the same month must be refused, not silently duplicated.
        try {
            app(PayrollService::class)->post($this->tenantId, $this->date);
            $this->fail('a second payroll run for the same month must be refused');
        } catch (AccountingException $e) {
            $this->assertNotSame('', trim($e->getMessage()));
        }
    }

    public function test_an_item_code_typed_in_any_case_still_moves_stock_and_books_cost_of_sales(): void
    {
        $this->buy(10, 8.000);

        // The accountant types the code in lower case, as people do.
        $invoiceId = app(PostingService::class)->createInvoice($this->tenant, [
            'type' => 'sale', 'payment_method' => 'credit', 'date' => $this->date,
            'contact_id' => $this->customerId,
            'items' => [['code' => 'p-001', 'name' => 'جهاز قياس رقمي', 'qty' => 4, 'price' => 25.000, 'tax_rate' => 16]],
        ]);

        $item = DB::table('invoice_items')->where('invoice_id', $invoiceId)->first();
        $this->assertSame($this->productId, (int) $item->product_id, 'the lower-case code must resolve to the stocked item');
        $this->assertEqualsWithDelta(6.0, (float) DB::table('products')->where('id', $this->productId)->value('quantity'), 0.0005);
        $this->assertEqualsWithDelta(32.000, $this->accountBalance('501'), 0.0005); // 4 × 8.000 cost

        // An unknown code is a typo, not a service line: it must be refused.
        try {
            app(PostingService::class)->createInvoice($this->tenant, [
                'type' => 'sale', 'payment_method' => 'credit', 'date' => $this->date,
                'contact_id' => $this->customerId,
                'items' => [['code' => 'NO-SUCH-ITEM', 'name' => 'بند', 'qty' => 1, 'price' => 5.000, 'tax_rate' => 16]],
            ]);
            $this->fail('an unknown item code must be refused');
        } catch (AccountingException $e) {
            $this->assertNotSame('', trim($e->getMessage()));
        }
    }

    public function test_every_data_entry_editor_renders_for_the_accountant(): void
    {
        DB::table('users')->insert([
            'name' => 'مدير النظام', 'username' => 'editor', 'email' => 'editor@watheeq.test',
            'password' => Hash::make('TempCheck2026!'), 'role' => 'admin', 'is_active' => 1,
            'tenant_id' => $this->tenantId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post('/login', ['login' => 'editor', 'password' => 'TempCheck2026!'])
            ->assertRedirect(route('erp.dashboard'));

        $this->buy(4, 10.000);

        // The editors are the screens an accountant lives in: they must render for
        // both document directions, not only for the one the demo links to.
        $this->get('/invoices/create-editor?type=sale')->assertOk()->assertSee('items[0][code]', false);
        $this->get('/invoices/create-editor?type=purchase')->assertOk();
        $this->get('/vouchers/create-editor?type=receipt')->assertOk();
        $this->get('/vouchers/create-editor?type=payment')->assertOk();
        $this->get('/vouchers/payment-editor')->assertOk();
        $this->get('/journals/create-editor')->assertOk();
        $this->get('/products/create-editor')->assertOk();
        $this->get('/contacts/create-editor')->assertOk();
    }

    public function test_the_real_http_flow_from_login_to_report_shows_the_posted_figures(): void
    {
        $this->buy(10, 8.000);

        DB::table('users')->insert([
            'name' => 'مدير النظام', 'username' => 'auditor', 'email' => 'auditor@watheeq.test',
            'password' => Hash::make('TempCheck2026!'), 'role' => 'admin', 'is_active' => 1,
            'tenant_id' => $this->tenantId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post('/login', ['login' => 'auditor', 'password' => 'TempCheck2026!'])
            ->assertRedirect(route('erp.dashboard'));

        $this->get('/')->assertOk();

        $this->post('/invoices', [
            'contact_id' => $this->customerId,
            'type' => 'sale',
            'payment_method' => 'cash',
            'date' => $this->date,
            'items' => [['product_id' => $this->productId, 'name' => 'جهاز قياس رقمي', 'qty' => 2, 'price' => 50, 'tax_rate' => 16]],
        ])->assertRedirect(route('erp.invoices'));

        $invoice = DB::table('invoices')->where('type', 'sale')->first();
        $this->assertNotNull($invoice);
        $this->assertEqualsWithDelta(100.000, (float) $invoice->subtotal, 0.0005);
        $this->assertEqualsWithDelta(16.000, (float) $invoice->tax_total, 0.0005);
        $this->assertEqualsWithDelta(116.000, (float) $invoice->grand_total, 0.0005);

        $this->get('/invoices')->assertOk()->assertSee($invoice->invoice_no);

        $this->get('/reports/income-statement')->assertOk();
        $this->get('/reports/balance-sheet')->assertOk();
    }
}
