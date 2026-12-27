<?php

namespace App\Services\Commercial;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\InventoryService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/**
 * FR-B2, FR-B3, FR-B4: Quotation versioning, price lists, debit notes, reservations, and partial deliveries.
 */
class SalesCommercialService
{
    public function __construct(private readonly JournalService $journals) {}

    public function createQuotationVersion(int $quotationId, array $snapshot, string $reason, ?int $tenantId = null): int
    {
        if ($tenantId !== null) {
            $exists = DB::table('quotations')
                ->where('id', $quotationId)
                ->where('tenant_id', $tenantId)
                ->exists();
            if (!$exists) {
                throw new AccountingException(t('عرض السعر غير موجود في هذه المنشأة.'));
            }
        }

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
        $qtyRounded = Money::round($qty);
        if ($qtyRounded <= 0) {
            throw new AccountingException(t('كمية الحجز يجب أن تكون أكبر من صفر.'));
        }

        // QA-009: Enforce strict tenant ownership of the product
        $product = DB::table('products')
            ->where('id', $productId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$product) {
            throw new AccountingException(t('الصنف المحدد غير موجود في هذه المنشأة.'));
        }

        // QA-106: Validate available-to-promise (ATP) stock before reserving
        $atp = $this->availableToPromise($tenantId, $warehouseId, $productId, (float) ($product->quantity ?? 0));
        if ($qtyRounded > $atp + 0.0005 && !InventoryService::allowNegativeStock($tenantId)) {
            throw new AccountingException(t('الكمية المتاحة للحجز (ATP) من الصنف (:product) هي :atp فقط، ولا يمكن حجز :req.', [
                'product' => $product->name,
                'atp' => number_format($atp, 3),
                'req' => number_format($qtyRounded, 3),
            ]));
        }

        return (int) DB::table('stock_reservations')->insertGetId([
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'document_type' => $docType,
            'document_id' => $docId,
            'qty' => $qtyRounded,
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

    public function releaseReservations(string $docType, int $docId, ?int $tenantId = null): void
    {
        $query = DB::table('stock_reservations')
            ->where('document_type', $docType)
            ->where('document_id', $docId)
            ->where('status', 'active');

        // QA-009: Scope reservation release strictly by tenant_id whenever supplied
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $query->update(['status' => 'released', 'updated_at' => now()]);
    }

    public function releaseReservationById(int $tenantId, int $reservationId): void
    {
        $updated = DB::table('stock_reservations')
            ->where('tenant_id', $tenantId)
            ->where('id', $reservationId)
            ->where('status', 'active')
            ->update(['status' => 'released', 'updated_at' => now()]);

        if ($updated === 0) {
            throw new AccountingException(t('الحجز المحدد غير موجود أو تم تحريره مسبقاً في هذه المنشأة.'));
        }
    }

    public function postDebitNote(int $tenantId, int $supplierId, float $subtotal, float $taxAmount, int $apAccountId, int $inventoryAccountId, int $taxAccountId, string $reason): int
    {
        // QA-009: Enforce strict tenant ownership on supplier & all referenced GL accounts
        $supplier = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where('id', $supplierId)
            ->whereIn('type', ['supplier', 'both'])
            ->first();

        if (!$supplier) {
            throw new AccountingException(t('المورد المحدد غير موجود في هذه المنشأة.'));
        }

        $requiredAccounts = [$apAccountId, $inventoryAccountId];
        if (Money::toFils($taxAmount) > 0) {
            $requiredAccounts[] = $taxAccountId;
        }
        $uniqueAccIds = array_values(array_unique($requiredAccounts));
        $ownedCount = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $uniqueAccIds)
            ->count();

        if ($ownedCount !== count($uniqueAccIds)) {
            throw new AccountingException(t('أحد الحسابات المحاسبية المختارة لا ينتمي لهذه المنشأة.'));
        }

        $total = Money::round($subtotal + $taxAmount);
        if (Money::toFils($total) <= 0) {
            throw new AccountingException(t('قيمة إشعار الخصم يجب أن تكون أكبر من صفر.'));
        }

        return DB::transaction(function () use ($tenantId, $supplierId, $subtotal, $taxAmount, $total, $apAccountId, $inventoryAccountId, $taxAccountId, $reason): int {
            $dnId = (int) DB::table('debit_notes')->insertGetId([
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
            ];
            if (Money::toFils($subtotal) > 0) {
                $lines[] = ['account_id' => $inventoryAccountId, 'debit' => 0.0, 'credit' => Money::round($subtotal)];
            }
            if (Money::toFils($taxAmount) > 0) {
                $lines[] = ['account_id' => $taxAccountId, 'debit' => 0.0, 'credit' => Money::round($taxAmount)];
            }

            $entryId = $this->journals->post($tenantId, now()->toDateString(), "Supplier Debit Note #{$dnId}", $lines, [
                'source_type' => 'debit_note',
                'source_id' => $dnId,
                'posting_key' => "debit_note:{$tenantId}:{$dnId}",
            ]);

            DB::table('debit_notes')->where('tenant_id', $tenantId)->where('id', $dnId)->update(['journal_entry_id' => $entryId]);
            return $dnId;
        });
    }
}
