<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Money;
use App\Services\Accounting\PayrollRules;
use App\Services\Accounting\PayrollService;
use App\Support\ErrorSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HrWorkplaceController extends Controller
{
    use ResolvesTenant;

    public function reversePayroll(Request $request, int $id, PayrollService $payroll)
    {
        $tenantId = (int) ($this->getTenant()?->id ?? 1);
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ], [
            'reason.required' => t('سبب عكس مسير الرواتب إلزامي.'),
            'reason.max' => t('سبب العكس يجب ألا يتجاوز 500 حرف.'),
        ]);

        try {
            $payroll->reverse($tenantId, $id, trim((string) $validated['reason']));
        } catch (AccountingException $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hr.payroll.reverse'));
        }

        return redirect()->route('erp.hr.payroll')
            ->with('success', t('تم عكس مسير الرواتب وترحيل القيد العكسي بنجاح؛ يمكنك الآن إعادة إعداد المسير لهذا الشهر.'));
    }

    public function closeRule(Request $request, int $id)
    {
        $tenantId = (int) ($this->getTenant()?->id ?? 1);
        $validated = $request->validate([
            'effective_to' => 'required|date',
        ], [
            'effective_to.required' => t('تاريخ إغلاق القاعدة مطلوب.'),
            'effective_to.date' => t('تاريخ إغلاق القاعدة غير صالح.'),
        ]);

        try {
            PayrollRules::closeRule($tenantId, $id, (string) $validated['effective_to']);
        } catch (AccountingException $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hr.payroll.rules.close'));
        }

        return redirect()->route('erp.hr.payroll')
            ->with('success', t('تم إغلاق القاعدة القانونية بنجاح؛ يمكنك الآن إضافة قاعدة جديدة للفترة اللاحقة.'));
    }

    public function biometric()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $punches = Schema::hasTable('biometric_attendance_logs')
            ? DB::table('biometric_attendance_logs')
                ->where('biometric_attendance_logs.tenant_id', $tenantId)
                ->leftJoin('employees', function ($join) use ($tenantId) {
                    $join->on('biometric_attendance_logs.employee_id', '=', 'employees.id')
                        ->where('employees.tenant_id', '=', $tenantId);
                })
                ->select(
                    'biometric_attendance_logs.*',
                    'employees.name as employee_name',
                    'employees.emp_code'
                )
                ->orderBy('biometric_attendance_logs.id', 'desc')
                ->limit(100)
                ->get()
            : collect();

        $employees = Schema::hasTable('employees')
            ? DB::table('employees')
                ->where('tenant_id', $tenantId)
                ->orderBy('name')
                ->get()
            : collect();

        return view('erp.hr.biometric', compact('tenant', 'punches', 'employees'));
    }

    public function importBiometricPunch(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        if (!Schema::hasTable('biometric_attendance_logs')) {
            return redirect()->route('erp.hr.biometric')
                ->with('error', t('جدول سجلات البصمة غير متاح حالياً.'));
        }

        if ($request->hasFile('file')) {
            $validated = $request->validate([
                'file' => 'required|file|mimes:csv,txt|max:2048',
                'device_ip' => 'nullable|string|max:64',
            ], [
                'file.required' => t('يرجى اختيار ملف CSV للاستيراد.'),
                'file.file' => t('الملف المرفق غير صالح.'),
                'file.mimes' => t('صيغة الملف يجب أن تكون CSV أو TXT.'),
                'file.max' => t('حجم الملف يجب ألا يتجاوز 2 ميجابايت.'),
            ]);

            $employees = DB::table('employees')
                ->where('tenant_id', $tenantId)
                ->get();
            $employeesByCode = [];
            foreach ($employees as $emp) {
                $code = mb_strtolower(trim((string) ($emp->emp_code ?? '')));
                if ($code !== '') {
                    $employeesByCode[$code] = $emp;
                }
            }

            $lines = file($request->file('file')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $deviceIp = trim((string) ($validated['device_ip'] ?? '192.168.1.201')) ?: '192.168.1.201';
            $imported = 0;
            $skipped = 0;

            foreach ($lines as $idx => $rawLine) {
                $row = str_getcsv((string) $rawLine);
                $firstCell = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) ($row[0] ?? '')));
                if ($idx === 0 && (
                    stripos($firstCell, 'employee') !== false
                    || stripos($firstCell, 'emp_code') !== false
                    || stripos($firstCell, 'code') !== false
                    || str_contains($firstCell, 'الموظف')
                )) {
                    continue;
                }

                if (count($row) < 2 || $firstCell === '') {
                    $skipped++;
                    continue;
                }

                $emp = $employeesByCode[mb_strtolower($firstCell)] ?? null;
                if (!$emp) {
                    $skipped++;
                    continue;
                }

                $punchRaw = trim((string) ($row[1] ?? ''));
                if ($punchRaw === '') {
                    $skipped++;
                    continue;
                }

                try {
                    $punchTime = Carbon::parse($punchRaw)->format('Y-m-d H:i:s');
                } catch (\Throwable) {
                    $skipped++;
                    continue;
                }

                $directionRaw = mb_strtolower(trim((string) ($row[2] ?? 'check_in')));
                $direction = match ($directionRaw) {
                    '', 'in', 'check_in', 'checkin', '0', 'دخول' => 'check_in',
                    'out', 'check_out', 'checkout', '1', 'خروج' => 'check_out',
                    'break_in', 'breakin' => 'break_in',
                    'break_out', 'breakout' => 'break_out',
                    default => null,
                };
                if ($direction === null) {
                    $skipped++;
                    continue;
                }

                DB::table('biometric_attendance_logs')->insert([
                    'tenant_id' => $tenantId,
                    'employee_id' => $emp->id,
                    'device_user_id' => $emp->emp_code ?? ('EMP-' . $emp->id),
                    'punch_time' => $punchTime,
                    'punch_type' => $direction,
                    'device_ip' => $deviceIp,
                    'processing_status' => 'processed',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $imported++;
            }

            if ($imported === 0) {
                return redirect()->route('erp.hr.biometric')
                    ->with('error', t('لم يتم استيراد أي حركة بصمة. تأكد من مطابقة رموز الموظفين للمنشأة وتنسيق الملف (employee_code,punch_at,direction).'));
            }

            return redirect()->route('erp.hr.biometric')
                ->with('success', t('تم استيراد :imported حركة بصمة بنجاح (المتجاهل: :skipped).', [
                    'imported' => $imported,
                    'skipped' => $skipped,
                ]));
        }

        $validated = $request->validate([
            'employee_id' => 'required_without:emp_code|nullable|integer',
            'emp_code' => 'nullable|string|max:50',
            'punch_time' => 'required|date',
            'punch_type' => 'required|in:check_in,check_out,break_out,break_in',
            'device_ip' => 'nullable|string|max:64',
        ], [
            'employee_id.required_without' => t('يرجى اختيار الموظف أو إدخال رمزه الوظيفي.'),
            'employee_id.integer' => t('معرّف الموظف غير صالح.'),
            'punch_time.required' => t('وقت حركة البصمة مطلوب.'),
            'punch_time.date' => t('صيغة وقت البصمة غير صحيحة.'),
            'punch_type.required' => t('نوع الحركة مطلوب.'),
            'punch_type.in' => t('نوع الحركة المختار غير صالح.'),
        ]);

        $emp = null;
        if (!empty($validated['employee_id'])) {
            $empId = (int) $validated['employee_id'];
            $emp = DB::table('employees')
                ->where('id', $empId)
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$emp && DB::table('employees')->where('id', $empId)->exists()) {
                abort(403, t('الموظف غير موجود في هذه المنشأة.'));
            }
        } elseif (!empty($validated['emp_code'])) {
            $code = mb_strtolower(trim((string) $validated['emp_code']));
            $emp = DB::table('employees')
                ->where('tenant_id', $tenantId)
                ->whereRaw('LOWER(emp_code) = ?', [$code])
                ->first();
        }

        if (!$emp) {
            return redirect()->route('erp.hr.biometric')
                ->withInput()
                ->with('error', t('الموظف غير موجود في هذه المنشأة.'));
        }

        DB::table('biometric_attendance_logs')->insert([
            'tenant_id' => $tenantId,
            'employee_id' => $emp->id,
            'device_user_id' => $emp->emp_code ?? ('EMP-' . $emp->id),
            'punch_time' => Carbon::parse($validated['punch_time'])->format('Y-m-d H:i:s'),
            'punch_type' => $validated['punch_type'],
            'device_ip' => trim((string) ($validated['device_ip'] ?? '192.168.1.201')) ?: '192.168.1.201',
            'processing_status' => 'processed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.hr.biometric')
            ->with('success', t('تم استيراد ومعالجة حركة البصمة في سجل الدوام بنجاح!'));
    }

    public function taxExemptEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $employees = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->orderBy('name')
            ->get();

        $rawList = $this->loadTaxExemptionsList($tenantId);
        $nextNo = $this->nextTaxExemptVoucherNo($rawList, date('Y-m-d'));
        $exemptions = array_reverse($rawList);

        return view('erp.hr.tax_exempt', compact('tenant', 'employees', 'nextNo', 'exemptions'));
    }

    public function storeTaxExempt(Request $request)
    {
        $tenantId = (int) ($this->getTenant()?->id ?? 1);

        $validated = $request->validate([
            'voucher_no' => 'nullable|string|max:50',
            'voucher_date' => 'nullable|date',
            'voucher_book' => 'nullable|string|max:100',
            'exemption_type' => 'nullable|string|max:120',
            'employee_id' => 'required|integer',
            'annual_amount' => 'required_without:exemption_amount|nullable|numeric|min:0.001',
            'exemption_amount' => 'nullable|numeric|min:0.001',
            'notes' => 'nullable|string|max:500',
        ], [
            'employee_id.required' => t('يرجى اختيار الموظف.'),
            'employee_id.integer' => t('معرّف الموظف غير صالح.'),
            'voucher_date.date' => t('تاريخ السند غير صالح.'),
            'annual_amount.required_without' => t('قيمة الإعفاء السنوي مطلوبة.'),
            'annual_amount.numeric' => t('قيمة الإعفاء السنوي يجب أن تكون رقماً.'),
            'annual_amount.min' => t('قيمة الإعفاء السنوي يجب أن تكون أكبر من صفر.'),
            'exemption_amount.numeric' => t('قيمة الإعفاء السنوي يجب أن تكون رقماً.'),
            'exemption_amount.min' => t('قيمة الإعفاء السنوي يجب أن تكون أكبر من صفر.'),
        ]);

        $employee = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $validated['employee_id'])
            ->first();

        if (!$employee) {
            abort(403, t('الموظف غير موجود في هذه المنشأة.'));
        }

        $annualAmount = Money::round((float) ($validated['annual_amount'] ?? $validated['exemption_amount'] ?? 0));
        $monthlyAmount = Money::round($annualAmount / 12);
        $voucherDate = !empty($validated['voucher_date'])
            ? Carbon::parse($validated['voucher_date'])->toDateString()
            : date('Y-m-d');
        $year = (int) substr($voucherDate, 0, 4);

        if (Schema::hasTable('system_preferences')) {
            DB::transaction(function () use ($tenantId, $validated, $employee, $annualAmount, $monthlyAmount, $voucherDate, $year): void {
                $list = $this->loadTaxExemptionsList($tenantId);
                $requestedNo = trim((string) ($validated['voucher_no'] ?? ''));
                $existingNos = array_filter(array_map(static fn ($row) => is_array($row) ? (string) ($row['voucher_no'] ?? '') : '', $list));
                $voucherNo = ($requestedNo !== '' && !in_array($requestedNo, $existingNos, true))
                    ? $requestedNo
                    : $this->nextTaxExemptVoucherNo($list, $voucherDate);

                $list[] = [
                    'voucher_no' => $voucherNo,
                    'voucher_date' => $voucherDate,
                    'year' => $year,
                    'voucher_book' => trim((string) ($validated['voucher_book'] ?? '')) ?: 'الدفتر الرئيسي للإعفاءات',
                    'exemption_type' => trim((string) ($validated['exemption_type'] ?? '')) ?: 'إعفاء شخصي / عائلي',
                    'employee_id' => (int) $employee->id,
                    'employee_code' => (string) ($employee->emp_code ?? ''),
                    'employee_name' => (string) $employee->name,
                    'annual_amount' => $annualAmount,
                    'monthly_amount' => $monthlyAmount,
                    'notes' => $validated['notes'] ?? null,
                    'saved_at' => now()->toDateTimeString(),
                ];

                $match = Schema::hasColumn('system_preferences', 'tenant_id')
                    ? ['tenant_id' => $tenantId, 'key' => 'hr_tax_exemptions']
                    : ['key' => 'hr_tax_exemptions'];

                DB::table('system_preferences')->updateOrInsert(
                    $match,
                    ['value' => json_encode($list, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()]
                );
            });
        }

        return redirect()->route('erp.hr')
            ->with('success', t('تم حفظ وترحيل سند الإعفاءات الضريبية بنجاح!'));
    }

    /** @return array<int, array<string, mixed>> */
    private function loadTaxExemptionsList(int $tenantId): array
    {
        if (!Schema::hasTable('system_preferences')) {
            return [];
        }

        $raw = DB::table('system_preferences')
            ->where('tenant_id', $tenantId)
            ->where('key', 'hr_tax_exemptions')
            ->value('value');

        $decoded = is_string($raw) ? json_decode($raw, true) : [];

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    /** @param array<int, array<string, mixed>> $list */
    private function nextTaxExemptVoucherNo(array $list, string $date): string
    {
        $ymd = date('Ymd', strtotime($date));
        $prefix = 'EX-' . $ymd . '-';
        $maxSeq = 0;

        foreach ($list as $item) {
            $vNo = (string) ($item['voucher_no'] ?? '');
            if (str_starts_with($vNo, $prefix)) {
                $seq = (int) substr($vNo, strlen($prefix));
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        return $prefix . sprintf('%03d', $maxSeq + 1);
    }
}
