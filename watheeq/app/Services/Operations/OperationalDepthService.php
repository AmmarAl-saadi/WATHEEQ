<?php

namespace App\Services\Operations;

use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\InventoryService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FR-C1..FR-C6: Operational depth — attendance, asset disposal, work orders,
 * progress billing, replenishment and the offline POS queue.
 */
class OperationalDepthService
{
    public function __construct(
        private readonly JournalService $journals,
    ) {}

    /**
     * FR-C1: Compute worked minutes for a shift, including night shifts crossing midnight.
     */
    public function computeShiftMinutes(string $inTime, string $outTime): int
    {
        $in = Carbon::parse($inTime);
        $out = Carbon::parse($outTime);
        if ($out->lt($in)) {
            $out->addDay();
        }
        return (int) $in->diffInMinutes($out);
    }

    /**
     * FR-C2: Record an asset disposal with its gain/loss journal entry.
     * Enforces tenant ownership, reads cost & accumDep authoritatively from fixed_assets,
     * marks the asset disposed atomically, and refuses a second disposal (QA-009, QA-073).
     */
    public function recordAssetDisposal(
        int $tenantId,
        int $assetId,
        string $kind,
        string $date,
        float $cost,
        float $accumDep,
        float $proceeds,
        bool $requireAssetRow = false
    ): int {
        return DB::transaction(function () use ($tenantId, $assetId, $kind, $date, $cost, $accumDep, $proceeds, $requireAssetRow): int {
            $assetRow = DB::table('fixed_assets')->where('id', $assetId)->lockForUpdate()->first();
            if ($assetRow && (int) $assetRow->tenant_id !== $tenantId) {
                throw new AccountingException(t('الأصل الثابت المحدد لا ينتمي لهذه المنشأة.'));
            }
            if (!$assetRow && $requireAssetRow) {
                throw new AccountingException(t('الأصل الثابت غير موجود في هذه المنشأة.'));
            }

            if (
                DB::table('asset_disposals')
                    ->where('tenant_id', $tenantId)
                    ->where('asset_id', $assetId)
                    ->exists()
                || ($assetRow && (($assetRow->status ?? 'active') === 'disposed' || !empty($assetRow->disposed_at)))
            ) {
                throw new AccountingException(t('تم استبعاد الأصل الثابت #:id مسبقاً ولا يمكن استبعاده مرة أخرى.', ['id' => $assetId]));
            }

            // Read purchase_cost & accumulated_depreciation authoritatively from fixed_assets when present (QA-073)
            if ($assetRow) {
                $cost = Money::round((float) ($assetRow->purchase_cost ?? 0));
                $accumDep = Money::round((float) ($assetRow->accumulated_depreciation ?? 0));
            } else {
                $cost = Money::round($cost);
                $accumDep = Money::round($accumDep);
            }
            $proceeds = Money::round($proceeds);

            $nbv = Money::round($cost - $accumDep);
            $gainLoss = Money::round($proceeds - $nbv);

            $accumulated = AccountResolver::account($tenantId, 'accumulated_depreciation');
            $asset = AccountResolver::account($tenantId, 'fixed_asset');
            $cash = AccountResolver::account($tenantId, 'cash');

            $lines = [];
            if (Money::toFils($accumDep) > 0) {
                $lines[] = ['account_id' => (int) $accumulated->id, 'debit' => $accumDep, 'credit' => 0.0];
            }
            if (Money::toFils($proceeds) > 0) {
                $lines[] = ['account_id' => (int) $cash->id, 'debit' => $proceeds, 'credit' => 0.0];
            }
            if (Money::toFils($cost) > 0) {
                $lines[] = ['account_id' => (int) $asset->id, 'debit' => 0.0, 'credit' => $cost];
            }

            if (Money::toFils($gainLoss) > 0) {
                $gain = AccountResolver::account($tenantId, 'gain_on_disposal');
                $lines[] = ['account_id' => (int) $gain->id, 'debit' => 0.0, 'credit' => $gainLoss];
            } elseif (Money::toFils($gainLoss) < 0) {
                $loss = AccountResolver::account($tenantId, 'loss_on_disposal');
                $lines[] = ['account_id' => (int) $loss->id, 'debit' => Money::round(abs($gainLoss)), 'credit' => 0.0];
            }

            $entryId = $this->journals->post(
                $tenantId,
                $date,
                "Asset disposal #{$assetId} ({$kind})",
                $lines,
                [
                    'source_type' => 'asset_disposal',
                    'source_id' => $assetId,
                    'posting_key' => "asset_disposal:{$tenantId}:{$assetId}",
                ]
            );

            $disposalId = (int) DB::table('asset_disposals')->insertGetId([
                'tenant_id' => $tenantId,
                'asset_id' => $assetId,
                'kind' => $kind,
                'disposal_date' => $date,
                'proceeds' => $proceeds,
                'net_book_value' => $nbv,
                'gain_loss' => $gainLoss,
                'journal_entry_id' => $entryId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($assetRow) {
                $assetUpdate = [
                    'book_value' => 0.000,
                    'updated_at' => now(),
                ];
                if (Schema::hasColumn('fixed_assets', 'status')) {
                    $assetUpdate['status'] = 'disposed';
                }
                if (Schema::hasColumn('fixed_assets', 'disposed_at')) {
                    $assetUpdate['disposed_at'] = now();
                }
                DB::table('fixed_assets')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $assetId)
                    ->update($assetUpdate);
            }

            return $disposalId;
        });
    }

    /**
     * FR-C3: Complete a manufacturing work order, absorbing material, labour and
     * overhead into inventory (Dr inventory / Cr WIP) AND receiving finished stock
     * into products.quantity inside the same transaction so Inventory GL never drifts (QA-009, QA-068).
     */
    public function completeWorkOrder(
        int $tenantId,
        int $productId,
        float $qty,
        float $materialCost,
        float $labourCost,
        float $overheadCost,
        bool $requireProduct = false
    ): array {
        if ($qty <= 0) {
            throw new AccountingException(t('الكمية المنتجة يجب أن تكون أكبر من صفر.'));
        }

        $total = Money::round($materialCost + $labourCost + $overheadCost);
        $unit = Money::round($total / $qty);

        $id = DB::transaction(function () use ($tenantId, $productId, $qty, $materialCost, $labourCost, $overheadCost, $total, $unit, $requireProduct): int {
            $product = DB::table('products')->where('id', $productId)->first();
            if ($product && (int) $product->tenant_id !== $tenantId) {
                throw new AccountingException(t('الصنف المحدد لا ينتمي لهذه المنشأة.'));
            }
            if (!$product && $requireProduct) {
                throw new AccountingException(t('الصنف المحدد غير موجود في هذه المنشأة.'));
            }

            $wip = AccountResolver::account($tenantId, 'work_in_progress');
            $inventory = AccountResolver::account($tenantId, 'inventory');

            $entryId = $this->journals->post(
                $tenantId,
                now()->toDateString(),
                "Work order completion: product #{$productId}",
                [
                    ['account_id' => (int) $inventory->id, 'debit' => $total, 'credit' => 0.0],
                    ['account_id' => (int) $wip->id, 'debit' => 0.0, 'credit' => $total],
                ],
                [
                    'source_type' => 'work_order',
                    'source_id' => $productId,
                    'posting_key' => "work_order:{$tenantId}:" . uniqid('', true),
                ]
            );

            $woId = (int) DB::table('work_orders')->insertGetId([
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'qty_planned' => Money::round($qty),
                'qty_completed' => Money::round($qty),
                'material_cost' => Money::round($materialCost),
                'labour_cost' => Money::round($labourCost),
                'overhead_cost' => Money::round($overheadCost),
                'status' => 'completed',
                'journal_entry_id' => $entryId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // QA-068: Receive finished product stock atomically with the GL debit to Inventory
            if ($product) {
                app(InventoryService::class)->receive(
                    $tenantId,
                    (int) $product->id,
                    Money::round($qty),
                    $unit,
                    'work_order_in',
                    'work_order',
                    $woId,
                    now()->toDateString(),
                    "Work order #{$woId}"
                );
            }

            return $woId;
        });

        return ['id' => $id, 'total_cost' => $total, 'unit_cost' => $unit];
    }

    /**
     * FR-C4: Create a project progress billing with retention withheld and post it.
     * Enforces tenant project ownership, omits 0.000 net receivable line on 100% retention,
     * and atomically updates projects.billed_amount (QA-009, QA-072).
     */
    public function createProgressBilling(
        int $tenantId,
        int $projectId,
        string $periodKey,
        float $gross,
        float $retentionPct,
        bool $requireProject = false
    ): array {
        $grossFils = Money::toFils($gross);
        if ($grossFils <= 0) {
            throw new AccountingException(t('القيمة الإجمالية للمستخلص يجب أن تكون أكبر من صفر.'));
        }
        $retFils = (int) round($grossFils * ($retentionPct / 100.0));
        $retFils = max(0, min($grossFils, $retFils));
        $netFils = $grossFils - $retFils;

        $id = DB::transaction(function () use ($tenantId, $projectId, $periodKey, $grossFils, $retFils, $netFils, $requireProject): int {
            $project = DB::table('projects')->where('id', $projectId)->lockForUpdate()->first();
            if ($project && (int) $project->tenant_id !== $tenantId) {
                throw new AccountingException(t('المشروع المحدد لا ينتمي لهذه المنشأة.'));
            }
            if (!$project && $requireProject) {
                throw new AccountingException(t('المشروع المحدد غير موجود في هذه المنشأة.'));
            }

            $receivable = AccountResolver::account($tenantId, 'receivable');
            $retention = AccountResolver::account($tenantId, 'retention_receivable');
            $revenue = AccountResolver::account($tenantId, 'revenue');

            // QA-072: Omit 0.000 lines cleanly (supports 0% AND 100% retention without crashing JournalService)
            $lines = [
                ['account_id' => (int) $revenue->id, 'debit' => 0.0, 'credit' => Money::fromFils($grossFils)],
            ];
            if ($netFils > 0) {
                $lines[] = ['account_id' => (int) $receivable->id, 'debit' => Money::fromFils($netFils), 'credit' => 0.0];
            }
            if ($retFils > 0) {
                $lines[] = ['account_id' => (int) $retention->id, 'debit' => Money::fromFils($retFils), 'credit' => 0.0];
            }

            $entryId = $this->journals->post(
                $tenantId,
                now()->toDateString(),
                "Progress billing project #{$projectId} ({$periodKey})",
                $lines,
                [
                    'source_type' => 'progress_billing',
                    'source_id' => $projectId,
                    'posting_key' => "progress_billing:{$tenantId}:{$projectId}:{$periodKey}",
                ]
            );

            $billingId = (int) DB::table('progress_billings')->insertGetId([
                'tenant_id' => $tenantId,
                'project_id' => $projectId,
                'period_key' => $periodKey,
                'gross_amount' => Money::fromFils($grossFils),
                'retention_amount' => Money::fromFils($retFils),
                'net_amount' => Money::fromFils($netFils),
                'status' => 'posted',
                'journal_entry_id' => $entryId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($project && Schema::hasColumn('projects', 'billed_amount')) {
                DB::table('projects')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $projectId)
                    ->increment('billed_amount', Money::fromFils($grossFils));
            }

            return $billingId;
        });

        return [
            'id' => $id,
            'gross' => Money::fromFils($grossFils),
            'retention' => Money::fromFils($retFils),
            'net' => Money::fromFils($netFils),
        ];
    }

    /**
     * FR-C5: Suggested replenishment quantity covering lead-time demand + safety stock - onHand.
     */
    public function suggestedReorderQty(float $avgDailyUsage, int $leadTimeDays, float $safetyStock, float $onHand): float
    {
        $target = ($avgDailyUsage * $leadTimeDays) + $safetyStock;
        return Money::round(max(0.0, $target - $onHand));
    }

    /**
     * FR-C6: Enqueue an offline POS cash sale idempotently under the configured cap.
     */
    public function enqueueOfflinePosSale(int $tenantId, string $terminalId, int $localSeq, array $payload, float $cap = 500.0): int
    {
        $total = (float) ($payload['total'] ?? 0);
        if ($total > $cap) {
            throw new AccountingException(t('قيمة بيع نقطة البيع دون اتصال تتجاوز الحد الأقصى المسموح (:cap).', ['cap' => Money::format($cap)]));
        }

        $existing = DB::table('pos_offline_queue')
            ->where('tenant_id', $tenantId)
            ->where('terminal_id', $terminalId)
            ->where('local_seq', $localSeq)
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('pos_offline_queue')->insertGetId([
            'tenant_id' => $tenantId,
            'terminal_id' => $terminalId,
            'local_seq' => $localSeq,
            'payload_json' => json_encode($payload),
            'status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * FR-C6 Replay: Reconcile and post a queued offline POS cash sale atomically (QA-057).
     *
     * @return int journal_entries.id
     */
    public function replayOfflinePosSale(int $tenantId, int $queueId): int
    {
        return DB::transaction(function () use ($tenantId, $queueId): int {
            $row = DB::table('pos_offline_queue')
                ->where('tenant_id', $tenantId)
                ->where('id', $queueId)
                ->lockForUpdate()
                ->first();

            if (!$row) {
                throw new AccountingException(t('سجل البيع دون اتصال غير موجود في هذه المنشأة.'));
            }
            if (($row->status ?? '') === 'replayed' || !empty($row->replayed_at)) {
                throw new AccountingException(t('تمت مزامنة وترحيل سجل البيع هذا مسبقاً.'));
            }

            $payload = json_decode((string) ($row->payload_json ?? '{}'), true);
            $total = Money::round((float) ($payload['total'] ?? 0));
            if (Money::toFils($total) <= 0) {
                throw new AccountingException(t('قيمة سجل البيع دون اتصال غير صالحة للترحيل.'));
            }

            $entryId = $this->journals->post(
                $tenantId,
                now()->toDateString(),
                t('مزامنة بيع POS دون اتصال (:term #:seq)', ['term' => $row->terminal_id, 'seq' => $row->local_seq]),
                [
                    ['role' => 'cash', 'debit' => $total, 'description' => "POS Offline {$row->terminal_id}#{$row->local_seq}"],
                    ['role' => 'revenue', 'credit' => $total, 'description' => "POS Offline Revenue {$row->terminal_id}#{$row->local_seq}"],
                ],
                [
                    'source_type' => 'pos_offline',
                    'source_id' => $queueId,
                    'posting_key' => "pos_offline:{$tenantId}:{$queueId}",
                ]
            );

            DB::table('pos_offline_queue')
                ->where('tenant_id', $tenantId)
                ->where('id', $queueId)
                ->update([
                    'status' => 'replayed',
                    'replayed_at' => now(),
                    'updated_at' => now(),
                ]);

            AuditService::log(
                'pos.offline.replayed',
                'pos_offline_queue',
                $queueId,
                ['status' => 'queued'],
                ['status' => 'replayed', 'total' => $total, 'journal_entry_id' => $entryId],
                null,
                $tenantId
            );

            return $entryId;
        });
    }
}
