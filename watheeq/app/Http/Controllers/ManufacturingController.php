<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\InventoryService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ManufacturingController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $boms = DB::table('manufacturing_boms')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->get();

        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('name')->get();

        return view('erp.manufacturing.index', compact('tenant', 'boms', 'products'));
    }

    public function store(Request $request, InventoryService $inventory, JournalService $journals)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $validated = $request->validate([
            'bom_code' => 'required|string|max:50',
            'finished_product_id' => 'nullable|integer',
            'product_name' => 'required_without:finished_product_id|nullable|string|max:150',
            'quantity_produced' => 'required|numeric|min:0.001',
            'material_cost' => 'required|numeric|min:0',
            'labor_cost' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ], [
            'bom_code.required' => t('كود قائمة المواد (BOM) مطلوب.'),
            'product_name.required_without' => t('يرجى اختيار الصنف التام المنتج.'),
            'quantity_produced.min' => t('الكمية المنتجة يجب أن تكون أكبر من صفر.'),
        ]);

        // QA-068: Require a valid tenant product so GL Inventory and products.quantity NEVER drift
        $product = null;
        if (!empty($validated['finished_product_id'])) {
            $product = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['finished_product_id'])
                ->first();
            if (!$product) {
                return back()->withInput()->with('error', t('الصنف المحدد غير موجود في مخزون هذه المنشأة.'));
            }
        } elseif (!empty($validated['product_name'])) {
            $pName = trim((string) $validated['product_name']);
            $product = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where(function ($w) use ($pName) {
                    $w->where('name', $pName)->orWhere('code', $pName);
                })
                ->first();
            if (!$product) {
                return back()->withInput()->with('error', t('يرجى اختيار صنف مسجل في المخزون لمنع عدم تطابق أرصدة المخزون مع دفتر الأستاذ.'));
            }
        }

        if (!$product) {
            return back()->withInput()->with('error', t('يرجى اختيار الصنف التام من مخزون المنشأة.'));
        }

        $qtyProduced = Money::round((float) $validated['quantity_produced']);
        $materialCost = Money::round((float) $validated['material_cost']);
        $laborCost = Money::round((float) $validated['labor_cost']);
        $totalCost = Money::round($materialCost + $laborCost);
        $unitCost = $qtyProduced > 0 ? Money::round($totalCost / $qtyProduced) : 0.0;

        try {
            DB::transaction(function () use (
                $tenantId, $validated, $product, $qtyProduced,
                $materialCost, $laborCost, $totalCost, $unitCost,
                $inventory, $journals
            ): void {
                $payload = [
                    'tenant_id' => $tenantId,
                    'bom_code' => trim((string) $validated['bom_code']),
                    'product_name' => (string) $product->name,
                    'quantity_produced' => $qtyProduced,
                    'material_cost' => $materialCost,
                    'labor_cost' => $laborCost,
                    'status' => 'completed',
                    'notes' => $validated['notes'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if (Schema::hasColumn('manufacturing_boms', 'finished_product_id')) {
                    $payload['finished_product_id'] = (int) $product->id;
                }

                $bomId = (int) DB::table('manufacturing_boms')->insertGetId($payload);

                // Receive finished stock inside the EXACT SAME transaction as the GL entry (QA-068)
                $inventory->receive(
                    $tenantId,
                    (int) $product->id,
                    $qtyProduced,
                    $unitCost,
                    'bom_production',
                    'manufacturing_bom',
                    $bomId,
                    date('Y-m-d'),
                    'BOM ' . $validated['bom_code']
                );

                if ($totalCost >= 0.001) {
                    $journals->post(
                        $tenantId,
                        date('Y-m-d'),
                        'أمر إنتاج BOM (' . $validated['bom_code'] . ') - ' . $product->name,
                        [
                            ['role' => 'inventory', 'debit' => $totalCost, 'description' => 'إنتاج تام الصنع — ' . $product->name],
                            ['role' => 'work_in_progress', 'credit' => $totalCost, 'description' => 'تكلفة مواد وعمالة — ' . $validated['bom_code']],
                        ],
                        [
                            'source_type' => 'manufacturing_bom',
                            'source_id' => $bomId,
                            'posting_key' => "manufacturing_bom:{$tenantId}:{$bomId}",
                        ]
                    );
                }
            });
        } catch (AccountingException $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'manufacturing.bom.store'));
        }

        return redirect()->route('erp.manufacturing.bom')->with('success', t('تم تسجيل أمر الإنتاج وتوريد الكمية للمخزون وترحيل القيد المحاسبي بنجاح!'));
    }
}
