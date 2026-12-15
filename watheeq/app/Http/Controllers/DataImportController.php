<?php

namespace App\Http\Controllers;

use App\Services\Platform\DataImportService;
use Illuminate\Http\Request;

class DataImportController extends Controller
{
    public function index(Request $request)
    {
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

        $tenantId = (int) ($request->user()?->tenant_id ?? 1);
        $result = $importer->import($tenantId, $request->input('target'), $request->file('file'));

        return back()->with('status', t('تم استيراد البيانات') . ": {$result['imported']} / {$result['total']}");
    }
}
