<?php

namespace App\Services\Commercial;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/**
 * FR-B1: CRM opportunities, pipeline stages, stage history, and weighted forecasting.
 */
class CrmPipelineService
{
    public function createOpportunity(int $tenantId, array $data, ?int $userId = null): int
    {
        return DB::transaction(function () use ($tenantId, $data, $userId): int {
            $id = DB::table('crm_opportunities')->insertGetId([
                'tenant_id' => $tenantId,
                'customer_id' => $data['customer_id'] ?? null,
                'contact_id' => $data['contact_id'] ?? null,
                'name' => $data['name'],
                'value' => Money::round($data['value'] ?? 0),
                'currency' => $data['currency'] ?? 'JOD',
                'stage_id' => (int) $data['stage_id'],
                'owner_id' => $data['owner_id'] ?? $userId,
                'expected_close' => $data['expected_close'] ?? null,
                'source' => $data['source'] ?? null,
                'checklist_completed' => (bool) ($data['checklist_completed'] ?? false),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('crm_stage_history')->insert([
                'opportunity_id' => $id,
                'stage_id' => (int) $data['stage_id'],
                'entered_at' => now(),
                'by_user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });
    }

    public function moveStage(int $opportunityId, int $newStageId, ?string $reason = null, ?int $userId = null): void
    {
        DB::transaction(function () use ($opportunityId, $newStageId, $reason, $userId): void {
            $opp = DB::table('crm_opportunities')->where('id', $opportunityId)->firstOrFail();
            $stage = DB::table('crm_stages')->where('id', $newStageId)->firstOrFail();

            if ($stage->is_lost && empty($reason)) {
                throw new AccountingException('Moving an opportunity to lost requires a reason.');
            }
            if ($stage->requires_checklist && ! $opp->checklist_completed) {
                throw new AccountingException('Checklist must be completed before entering this stage.');
            }

            DB::table('crm_stage_history')
                ->where('opportunity_id', $opportunityId)
                ->whereNull('left_at')
                ->update(['left_at' => now(), 'updated_at' => now()]);

            DB::table('crm_stage_history')->insert([
                'opportunity_id' => $opportunityId,
                'stage_id' => $newStageId,
                'entered_at' => now(),
                'by_user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('crm_opportunities')->where('id', $opportunityId)->update([
                'stage_id' => $newStageId,
                'won_lost_reason' => $reason ?? $opp->won_lost_reason,
                'closed_at' => ($stage->is_won || $stage->is_lost) ? now() : null,
                'updated_at' => now(),
            ]);
        });
    }

    public function forecast(int $tenantId): array
    {
        $rows = DB::table('crm_opportunities as o')
            ->join('crm_stages as s', 's.id', '=', 'o.stage_id')
            ->where('o.tenant_id', $tenantId)
            ->where('s.is_lost', false)
            ->select('o.value', 's.probability')
            ->get();

        $unweighted = 0;
        $weighted = 0;
        foreach ($rows as $r) {
            $fils = Money::toFils($r->value);
            $unweighted += $fils;
            $weighted += (int) round($fils * ($r->probability / 100.0));
        }

        return [
            'label' => 'forecast',
            'unweighted' => Money::fromFils($unweighted),
            'weighted' => Money::fromFils($weighted),
        ];
    }
}
