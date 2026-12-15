<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * FR-A4: Company budgets, version locking, commitments, and budget-vs-actual reporting.
 */
class BudgetService
{
    public function createBudget(int $tenantId, string $name, ?int $fiscalYearId = null, ?int $companyId = null): int
    {
        return DB::table('budgets')->insertGetId([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'fiscal_year_id' => $fiscalYearId,
            'name' => $name,
            'version' => 1,
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Spread an annual amount evenly across 12 months with exact 3-decimal fils allocation.
     */
    public function setAnnualLine(int $budgetId, int $accountId, int $year, float $annualAmount, ?int $costCentreId = null): void
    {
        $budget = DB::table('budgets')->where('id', $budgetId)->firstOrFail();
        if ($budget->status === 'locked') {
            throw new AccountingException('Budget is locked and cannot be edited.');
        }

        $totalFils = Money::toFils($annualAmount);
        $baseFils = intdiv($totalFils, 12);
        $rem = $totalFils - ($baseFils * 12);

        for ($m = 1; $m <= 12; $m++) {
            $periodKey = sprintf('%04d-%02d', $year, $m);
            $amt = Money::fromFils($baseFils + ($m === 12 ? $rem : 0));
            DB::table('budget_lines')->updateOrInsert(
                ['budget_id' => $budgetId, 'account_id' => $accountId, 'cost_centre_id' => $costCentreId, 'period_key' => $periodKey],
                ['amount' => $amt, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function approve(int $budgetId, int $userId): void
    {
        DB::table('budgets')->where('id', $budgetId)->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function lock(int $budgetId): void
    {
        DB::table('budgets')->where('id', $budgetId)->update(['status' => 'locked', 'updated_at' => now()]);
    }

    /**
     * FR-A4: record a commitment (an approved purchase order or requisition that
     * has not yet hit the ledger) against the account it will be spent on.
     */
    public function recordCommitment(
        int $tenantId,
        int $accountId,
        float $amount,
        string $sourceType,
        int $sourceId,
        ?string $periodKey = null,
        ?int $costCentreId = null,
        ?int $userId = null
    ): int {
        $id = DB::table('budget_commitments')->where([
            'tenant_id' => $tenantId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'account_id' => $accountId,
        ])->value('id');

        if ($id) {
            DB::table('budget_commitments')->where('id', $id)->update([
                'amount' => Money::round($amount),
                'period_key' => $periodKey,
                'cost_centre_id' => $costCentreId,
                'status' => 'open',
                'released_at' => null,
                'updated_at' => now(),
            ]);

            return (int) $id;
        }

        return (int) DB::table('budget_commitments')->insertGetId([
            'tenant_id' => $tenantId,
            'account_id' => $accountId,
            'cost_centre_id' => $costCentreId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'period_key' => $periodKey,
            'amount' => Money::round($amount),
            'status' => 'open',
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Release commitments when the source document is cancelled or fully billed.
     */
    public function releaseCommitment(int $tenantId, string $sourceType, int $sourceId): int
    {
        return DB::table('budget_commitments')
            ->where('tenant_id', $tenantId)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('status', 'open')
            ->update(['status' => 'released', 'released_at' => now(), 'updated_at' => now()]);
    }

    public function committedFor(int $tenantId, int $accountId): float
    {
        return Money::round((float) DB::table('budget_commitments')
            ->where('tenant_id', $tenantId)
            ->where('account_id', $accountId)
            ->where('status', 'open')
            ->sum('amount'));
    }

    /**
     * Budget vs Actual vs Committed report for a budget.
     */
    public function varianceReport(int $budgetId): array
    {
        $budget = DB::table('budgets')->where('id', $budgetId)->firstOrFail();
        $lines = DB::table('budget_lines')
            ->where('budget_id', $budgetId)
            ->groupBy('account_id')
            ->selectRaw('account_id, SUM(amount) as budgeted')
            ->get();

        $out = [];
        foreach ($lines as $line) {
            $actual = (float) (DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->where('e.tenant_id', $budget->tenant_id)
                ->whereIn('e.status', ['posted', 'reversed'])
                ->where('l.account_id', $line->account_id)
                ->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) as net')
                ->value('net') ?? 0);

            $budgeted = Money::round($line->budgeted);
            $actualRounded = Money::round(abs($actual));
            $committed = $this->committedFor((int) $budget->tenant_id, (int) $line->account_id);
            $variance = Money::round($budgeted - $actualRounded);
            $variancePct = $budgeted > 0 ? round(($variance / $budgeted) * 100, 2) : 0.0;

            $out[] = [
                'account_id' => (int) $line->account_id,
                'budgeted' => $budgeted,
                'actual' => $actualRounded,
                'committed' => $committed,
                'available' => Money::round($budgeted - $actualRounded - $committed),
                'variance' => $variance,
                'variance_pct' => $variancePct,
            ];
        }

        return $out;
    }

    /**
     * Check if a proposed amount breaches a hard block for an account.
     */
    public function assertWithinBudget(int $tenantId, int $accountId, float $proposedAmount, bool $hasOverride = false): void
    {
        $budget = DB::table('budgets')->where('tenant_id', $tenantId)->whereIn('status', ['approved', 'locked'])->orderByDesc('id')->first();
        if (! $budget) {
            return;
        }
        $budgeted = (float) DB::table('budget_lines')->where('budget_id', $budget->id)->where('account_id', $accountId)->sum('amount');
        if ($budgeted <= 0) {
            return;
        }
        $actual = abs((float) (DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('e.status', ['posted', 'reversed'])
            ->where('l.account_id', $accountId)
            ->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) as net')
            ->value('net') ?? 0));

        if (($actual + $this->committedFor($tenantId, $accountId) + $proposedAmount) > $budgeted && ! $hasOverride) {
            throw new AccountingException("Budget hard block exceeded for account #{$accountId}. Remaining: " . Money::format(max(0, $budgeted - $actual)));
        }
    }
}
