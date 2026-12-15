<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LandedCostController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $records = Schema::hasTable('landed_costs')
            ? DB::table('landed_costs')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get()
            : collect();

        return view('erp.landed_costs.index', compact('tenant', 'records'));
    }

    public function store(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $v = $request->validate([
            'reference_no' => 'required|string|max:50',
            'supplier_name' => 'nullable|string|max:150',
            'fob_amount' => 'required|numeric|min:0',
            'freight_cost' => 'nullable|numeric|min:0',
            'customs_duty' => 'nullable|numeric|min:0',
            'clearance_fees' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $fob = (float) $v['fob_amount'];
        $freight = (float) ($v['freight_cost'] ?? 0);
        $customs = (float) ($v['customs_duty'] ?? 0);
        $clearance = (float) ($v['clearance_fees'] ?? 0);
        $total = round($fob + $freight + $customs + $clearance, 3);

        $lcId = DB::table('landed_costs')->insertGetId([
            'tenant_id' => $tenantId,
            'reference_no' => $v['reference_no'],
            'supplier_name' => $v['supplier_name'] ?? null,
            'fob_amount' => $fob,
            'freight_cost' => $freight,
            'customs_duty' => $customs,
            'clearance_fees' => $clearance,
            'total_landed_cost' => $total,
            'status' => 'allocated',
            'notes' => $v['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // IAS 2: Capitalize import freight + customs + clearance into Inventory (105)
        $addOnCosts = \App\Services\Accounting\Money::round($freight + $customs + $clearance);
        if ($addOnCosts >= 0.001) {
            try {
                app(\App\Services\Accounting\JournalService::class)->post(
                    $tenantId,
                    date('Y-m-d'),
                    'رسملة تكاليف استيراد (شحن/جمارك/تخليص): ' . $v['reference_no'],
                    [
                        ['role' => 'inventory', 'debit' => $addOnCosts, 'description' => 'تكاليف استيراد مرسملة — ' . $v['reference_no']],
                        ['role' => 'payable', 'credit' => $addOnCosts, 'description' => $v['supplier_name'] ?? 'مصاريف تخليص وشحن'],
                    ],
                    [
                        'source_type' => 'landed_cost',
                        'source_id' => $lcId,
                        'posting_key' => "landed_cost:{$lcId}",
                    ]
                );
            } catch (\Throwable) {
                // Keep landed cost record saved if chart lacks inventory/payable roles
            }
        }

        return back()->with('success', t('تم احتساب وتوزيع التكلفة الاستيرادية بنجاح.'));
    }
}
