<?php

namespace App\Services\Projects;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Services\Accounting\PeriodGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §10-03: real project profitability needs costs that reached the ledger, not a
 * number typed into a field. Every project cost posts a balanced journal and is
 * frozen with the entry id, so project margin is auditable back to the accounts.
 */
class ProjectCostService
{
    public function __construct(private JournalService $journals)
    {
    }

    /**
     * @param array{cost_type?:string,amount:mixed,cost_date?:string,payment_method?:string,paid_to?:string,description?:string} $v
     * @return int project_costs.id
     */
    public function add(int $tenantId, int $projectId, array $v): int
    {
        $amount = Money::round($v['amount'] ?? 0);
        if ($amount <= 0) {
            throw new AccountingException(t('قيمة كلفة المشروع يجب أن تكون أكبر من صفر.'));
        }

        $date = (string) ($v['cost_date'] ?? date('Y-m-d'));
        $type = (string) ($v['cost_type'] ?? 'expense');

        return DB::transaction(function () use ($tenantId, $projectId, $v, $amount, $date, $type) {
            $project = $this->project($tenantId, $projectId);
            PeriodGuard::assertOpen($date, $tenantId);

            $id = (int) DB::table('project_costs')->insertGetId([
                'tenant_id' => $tenantId,
                'project_id' => (int) $project->id,
                'cost_type' => $type,
                'amount' => $amount,
                'journal_entry_id' => null,
                'cost_date' => $date,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $creditRole = match ((string) ($v['payment_method'] ?? 'cash')) {
                'bank', 'transfer' => 'bank',
                'payable', 'credit' => 'payable',
                'cheque' => 'cheques_out',
                default => 'cash',
            };

            $entryId = $this->journals->post($tenantId, $date,
                'كلفة مشروع ' . ($project->code ?? $project->id) . ' - ' . $type,
                [
                    ['role' => 'general_expense', 'debit' => $amount, 'description' => $v['description'] ?? 'كلفة مشروع'],
                    ['role' => $creditRole, 'credit' => $amount, 'description' => $v['paid_to'] ?? 'كلفة مشروع'],
                ],
                ['source_type' => 'project_cost', 'source_id' => $id, 'posting_key' => "project_cost:{$id}"]
            );

            DB::table('project_costs')->where('id', $id)->update([
                'journal_entry_id' => $entryId, 'updated_at' => now(),
            ]);

            if (Schema::hasColumn('projects', 'actual_cost')) {
                DB::table('projects')->where('id', $project->id)->increment('actual_cost', $amount);
            }

            AuditService::log('project_cost.posted', 'project_cost', $id, null,
                ['amount' => $amount, 'cost_type' => $type, 'journal_entry_id' => $entryId], null, $tenantId);

            return $id;
        });
    }

    /** Tenant-safe project lookup (legacy installs have no projects.tenant_id). */
    public function project(int $tenantId, int $projectId): object
    {
        $query = DB::table('projects')->where('id', $projectId);
        if (Schema::hasColumn('projects', 'tenant_id')) {
            $query->where('tenant_id', $tenantId);
        } else {
            $query->whereIn('customer_id', DB::table('contacts')->where('tenant_id', $tenantId)->select('id'));
        }

        $project = $query->first();
        if (!$project) {
            throw new AccountingException(t('المشروع غير موجود أو لا ينتمي لهذه المنشأة.'));
        }

        return $project;
    }

    /** @return array{project_id:int,contract_value:float,budget:float,cost_posted:float,by_type:array<string,float>,entries:int,margin:float,budget_consumed:float} */
    public function summary(int $tenantId, int $projectId): array
    {
        $project = $this->project($tenantId, $projectId);

        $rows = DB::table('project_costs')
            ->where('tenant_id', $tenantId)
            ->where('project_id', (int) $project->id)
            ->get();

        $byType = [];
        foreach ($rows as $r) {
            $byType[$r->cost_type] = Money::round(($byType[$r->cost_type] ?? 0) + (float) $r->amount);
        }

        $posted = Money::round($rows->sum('amount'));
        $contract = (float) ($project->contract_value ?? 0);
        $budget = (float) ($project->expected_cost ?? 0);
        $cost = $posted > 0 ? $posted : $budget;

        return [
            'project_id' => (int) $project->id,
            'contract_value' => $contract,
            'budget' => $budget,
            'cost_posted' => $posted,
            'by_type' => $byType,
            'entries' => $rows->count(),
            'margin' => $contract > 0 ? Money::round($contract - $cost) : 0.0,
            'budget_consumed' => $budget > 0 ? round($posted / $budget * 100, 1) : 0.0,
        ];
    }
}
