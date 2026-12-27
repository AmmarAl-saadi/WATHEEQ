<?php

namespace App\Http\Controllers\Concerns\Erp;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Money;
use App\Services\Operations\OperationalDepthService;
use App\Support\ErrorSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 operations desk (FR-C1 … FR-C6). One screen, six gated actions.
 */
trait HasOperationsActions
{
    private function operationsTenantId(): int
    {
        return (int) $this->getTenant()->id;
    }

    public function operationsDesk()
    {
        $tenantId = $this->operationsTenantId();

        $shifts = DB::table('attendance_shifts')->where('tenant_id', $tenantId)->orderBy('id')->get();
        $imports = DB::table('attendance_imports')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();
        $disposals = DB::table('asset_disposals')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();
        $workOrders = DB::table('work_orders')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();
        $progressBillings = DB::table('progress_billings')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();

        $replenishment = DB::table('product_replenishment as r')
            ->leftJoin('products as p', 'p.id', '=', 'r.product_id')
            ->where('r.tenant_id', $tenantId)
            ->orderBy('r.id')
            ->select('r.*', 'p.name as product_name', 'p.quantity as on_hand')
            ->get();

        $offlineQueue = DB::table('pos_offline_queue')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(20)->get();

        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $projects = DB::table('projects')->where('tenant_id', $tenantId)->orderBy('id')->get();
        $assets = DB::table('fixed_assets')->where('tenant_id', $tenantId)->orderBy('id')->limit(100)->get();

        return view('erp.operations', compact(
            'shifts', 'imports', 'disposals', 'workOrders', 'progressBillings',
            'replenishment', 'offlineQueue', 'products', 'projects', 'assets'
        ));
    }

    // FR-C1: attendance shifts and worked minutes

    public function storeAttendanceShift(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'grace_minutes' => 'nullable|integer|min:0|max:120',
            'crosses_midnight' => 'nullable|boolean',
        ]);

        DB::table('attendance_shifts')->insert([
            'tenant_id' => $this->operationsTenantId(),
            'name' => $validated['name'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'grace_minutes' => (int) ($validated['grace_minutes'] ?? 15),
            'crosses_midnight' => (bool) ($validated['crosses_midnight'] ?? false),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.operations')->with('success', t('تم إنشاء وردية الدوام.'));
    }

    public function computeShift(Request $request, OperationalDepthService $service)
    {
        $validated = $request->validate([
            'in_time' => 'required|date',
            'out_time' => 'required|date',
        ], [
            'in_time.date' => t('صيغة وقت الدخول غير صحيحة.'),
            'out_time.date' => t('صيغة وقت الخروج غير صحيحة.'),
        ]);

        try {
            $minutes = $service->computeShiftMinutes($validated['in_time'], $validated['out_time']);
        } catch (\Throwable) {
            return back()->withInput()->with('error', t('تعذر احتساب الدقائق: صيغة الوقت غير صحيحة.'));
        }

        return redirect()->route('erp.operations')->with('success', t('عدد دقائق العمل المحتسبة: :minutes دقيقة.', ['minutes' => $minutes]));
    }

    /**
     * CSV import of attendance: supports BOTH:
     *  a) Shift pairs: employee_code,in_time,out_time
     *  b) Biometric punch logs: employee_code,punch_at,direction (in/out/check_in/check_out)
     */
    public function importAttendance(Request $request, OperationalDepthService $service)
    {
        $request->validate([
            'device_name' => 'required|string|max:150',
            'file' => 'required|file|mimes:csv,txt|max:2048',
        ], [
            'device_name.required' => t('اسم جهاز البصمة مطلوب.'),
            'file.required' => t('يرجى اختيار ملف CSV للاستيراد.'),
            'file.file' => t('الملف المرفق غير صالح.'),
            'file.mimes' => t('صيغة الملف يجب أن تكون CSV أو TXT.'),
            'file.max' => t('حجم الملف يجب ألا يتجاوز 2 ميجابايت.'),
        ]);

        $tenantId = $this->operationsTenantId();
        $lines = file($request->file('file')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $rows = array_map('str_getcsv', $lines);

        $employees = Schema::hasTable('employees')
            ? DB::table('employees')->where('tenant_id', $tenantId)->get()
            : collect();
        $employeesByCode = [];
        foreach ($employees as $emp) {
            $code = mb_strtolower(trim((string) ($emp->emp_code ?? '')));
            if ($code !== '') {
                $employeesByCode[$code] = $emp;
            }
        }
        $enforceEmployeeScope = !empty($employeesByCode);
        $hasBiometricTable = Schema::hasTable('biometric_attendance_logs');
        $deviceName = trim((string) $request->input('device_name'));

        $imported = 0;
        $skipped = 0;
        $errors = [];
        $totalMinutes = 0;
        $shiftPairCount = 0;
        $punchesByEmpDate = [];
        $rowsRead = 0;

        foreach ($rows as $i => $row) {
            $firstCell = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) ($row[0] ?? '')));
            if ($i === 0 && (
                stripos($firstCell, 'employee') !== false
                || stripos($firstCell, 'emp_code') !== false
                || stripos($firstCell, 'code') !== false
                || str_contains($firstCell, 'الموظف')
            )) {
                continue;
            }

            $rowsRead++;
            if (count($row) < 3 || $firstCell === '') {
                $skipped++;
                $errors[] = 'row ' . ($i + 1) . ': incomplete row';
                continue;
            }

            $empKey = mb_strtolower($firstCell);
            $matchedEmp = $employeesByCode[$empKey] ?? null;
            if ($enforceEmployeeScope && !$matchedEmp) {
                $skipped++;
                $errors[] = 'row ' . ($i + 1) . ': unknown or cross-tenant employee_code (' . $firstCell . ')';
                continue;
            }

            $col2 = trim((string) $row[1]);
            $col3 = trim((string) $row[2]);
            $dirRaw = mb_strtolower($col3);
            $mappedDirection = match ($dirRaw) {
                'in', 'check_in', 'checkin', '0', 'دخول' => 'check_in',
                'out', 'check_out', 'checkout', '1', 'خروج' => 'check_out',
                'break_in', 'breakin' => 'break_in',
                'break_out', 'breakout' => 'break_out',
                default => null,
            };

            if ($mappedDirection !== null) {
                try {
                    $punchAt = Carbon::parse($col2);
                } catch (\Throwable) {
                    $skipped++;
                    $errors[] = 'row ' . ($i + 1) . ': invalid punch_at';
                    continue;
                }

                $dateKey = $punchAt->toDateString();
                $punchesByEmpDate[$empKey . '|' . $dateKey][] = [
                    'type' => $mappedDirection,
                    'time' => $punchAt,
                ];

                if ($hasBiometricTable && $matchedEmp) {
                    DB::table('biometric_attendance_logs')->insert([
                        'tenant_id' => $tenantId,
                        'employee_id' => $matchedEmp->id,
                        'device_user_id' => $matchedEmp->emp_code ?? ('EMP-' . $matchedEmp->id),
                        'punch_time' => $punchAt->format('Y-m-d H:i:s'),
                        'punch_type' => $mappedDirection,
                        'device_ip' => $deviceName,
                        'processing_status' => 'processed',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $imported++;
            } else {
                try {
                    $totalMinutes += $service->computeShiftMinutes($col2, $col3);
                    $shiftPairCount++;
                    $imported++;
                } catch (\Throwable) {
                    $skipped++;
                    $errors[] = 'row ' . ($i + 1) . ': invalid shift pair';
                }
            }
        }

        $pairedShiftCount = 0;
        foreach ($punchesByEmpDate as $punches) {
            usort($punches, static fn (array $a, array $b) => $a['time']->getTimestamp() <=> $b['time']->getTimestamp());
            $openIn = null;
            foreach ($punches as $p) {
                if ($p['type'] === 'check_in') {
                    $openIn = $p['time'];
                } elseif ($p['type'] === 'check_out' && $openIn !== null) {
                    $totalMinutes += $service->computeShiftMinutes(
                        $openIn->format('Y-m-d H:i:s'),
                        $p['time']->format('Y-m-d H:i:s')
                    );
                    $pairedShiftCount++;
                    $openIn = null;
                }
            }
        }

        $divisor = $shiftPairCount + $pairedShiftCount;
        $avgMinutes = $divisor > 0 ? (int) round($totalMinutes / $divisor) : 0;

        DB::table('attendance_imports')->insert([
            'tenant_id' => $tenantId,
            'device_name' => $deviceName,
            'file_name' => $request->file('file')->getClientOriginalName(),
            'rows_read' => $rowsRead,
            'rows_imported' => $imported,
            'rows_skipped' => $skipped,
            'errors_json' => $errors ? json_encode($errors, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($imported === 0) {
            return redirect()->route('erp.operations')->with('error', t('لم يتم استيراد أي سجل حضور. تأكد من تطابق رموز الموظفين للمنشأة واستخدام التنسيق (employee_code,in_time,out_time) أو (employee_code,punch_at,direction).'));
        }

        return redirect()->route('erp.operations')->with('success', t('تم استيراد :imported بصمة ومتوسط الدقائق :minutes.', ['imported' => $imported, 'minutes' => $avgMinutes]));
    }

    // FR-C2: asset disposal with gain/loss posting

    public function storeAssetDisposal(Request $request, OperationalDepthService $service)
    {
        $validated = $request->validate([
            'asset_id' => 'required|numeric',
            'kind' => 'required|in:sale,scrap,trade_in',
            'disposal_date' => 'required|date',
            'cost' => 'required|numeric|min:0',
            'accumulated_depreciation' => 'required|numeric|min:0',
            'proceeds' => 'required|numeric|min:0',
        ]);

        $tenantId = $this->operationsTenantId();
        $ownedAsset = DB::table('fixed_assets')->where('id', (int) $validated['asset_id'])->first();
        if ($ownedAsset && (int) $ownedAsset->tenant_id !== $tenantId) {
            abort(404);
        }

        try {
            $service->recordAssetDisposal(
                $tenantId,
                (int) $validated['asset_id'],
                $validated['kind'],
                $validated['disposal_date'],
                (float) $validated['cost'],
                (float) $validated['accumulated_depreciation'],
                (float) $validated['proceeds']
            );

            return redirect()->route('erp.operations')->with('success', t('تم تسجيل استبعاد الأصل وترحيل قيد الربح أو الخسارة.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    public function replayPosOffline(int $id, OperationalDepthService $service)
    {
        try {
            $service->replayOfflinePosSale($this->operationsTenantId(), $id);
        } catch (AccountingException $e) {
            return back()->with('error', ErrorSanitizer::message($e));
        }

        return redirect()->route('erp.operations')->with('success', t('تمت مزامنة سجل البيع دون اتصال وترحيل قيده المحاسبي.'));
    }

    // FR-C3: work order completion and cost absorption

    public function storeWorkOrder(Request $request, OperationalDepthService $service)
    {
        $validated = $request->validate([
            'product_id' => 'required|numeric',
            'qty' => 'required|numeric|min:0.001',
            'material_cost' => 'required|numeric|min:0',
            'labour_cost' => 'required|numeric|min:0',
            'overhead_cost' => 'required|numeric|min:0',
        ]);

        try {
            $result = $service->completeWorkOrder(
                $this->operationsTenantId(),
                (int) $validated['product_id'],
                (float) $validated['qty'],
                (float) $validated['material_cost'],
                (float) $validated['labour_cost'],
                (float) $validated['overhead_cost']
            );

            return redirect()->route('erp.operations')->with('success', t('تم إقفال أمر الإنتاج وتحميل التكلفة: إجمالي :total للوحدة :unit.', ['total' => Money::format($result['total_cost']), 'unit' => Money::format($result['unit_cost'])]));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    // FR-C4: progress billing with retention

    public function storeProgressBilling(Request $request, OperationalDepthService $service)
    {
        $validated = $request->validate([
            'project_id' => 'required|numeric',
            'period_key' => 'required|string|max:20',
            'gross' => 'required|numeric|min:0.001',
            'retention_pct' => 'required|numeric|min:0|max:100',
        ]);

        try {
            $result = $service->createProgressBilling(
                $this->operationsTenantId(),
                (int) $validated['project_id'],
                $validated['period_key'],
                (float) $validated['gross'],
                (float) $validated['retention_pct']
            );

            return redirect()->route('erp.operations')->with('success', t('تم ترحيل المستخلص: صافي :net بعد محتجزات :retention.', ['net' => Money::format($result['net']), 'retention' => Money::format($result['retention'])]));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }

    // FR-C5: replenishment parameters and suggestion

    public function storeReplenishment(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|numeric',
            'warehouse_id' => 'required|numeric',
            'reorder_point' => 'required|numeric|min:0',
            'safety_stock' => 'required|numeric|min:0',
            'lead_time_days' => 'required|integer|min:0|max:365',
        ]);

        $tenantIdRep = $this->operationsTenantId();
        abort_unless(DB::table('products')->where('tenant_id', $tenantIdRep)->where('id', (int) $validated['product_id'])->exists(), 404);

        DB::table('product_replenishment')->updateOrInsert(
            [
                'tenant_id' => $this->operationsTenantId(),
                'product_id' => (int) $validated['product_id'],
                'warehouse_id' => (int) $validated['warehouse_id'],
            ],
            [
                'reorder_point' => Money::round($validated['reorder_point']),
                'safety_stock' => Money::round($validated['safety_stock']),
                'lead_time_days' => (int) $validated['lead_time_days'],
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return redirect()->route('erp.operations')->with('success', t('تم حفظ حدود إعادة التزويد.'));
    }

    public function calculateReplenishment(Request $request, OperationalDepthService $service)
    {
        $validated = $request->validate([
            'avg_daily_usage' => 'required|numeric|min:0',
            'lead_time_days' => 'required|integer|min:0|max:365',
            'safety_stock' => 'required|numeric|min:0',
            'on_hand' => 'required|numeric|min:0',
        ]);

        $qty = $service->suggestedReorderQty(
            (float) $validated['avg_daily_usage'],
            (int) $validated['lead_time_days'],
            (float) $validated['safety_stock'],
            (float) $validated['on_hand']
        );

        return redirect()->route('erp.operations')->with('success', t('الكمية المقترحة لإعادة التزويد: :qty.', ['qty' => Money::format($qty)]));
    }

    // FR-C6: offline POS queue

    public function storeOfflineSale(Request $request, OperationalDepthService $service)
    {
        $validated = $request->validate([
            'terminal_id' => 'required|string|max:50',
            'local_seq' => 'required|integer|min:1',
            'total' => 'required|numeric|min:0',
            'cap' => 'nullable|numeric|min:0',
        ]);

        try {
            $service->enqueueOfflinePosSale(
                $this->operationsTenantId(),
                $validated['terminal_id'],
                (int) $validated['local_seq'],
                ['total' => (float) $validated['total']],
                (float) ($validated['cap'] ?? 500.0)
            );

            return redirect()->route('erp.operations')->with('success', t('تم إدراج فاتورة البيع في طابور العمل دون اتصال.'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
    }
}
