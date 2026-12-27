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
        // QA-009: Verify target stage belongs to a pipeline owned by $tenantId
        $stageId = (int) ($data['stage_id'] ?? 0);
        $stageOwned = DB::table('crm_stages as s')
            ->join('crm_pipelines as p', 'p.id', '=', 's.pipeline_id')
            ->where('s.id', $stageId)
            ->where('p.tenant_id', $tenantId)
            ->exists();

        if (!$stageOwned) {
            throw new AccountingException(t('المرحلة المختارة غير موجودة في مسارات هذه المنشأة.'));
        }

        if (!empty($data['customer_id'])) {
            $custOwned = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $data['customer_id'])
                ->exists();
            if (!$custOwned) {
                throw new AccountingException(t('العميل المحدد غير موجود في هذه المنشأة.'));
            }
        }

        if (!empty($data['contact_id'])) {
            $contactOwned = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $data['contact_id'])
                ->exists();
            if (!$contactOwned) {
                throw new AccountingException(t('جهة الاتصال المحددة غير موجودة في هذه المنشأة.'));
            }
        }

        return DB::transaction(function () use ($tenantId, $data, $userId, $stageId): int {
            $id = (int) DB::table('crm_opportunities')->insertGetId([
                'tenant_id' => $tenantId,
                'customer_id' => !empty($data['customer_id']) ? (int) $data['customer_id'] : null,
                'contact_id' => !empty($data['contact_id']) ? (int) $data['contact_id'] : null,
                'name' => $data['name'],
                'value' => Money::round($data['value'] ?? 0),
                'currency' => $data['currency'] ?? 'JOD',
                'stage_id' => $stageId,
                'owner_id' => $data['owner_id'] ?? $userId,
                'expected_close' => $data['expected_close'] ?? null,
                'source' => $data['source'] ?? null,
                'checklist_completed' => (bool) ($data['checklist_completed'] ?? false),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('crm_stage_history')->insert([
                'opportunity_id' => $id,
                'stage_id' => $stageId,
                'entered_at' => now(),
                'by_user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        });
    }

    public function moveStage(int $opportunityId, int $newStageId, ?string $reason = null, ?int $userId = null, ?int $tenantId = null): void
    {
        DB::transaction(function () use ($opportunityId, $newStageId, $reason, $userId, $tenantId): void {
            $oppQuery = DB::table('crm_opportunities')->where('id', $opportunityId);
            if ($tenantId !== null) {
                $oppQuery->where('tenant_id', $tenantId);
            }
            $opp = $oppQuery->first();
            if (!$opp) {
                throw new AccountingException(t('الفرصة البيعية غير موجودة في هذه المنشأة.'));
            }

            $ownerTenantId = (int) $opp->tenant_id;

            // QA-009: Target stage MUST belong to a pipeline owned by the same tenant as the opportunity
            $stage = DB::table('crm_stages as s')
                ->join('crm_pipelines as p', 'p.id', '=', 's.pipeline_id')
                ->where('s.id', $newStageId)
                ->where('p.tenant_id', $ownerTenantId)
                ->select('s.*')
                ->first();

            if (!$stage) {
                throw new AccountingException(t('المرحلة المستهدفة لا تنتمي لهذه المنشأة.'));
            }

            // QA-105: Localized error messages
            if ($stage->is_lost && empty(trim((string) $reason))) {
                throw new AccountingException(t('نقل الفرصة إلى مرحلة الخسارة يتطلب إدخال سبب الخسارة.'));
            }
            if ($stage->requires_checklist && ! $opp->checklist_completed) {
                throw new AccountingException(t('يجب إكمال قائمة التحقق قبل الانتقال إلى هذه المرحلة.'));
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

            DB::table('crm_opportunities')
                ->where('tenant_id', $ownerTenantId)
                ->where('id', $opportunityId)
                ->update([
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
            ->join('crm_pipelines as p', 'p.id', '=', 's.pipeline_id')
            ->where('o.tenant_id', $tenantId)
            ->where('p.tenant_id', $tenantId)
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
