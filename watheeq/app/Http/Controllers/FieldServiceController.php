<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FieldServiceController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $orders = Schema::hasTable('field_service_orders')
            ? DB::table('field_service_orders')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get()
            : collect();

        return view('erp.field_service.index', compact('tenant', 'orders'));
    }

    public function store(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $v = $request->validate([
            'customer_name' => 'required|string|max:150',
            'technician_name' => 'nullable|string|max:120',
            'service_type' => 'required|string|max:100',
            'scheduled_date' => 'nullable|date',
            'service_fee' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        $orderNo = 'FSO-' . date('Ymd') . '-' . random_int(100, 999);

        DB::table('field_service_orders')->insert([
            'tenant_id' => $tenantId,
            'order_no' => $orderNo,
            'customer_name' => $v['customer_name'],
            'technician_name' => $v['technician_name'] ?? null,
            'service_type' => $v['service_type'],
            'scheduled_date' => $v['scheduled_date'] ?? date('Y-m-d'),
            'service_fee' => (float) ($v['service_fee'] ?? 0),
            'status' => 'scheduled',
            'notes' => $v['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', t('تم إنشاء أمر الخدمة الميدانية (:no) بنجاح.', ['no' => $orderNo]));
    }

    public function updateStatus(Request $request, int $id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $v = $request->validate([
            'status' => 'required|in:scheduled,in_progress,completed,cancelled',
        ]);

        DB::table('field_service_orders')
            ->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->update(['status' => $v['status'], 'updated_at' => now()]);

        return back()->with('success', t('تم تحديث حالة أمر الخدمة.'));
    }
}
