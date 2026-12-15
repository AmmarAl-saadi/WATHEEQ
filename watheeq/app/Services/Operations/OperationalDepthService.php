<?php

namespace App\Services\Operations;

use App\Services\Accounting\AccountResolver;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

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
     * Refuses a second disposal for the same asset.
     */
    public function recordAssetDisposal(
        int $tenantId,
        int $assetId,
        string $kind,
        string $date,
        float $cost,
        float $accumDep,
        float $proceeds
    ): int {
        if (DB::table('asset_disposals')->where('asset_id', $assetId)->exists()) {
            throw new AccountingException("Asset #{$assetId} is already disposed.");
        }

        $nbv = Money::round($cost - $accumDep);
        $gainLoss = Money::round($proceeds - $nbv);

        return DB::transaction(function () use ($tenantId, $assetId, $kind, $date, $cost, $accumDep, $proceeds, $nbv, $gainLoss): int {
            $accumulated = AccountResolver::account($tenantId, 'accumulated_depreciation');
            $asset = AccountResolver::account($tenantId, 'fixed_asset');
            $cash = AccountResolver::account($tenantId, 'cash');

            $lines = [
                ['account_id' => (int) $accumulated->id, 'debit' => Money::round($accumDep), 'credit' => 0.0],
                ['account_id' => (int) $cash->id, 'debit' => Money::round($proceeds), 'credit' => 0.0],
                ['account_id' => (int) $asset->id, 'debit' => 0.0, 'credit' => Money::round($cost)],
            ];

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
                    'posting_key' => "asset_disposal:{$assetId}",
                ]
            );

            return (int) DB::table('asset_disposals')->insertGetId([
                'tenant_id' => $tenantId,
                'asset_id' => $assetId,
                'kind' => $kind,
                'disposal_date' => $date,
                'proceeds' => Money::round($proceeds),
                'net_book_value' => $nbv,
                'gain_loss' => $gainLoss,
                'journal_entry_id' => $entryId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * FR-C3: Complete a manufacturing work order, absorbing material, labour and
     * overhead into inventory (Dr inventory / Cr WIP).
     */
    public function completeWorkOrder(int $tenantId, int $productId, float $qty, float $materialCost, float $labourCost, float $overheadCost): array
    {
        $total = Money::round($materialCost + $labourCost + $overheadCost);
        $unit = $qty > 0 ? Money::round($total / $qty) : 0.0;

        $id = DB::transaction(function () use ($tenantId, $productId, $qty, $materialCost, $labourCost, $overheadCost, $total): int {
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
                    'posting_key' => 'work_order:' . uniqid(),
                ]
            );

            return (int) DB::table('work_orders')->insertGetId([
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
        });

        return ['id' => $id, 'total_cost' => $total, 'unit_cost' => $unit];
    }

    /**
     * FR-C4: Create a project progress billing with retention withheld and post it.
     */
    public function createProgressBilling(int $tenantId, int $projectId, string $periodKey, float $gross, float $retentionPct): array
    {
        $grossFils = Money::toFils($gross);
        $retFils = (int) round($grossFils * ($retentionPct / 100.0));
        $netFils = $grossFils - $retFils;

        $id = DB::transaction(function () use ($tenantId, $projectId, $periodKey, $grossFils, $retFils, $netFils): int {
            $receivable = AccountResolver::account($tenantId, 'receivable');
            $retention = AccountResolver::account($tenantId, 'retention_receivable');
            $revenue = AccountResolver::account($tenantId, 'revenue');

            $lines = [
                ['account_id' => (int) $receivable->id, 'debit' => Money::fromFils($netFils), 'credit' => 0.0],
                ['account_id' => (int) $revenue->id, 'debit' => 0.0, 'credit' => Money::fromFils($grossFils)],
            ];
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
                    'posting_key' => "progress_billing:{$projectId}:{$periodKey}",
                ]
            );

            return (int) DB::table('progress_billings')->insertGetId([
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
            throw new AccountingException("Offline POS sale exceeds cap of " . Money::format($cap));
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
}
