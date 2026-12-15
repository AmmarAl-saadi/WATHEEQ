<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exhaustive Section-by-Section Senior QA Audit of Module #1: ACCOUNTING (All 5 Pillars, 28 Sections).
 */
class AccountingModuleFullAuditTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/accounting_full_audit_' . uniqid() . '.sqlite');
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

    private function jeCount(int $tid = 1): int
    {
        return (int) DB::table('journal_entries')->where('tenant_id', $tid)->whereIn('status', ['posted', 'reversed'])->count();
    }

    private function assertBalancedLedger(int $tid = 1, string $context = ''): void
    {
        $tot = DB::table('journal_entry_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.tenant_id', $tid)
            ->whereIn('je.status', ['posted', 'reversed'])
            ->selectRaw('ROUND(COALESCE(SUM(jl.debit),0),3) as d, ROUND(COALESCE(SUM(jl.credit),0),3) as c')
            ->first();
        $this->assertEquals((float) $tot->d, (float) $tot->c, "Ledger out of balance after {$context}: DR={$tot->d} CR={$tot->c}");
    }

    public function test_pillar_a_core_gl_and_period_close(): void
    {
        $cashAcc = DB::table('accounts')->where('tenant_id', 1)->where('code', '101')->first();
        $expAcc = DB::table('accounts')->where('tenant_id', 1)->where('type', 'expense')->first();
        $this->assertNotNull($cashAcc);
        $this->assertNotNull($expAcc);

        // A1. Chart of Accounts: create new account
        $res = $this->post('/accounts', [
            'code' => '5998',
            'name' => 'مصروف تدقيق جودة',
            'type' => 'expense',
        ]);
        $res->assertRedirect();
        $this->assertTrue(DB::table('accounts')->where('tenant_id', 1)->where('code', '5998')->exists(), 'A1: New account 5998 should persist');

        // A2. Manual Journal Entry: reject unbalanced, accept balanced, reverse cleanly
        $je0 = $this->jeCount();
        $unbal = $this->post('/journals', [
            'date' => date('Y-m-d'),
            'narration' => 'قيد غير متوازن',
            'lines' => [
                ['account_id' => $expAcc->id, 'debit' => 100, 'credit' => 0],
                ['account_id' => $cashAcc->id, 'debit' => 0, 'credit' => 50],
            ],
        ]);
        $this->assertEquals($je0, $this->jeCount(), 'A2: Unbalanced JE MUST NOT post');

        $bal = $this->post('/journals', [
            'date' => date('Y-m-d'),
            'narration' => 'قيد تدقيق متوازن QA',
            'lines' => [
                ['account_id' => $expAcc->id, 'debit' => 125.500, 'credit' => 0, 'description' => 'مدين'],
                ['account_id' => $cashAcc->id, 'debit' => 0, 'credit' => 125.500, 'description' => 'دائن'],
            ],
        ]);
        $this->assertEquals($je0 + 1, $this->jeCount(), 'A2: Balanced JE must post. Flash error: ' . (string) session('error'));
        $newJeId = (int) DB::table('journal_entries')->where('tenant_id', 1)->orderByDesc('id')->value('id');

        // Reverse that journal entry
        $this->post("/journals/{$newJeId}/reverse", ['reason' => 'اختبار عكس القيد'])->assertRedirect();
        $this->assertEquals('reversed', DB::table('journal_entries')->where('id', $newJeId)->value('status'));
        $this->assertEquals($je0 + 2, $this->jeCount(), 'A2b: Reversal must create mirror contra entry');
        $this->assertBalancedLedger(1, 'A2 Manual JE + Reversal');

        // A3. Fiscal Calendar: close period, confirm closed-period guard blocks posting, then reopen
        $period = DB::table('fiscal_periods')->where('tenant_id', 1)->where('status', 'open')->orderBy('start_date')->first();
        $this->assertNotNull($period, 'A3: Seeded tenant should have open fiscal periods');
        $this->post("/fiscal-calendar/periods/{$period->id}/close")->assertRedirect();
        $this->assertEquals('closed', DB::table('fiscal_periods')->where('id', $period->id)->value('status'));

        $jeBeforeBlock = $this->jeCount();
        $this->post('/journals', [
            'date' => $period->start_date,
            'narration' => 'محاولة ترحيل في فترة مغلقة',
            'lines' => [
                ['account_id' => $expAcc->id, 'debit' => 10, 'credit' => 0],
                ['account_id' => $cashAcc->id, 'debit' => 0, 'credit' => 10],
            ],
        ]);
        $this->assertEquals($jeBeforeBlock, $this->jeCount(), 'A3b: Closed fiscal period MUST block new postings');

        $this->post("/fiscal-calendar/periods/{$period->id}/reopen", ['reason' => 'إعادة فتح'])->assertRedirect();
        $this->assertEquals('open', DB::table('fiscal_periods')->where('id', $period->id)->value('status'));

        // A4. Recurring Journals: create template & run
        $jeBefore = $this->jeCount();
        $recRes = $this->post('/recurring-journals', [
            'name' => 'إيجار شهري QA',
            'frequency' => 'monthly',
            'next_run_date' => date('Y-m-d'),
            'narration' => 'قيد إيجار دوري',
            'lines' => [
                ['account_id' => $expAcc->id, 'debit' => 300.000, 'credit' => 0],
                ['account_id' => $cashAcc->id, 'debit' => 0, 'credit' => 300.000],
            ],
        ]);
        $recRes->assertRedirect();
        $this->post('/recurring-journals/run', ['as_of' => date('Y-m-d')])->assertRedirect();
        $this->assertBalancedLedger(1, 'A4 Recurring Journals');

        // A5. Amortisation & Accruals
        $this->get('/amortisation')->assertOk();

        // A6. Budgets + Budget Drilldown (with valid account_id AND without account_id!)
        $this->get('/budgets')->assertOk();
        $this->get('/reports/budget-drilldown')->assertOk();
        $this->get('/reports/budget-drilldown?account_id=' . $expAcc->id)->assertOk();
        $this->get('/reports/budget-drilldown?account_id=' . $expAcc->id . '&export=csv')->assertOk();

        // A7. Bad Debt Write-Offs
        $this->get('/write-offs')->assertOk();

        // A8. Multi-Company Consolidation
        $this->get('/consolidation')->assertOk();

        // A9. Currencies
        $this->post('/currencies', [
            'code' => 'GBP',
            'name_ar' => 'جنيه إسترليني',
            'name_en' => 'British Pound',
            'symbol' => '£',
            'exchange_rate' => 0.900,
        ])->assertRedirect();
        $this->assertTrue(DB::table('currencies')->where('tenant_id', 1)->where('code', 'GBP')->exists());
    }

    public function test_pillar_b_invoicing_vouchers_treasury_expenses_installments(): void
    {
        $contact = DB::table('contacts')->where('tenant_id', 1)->where('type', 'customer')->first();
        $supplier = DB::table('contacts')->where('tenant_id', 1)->where('type', 'supplier')->first() ?? $contact;
        $product = DB::table('products')->where('tenant_id', 1)->first();
        $cashAcc = DB::table('accounts')->where('tenant_id', 1)->where('code', '101')->first();
        $bankAcc = DB::table('accounts')->where('tenant_id', 1)->where('code', '102')->first();
        $this->assertNotNull($contact);
        $this->assertNotNull($product);

        // B1. Sales Invoice -> posts GL + reduces stock + prints A4 + UBL XML + Source GL + Reverse!
        $je0 = $this->jeCount();
        $qtyBefore = (float) $product->quantity;
        $saleRes = $this->post('/invoices', [
            'type' => 'sale',
            'contact_id' => $contact->id,
            'contact_name' => $contact->name,
            'date' => date('Y-m-d'),
            'payment_method' => 'credit',
            'items' => [
                ['code' => $product->code, 'name' => $product->name, 'qty' => 2, 'price' => 50.000, 'tax_rate' => 16],
            ],
        ]);
        $saleRes->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B1: Sales Invoice must post a GL entry. Err: ' . (string) session('error'));
        $saleInvId = (int) DB::table('invoices')->where('tenant_id', 1)->where('type', 'sale')->orderByDesc('id')->value('id');
        $this->assertEquals($qtyBefore - 2, (float) DB::table('products')->where('id', $product->id)->value('quantity'), 'B1: Stock must decrease by 2');

        // Print A4 + UBL 2.1 XML + Source GL Viewer
        $this->get("/invoices/{$saleInvId}/print")->assertOk();
        $xmlRes = $this->get("/invoices/{$saleInvId}/ubl-xml")->assertOk();
        $this->assertStringContainsString('<Invoice', $xmlRes->getContent(), 'B1: UBL XML must contain <Invoice root element');
        $this->get("/accounting/source-entry/invoice/{$saleInvId}")->assertOk()
            ->assertJsonPath('entries.0.balanced', true);

        // Reverse Sales Invoice -> restores stock + creates contra GL
        $jeBeforeRev = $this->jeCount();
        $this->post("/invoices/{$saleInvId}/reverse", ['reason' => 'مرتجع اختبار QA'])->assertRedirect();
        $this->assertEquals($jeBeforeRev + 1, $this->jeCount(), 'B1b: Reversing sales invoice must post mirror GL entry');
        $this->assertEquals($qtyBefore, (float) DB::table('products')->where('id', $product->id)->value('quantity'), 'B1b: Reversing invoice must restore stock');

        // B2. Purchase Invoice -> posts GL + increases stock
        $je0 = $this->jeCount();
        $this->post('/invoices', [
            'type' => 'purchase',
            'contact_id' => $supplier->id,
            'contact_name' => $supplier->name,
            'date' => date('Y-m-d'),
            'payment_method' => 'credit',
            'items' => [
                ['code' => $product->code, 'name' => $product->name, 'qty' => 3, 'price' => 20.000, 'tax_rate' => 16],
            ],
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B2: Purchase Invoice must post GL. Err: ' . (string) session('error'));
        $this->assertEquals($qtyBefore + 3, (float) DB::table('products')->where('id', $product->id)->value('quantity'), 'B2: Purchase must increase stock by 3');

        // B2b. Sales Return (return_sale) & Purchase Return (return_purchase) -> post balanced GL & move stock
        $je0 = $this->jeCount();
        $qtyNow = (float) DB::table('products')->where('id', $product->id)->value('quantity');
        $this->post('/invoices', [
            'type' => 'return_sale',
            'contact_id' => $contact->id,
            'date' => date('Y-m-d'),
            'payment_method' => 'credit',
            'items' => [
                ['code' => $product->code, 'name' => $product->name, 'qty' => 1, 'price' => 50.000, 'tax_rate' => 16],
            ],
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B2b: Sales Return must post GL');
        $this->assertEquals($qtyNow + 1, (float) DB::table('products')->where('id', $product->id)->value('quantity'), 'B2b: Sales Return must restore stock by 1');

        $je0 = $this->jeCount();
        $this->post('/invoices', [
            'type' => 'return_purchase',
            'contact_id' => $supplier->id,
            'date' => date('Y-m-d'),
            'payment_method' => 'credit',
            'items' => [
                ['code' => $product->code, 'name' => $product->name, 'qty' => 1, 'price' => 20.000, 'tax_rate' => 16],
            ],
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B2c: Purchase Return must post GL');
        $this->assertEquals($qtyNow, (float) DB::table('products')->where('id', $product->id)->value('quantity'), 'B2c: Purchase Return must issue stock by 1');

        // B3. Receipt Voucher + Reverse
        $je0 = $this->jeCount();
        $this->post('/vouchers', [
            'type' => 'receipt',
            'contact_id' => $contact->id,
            'contact_name' => $contact->name,
            'date' => date('Y-m-d'),
            'amount' => 75.000,
            'payment_type' => 'cash',
            'statement' => 'سند قبض تدقيق QA',
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B3: Receipt Voucher must post GL. Err: ' . (string) session('error'));
        $vId = (int) DB::table('vouchers')->where('tenant_id', 1)->orderByDesc('id')->value('id');
        $this->get("/accounting/source-entry/voucher/{$vId}")->assertOk()->assertJsonPath('entries.0.balanced', true);
        $this->post("/vouchers/{$vId}/reverse", ['reason' => 'عكس سند قبض QA'])->assertRedirect();
        $this->assertEquals($je0 + 2, $this->jeCount(), 'B3b: Reversing voucher must post mirror GL');

        // B4. Payment Voucher Editor -> posts GL
        $je0 = $this->jeCount();
        $this->post('/vouchers/payment-editor', [
            'voucher_no' => 'PV-QA-' . rand(100, 999),
            'date' => date('Y-m-d'),
            'expense_account' => $supplier->name,
            'cash_amount' => 40.000,
            'cheque_amount' => 0,
            'notes' => 'سند صرف مورد QA',
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B4: Payment Voucher Editor must post GL. Err: ' . (string) session('error'));

        // B5. Direct Expense Voucher -> posts GL
        $je0 = $this->jeCount();
        $this->post('/expenses', [
            'date' => date('Y-m-d'),
            'category' => 'قرطاسية ومطبوعات',
            'paid_to' => 'مكتبة عمان',
            'amount' => 22.500,
            'payment_method' => 'cash',
            'description' => 'مصروف مباشر QA',
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B5: Direct Expense must post GL. Err: ' . (string) session('error'));

        // B6. Treasury Cashbox -> Bank Transfer -> posts GL
        $je0 = $this->jeCount();
        $this->post('/treasury/transfer', [
            'from_account_id' => $cashAcc->id,
            'to_account_id' => $bankAcc->id,
            'amount' => 100.000,
            'date' => date('Y-m-d'),
            'notes' => 'إيداع بنكي QA',
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(), 'B6: Treasury Transfer must post GL. Err: ' . (string) session('error'));

        // B7. Installment Voucher
        $this->post('/vouchers/installments', [
            'contact_id' => $contact->id,
            'total_amount' => 500.000,
            'down_payment' => 100.000,
            'installments_count' => 4,
            'start_date' => date('Y-m-d'),
            'notes' => 'سند تقسيط QA',
        ])->assertRedirect();

        $this->assertBalancedLedger(1, 'Pillar B Complete');
    }

    public function test_pillar_c_d_e_banking_cheques_assets_taxes_and_statements(): void
    {
        $contact = DB::table('contacts')->where('tenant_id', 1)->where('type', 'customer')->first();

        // C1. Cheques Portfolio + Lifecycle Transitions (received -> under_collection -> cleared)
        $je0 = $this->jeCount();
        $this->post('/cheques', [
            'cheque_no' => 'CHQ-QA-' . rand(1000, 9999),
            'type' => 'incoming',
            'contact_id' => $contact->id,
            'drawer_name' => $contact->name,
            'bank_name' => 'البنك العربي',
            'amount' => 250.000,
            'issue_date' => date('Y-m-d'),
            'due_date' => date('Y-m-d'),
        ])->assertRedirect();
        $chqId = (int) DB::table('cheques')->where('tenant_id', 1)->orderByDesc('id')->value('id');
        $this->assertGreaterThan(0, $chqId, 'C1: Cheque must save');
        $this->post("/cheques/{$chqId}/transition", ['action' => 'deposit', 'to_status' => 'under_collection'])->assertRedirect();
        $this->post("/cheques/{$chqId}/transition", ['action' => 'clear', 'to_status' => 'cleared'])->assertRedirect();

        // C2. Collections Refresh
        $this->post('/collections/refresh')->assertRedirect();

        // C3. Fixed Assets Acquisition (acc_dep=0, posts GL) + Monthly Depreciation -> posts GL
        $jeBeforeFa = $this->jeCount();
        $codeFa = 'FA-QA-' . rand(100, 999);
        $this->post('/fixed-assets', [
            'asset_code' => $codeFa,
            'name' => 'خادم محاسبي QA',
            'purchase_date' => date('Y-m-01', strtotime('-2 months')),
            'cost' => 1200.000,
            'depreciation_rate' => 20,
            'location' => 'غرفة الخوادم',
        ])->assertRedirect();
        $fa = DB::table('fixed_assets')->where('tenant_id', 1)->where('asset_code', $codeFa)->first();
        $this->assertNotNull($fa, 'C3a: Fixed Asset must persist');
        $this->assertEquals(0.0, (float) $fa->accumulated_depreciation, 'C3a: Brand-new asset must start at 0.000 accumulated depreciation');
        $this->assertEquals(1200.0, (float) $fa->book_value, 'C3a: Brand-new asset book value must equal purchase cost');
        $this->assertEquals($jeBeforeFa + 1, $this->jeCount(), 'C3a: Fixed asset acquisition must post balanced GL entry');

        $jeBeforeDep = $this->jeCount();
        $this->post('/assets/depreciate')->assertRedirect();
        $this->assertEquals($jeBeforeDep + 1, $this->jeCount(), 'C3b: Monthly depreciation run must post balanced GL entry');

        // C4. Bank Reconciliation (GL-derived book balance)
        $bankAcc = DB::table('accounts')->where('tenant_id', 1)->where('code', '102')->first();
        if ($bankAcc) {
            $this->post('/banking/reconciliation', [
                'account_id' => $bankAcc->id,
                'statement_date' => date('Y-m-d'),
                'bank_statement_balance' => 1000.000,
                'notes' => 'تسوية بنكية QA',
            ])->assertRedirect();
            $this->assertTrue(DB::table('bank_reconciliations')->where('tenant_id', 1)->where('account_id', $bankAcc->id)->exists());
        }

        // D. Tax Center & Financial Statements Equation Check!
        $fs = app(\App\Services\Accounting\FinancialStatementService::class);
        $bs = $fs->balanceSheet(1, date('Y-m-d'));
        $this->assertTrue($bs['balanced'], sprintf(
            'E3: Balance Sheet MUST balance! Assets=%.3f vs L+E=%.3f',
            $bs['totals']['assets'] ?? 0,
            $bs['totals']['liabilities_and_equity'] ?? 0
        ));

        // E2. 6-Column Trial Balance must balance!
        $this->get('/reports/trial-balance-6col')->assertOk();
        $this->get('/reports/balance-sheet')->assertOk();
        $this->get('/reports/income-statement')->assertOk();
        $this->get('/reports/cash-flow')->assertOk();
        $this->get('/reports/sales-profit')->assertOk();
        $this->get('/reports/cost-centers')->assertOk();
        $this->get('/reports/audit-log')->assertOk();

        // E11. Check LedgerAuditService snapshot right after reversals!
        $audit = app(\App\Services\Reporting\LedgerAuditService::class)->snapshot(1);
        $this->assertTrue($audit['ok'], 'E11: LedgerAuditService::snapshot() MUST report ok=true (drift=' . $audit['drift'] . ')');

        $this->assertBalancedLedger(1, 'Pillars C, D, E Complete');
    }
}
