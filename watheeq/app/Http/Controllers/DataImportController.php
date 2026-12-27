<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Platform\DataImportService;
use Illuminate\Http\Request;

class DataImportController extends Controller
{
    use ResolvesTenant;

    public function index(Request $request)
    {
        $tenant = $this->getTenant();
        if (! $tenant || empty($tenant->id)) {
            abort(403, t('تعذر تحديد المنشأة النشطة.'));
        }

        return view('erp.import', [
            'target' => $request->query('target', 'products'),
            'targets' => DataImportService::TARGETS,
        ]);
    }

    public function store(Request $request, DataImportService $importer)
    {
        $request->validate([
            'target' => ['required', 'string', 'in:' . implode(',', DataImportService::TARGETS)],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,docx,pdf,json', 'max:10240'],
        ]);

        $tenant = $this->getTenant();
        if (! $tenant || empty($tenant->id)) {
            abort(403, t('تعذر تحديد المنشأة النشطة.'));
        }

        $tenantId = (int) $tenant->id;
        $result = $importer->import($tenantId, $request->input('target'), $request->file('file'));

        return back()->with('status', t('تم استيراد البيانات') . ": {$result['imported']} / {$result['total']}");
    }
}
