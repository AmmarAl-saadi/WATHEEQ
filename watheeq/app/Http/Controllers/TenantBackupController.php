<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Platform\ModuleSubscriptionService;
use App\Services\Platform\TenantBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Self-Service Company Backup & Cross-Laptop / Cross-Server Restore.
 * Every company ONLY exports and imports its OWN tenant_id data.
 */
class TenantBackupController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $actor = DB::table('users')->where('id', (int) session('active_user_id', 0))->first();
        $isPlatformAdmin = ModuleSubscriptionService::isPlatformAdmin($actor);

        $stats = [
            'accounts' => DB::table('accounts')->where('tenant_id', $tenantId)->count(),
            'invoices' => DB::table('invoices')->where('tenant_id', $tenantId)->count(),
            'journals' => DB::table('journal_entries')->where('tenant_id', $tenantId)->count(),
            'products' => DB::table('products')->where('tenant_id', $tenantId)->count(),
            'contacts' => DB::table('contacts')->where('tenant_id', $tenantId)->count(),
            'employees' => DB::table('employees')->where('tenant_id', $tenantId)->count(),
        ];

        return view('erp.company.backup', compact('tenant', 'stats', 'isPlatformAdmin'));
    }

    public function export()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $bundle = TenantBackupService::exportTenant($tenantId);

        return response($bundle['json'], 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $bundle['filename'] . '"',
        ]);
    }

    public function restore(Request $request)
    {
        $request->validate([
            'backup_file' => 'required|file|max:20480',
        ], [
            'backup_file.required' => t('يرجى اختيار ملف النسخة الاحتياطية (.watheeq.json) أولاً.'),
        ]);

        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $raw = (string) file_get_contents($request->file('backup_file')->getRealPath());

        try {
            $summary = TenantBackupService::restoreTenant($tenantId, $raw);
            return redirect()->route('erp.company.backup')->with(
                'success',
                t('تمت استعادة بيانات شركتك بنجاح! (:rows سجل في :tables جدول — المصدر: :source)', [
                    'rows' => $summary['rows_restored'],
                    'tables' => $summary['tables_restored'],
                    'source' => $summary['source_company'],
                ])
            );
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\ErrorSanitizer::message($e));
        }
    }
}
