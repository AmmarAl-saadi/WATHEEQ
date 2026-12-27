<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * FR-A3: Group consolidation, currency translation, matched intercompany
 * eliminations and consolidated statements.
 */
class ConsolidationService
{
    public function createGroup(int $tenantId, string $name, int $parentCompanyId, string $currency = 'JOD', ?int $translationReserveAccountId = null): int
    {
        return DB::table('consolidation_groups')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'parent_company_id' => $parentCompanyId,
            'reporting_currency' => $currency,
            'translation_reserve_account_id' => $translationReserveAccountId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * A member states both the company it represents and the ledger (tenant)
     * that holds that company's books, so consolidation never compares a
     * tenant id against a company id.
     */
    public function addMember(
        int $groupId,
        int $companyId,
        float $ownershipPct = 100.0,
        string $method = 'full',
        ?int $tenantId = null,
        bool $allowCrossTenant = false
    ): int {
        $group = DB::table('consolidation_groups')->where('id', $groupId)->firstOrFail();
        $resolvedTenantId = $tenantId ?? (int) $group->tenant_id;

        if (! $allowCrossTenant && $resolvedTenantId !== (int) $group->tenant_id) {
            throw new AccountingException('Cross-tenant consolidation member is not allowed without platform admin ownership authorization.');
        }

        return DB::table('consolidation_members')->insertGetId([
            'group_id' => $groupId,
            'company_id' => $companyId,
            'tenant_id' => $resolvedTenantId,
            'ownership_pct' => $ownershipPct,
            'method' => $method,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Run consolidation for a period, applying rates, then eliminate matched
     * intercompany balances and record whatever could not be matched.
     */
    public function runConsolidation(
        int $groupId,
        string $periodKey,
        array $rates = [],
        array $eliminations = [],
        ?int $userId = null,
        ?int $tenantId = null,
        bool $enforceSameTenant = false
    ): int {
        return DB::transaction(function () use ($groupId, $periodKey, $rates, $eliminations, $userId, $tenantId, $enforceSameTenant): int {
            $groupQuery = DB::table('consolidation_groups')->where('id', $groupId);
            if ($tenantId !== null) {
                $groupQuery->where('tenant_id', $tenantId);
            }
            $group = $groupQuery->firstOrFail();

            // Supersede any prior run for the same group + period
            DB::table('consolidation_runs')
                ->where('group_id', $groupId)
                ->where('period_key', $periodKey)
                ->where('status', '!=', 'superseded')
                ->update(['status' => 'superseded', 'updated_at' => now()]);

            $runId = DB::table('consolidation_runs')->insertGetId([
                'group_id' => $groupId,
                'period_key' => $periodKey,
                'status' => 'draft',
                'rates_json' => json_encode($rates),
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $members = DB::table('consolidation_members')->where('group_id', $groupId)->get();
            $maps = DB::table('consolidation_account_map')->where('group_id', $groupId)->get()->keyBy('member_account_id');

            $byCode = [];

            foreach ($members as $member) {
                $rate = (float) ($rates[$member->company_id]['closing'] ?? 1.0);
                $memberTenant = (int) ($member->tenant_id ?? $group->tenant_id);
                if ($enforceSameTenant && $memberTenant !== (int) $group->tenant_id) {
                    throw new AccountingException('Cross-tenant consolidation member blocked.');
                }
                $rows = DB::table('journal_entry_lines as l')
                    ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                    ->join('accounts as a', 'a.id', '=', 'l.account_id')
                    ->whereIn('e.status', ['posted', 'reversed'])
                    ->where('e.tenant_id', $memberTenant)
                    ->where('e.date', '<=', $periodKey . '-31')
                    ->groupBy('l.account_id', 'a.code', 'a.name', 'a.type')
                    ->selectRaw('l.account_id, a.code, a.name, a.type, SUM(l.debit) as total_debit, SUM(l.credit) as total_credit')
                    ->get();

                foreach ($rows as $row) {
                    $mapped = $maps->get($row->account_id);
                    $code = $mapped ? $mapped->group_account_code : $row->code;
                    $name = $mapped ? $mapped->group_account_name : $row->name;
                    $type = $mapped ? $mapped->account_type : $row->type;

                    $debit = Money::round((float) $row->total_debit * $rate * ((float) $member->ownership_pct / 100));
                    $credit = Money::round((float) $row->total_credit * $rate * ((float) $member->ownership_pct / 100));

                    DB::table('consolidation_run_lines')->insert([
                        'run_id' => $runId,
                        'group_account_code' => $code,
                        'group_account_name' => $name,
                        'account_type' => $type,
                        'debit' => $debit,
                        'credit' => $credit,
                        'source_company_id' => $member->company_id,
                        'elimination_flag' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $byCode[$code] ??= ['name' => $name, 'type' => $type, 'debit' => 0, 'credit' => 0];
                    $byCode[$code]['debit'] += Money::toFils($debit);
                    $byCode[$code]['credit'] += Money::toFils($credit);
                }
            }

            // Automatic matching: a group account carrying both a debit and a
            // credit balance across members is an intercompany pair. Eliminate
            // the matched portion and report the unmatched residual per code.
            $unmatched = [];
            foreach ($byCode as $code => $totals) {
                if ($totals['debit'] <= 0 || $totals['credit'] <= 0) {
                    continue;
                }
                $matchedFils = min($totals['debit'], $totals['credit']);
                $residualFils = abs($totals['debit'] - $totals['credit']);

                DB::table('consolidation_run_lines')->insert([
                    'run_id' => $runId,
                    'group_account_code' => $code,
                    'group_account_name' => $totals['name'] . ' — IC elimination',
                    'account_type' => $totals['type'],
                    'debit' => $totals['debit'] > $totals['credit'] ? Money::fromFils($matchedFils) : 0,
                    'credit' => $totals['credit'] >= $totals['debit'] ? Money::fromFils($matchedFils) : 0,
                    'source_company_id' => null,
                    'elimination_flag' => true,
                    'elimination_reason' => 'Matched intercompany balance',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($residualFils !== 0) {
                    $unmatched[] = [
                        'code' => $code,
                        'name' => $totals['name'],
                        'residual' => Money::fromFils($residualFils),
                        'side' => $totals['debit'] > $totals['credit'] ? 'debit' : 'credit',
                    ];
                }
            }

            // Manual eliminations stay available for judgemental adjustments.
            foreach ($eliminations as $elim) {
                DB::table('consolidation_run_lines')->insert([
                    'run_id' => $runId,
                    'group_account_code' => $elim['group_account_code'],
                    'group_account_name' => $elim['group_account_name'] ?? 'Intercompany Elimination',
                    'account_type' => $elim['account_type'] ?? 'asset',
                    'debit' => Money::round($elim['debit'] ?? 0),
                    'credit' => Money::round($elim['credit'] ?? 0),
                    'source_company_id' => null,
                    'elimination_flag' => true,
                    'elimination_reason' => $elim['reason'] ?? 'Matched intercompany balance',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('consolidation_runs')->where('id', $runId)->update([
                'unmatched_ic_json' => json_encode($unmatched),
                'updated_at' => now(),
            ]);

            return $runId;
        });
    }

    public function approve(int $runId, int $userId, ?int $tenantId = null): void
    {
        if ($tenantId !== null) {
            $ownsRun = DB::table('consolidation_runs as r')
                ->join('consolidation_groups as g', 'g.id', '=', 'r.group_id')
                ->where('r.id', $runId)
                ->where('g.tenant_id', $tenantId)
                ->exists();
            if (! $ownsRun) {
                throw new AccountingException('Consolidation run does not belong to this tenant.');
            }
        }

        DB::table('consolidation_runs')->where('id', $runId)->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'updated_at' => now(),
        ]);
    }

    public function getTrialBalance(int $runId, ?int $tenantId = null): array
    {
        if ($tenantId !== null) {
            $ownsRun = DB::table('consolidation_runs as r')
                ->join('consolidation_groups as g', 'g.id', '=', 'r.group_id')
                ->where('r.id', $runId)
                ->where('g.tenant_id', $tenantId)
                ->exists();
            if (! $ownsRun) {
                return [];
            }
        }

        return DB::table('consolidation_run_lines')
            ->where('run_id', $runId)
            ->groupBy('group_account_code', 'group_account_name', 'account_type')
            ->selectRaw('group_account_code, group_account_name, account_type, SUM(debit) as debit, SUM(credit) as credit')
            ->get()
            ->map(fn ($r) => [
                'code' => $r->group_account_code,
                'name' => $r->group_account_name,
                'type' => $r->account_type,
                'debit' => Money::round($r->debit),
                'credit' => Money::round($r->credit),
                'net' => Money::round((float) $r->debit - (float) $r->credit),
            ])
            ->all();
    }

    /**
     * Consolidated statement totals, net of eliminations.
     */
    public function getStatement(int $runId, ?int $tenantId = null): array
    {
        $totals = ['asset' => 0.0, 'liability' => 0.0, 'equity' => 0.0, 'revenue' => 0.0, 'expense' => 0.0];
        if ($tenantId !== null) {
            $ownsRun = DB::table('consolidation_runs as r')
                ->join('consolidation_groups as g', 'g.id', '=', 'r.group_id')
                ->where('r.id', $runId)
                ->where('g.tenant_id', $tenantId)
                ->exists();
            if (! $ownsRun) {
                $totals['profit'] = 0.0;
                $totals['equity_total'] = 0.0;

                return $totals;
            }
        }
        $rows = DB::table('consolidation_run_lines')
            ->where('run_id', $runId)
            ->groupBy('account_type')
            ->selectRaw('account_type, SUM(debit) as debit, SUM(credit) as credit')
            ->get();

        foreach ($rows as $row) {
            $type = strtolower((string) $row->account_type);
            if (! array_key_exists($type, $totals)) {
                continue;
            }
            $net = (float) $row->debit - (float) $row->credit;
            // Debit-natured accounts keep debit minus credit; credit-natured flip.
            $totals[$type] = in_array($type, ['asset', 'expense'], true)
                ? Money::round($net)
                : Money::round(-$net);
        }

        $totals['profit'] = Money::round($totals['revenue'] - $totals['expense']);
        $totals['equity_total'] = Money::round($totals['equity'] + $totals['profit']);

        return $totals;
    }
}
