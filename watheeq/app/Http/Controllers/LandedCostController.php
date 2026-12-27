<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LandedCostController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $records = Schema::hasTable('landed_costs')
            ? DB::table('landed_costs')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get()
            : collect();

        $suppliers = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['supplier', 'both'])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'balance']);

        $purchaseInvoices = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'purchase')
            ->whereNull('reversed_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'invoice_no', 'date', 'contact_id', 'contact_name', 'subtotal', 'grand_total']);

        $purchaseOrders = Schema::hasTable('purchase_orders')
            ? DB::table('purchase_orders')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'po_no', 'po_date', 'supplier_id', 'total_amount'])
            : collect();

        return view('erp.landed_costs.index', compact('tenant', 'records', 'suppliers', 'purchaseInvoices', 'purchaseOrders'));
    }

    public function store(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $v = $request->validate([
            'reference_no' => 'required|string|max:50',
            'contact_id' => 'nullable|integer',
            'invoice_id' => 'nullable|integer',
            'po_id' => 'nullable|integer',
            'supplier_name' => 'nullable|string|max:150',
            'fob_amount' => 'required|numeric|min:0',
            'freight_cost' => 'nullable|numeric|min:0',
            'customs_duty' => 'nullable|numeric|min:0',
            'clearance_fees' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        // Strict tenant ownership verification for optional linked supplier / invoice / PO
        $supplier = null;
        if (!empty($v['contact_id'])) {
            $supplier = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $v['contact_id'])
                ->first();
            if (!$supplier) {
                return back()->withInput()->with('error', t('المورد المحدد غير موجود في هذه المنشأة.'));
            }
        }

        $invoice = null;
        if (!empty($v['invoice_id'])) {
            $invoice = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('type', 'purchase')
                ->whereNull('reversed_at')
                ->where('id', (int) $v['invoice_id'])
                ->first();
            if (!$invoice) {
                return back()->withInput()->with('error', t('فاتورة المشتريات المحددة غير صالحة أو لا تتبع هذه المنشأة.'));
            }
            if (!$supplier && !empty($invoice->contact_id)) {
                $supplier = DB::table('contacts')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $invoice->contact_id)
                    ->first();
            }
        }

        $po = null;
        if (!empty($v['po_id']) && Schema::hasTable('purchase_orders')) {
            $po = DB::table('purchase_orders')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $v['po_id'])
                ->first();
            if (!$po) {
                return back()->withInput()->with('error', t('أمر الشراء المحدد غير موجود في هذه المنشأة.'));
            }
            if (!$supplier && !empty($po->supplier_id)) {
                $supplier = DB::table('contacts')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $po->supplier_id)
                    ->first();
            }
        }

        $supplierName = $supplier
            ? (string) $supplier->name
            : (trim((string) ($v['supplier_name'] ?? '')) ?: null);

        if (!$supplier && $supplierName !== null) {
            $supplier = DB::table('contacts')
                ->where('tenant_id', $tenantId)
                ->whereIn('type', ['supplier', 'both'])
                ->where('name', $supplierName)
                ->first();
        }

        $fob = Money::round((float) $v['fob_amount']);
        $freight = Money::round((float) ($v['freight_cost'] ?? 0));
        $customs = Money::round((float) ($v['customs_duty'] ?? 0));
        $clearance = Money::round((float) ($v['clearance_fees'] ?? 0));
        $addOnCosts = Money::round($freight + $customs + $clearance);
        $total = Money::round($fob + $addOnCosts);

        try {
            $allocatedCount = 0;

            DB::transaction(function () use (
                $tenantId,
                $v,
                $supplier,
                $supplierName,
                $invoice,
                $po,
                $fob,
                $freight,
                $customs,
                $clearance,
                $addOnCosts,
                $total,
                &$allocatedCount
            ): void {
                $auditTags = [];
                if ($invoice) {
                    $auditTags[] = 'INV:' . $invoice->invoice_no;
                }
                if ($po) {
                    $auditTags[] = 'PO:' . $po->po_no;
                }

                $notesText = trim((string) ($v['notes'] ?? ''));
                if ($auditTags) {
                    $notesText = trim($notesText . ' [' . implode(' | ', $auditTags) . ']');
                }

                $lcId = DB::table('landed_costs')->insertGetId([
                    'tenant_id' => $tenantId,
                    'reference_no' => $v['reference_no'],
                    'supplier_name' => $supplierName,
                    'fob_amount' => $fob,
                    'freight_cost' => $freight,
                    'customs_duty' => $customs,
                    'clearance_fees' => $clearance,
                    'total_landed_cost' => $total,
                    'status' => 'allocated',
                    'notes' => $notesText !== '' ? $notesText : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // IAS 2: Proportionally allocate add-on costs across linked Purchase Invoice products
                if ($invoice && $addOnCosts >= 0.001 && Schema::hasTable('invoice_items')) {
                    $invItems = DB::table('invoice_items')
                        ->where('invoice_id', $invoice->id)
                        ->whereNotNull('product_id')
                        ->get();

                    if ($invItems->isNotEmpty()) {
                        $addOnFils = Money::toFils($addOnCosts);
                        $weights = [];
                        $totalWeight = 0.0;

                        foreach ($invItems as $item) {
                            $w = (float) $item->quantity * (float) $item->unit_price;
                            if ($w <= 0) {
                                $w = max(0.001, (float) $item->quantity);
                            }
                            $weights[$item->id] = $w;
                            $totalWeight += $w;
                        }

                        if ($totalWeight > 0) {
                            $allocatedFilsSoFar = 0;
                            $itemsArr = $invItems->values()->all();
                            $count = count($itemsArr);

                            foreach ($itemsArr as $idx => $item) {
                                $shareFils = ($idx === $count - 1)
                                    ? ($addOnFils - $allocatedFilsSoFar)
                                    : (int) floor($addOnFils * ($weights[$item->id] / $totalWeight));
                                $allocatedFilsSoFar += $shareFils;

                                if ($shareFils <= 0) {
                                    continue;
                                }

                                $shareAmount = Money::fromFils($shareFils);
                                $prod = DB::table('products')
                                    ->where('tenant_id', $tenantId)
                                    ->where('id', (int) $item->product_id)
                                    ->lockForUpdate()
                                    ->first();

                                if (!$prod) {
                                    continue;
                                }

                                $qtyBasis = max((float) ($prod->quantity ?? 0), (float) ($item->quantity ?? 0));
                                if ($qtyBasis > 0) {
                                    $oldCost = (float) ($prod->cost_price ?? 0);
                                    $newCost = Money::round((($oldCost * $qtyBasis) + $shareAmount) / $qtyBasis);

                                    DB::table('products')
                                        ->where('tenant_id', $tenantId)
                                        ->where('id', $prod->id)
                                        ->update([
                                            'cost_price' => $newCost,
                                            'updated_at' => now(),
                                        ]);

                                    if (Schema::hasTable('stock_movements')) {
                                        DB::table('stock_movements')->insert([
                                            'tenant_id' => $tenantId,
                                            'product_id' => $prod->id,
                                            'movement_type' => 'landed_cost',
                                            'quantity' => 0.000,
                                            'unit_cost' => $newCost,
                                            'total_cost' => $shareAmount,
                                            'balance_after' => (float) $prod->quantity,
                                            'warehouse' => $prod->warehouse ?? 'المستودع الرئيسي',
                                            'source_type' => 'landed_cost',
                                            'source_id' => $lcId,
                                            'movement_date' => date('Y-m-d'),
                                            'notes' => 'رسملة تكاليف استيراد ' . $v['reference_no'] . ' (' . $invoice->invoice_no . ')',
                                            'created_at' => now(),
                                        ]);
                                    }

                                    $allocatedCount++;
                                }
                            }
                        }
                    }
                }

                // Credit supplier AP subledger atomically to match GL 201 Payable credit
                if ($supplier && $addOnCosts >= 0.001) {
                    if (($supplier->type ?? 'supplier') === 'supplier') {
                        DB::table('contacts')
                            ->where('tenant_id', $tenantId)
                            ->where('id', $supplier->id)
                            ->increment('balance', $addOnCosts);
                    } else {
                        // 'both' contacts track net AR - AP
                        DB::table('contacts')
                            ->where('tenant_id', $tenantId)
                            ->where('id', $supplier->id)
                            ->decrement('balance', $addOnCosts);
                    }
                }

                // IAS 2: Capitalize import freight + customs + clearance into Inventory (105) / Payable (201)
                if ($addOnCosts >= 0.001) {
                    app(JournalService::class)->post(
                        $tenantId,
                        date('Y-m-d'),
                        'رسملة تكاليف استيراد (شحن/جمارك/تخليص): ' . $v['reference_no'] . ($invoice ? (' — ' . $invoice->invoice_no) : ''),
                        [
                            ['role' => 'inventory', 'debit' => $addOnCosts, 'description' => 'تكاليف استيراد مرسملة — ' . $v['reference_no']],
                            ['role' => 'payable', 'credit' => $addOnCosts, 'description' => $supplierName ?? 'مصاريف تخليص وشحن'],
                        ],
                        [
                            'source_type' => 'landed_cost',
                            'source_id' => $lcId,
                            'posting_key' => "landed_cost:{$lcId}",
                        ]
                    );
                }
            });

            $msg = $allocatedCount > 0
                ? t('تم احتساب وتوزيع التكلفة الاستيرادية على :count صنف وترحيل القيد وذمة المورد بنجاح.', ['count' => $allocatedCount])
                : t('تم احتساب وتوزيع التكلفة الاستيرادية بنجاح.');

            return back()->with('success', $msg);
        } catch (AccountingException $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e));
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'landed_costs.store'));
        }
    }
}
