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

        DB::table('manufacturing_boms')->insert(array_merge($validated, [
            'tenant_id' => $tenantId,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return redirect()->route('erp.manufacturing.bom')->with('success', t('تم تسجيل أمر الإنتاج وقائمة المواد (BOM) بنجاح!'));
    }
}
