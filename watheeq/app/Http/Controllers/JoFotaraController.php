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

        // §04-05 — submissions whose outcome is unknown must be reconciled, not
        // resent blindly. They are surfaced here with their attempt count.
        $uncertain = \Illuminate\Support\Facades\Schema::hasTable('jofotara_outbox')
            ? DB::table('jofotara_outbox as o')
                ->leftJoin('invoices as i', 'i.id', '=', 'o.invoice_id')
                ->where('o.tenant_id', $tenantId)
                ->whereIn('o.status', ['uncertain', 'dead', 'rejected'])
                ->orderByDesc('o.updated_at')
                ->limit(25)
                ->get(['o.id', 'o.invoice_id', 'o.status', 'o.attempts', 'o.last_error', 'o.updated_at', 'i.invoice_no', 'i.grand_total', 'i.jofotara_uuid'])
            : collect();

        return view('erp.jofotara', compact(
            'tenant', 'invoices', 'totalSalesCount', 'submittedCount', 'pendingCount', 'rejectedCount', 'uncertain'
        ));
    }

    public function updateSettings(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'jofotara_client_id' => 'nullable|string|max:255',
            'jofotara_secret_key' => 'nullable|string|max:512',
            'jofotara_activity_no' => 'required|string|max:50',
            'jofotara_environment' => 'required|in:sandbox,production',
            'jofotara_endpoint' => [
                'nullable',
                'url',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && trim($value) !== '' && ! JoFotaraService::isAllowedEndpoint($value)) {
                        $fail(t('رابط خادم JoFotara يجب أن يستخدم HTTPS ومن نطاق رسمي معتمد (*.jofotara.gov.jo).'));
                    }
                },
            ],
        ]);

        if (array_key_exists('jofotara_secret_key', $validated)) {
            $validated['jofotara_secret_key'] = JoFotaraService::encryptSecret($validated['jofotara_secret_key']);
        }

        $autoSync = $request->has('jofotara_auto_sync') ? 1 : 0;

        $update = array_merge($validated, [
            'jofotara_auto_sync' => $autoSync,
            'updated_at' => now()
        ]);
        if (!\Illuminate\Support\Facades\Schema::hasColumn('tenants', 'jofotara_endpoint')) {
            unset($update['jofotara_endpoint']);
        }

        DB::table('tenants')->where('id', $tenantId)->update($update);

        return redirect()->route('erp.jofotara.hub')
            ->with('success', t('تم حفظ إعدادات الربط مع نظام الفوترة الوطني الأردني (JoFotara) بنجاح!'));
    }

    public function testConnection(JoFotaraService $jofotara)
    {
        $tenant = $this->getTenant();
        $result = $jofotara->testConnection($tenant);

        return redirect()->route('erp.jofotara.hub')
            ->with($result['success'] ? 'success' : 'error', $result['message']);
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
            ->with('success', t('تم اعتماد :count فاتورة بنجاح لدى نظام الفوترة الوطني الأردني!', ['count' => $count]));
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
            ->with('success', t('تمت إعادة محاولة :retried فاتورة، ونجح اعتماد :succeeded منها.', ['retried' => $retried, 'succeeded' => $succeeded]));
    }

    /**
     * §04-04 / §04-05 / W-24 — reconcile one uncertain submission against
     * JoFotara before any resend. Accepted -> outbox accepted; confirmed absent
     * (404) -> safe requeue; anything else stays uncertain for a human.
     */
    public function reconcile($id, JoFotaraService $jofotara)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $invoice = DB::table('invoices')
            ->where('id', (int) $id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (!$invoice) {
            abort(404, t('الفاتورة غير موجودة'));
        }

        $result = $jofotara->fetchSubmissionStatus((int) $invoice->id, $tenantId);
        $outcome = $result['outcome'] ?? 'unknown';

        $outboxStatus = match ($outcome) {
            'accepted', 'simulated' => 'accepted',
            'not_found' => 'pending', // confirmed absent upstream: safe to resend
            default => 'uncertain',
        };

        if (\Illuminate\Support\Facades\Schema::hasTable('jofotara_outbox')) {
            $nextRetry = $outboxStatus === 'pending' ? now() : null;
            DB::table('jofotara_outbox')->updateOrInsert(
                ['tenant_id' => $tenantId, 'invoice_id' => $invoice->id],
                [
                    'status' => $outboxStatus,
                    'next_retry_at' => $nextRetry,
                    'last_error' => $outboxStatus === 'uncertain' ? ($result['message'] ?? null) : null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }

        $flash = $outboxStatus === 'uncertain' ? 'error' : 'success';

        return redirect()->route('erp.jofotara.hub')->with($flash, $result['message']);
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
            abort(404, t('الفاتورة غير موجودة'));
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
