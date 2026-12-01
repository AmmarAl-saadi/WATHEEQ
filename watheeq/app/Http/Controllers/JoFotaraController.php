<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\JoFotaraService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JoFotaraController extends Controller
{
    use ResolvesTenant;

    public function hub()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $invoices = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->orderBy('id', 'desc')
            ->get();

        $totalSalesCount = $invoices->count();
        $submittedCount = $invoices->where('jofotara_status', 'SUBMITTED')->count();
        $pendingCount = $invoices->where('jofotara_status', 'PENDING')->count();
        $rejectedCount = $invoices->where('jofotara_status', 'REJECTED')->count();

        return view('erp.jofotara', compact(
            'tenant', 'invoices', 'totalSalesCount', 'submittedCount', 'pendingCount', 'rejectedCount'
        ));
    }

    public function updateSettings(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'jofotara_client_id' => 'nullable|string|max:255',
            'jofotara_secret_key' => 'nullable|string|max:255',
            'jofotara_activity_no' => 'required|string|max:50',
            'jofotara_environment' => 'required|in:sandbox,production',
        ]);

        $autoSync = $request->has('jofotara_auto_sync') ? 1 : 0;

        DB::table('tenants')->where('id', $tenantId)->update(array_merge($validated, [
            'jofotara_auto_sync' => $autoSync,
            'updated_at' => now()
        ]));

        return redirect()->route('erp.jofotara.hub')
            ->with('success', 'تم حفظ إعدادات الربط مع نظام الفوترة الوطني الأردني (JoFotara) بنجاح!');
    }

    public function submitInvoice($id, JoFotaraService $jofotara)
    {
        $tenant = $this->getTenant();
        $result = $jofotara->submitInvoice((int) $id, $tenant ? $tenant->id : null);

        if ($result['success']) {
            return redirect()->back()->with('success', $result['message']);
        }

        return redirect()->back()->with('error', $result['message']);
    }

    public function batchSubmit(JoFotaraService $jofotara)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $pending = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNotIn('jofotara_status', ['SUBMITTED', 'SIMULATED'])
            ->get();

        $count = 0;
        foreach ($pending as $inv) {
            $res = $jofotara->submitInvoice($inv->id, $tenantId);
            if ($res['success']) {
                $count++;
            }
        }

        return redirect()->route('erp.jofotara.hub')
            ->with('success', "تم اعتماد {$count} فاتورة بنجاح لدى نظام الفوترة الوطني الأردني!");
    }

    public function retryFailed(JoFotaraService $jofotara)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $failedInvoices = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereIn('jofotara_status', ['CONNECTION_FAILED', 'REJECTED'])
            ->get();

        $retried = 0;
        $succeeded = 0;
        foreach ($failedInvoices as $inv) {
            $retried++;
            $res = $jofotara->submitInvoice($inv->id, $tenantId);
            if (\Illuminate\Support\Facades\Schema::hasTable('jofotara_outbox')) {
                DB::table('jofotara_outbox')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'invoice_id' => $inv->id],
                    [
                        'status' => $res['success'] ? 'succeeded' : 'failed',
                        'attempts' => DB::raw('COALESCE(attempts, 0) + 1'),
                        'last_error' => $res['success'] ? null : ($res['message'] ?? 'Unknown error'),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }
            if ($res['success']) {
                $succeeded++;
            }
        }

        return redirect()->route('erp.jofotara.hub')
            ->with('success', "تمت إعادة محاولة {$retried} فاتورة، ونجح اعتماد {$succeeded} منها.");
    }

    public function previewUblXml($id, JoFotaraService $jofotara)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $invoice = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$invoice) {
            abort(404, 'الفاتورة غير موجودة');
        }

        $items = DB::table('invoice_items')->where('invoice_id', $id)->get();
        $uuid = $invoice->jofotara_uuid ?? (string) Str::uuid();

        $xml = $jofotara->buildUbl21Xml($invoice, $tenant, $items, $uuid);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'inline; filename="invoice-' . $invoice->invoice_no . '-ubl.xml"'
        ]);
    }
}
