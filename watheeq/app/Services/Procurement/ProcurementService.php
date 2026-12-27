<?php

namespace App\Services\Procurement;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\DocumentNumberService;
use Illuminate\Support\Facades\DB;

/**
 * §06-01 — the sourcing chain: requisition → RFQ → supplier quotes → award → PO.
 *
 * Every method takes the tenant explicitly, resolves documents inside that tenant
 * (a foreign id is a hard 404, never another company's record), and refuses
 * illegal transitions instead of silently overwriting a status.
 */
class ProcurementService
{
    public function createRequisition(int $tenantId, int $userId, array $data, array $lines): object
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new AccountingException(t('عنوان طلب الشراء مطلوب.'));
        }
        if (count($lines) === 0) {
            throw new AccountingException(t('طلب الشراء يحتاج بنداً واحداً على الأقل.'));
        }

        $normalised = [];
        $total = 0.0;
        foreach ($lines as $line) {
            $description = trim((string) ($line['description'] ?? ''));
            $qty = (float) ($line['qty'] ?? 0);
            $price = (float) ($line['unit_price'] ?? 0);
            if ($description === '') {
                throw new AccountingException(t('كل بند يحتاج وصفاً.'));
            }
            if ($qty <= 0) {
                throw new AccountingException(t('كمية البند يجب أن تكون أكبر من صفر.'));
            }
            if ($price < 0) {
                throw new AccountingException(t('سعر الوحدة لا يكون سالباً.'));
            }
            $lineTotal = round($qty * $price, 3);
            $total += $lineTotal;
            $normalised[] = [
                'description' => $description,
                'qty' => $qty,
                'unit_price' => $price,
                'line_total' => $lineTotal,
            ];
        }

        return DB::transaction(function () use ($tenantId, $userId, $title, $data, $normalised, $total) {
            $reqNo = app(DocumentNumberService::class)->next($tenantId, 'requisition');

            $id = DB::table('purchase_requisitions')->insertGetId([
                'tenant_id' => $tenantId,
                'req_no' => $reqNo,
                'requested_by' => $userId,
                'status' => 'submitted',
                'title' => $title,
                'description' => $data['description'] ?? null,
                'needed_by' => $data['needed_by'] ?? null,
                'estimated_total' => round($total, 3),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalised as $line) {
                DB::table('purchase_requisition_lines')->insert($line + [
                    'tenant_id' => $tenantId,
                    'requisition_id' => $id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return DB::table('purchase_requisitions')->where('id', $id)->first();
        });
    }

    public function approveRequisition(int $tenantId, int $requisitionId, int $userId): object
    {
        $req = $this->requisition($tenantId, $requisitionId);
        if ($req->status !== 'submitted') {
            throw new AccountingException(t('لا يمكن اعتماد طلب بحالة ":status".', ['status' => $req->status]));
        }

        DB::table('purchase_requisitions')->where('id', $req->id)->update([
            'status' => 'approved',
            'approved_by' => $userId,
            'approved_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->requisition($tenantId, $requisitionId);
    }

    /** @param  int[]  $supplierIds */
    public function openRfq(int $tenantId, int $requisitionId, ?string $dueDate, array $supplierIds, ?string $notes = null): object
    {
        $req = $this->requisition($tenantId, $requisitionId);
        if ($req->status !== 'approved') {
            throw new AccountingException(t('لا يُطرح طلب غير معتمد للمنافسة.'));
        }
        if (DB::table('rfqs')->where('tenant_id', $tenantId)->where('requisition_id', $req->id)->exists()) {
            throw new AccountingException(t('يوجد طلب تسعير مفتوح لهذا الطلب بالفعل.'));
        }

        $supplierIds = array_values(array_unique(array_map('intval', $supplierIds)));
        if ($supplierIds === []) {
            throw new AccountingException(t('اختر مورداً واحداً على الأقل للمنافسة.'));
        }

        $found = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $supplierIds)
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
        if (count($found) !== count($supplierIds)) {
            throw new AccountingException(t('أحد الموردين المختارين لا يتبع هذه المنشأة.'));
        }

        return DB::transaction(function () use ($tenantId, $req, $dueDate, $supplierIds, $notes) {
            $rfqNo = app(DocumentNumberService::class)->next($tenantId, 'rfq');
            $id = DB::table('rfqs')->insertGetId([
                'tenant_id' => $tenantId,
                'requisition_id' => $req->id,
                'rfq_no' => $rfqNo,
                'status' => 'open',
                'due_date' => $dueDate,
                'invited_suppliers' => json_encode($supplierIds, JSON_UNESCAPED_UNICODE),
                'notes' => $notes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('purchase_requisitions')->where('id', $req->id)->update([
                'status' => 'sourcing', 'updated_at' => now(),
            ]);

            return DB::table('rfqs')->where('id', $id)->first();
        });
    }

    public function recordQuote(int $tenantId, int $rfqId, int $supplierId, float $quotedTotal, ?int $leadDays = null, ?string $notes = null): object
    {
        $rfq = $this->rfq($tenantId, $rfqId);
        if ($rfq->status !== 'open') {
            throw new AccountingException(t('لا يُسجَّل عرض على منافسة بحالة ":status".', ['status' => $rfq->status]));
        }
        if ($quotedTotal < 0) {
            throw new AccountingException(t('قيمة العرض لا تكون سالبة.'));
        }
        if (!DB::table('contacts')->where('tenant_id', $tenantId)->where('id', $supplierId)->exists()) {
            throw new AccountingException(t('المورد لا يتبع هذه المنشأة.'));
        }
        if (DB::table('supplier_quotes')->where('tenant_id', $tenantId)->where('rfq_id', $rfq->id)->where('supplier_id', $supplierId)->exists()) {
            throw new AccountingException(t('لهذا المورد عرض مسجَّل بالفعل على المنافسة.'));
        }

        $id = DB::table('supplier_quotes')->insertGetId([
            'tenant_id' => $tenantId,
            'rfq_id' => $rfq->id,
            'supplier_id' => $supplierId,
            'quoted_total' => round($quotedTotal, 3),
            'selected' => false,
            'lead_days' => $leadDays,
            'notes' => $notes,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('supplier_quotes')->where('id', $id)->first();
    }

    public function award(int $tenantId, int $quoteId): object
    {
        $quote = $this->quote($tenantId, $quoteId);
        $rfq = $this->rfq($tenantId, (int) $quote->rfq_id);
        if ($rfq->status !== 'open') {
            throw new AccountingException(t('المنافسة ليست مفتوحة، لا يمكن ترسيتها.'));
        }

        return DB::transaction(function () use ($tenantId, $quote, $rfq) {
            DB::table('supplier_quotes')->where('tenant_id', $tenantId)->where('rfq_id', $rfq->id)
                ->update(['selected' => false, 'updated_at' => now()]);
            DB::table('supplier_quotes')->where('id', $quote->id)
                ->update(['selected' => true, 'updated_at' => now()]);
            DB::table('rfqs')->where('id', $rfq->id)->update([
                'status' => 'awarded',
                'awarded_quote_id' => $quote->id,
                'updated_at' => now(),
            ]);
            if ($rfq->requisition_id) {
                DB::table('purchase_requisitions')->where('tenant_id', $tenantId)->where('id', $rfq->requisition_id)
                    ->update(['status' => 'awarded', 'updated_at' => now()]);
            }

            return $this->quote($tenantId, $quote->id);
        });
    }

    public function createPurchaseOrder(int $tenantId, int $quoteId): object
    {
        $quote = $this->quote($tenantId, $quoteId);
        if (!$quote->selected) {
            throw new AccountingException(t('لا يصدر أمر شراء إلا من عرض مُرسَّى.'));
        }
        if (!empty($quote->purchase_order_id)) {
            throw new AccountingException(t('هذا العرض صدر له أمر شراء بالفعل.'));
        }

        $rfq = $this->rfq($tenantId, (int) $quote->rfq_id);
        $requisitionId = $rfq->requisition_id ? (int) $rfq->requisition_id : null;
        $reqNo = $requisitionId
            ? DB::table('purchase_requisitions')->where('id', $requisitionId)->value('req_no')
            : null;

        return DB::transaction(function () use ($tenantId, $quote, $rfq, $requisitionId, $reqNo) {
            $poNo = app(DocumentNumberService::class)->next($tenantId, 'purchase_order');

            $poId = DB::table('purchase_orders')->insertGetId([
                'tenant_id' => $tenantId,
                'po_no' => $poNo,
                'po_date' => date('Y-m-d'),
                'supplier_id' => $quote->supplier_id,
                'total_amount' => round((float) $quote->quoted_total, 3),
                'tax_amount' => 0,
                'status' => 'approved',
                'notes' => $reqNo ? t('مرجع طلب الشراء :no', ['no' => $reqNo]) : null,
                'requisition_id' => $requisitionId,
                'quote_id' => $quote->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('supplier_quotes')->where('id', $quote->id)
                ->update(['purchase_order_id' => $poId, 'updated_at' => now()]);
            DB::table('rfqs')->where('id', $rfq->id)
                ->update(['status' => 'closed', 'updated_at' => now()]);
            if ($requisitionId) {
                DB::table('purchase_requisitions')->where('tenant_id', $tenantId)->where('id', $requisitionId)
                    ->update(['status' => 'ordered', 'updated_at' => now()]);
            }

            return DB::table('purchase_orders')->where('id', $poId)->first();
        });
    }

    /**
     * Everything the screen needs, tenant-scoped, newest first.
     *
     * @return array<string,mixed>
     */
    public function board(int $tenantId): array
    {
        $requisitions = DB::table('purchase_requisitions as r')
            ->where('r.tenant_id', $tenantId)
            ->leftJoin('users as u', 'u.id', '=', 'r.requested_by')
            ->select('r.*', 'u.name as requested_by_name')
            ->orderByDesc('r.id')->limit(50)->get();

        $reqIds = $requisitions->pluck('id')->all();
        $reqLines = $reqIds !== []
            ? DB::table('purchase_requisition_lines')
                ->where('tenant_id', $tenantId)
                ->whereIn('requisition_id', $reqIds)
                ->get()
                ->groupBy('requisition_id')
            : collect();

        $rfqs = DB::table('rfqs as rfq')
            ->where('rfq.tenant_id', $tenantId)
            ->leftJoin('purchase_requisitions as pr', 'pr.id', '=', 'rfq.requisition_id')
            ->select('rfq.*', 'pr.req_no as req_no', 'pr.title as req_title')
            ->orderByDesc('rfq.id')->limit(50)->get();

        $quotes = DB::table('supplier_quotes as q')
            ->where('q.tenant_id', $tenantId)
            ->leftJoin('contacts as c', 'c.id', '=', 'q.supplier_id')
            ->leftJoin('rfqs as rfq', 'rfq.id', '=', 'q.rfq_id')
            ->leftJoin('purchase_orders as po', 'po.id', '=', 'q.purchase_order_id')
            ->select('q.*', 'c.name as supplier_name', 'c.phone as supplier_phone', 'rfq.rfq_no as rfq_no', 'po.po_no as po_no')
            ->orderByDesc('q.id')->limit(100)->get();

        $orders = DB::table('purchase_orders as po')
            ->where('po.tenant_id', $tenantId)
            ->leftJoin('contacts as c', 'c.id', '=', 'po.supplier_id')
            ->leftJoin('purchase_requisitions as pr', 'pr.id', '=', 'po.requisition_id')
            ->select('po.*', 'c.name as supplier_name', 'pr.req_no as req_no')
            ->orderByDesc('po.id')->limit(50)->get();

        return [
            'requisitions' => $requisitions,
            'reqLines' => $reqLines,
            'rfqs' => $rfqs,
            'quotes' => $quotes,
            'orders' => $orders,
            'suppliers' => DB::table('contacts')->where('tenant_id', $tenantId)
                ->whereIn('type', ['supplier', 'both'])->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'awaiting_approval' => $requisitions->where('status', 'submitted')->count(),
                'open_rfqs' => $rfqs->where('status', 'open')->count(),
                'awaiting_award' => $quotes->whereIn('rfq_id', $rfqs->where('status', 'open')->pluck('id')->all())->count(),
                'open_orders' => $orders->whereIn('status', ['approved', 'partially_received'])->count(),
                'open_order_value' => round($orders->whereIn('status', ['approved', 'partially_received'])->sum('total_amount'), 3),
            ],
        ];
    }

    public function requisition(int $tenantId, int $id): object
    {
        $row = DB::table('purchase_requisitions')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$row) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException(t('طلب الشراء غير موجود.'));
        }

        return $row;
    }

    public function rfq(int $tenantId, int $id): object
    {
        $row = DB::table('rfqs')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$row) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException(t('المنافسة غير موجودة.'));
        }

        return $row;
    }

    public function quote(int $tenantId, int $id): object
    {
        $row = DB::table('supplier_quotes')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$row) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException(t('عرض المورد غير موجود.'));
        }

        return $row;
    }
}
