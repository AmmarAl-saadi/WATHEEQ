<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManufacturingController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $boms = DB::table('manufacturing_boms')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->get();

        $products = DB::table('products')->where('tenant_id', $tenantId)->get();

        return view('erp.manufacturing.index', compact('tenant', 'boms', 'products'));
    }

    public function store(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'bom_code' => 'required|string|max:50',
            'product_name' => 'required|string|max:150',
            'quantity_produced' => 'required|numeric|min:0.001',
            'material_cost' => 'required|numeric|min:0',
            'labor_cost' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $bomId = DB::table('manufacturing_boms')->insertGetId(array_merge($validated, [
            'tenant_id' => $tenantId,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        // Post balanced BOM production capitalization entry (Dr Inventory / Cr Work in Progress)
        $totalCost = \App\Services\Accounting\Money::round((float) $validated['material_cost'] + (float) $validated['labor_cost']);
        if ($totalCost >= 0.001) {
            try {
                app(\App\Services\Accounting\JournalService::class)->post(
                    $tenantId,
                    date('Y-m-d'),
                    'أمر إنتاج BOM (' . $validated['bom_code'] . ') - ' . $validated['product_name'],
                    [
                        ['role' => 'inventory', 'debit' => $totalCost, 'description' => 'إنتاج تام الصنع — ' . $validated['product_name']],
                        ['role' => 'work_in_progress', 'credit' => $totalCost, 'description' => 'تكلفة مواد وعمالة — ' . $validated['bom_code']],
                    ],
                    [
                        'source_type' => 'manufacturing_bom',
                        'source_id' => $bomId,
                        'posting_key' => "manufacturing_bom:{$bomId}",
                    ]
                );
            } catch (\Throwable) {
                // Keep BOM saved if chart lacks inventory/WIP roles
            }
        }

        return redirect()->route('erp.manufacturing.bom')->with('success', t('تم تسجيل أمر الإنتاج وقائمة المواد (BOM) بنجاح!'));
    }
}
