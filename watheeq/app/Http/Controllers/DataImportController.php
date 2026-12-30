<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Platform\DataImportService;
use Illuminate\Http\Request;

class DataImportController extends Controller
{
    use ResolvesTenant;

    private const ALLOWED_EXTENSIONS = ['csv', 'txt', 'xls', 'xlsx', 'docx', 'pdf', 'json'];

    public function index(Request $request)
    {
        $tenant = $this->getTenant();
        if (! $tenant || empty($tenant->id)) {
            abort(403, t('تعذر تحديد المنشأة النشطة.'));
        }

        return view('erp.import', [
            'target' => $request->query('target', 'auto'),
            'targets' => DataImportService::TARGETS,
        ]);
    }

    public function store(Request $request, DataImportService $importer)
    {
        $allowedTargets = array_merge(['auto'], DataImportService::TARGETS);
        $request->validate([
            'target' => ['required', 'string', 'in:' . implode(',', $allowedTargets)],
            'file' => ['nullable', 'file', 'max:20480'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'max:20480'],
        ]);

        $tenant = $this->getTenant();
        if (! $tenant || empty($tenant->id)) {
            abort(403, t('تعذر تحديد المنشأة النشطة.'));
        }

        $uploads = [];
        if ($request->hasFile('files')) {
            foreach ((array) $request->file('files') as $f) {
                if ($f && $f->isValid()) {
                    $uploads[] = $f;
                }
            }
        }
        if ($request->hasFile('file') && $request->file('file')->isValid()) {
            $uploads[] = $request->file('file');
        }

        if (empty($uploads)) {
            return back()->with('error', t('يرجى اختيار ملف واحد على الأقل للاستيراد.'));
        }

        foreach ($uploads as $f) {
            $ext = strtolower($f->getClientOriginalExtension());
            if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                return back()->with('error', t('صيغة الملف غير مدعومة: ') . '.' . $ext);
            }
        }

        $tenantId = (int) $tenant->id;
        $requestedTarget = (string) $request->input('target', 'auto');

        // Smart execution order when multiple files are uploaded together
        $order = [
            'accounts' => 1,
            'customers' => 2,
            'suppliers' => 3,
            'employees' => 4,
            'products' => 5,
            'sales_invoices' => 6,
            'item_movements' => 7,
        ];

        $prepared = [];
        foreach ($uploads as $f) {
            try {
                $rows = $importer->parseFile($f);
                $detected = $requestedTarget === 'auto' ? $importer->detectTarget($rows) : $requestedTarget;
                $prepared[] = ['file' => $f, 'target' => $detected, 'priority' => $order[$detected] ?? 9];
            } catch (\Throwable $e) {
                return back()->with('error', $f->getClientOriginalName() . ': ' . \App\Support\ErrorSanitizer::message($e));
            }
        }
        usort($prepared, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        $totalImported = 0;
        $totalRows = 0;
        $summaries = [];
        foreach ($prepared as $item) {
            /** @var \Illuminate\Http\UploadedFile $f */
            $f = $item['file'];
            $result = $importer->import($tenantId, $item['target'], $f);
            $totalImported += (int) ($result['imported'] ?? 0);
            $totalRows += (int) ($result['total'] ?? 0);
            $summaries[] = $f->getClientOriginalName() . ' [' . ($result['detected_target'] ?? $item['target']) . ']: ' . $result['imported'] . ' / ' . $result['total'];
        }

        $statusMsg = t('تم استيراد البيانات') . ": {$totalImported} / {$totalRows}";
        return back()
            ->with('status', $statusMsg)
            ->with('import_summaries', $summaries);
    }
}
