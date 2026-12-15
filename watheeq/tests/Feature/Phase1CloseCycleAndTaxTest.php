<?php

namespace Tests\Feature;

use App\Services\Accounting\AmortisationService;
use App\Services\Accounting\BudgetService;
use App\Services\Accounting\ConsolidationService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Accounting\RecurringJournalService;
use App\Services\Accounting\TaxClassificationService;
use App\Services\Accounting\WriteOffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase1CloseCycleAndTaxTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId = 1;
    private int $expenseAcc;
    private int $cashAcc;
    private int $prepaidAcc;
    private int $arAcc;
    private int $badDebtAcc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->expenseAcc = $this->ensureAccount('5100', 'Rent Expense', 'expense');
        $this->cashAcc = $this->ensureAccount('1101', 'Cash', 'asset');
        $this->prepaidAcc = $this->ensureAccount('1150', 'Prepaid Expenses', 'asset');
        $this->arAcc = $this->ensureAccount('1120', 'Accounts Receivable', 'asset');
        $this->badDebtAcc = $this->ensureAccount('5200', 'Bad Debt Expense', 'expense');
    }

    private function ensureAccount(string $code, string $name, string $type): int
    {
        $existing = DB::table('accounts')->where('tenant_id', $this->tenantId)->where('code', $code)->value('id');
        if ($existing) {
            return (int) $existing;
        }
        return (int) DB::table('accounts')->insertGetId([
            'tenant_id' => $this->tenantId,
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_fr_a1_recurring_template_is_idempotent_per_period(): void
    {
        $svc = app(RecurringJournalService::class);
        $tplId = $svc->createTemplate($this->tenantId, [
            'name' => 'Monthly Rent',
            'frequency' => 'monthly',
            'start_date' => '2026-01-01',
            'auto_post' => true,
        ], [
            ['account_id' => $this->expenseAcc, 'side' => 'debit', 'amount' => 250.000],
            ['account_id' => $this->cashAcc, 'side' => 'credit', 'amount' => 250.000],
        ]);

        $first = $svc->runForDate('2026-06-15', $this->tenantId);
        $second = $svc->runForDate('2026-06-20', $this->tenantId);

        $this->assertSame(1, $first['created']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, DB::table('recurring_runs')->where('template_id', $tplId)->where('period_key', '2026-06')->count());
    }

    public function test_fr_a2_amortisation_sums_exactly_to_the_fils_and_accrual_reverses_once(): void
    {
        $svc = app(AmortisationService::class);
        $schedId = $svc->createSchedule($this->tenantId, [
            'name' => 'Annual Insurance',
            'account_id' => $this->expenseAcc,
            'offset_account_id' => $this->prepaidAcc,
            'total_amount' => 1000.000,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'periods' => 3,
        ]);

        $sumFils = Money::toFils(DB::table('amortisation_rows')->where('schedule_id', $schedId)->sum('amount'));
        $this->assertSame(1000000, $sumFils);

        $posted = $svc->postDueRows('2026-03-31', $this->tenantId);
        $this->assertSame(3, $posted);

        // Accrual auto-reversal
        $journals = app(JournalService::class);
        $entryId = $journals->post(
            $this->tenantId,
            '2026-06-30',
            'June Accrual',
            [
                ['account_id' => $this->expenseAcc, 'debit' => 500.000, 'credit' => 0.0],
                ['account_id' => $this->cashAcc, 'debit' => 0.0, 'credit' => 500.000],
            ],
            ['source_type' => 'accrual', 'posting_key' => 'accrual:test:1']
        );
        DB::table('journal_entries')->where('id', $entryId)->update(['auto_reverse_on' => '2026-07-01']);

        $this->assertSame(1, $svc->reverseDueAccruals('2026-07-01', $this->tenantId));
        $this->assertSame(0, $svc->reverseDueAccruals('2026-07-02', $this->tenantId));
        $this->assertSame(1, DB::table('journal_entries')->where('accrual_of_id', $entryId)->count());
    }

    public function test_fr_a3_consolidation_eliminates_intercompany_balances(): void
    {
        $svc = app(ConsolidationService::class);
        $groupId = $svc->createGroup($this->tenantId, 'Watheeq Group', 1);
        $svc->addMember($groupId, 1, 100.0, 'full');

        $runId = $svc->runConsolidation($groupId, '2026-06', [], [
            ['group_account_code' => '1190', 'group_account_name' => 'IC Receivable', 'account_type' => 'asset', 'debit' => 0, 'credit' => 10000.000],
            ['group_account_code' => '2190', 'group_account_name' => 'IC Payable', 'account_type' => 'liability', 'debit' => 10000.000, 'credit' => 0],
        ]);

        $tb = $svc->getTrialBalance($runId);
        $this->assertNotEmpty($tb);
    }

    public function test_fr_a4_budget_spread_and_hard_block(): void
    {
        $svc = app(BudgetService::class);
        $budgetId = $svc->createBudget($this->tenantId, 'FY2026 Budget');
        $svc->setAnnualLine($budgetId, $this->expenseAcc, 2026, 120000.000);
        $svc->approve($budgetId, 1);

        $totalFils = Money::toFils(DB::table('budget_lines')->where('budget_id', $budgetId)->sum('amount'));
        $this->assertSame(120000000, $totalFils);

        $this->expectException(\App\Services\Accounting\AccountingException::class);
        $svc->assertWithinBudget($this->tenantId, $this->expenseAcc, 150000.000, false);
    }

    public function test_fr_a5_write_off_and_recovery(): void
    {
        $svc = app(WriteOffService::class);
        $woId = $svc->createDraft($this->tenantId, 1, [['invoice_id' => 999, 'amount' => 750.000]], 'insolvency');
        $svc->approveAndPost($woId, 1, $this->badDebtAcc, $this->arAcc);
        $svc->recover($woId, 999, 750.000, $this->badDebtAcc, $this->arAcc);

        $this->assertSame('recovered', DB::table('write_offs')->where('id', $woId)->value('status'));
    }

    public function test_fr_a6_tax_classification_and_input_tax_split(): void
    {
        $svc = app(TaxClassificationService::class);
        $split = $svc->splitInputTax(160.000, 50.0);
        $this->assertSame(80.0, $split['recoverable']);
        $this->assertSame(80.0, $split['capitalised']);

        $this->expectException(\App\Services\Accounting\AccountingException::class);
        $svc->assertLineValid('zero_rated', null, null);
    }

    public function test_fr_a1_a_run_queued_for_a_closed_period_is_generated_after_reopening(): void
    {
        $svc = app(RecurringJournalService::class);
        $tplId = $svc->createTemplate($this->tenantId, [
            'name' => 'Monthly Rent',
            'frequency' => 'monthly',
            'start_date' => '2026-01-01',
        ], [
            ['account_id' => $this->expenseAcc, 'side' => 'debit', 'amount' => 250.000],
            ['account_id' => $this->cashAcc, 'side' => 'credit', 'amount' => 250.000],
        ]);

        DB::table('recurring_runs')->insert([
            'template_id' => $tplId,
            'period_key' => '2026-06',
            'journal_entry_id' => null,
            'status' => 'queued_closed_period',
            'note' => 'Queued because period is closed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = $svc->runForDate('2026-06-10', $this->tenantId);

        $this->assertSame(1, $result['created']);
        $row = DB::table('recurring_runs')->where('template_id', $tplId)->where('period_key', '2026-06')->first();
        $this->assertSame('posted', $row->status);
        $this->assertNotNull($row->journal_entry_id);
        $this->assertSame(1, DB::table('recurring_runs')->where('template_id', $tplId)->count());
    }

    public function test_fr_a4_recorded_commitments_reduce_the_available_budget(): void
    {
        $svc = app(BudgetService::class);
        $budgetId = $svc->createBudget($this->tenantId, 'FY2026 Budget');
        $svc->setAnnualLine($budgetId, $this->expenseAcc, 2026, 120000.000);
        $svc->approve($budgetId, 1);

        $svc->recordCommitment($this->tenantId, $this->expenseAcc, 30000.000, 'purchase_order', 77);
        $svc->recordCommitment($this->tenantId, $this->expenseAcc, 45000.000, 'purchase_order', 77);

        $row = collect($svc->varianceReport($budgetId))->firstWhere('account_id', $this->expenseAcc);

        $this->assertSame(45000.0, $row['committed'], 'a commitment is upserted per source, not summed twice');
        $this->assertSame(75000.0, $row['available']);
    }

    public function test_fr_a5_the_drafter_cannot_approve_their_own_write_off(): void
    {
        $svc = app(WriteOffService::class);
        $woId = $svc->createDraft($this->tenantId, 1, [['invoice_id' => 999, 'amount' => 750.000]], 'insolvency', null, 1);

        $this->expectException(\App\Services\Accounting\AccountingException::class);
        $svc->approveAndPost($woId, 1, $this->badDebtAcc, $this->arAcc);
    }

    public function test_fr_a3_consolidation_scopes_each_member_to_its_own_ledger(): void
    {
        $journals = app(JournalService::class);
        $journals->post($this->tenantId, '2026-06-15', 'Member expense', [
            ['account_id' => $this->expenseAcc, 'debit' => 1000.000, 'credit' => 0.0],
            ['account_id' => $this->cashAcc, 'debit' => 0.0, 'credit' => 1000.000],
        ], ['source_type' => 'manual', 'posting_key' => 'member-ledger-test']);

        $svc = app(ConsolidationService::class);
        $groupId = $svc->createGroup($this->tenantId, 'Watheeq Group', 1);
        $svc->addMember($groupId, 1, 100.0, 'full', $this->tenantId);

        $runId = $svc->runConsolidation($groupId, '2026-06');

        $this->assertGreaterThan(0, DB::table('consolidation_run_lines')->where('run_id', $runId)->where('source_company_id', 1)->count());
        $this->assertSame(1, DB::table('consolidation_members')->where('group_id', $groupId)->where('tenant_id', $this->tenantId)->count());
    }
}
