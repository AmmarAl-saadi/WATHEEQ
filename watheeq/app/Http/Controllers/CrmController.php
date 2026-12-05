<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CrmController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $leads = DB::table('crm_leads')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->get();

        $totalPipeline = $leads->whereNotIn('stage', ['lost'])->sum('expected_value');
        $wonValue = $leads->where('stage', 'won')->sum('expected_value');

        return view('erp.crm.index', compact('tenant', 'leads', 'totalPipeline', 'wonValue'));
    }

    public function store(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'company' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'stage' => 'required|in:new,contacted,qualified,proposal,won,lost',
            'expected_value' => 'required|numeric|min:0',
            'follow_up_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::table('crm_leads')->insert(array_merge($validated, [
            'tenant_id' => $tenantId,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return redirect()->route('erp.crm.index')->with('success', t('تم إضافة الفرصة البيعية إلى مسار المبيعات (CRM) بنجاح!'));
    }
}
