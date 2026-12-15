<?php

namespace App\Services\Commercial;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/**
 * FR-B2, FR-B3, FR-B4: Quotation versioning, price lists, debit notes, reservations, and partial deliveries.
 */
class SalesCommercialService
{
    public function __construct(private readonly JournalService $journals) {}

    public function createQuotationVersion(int $quotationId, array $snapshot, string $reason): int
    {
        $nextVer = (int) DB::table('quotation_versions')->where('quotation_id', $quotationId)->max('version') + 1;
        DB::table('quotation_versions')
            ->where('quotation_id', $quotationId)
            ->whereNull('frozen_at')
            ->update(['frozen_at' => now()]);

        DB::table('quotation_versions')->insert([
            'quotation_id' => $quotationId,
            'version' => $nextVer,
            'snapshot_json' => json_encode($snapshot),
            'change_reason' => $reason,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $nextVer;
    }

    public function reserveStock(int $tenantId, int $warehouseId, int $productId, string $docType, int $docId, float $qty): int
    {
        return DB::table('stock_reservations')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'document_type' => $docType,
            'document_id' => $docId,
            'qty' => Money::round($qty),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function availableToPromise(int $tenantId, int $warehouseId, int $productId, float $onHand): float
    {
        $reserved = (float) DB::table('stock_reservations')
            ->where('tenant_id', $tenantId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('status', 'active')
            ->sum('qty');

        return Money::round(max(0.0, $onHand - $reserved));
    }

    public function releaseReservations(string $docType, int $docId): void
    {
        DB::table('stock_reservations')
            ->where('document_type', $docType)
            ->where('document_id', $docId)
            ->where('status', 'active')
            ->update(['status' => 'released', 'updated_at' => now()]);
    }

    public function postDebitNote(int $tenantId, int $supplierId, float $subtotal, float $taxAmount, int $apAccountId, int $inventoryAccountId, int $taxAccountId, string $reason): int
    {
        $total = Money::round($subtotal + $taxAmount);
        return DB::transaction(function () use ($tenantId, $supplierId, $subtotal, $taxAmount, $total, $apAccountId, $inventoryAccountId, $taxAccountId, $reason): int {
            $dnId = DB::table('debit_notes')->insertGetId([
                'tenant_id' => $tenantId,
                'supplier_id' => $supplierId,
                'reason' => $reason,
                'subtotal' => Money::round($subtotal),
                'tax_amount' => Money::round($taxAmount),
                'total' => $total,
                'status' => 'posted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lines = [
                ['account_id' => $apAccountId, 'debit' => $total, 'credit' => 0.0],
                ['account_id' => $inventoryAccountId, 'debit' => 0.0, 'credit' => Money::round($subtotal)],
            ];
            if (Money::toFils($taxAmount) > 0) {
                $lines[] = ['account_id' => $taxAccountId, 'debit' => 0.0, 'credit' => Money::round($taxAmount)];
            }

            $entryId = $this->journals->post($tenantId, now()->toDateString(), "Supplier Debit Note #{$dnId}", $lines, [
                'source_type' => 'debit_note',
                'source_id' => $dnId,
                'posting_key' => "debit_note:{$dnId}",
            ]);

            DB::table('debit_notes')->where('id', $dnId)->update(['journal_entry_id' => $entryId]);
            return $dnId;
        });
    }
}
