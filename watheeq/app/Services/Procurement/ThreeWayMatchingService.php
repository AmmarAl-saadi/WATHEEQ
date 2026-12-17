<?php

namespace App\Services\Procurement;

use App\Services\Accounting\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic PO ↔ GRN ↔ Vendor Invoice three-way matching & variance calculator.
 * All monetary amounts use 3-decimal JOD precision via Money::round().
 */
class ThreeWayMatchingService
{
    /**
     * Build the tenant-scoped three-way matching board with computed variances
     * and structured per-GRN comparison reports.
     *
     * @return array{
     *     grnRecords: Collection,
     *     suppliers: Collection,
     *     purchaseOrders: Collection,
     *     purchaseInvoices: Collection,
     *     summary: array{total: int, matched: int, variance: int, awaiting_invoice: int}
     * }
     */
    public function buildMatchingBoard(int $tenantId): array
    {
        $hasReqCol = Schema::hasColumn('purchase_orders', 'requisition_id');

        $poSelect = [
            'purchase_orders.id',
            'purchase_orders.po_no',
            'purchase_orders.po_date',
            'purchase_orders.supplier_id',
            'purchase_orders.total_amount',
            'purchase_orders.tax_amount',
            'purchase_orders.status',
            'purchase_orders.notes',
        ];
        if ($hasReqCol) {
            $poSelect[] = 'purchase_orders.requisition_id';
        }

        $allOrders = DB::table('purchase_orders')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get($poSelect)
            ->keyBy('id');

        $purchaseOrders = $allOrders->where('status', 'approved')->values();

        $suppliers = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['supplier', 'both'])
            ->orderBy('name')
            ->get();

        $supplierNames = $suppliers->pluck('name', 'id');

        $grns = DB::table('goods_receipt_notes')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get();

        $invQuery = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'purchase');
        if (Schema::hasColumn('invoices', 'reversed_at')) {
            $invQuery->whereNull('reversed_at');
        }
        $purchaseInvoices = $invQuery
            ->orderByDesc('id')
            ->get(['id', 'invoice_no', 'contact_id', 'contact_name', 'date', 'subtotal', 'tax_total', 'grand_total', 'notes', 'status']);

        // Preload PO requisition lines (when available) and invoice items for line-level comparison
        $reqLinesByReqId = collect();
        if ($hasReqCol && Schema::hasTable('purchase_requisition_lines')) {
            $reqIds = $allOrders->pluck('requisition_id')->filter()->unique()->values()->all();
            if ($reqIds !== []) {
                $reqLinesByReqId = DB::table('purchase_requisition_lines')
                    ->where('tenant_id', $tenantId)
                    ->whereIn('requisition_id', $reqIds)
                    ->get()
                    ->groupBy('requisition_id');
            }
        }

        $invItemsByInvoiceId = collect();
        if (Schema::hasTable('invoice_items') && $purchaseInvoices->isNotEmpty()) {
            $invIds = $purchaseInvoices->pluck('id')->all();
            $invItemsByInvoiceId = DB::table('invoice_items')
                ->whereIn('invoice_id', $invIds)
                ->get()
                ->groupBy('invoice_id');
        }

        // Pre-match vendor purchase invoices across all GRNs in priority order:
        // Pass 1: Explicit PO/GRN/Delivery-Note reference in invoice_no or notes
        // Pass 2: Same supplier with exact grand_total == grnAmount (within 0.001 JOD)
        // Pass 3: Same supplier purchase invoice dated on/after PO or GRN receipt date
        $matchedInvoiceByGrnId = [];
        $claimedInvoiceIds = [];
        $grnContext = [];

        foreach ($grns as $g) {
            $po = $g->purchase_order_id ? $allOrders->get((int) $g->purchase_order_id) : null;
            $supplierId = $g->supplier_id ? (int) $g->supplier_id : ($po && $po->supplier_id ? (int) $po->supplier_id : null);
            $grnAmount = Money::round((float) ($g->total_received_value ?? 0));
            $grnContext[(int) $g->id] = [
                'grn' => $g,
                'po' => $po,
                'supplierId' => $supplierId,
                'grnAmount' => $grnAmount,
            ];
        }

        foreach (['explicit', 'exact_amount', 'dated'] as $tier) {
            foreach ($grnContext as $grnId => $ctx) {
                if (isset($matchedInvoiceByGrnId[$grnId])) {
                    continue;
                }
                $inv = $this->matchVendorInvoiceTier(
                    $ctx['grn'],
                    $ctx['po'],
                    $ctx['supplierId'],
                    $ctx['grnAmount'],
                    $purchaseInvoices,
                    $claimedInvoiceIds,
                    $tier
                );
                if ($inv) {
                    $matchedInvoiceByGrnId[$grnId] = $inv;
                    $claimedInvoiceIds[] = (int) $inv->id;
                }
            }
        }

        $matchedCount = 0;
        $varianceCount = 0;
        $awaitingCount = 0;

        $grnRecords = $grns->map(function ($g) use (
            $tenantId,
            $grnContext,
            $supplierNames,
            $matchedInvoiceByGrnId,
            $reqLinesByReqId,
            $invItemsByInvoiceId,
            &$matchedCount,
            &$varianceCount,
            &$awaitingCount
        ) {
            $ctx = $grnContext[(int) $g->id];
            $po = $ctx['po'];
            $supplierId = $ctx['supplierId'];
            $supplierName = $supplierId ? ($supplierNames->get($supplierId) ?? null) : null;
            if ($supplierName === null && $supplierId) {
                $supplierName = DB::table('contacts')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $supplierId)
                    ->value('name');
            }

            $grnAmount = $ctx['grnAmount'];
            $poAmount = $po ? Money::round((float) ($po->total_amount ?? 0)) : null;

            $matchedInvoice = $matchedInvoiceByGrnId[(int) $g->id] ?? null;

            $invoiceAmount = $matchedInvoice ? Money::round((float) ($matchedInvoice->grand_total ?? 0)) : null;

            $poGrnVar = $poAmount !== null ? Money::round($grnAmount - $poAmount) : null;
            $grnInvVar = $invoiceAmount !== null ? Money::round($invoiceAmount - $grnAmount) : null;
            $poInvVar = ($poAmount !== null && $invoiceAmount !== null)
                ? Money::round($invoiceAmount - $poAmount)
                : null;

            // Line-level qty & unit price comparison when requisition lines and/or invoice items exist
            $poLines = ($po && isset($po->requisition_id) && $po->requisition_id)
                ? $reqLinesByReqId->get((int) $po->requisition_id, collect())
                : collect();
            $invLines = $matchedInvoice
                ? $invItemsByInvoiceId->get((int) $matchedInvoice->id, collect())
                : collect();

            $poQty = $poLines->isNotEmpty() ? round((float) $poLines->sum('qty'), 3) : null;
            $invQty = $invLines->isNotEmpty() ? round((float) $invLines->sum('quantity'), 3) : null;
            $qtyVar = ($poQty !== null && $invQty !== null) ? round($invQty - $poQty, 3) : null;

            $poAvgUnitPrice = ($poQty !== null && $poQty > 0 && $poAmount !== null)
                ? Money::round($poAmount / $poQty)
                : null;
            $invAvgUnitPrice = ($invQty !== null && $invQty > 0 && $invoiceAmount !== null)
                ? Money::round($invoiceAmount / $invQty)
                : null;
            $unitPriceVar = ($poAvgUnitPrice !== null && $invAvgUnitPrice !== null)
                ? Money::round($invAvgUnitPrice - $poAvgUnitPrice)
                : null;

            // Automatic 3-way status determination
            $hasAmountVariance = ($poGrnVar !== null && abs($poGrnVar) >= 0.001)
                || ($grnInvVar !== null && abs($grnInvVar) >= 0.001)
                || ($poInvVar !== null && abs($poInvVar) >= 0.001);
            $hasQtyVariance = ($qtyVar !== null && abs($qtyVar) >= 0.001);

            if (($g->matching_status ?? '') === 'approved_with_exception') {
                $computedStatus = 'approved_with_exception';
                $matchedCount++;
            } elseif ($hasAmountVariance || $hasQtyVariance || ($g->matching_status ?? '') === 'variance_detected') {
                $computedStatus = 'variance_detected';
                $varianceCount++;
            } elseif ($matchedInvoice !== null) {
                $computedStatus = 'matched';
                $matchedCount++;
            } else {
                $computedStatus = 'pending';
                $awaitingCount++;
            }

            $g->po_no = $po->po_no ?? null;
            $g->po_date = $po->po_date ?? null;
            $g->po_total = $poAmount;
            $g->supplier_name = $supplierName ?? ($matchedInvoice->contact_name ?? null);
            $g->invoice_id = $matchedInvoice->id ?? null;
            $g->invoice_no = $matchedInvoice->invoice_no ?? null;
            $g->invoice_date = $matchedInvoice->date ?? null;
            $g->invoice_total = $invoiceAmount;
            $g->po_grn_variance = $poGrnVar;
            $g->grn_inv_variance = $grnInvVar;
            $g->po_inv_variance = $poInvVar;
            $g->po_qty = $poQty;
            $g->inv_qty = $invQty;
            $g->qty_variance = $qtyVar;
            $g->unit_price_variance = $unitPriceVar;
            $g->computed_status = $computedStatus;
            $g->po_grn_aligned = $poAmount !== null && abs($grnAmount - $poAmount) < 0.001;

            $g->matching_report = [
                'grn_no' => $g->grn_no,
                'receipt_date' => $g->receipt_date,
                'delivery_note_no' => $g->delivery_note_no ?? '—',
                'warehouse_name' => $g->warehouse_name ?? t('المستودع الرئيسي'),
                'supplier_name' => $g->supplier_name ?? '—',
                'po_no' => $po->po_no ?? t('بدون أمر شراء'),
                'po_date' => $po->po_date ?? '—',
                'po_total' => $poAmount !== null ? number_format($poAmount, 3, '.', '') : null,
                'grn_total' => number_format($grnAmount, 3, '.', ''),
                'invoice_no' => $matchedInvoice->invoice_no ?? null,
                'invoice_date' => $matchedInvoice->date ?? '—',
                'invoice_total' => $invoiceAmount !== null ? number_format($invoiceAmount, 3, '.', '') : null,
                'po_grn_variance' => $poGrnVar !== null ? number_format($poGrnVar, 3, '.', '') : null,
                'grn_inv_variance' => $grnInvVar !== null ? number_format($grnInvVar, 3, '.', '') : null,
                'po_inv_variance' => $poInvVar !== null ? number_format($poInvVar, 3, '.', '') : null,
                'po_qty' => $poQty !== null ? number_format($poQty, 3, '.', '') : null,
                'inv_qty' => $invQty !== null ? number_format($invQty, 3, '.', '') : null,
                'qty_variance' => $qtyVar !== null ? number_format($qtyVar, 3, '.', '') : null,
                'po_avg_unit_price' => $poAvgUnitPrice !== null ? number_format($poAvgUnitPrice, 3, '.', '') : null,
                'inv_avg_unit_price' => $invAvgUnitPrice !== null ? number_format($invAvgUnitPrice, 3, '.', '') : null,
                'unit_price_variance' => $unitPriceVar !== null ? number_format($unitPriceVar, 3, '.', '') : null,
                'computed_status' => $computedStatus,
                'db_status' => $g->matching_status ?? 'pending',
                'po_grn_aligned' => $g->po_grn_aligned,
                'inspection_notes' => $g->inspection_notes ?? '',
                'po_lines' => $poLines->map(fn ($l) => [
                    'description' => $l->description ?? '—',
                    'qty' => number_format((float) ($l->qty ?? 0), 3, '.', ''),
                    'unit_price' => number_format((float) ($l->unit_price ?? 0), 3, '.', ''),
                    'total' => number_format((float) ($l->line_total ?? 0), 3, '.', ''),
                ])->values()->all(),
                'invoice_lines' => $invLines->map(fn ($l) => [
                    'description' => $l->item_name ?? ($l->product_name ?? '—'),
                    'qty' => number_format((float) ($l->quantity ?? 0), 3, '.', ''),
                    'unit_price' => number_format((float) ($l->unit_price ?? 0), 3, '.', ''),
                    'total' => number_format((float) ($l->total ?? 0), 3, '.', ''),
                ])->values()->all(),
            ];

            return $g;
        });

        return [
            'grnRecords' => $grnRecords,
            'suppliers' => $suppliers,
            'purchaseOrders' => $purchaseOrders,
            'purchaseInvoices' => $purchaseInvoices,
            'summary' => [
                'total' => $grnRecords->count(),
                'matched' => $matchedCount,
                'variance' => $varianceCount,
                'awaiting_invoice' => $awaitingCount,
            ],
        ];
    }

    private function matchVendorInvoiceTier(
        object $grn,
        ?object $po,
        ?int $supplierId,
        float $grnAmount,
        Collection $purchaseInvoices,
        array $claimedInvoiceIds,
        string $tier
    ): ?object {
        if ($purchaseInvoices->isEmpty()) {
            return null;
        }

        $unclaimed = $purchaseInvoices->reject(fn ($inv) => in_array((int) $inv->id, $claimedInvoiceIds, true));
        if ($unclaimed->isEmpty()) {
            return null;
        }

        if ($tier === 'explicit') {
            $tokens = array_filter([
                trim((string) ($grn->grn_no ?? '')),
                trim((string) ($po->po_no ?? '')),
                trim((string) ($grn->delivery_note_no ?? '')),
            ], fn ($t) => $t !== '');

            if ($tokens === []) {
                return null;
            }

            return $unclaimed->first(function ($inv) use ($supplierId, $tokens) {
                if ($supplierId && (int) $inv->contact_id !== $supplierId) {
                    return false;
                }
                $haystack = strtolower(($inv->invoice_no ?? '') . ' ' . ($inv->notes ?? ''));
                foreach ($tokens as $tok) {
                    if (str_contains($haystack, strtolower($tok))) {
                        return true;
                    }
                }
                return false;
            });
        }

        if (!$supplierId) {
            return null;
        }

        $sameSupplier = $unclaimed->where('contact_id', $supplierId);

        if ($tier === 'exact_amount') {
            return $sameSupplier->first(
                fn ($inv) => abs(Money::round((float) $inv->grand_total) - $grnAmount) < 0.001
            );
        }

        if ($tier === 'dated') {
            $minDate = $po->po_date ?? $grn->receipt_date ?? null;
            if ($minDate) {
                return $sameSupplier->first(fn ($inv) => ($inv->date ?? '') >= $minDate);
            }
        }

        return null;
    }
}
