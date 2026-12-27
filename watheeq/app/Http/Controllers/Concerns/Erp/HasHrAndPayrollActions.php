<?php

namespace App\Http\Controllers\Concerns\Erp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use App\Services\Accounting\Money;
use App\Services\Accounting\InventoryService;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\PayrollRules;
use App\Support\ErrorSanitizer;
use Carbon\Carbon;

trait HasHrAndPayrollActions
{
    public function hr(\App\Services\Accounting\PayrollService $payroll)
    {
        $tenant = $this->getTenant();
        $tid = (int) $tenant->id;
        $employees = DB::table('employees')->where('tenant_id', $tid)->orderBy('id', 'desc')->get();
        $totalEmployees = DB::table('employees')->where('tenant_id', $tid)->where('status', 'active')->count();
        $totalPayroll = DB::table('employees')->where('tenant_id', $tid)->where('status', 'active')->sum('net_salary');

        // SSC cards and per-employee table rows come from the same engine that posts payroll (zero view discrepancy).
        $sscConfigured = \App\Services\Accounting\PayrollRules::configuredFor($tid, date('Y-m'))
            || \App\Services\Accounting\PayrollService::configured($tid);
        $payrollSettings = \App\Services\Accounting\PayrollRules::settingsFor($tid, date('Y-m'));
        $sscEmployeeRate = $sscConfigured && is_numeric($payrollSettings['ssc_employee_rate'] ?? null)
            ? (float) $payrollSettings['ssc_employee_rate']
            : null;
        $sscCeiling = (float) ($payrollSettings['ssc_ceiling'] ?? 0);
        $sscIncludeAllowances = !empty($payrollSettings['ssc_include_allowances']);
        $employeeSscShare = $companySscShare = $totalSscLiability = null;
        $payrollByEmployee = [];
        if ($sscConfigured && $totalEmployees > 0) {
            try {
                $p = $payroll->preview($tid, date('Y-m'));
                $employeeSscShare = $p['totals_display']['ssc_employee'];
                $companySscShare = $p['totals_display']['ssc_employer'];
                $totalSscLiability = $employeeSscShare + $companySscShare;
                $totalPayroll = $p['totals_display']['net'];
                foreach ($p['lines'] as $line) {
                    $payrollByEmployee[(int) $line['employee_id']] = $line;
                }
            } catch (AccountingException $e) {
                // card stays empty; the payroll screen shows the reason
            }
        }

        $seq = $employees->count() + 101;
        $existingCodes = $employees->pluck('emp_code')->map(static fn ($c) => mb_strtolower((string) $c))->all();
        do {
            $nextEmpCode = 'EMP-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (in_array(mb_strtolower($nextEmpCode), $existingCodes, true));

        return view('erp.hr', compact(
            'tenant', 'employees', 'totalPayroll', 'totalEmployees',
            'employeeSscShare', 'companySscShare', 'totalSscLiability', 'sscConfigured',
            'payrollByEmployee', 'sscEmployeeRate', 'sscCeiling', 'sscIncludeAllowances', 'nextEmpCode'
        ));
    }

    /** Payroll screen: rates, preview (writes nothing), post, history. */

    public function payroll(Request $request, \App\Services\Accounting\PayrollService $payroll)
    {
        $tenant = $this->getTenant();
        $tid = (int) $tenant->id;
        $month = $request->input('month', date('Y-m'));
        $settings = \App\Services\Accounting\PayrollService::settings($tid);
        $effectiveSettings = PayrollRules::settingsFor($tid, $month);
        $sscConfiguredForMonth = PayrollRules::configuredFor($tid, $month);
        $preview = null;
        $previewError = null;
        if ($request->boolean('preview') || $request->has('month')) {
            try {
                $preview = $payroll->preview($tid, $month);
            } catch (AccountingException $e) {
                $previewError = ErrorSanitizer::message($e, 'payroll.preview', false);
            }
        }
        $runs = DB::table('payroll_runs')->where('tenant_id', $tid)->orderByDesc('month')->orderByDesc('id')->get();
        $runJournalIds = $runs->pluck('journal_entry_id')
            ->merge($runs->pluck('reversal_journal_entry_id'))
            ->filter()
            ->map(static fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
        $journalNumbersById = !empty($runJournalIds)
            ? DB::table('journal_entries')
                ->where('tenant_id', $tid)
                ->whereIn('id', $runJournalIds)
                ->pluck('entry_no', 'id')
                ->all()
            : [];

        $selectedRunId = $request->filled('run') ? (int) $request->input('run') : null;
        $selectedRun = $selectedRunId ? $runs->firstWhere('id', $selectedRunId) : null;
        $runLines = $selectedRun
            ? DB::table('payroll_run_lines')->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_run_lines.payroll_run_id')
                ->where('payroll_runs.tenant_id', $tid)->where('payroll_run_lines.payroll_run_id', $selectedRunId)
                ->select('payroll_run_lines.*')->get()
            : collect();

        $rules = PayrollRules::history($tid);
        $activeRule = PayrollRules::effectiveFor($tid, $month);
        $sscIncludeAllowances = !empty($settings['ssc_include_allowances']);

        $taxBracketsPrefExists = Schema::hasTable('system_preferences')
            && DB::table('system_preferences')->where('tenant_id', $tid)->where('key', 'income_tax_brackets')->exists();
        $taxExemptionPrefExists = Schema::hasTable('system_preferences')
            && DB::table('system_preferences')->where('tenant_id', $tid)->where('key', 'income_tax_monthly_exemption')->exists();
        $taxConfigSaved = $taxBracketsPrefExists && $taxExemptionPrefExists && !empty($settings['income_tax_brackets']);

        $monthStart = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month . '-01' : date('Y-m-01');
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $monthEmployeeVouchers = Schema::hasTable('employee_vouchers')
            ? DB::table('employee_vouchers')
                ->where('tenant_id', $tid)
                ->whereBetween('voucher_date', [$monthStart, $monthEnd])
                ->orderByDesc('id')
                ->get()
            : collect();

        $targetYear = (int) substr($monthStart, 0, 4);
        $rawExemptions = Schema::hasTable('system_preferences')
            ? json_decode((string) InventoryService::pref('hr_tax_exemptions', '[]', $tid), true)
            : [];
        $empTaxExemptions = [];
        if (is_array($rawExemptions)) {
            foreach ($rawExemptions as $ex) {
                if (!is_array($ex)) {
                    continue;
                }
                $exYear = isset($ex['year']) && is_numeric($ex['year'])
                    ? (int) $ex['year']
                    : (!empty($ex['voucher_date']) ? (int) substr((string) $ex['voucher_date'], 0, 4) : $targetYear);
                if ($exYear === $targetYear && !empty($ex['employee_id'])) {
                    $empTaxExemptions[] = $ex;
                }
            }
        }

        return view('erp.hr.payroll', compact(
            'tenant', 'month', 'settings', 'effectiveSettings', 'sscConfiguredForMonth',
            'preview', 'previewError', 'runs', 'selectedRun', 'runLines', 'journalNumbersById',
            'rules', 'activeRule', 'sscIncludeAllowances', 'taxConfigSaved',
            'monthEmployeeVouchers', 'empTaxExemptions'
        ));
    }


    public function savePayrollRates(Request $request)
    {
        $v = $request->validate([
            'ssc_employee_rate' => 'required|numeric|min:0|max:100',
            'ssc_employer_rate' => 'required|numeric|min:0|max:100',
            'ssc_ceiling' => 'nullable|numeric|min:0',
            'income_tax_monthly_exemption' => 'nullable|numeric|min:0',
            'income_tax_brackets' => 'nullable|json',
        ], [
            'ssc_employee_rate.required' => t('نسبة الضمان الاجتماعي للموظف مطلوبة.'),
            'ssc_employee_rate.numeric' => t('نسبة الضمان الاجتماعي للموظف يجب أن تكون رقماً.'),
            'ssc_employer_rate.required' => t('نسبة الضمان الاجتماعي للمنشأة مطلوبة.'),
            'ssc_employer_rate.numeric' => t('نسبة الضمان الاجتماعي للمنشأة يجب أن تكون رقماً.'),
            'ssc_ceiling.numeric' => t('سقف الراتب الخاضع للضمان يجب أن يكون رقماً.'),
            'income_tax_monthly_exemption.numeric' => t('الإعفاء الشهري لضريبة الدخل يجب أن يكون رقماً.'),
            'income_tax_brackets.json' => t('صيغة شرائح ضريبة الدخل غير صالحة.'),
        ]);
        $tenant = $this->getTenant();
        $prefs = [
            'ssc_employee_rate' => $v['ssc_employee_rate'],
            'ssc_employer_rate' => $v['ssc_employer_rate'],
            'ssc_ceiling' => $v['ssc_ceiling'] ?? 0,
            'income_tax_monthly_exemption' => $v['income_tax_monthly_exemption'] ?? 0,
            'income_tax_brackets' => $v['income_tax_brackets'] ?? '[]',
        ];
        if ($request->has('ssc_include_allowances') || $request->has('ssc_include_allowances_present')) {
            $prefs['ssc_include_allowances'] = $request->boolean('ssc_include_allowances') ? '1' : '0';
        }
        foreach ($prefs as $k => $val) {
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'key' => $k],
                ['value' => (string) $val, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return redirect()->route('erp.hr.payroll')->with('success', t('تم حفظ نسب الضمان الاجتماعي وضريبة الدخل المعتمدة.'));
    }

    /** §09-02: record a statutory payroll rule with the period it applies to. */
    public function storePayrollRule(Request $request)
    {
        $v = $request->validate([
            'rule_name' => 'required|string|max:120',
            'employee_ssc_pct' => 'required|numeric|min:0|max:100',
            'employer_ssc_pct' => 'required|numeric|min:0|max:100',
            'ssc_cap' => 'nullable|numeric|min:0',
            'effective_from' => 'required|date',
            'effective_to' => 'nullable|date|after_or_equal:effective_from',
        ], [
            'rule_name.required' => t('اسم القاعدة القانونية مطلوب.'),
            'employee_ssc_pct.required' => t('نسبة الضمان الاجتماعي للموظف مطلوبة.'),
            'employer_ssc_pct.required' => t('نسبة الضمان الاجتماعي للمنشأة مطلوبة.'),
            'effective_from.required' => t('تاريخ بداية سريان القاعدة مطلوب.'),
            'effective_from.date' => t('تاريخ بداية سريان القاعدة غير صالح.'),
            'effective_to.date' => t('تاريخ انتهاء القاعدة غير صالح.'),
            'effective_to.after_or_equal' => t('تاريخ انتهاء القاعدة لا يمكن أن يسبق تاريخ بدايتها.'),
        ]);

        try {
            PayrollRules::store((int) $this->getTenant()->id, $v, true);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.hr.payroll')
            ->with('success', t('تم حفظ قاعدة الرواتب السارية؛ سيُحتسب المسير بها عن الأشهر الواقعة داخل مدتها.'));
    }

    /** Post a previewed payroll month (run + lines + journal + audit, atomic). */

    public function runPayrollExecution(Request $request, \App\Services\Accounting\PayrollService $payroll)
    {
        $validated = $request->validate([
            'payroll_date' => 'required|date',
        ], [
            'payroll_date.required' => t('تاريخ مسير الرواتب مطلوب.'),
            'payroll_date.date' => t('تاريخ مسير الرواتب غير صالح.'),
        ]);
        try {
            $runId = $payroll->post((int) $this->getTenant()->id, $validated['payroll_date']);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
        $run = DB::table('payroll_runs')->where('id', $runId)->first();

        return redirect()->route('erp.hr.payroll', ['run' => $runId])
            ->with('success', t('تم اعتماد مسير رواتب :month بصافي :net وترحيل القيد المحاسبي.', ['month' => $run->month, 'net' => number_format($run->net, 3)]));
    }
    // Store Employee

    public function storeEmployee(Request $request)
    {
        $tenantId = (int) $this->getTenant()->id;
        $validated = $request->validate([
            'emp_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('employees', 'emp_code')->where('tenant_id', $tenantId),
            ],
            'name' => 'required|string|max:150',
            'job_title' => 'required|string|max:100',
            'department' => 'required|string|max:100',
            'national_id' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:50',
            'basic_salary' => 'required|numeric|min:0',
            'allowances' => 'nullable|numeric|min:0',
            'deductions' => 'nullable|numeric|min:0',
            'hire_date' => 'required|date',
            'status' => 'required|in:active,on_leave,terminated'
        ], [
            'emp_code.required' => t('الرقم الوظيفي مطلوب.'),
            'emp_code.unique' => t('الرقم الوظيفي مسجل مسبقاً لموظف آخر في هذه المنشأة.'),
            'name.required' => t('اسم الموظف الرباعي مطلوب.'),
            'job_title.required' => t('المسمى الوظيفي مطلوب.'),
            'department.required' => t('القسم مطلوب.'),
            'basic_salary.required' => t('الراتب الأساسي مطلوب.'),
            'basic_salary.numeric' => t('الراتب الأساسي يجب أن يكون رقماً.'),
            'basic_salary.min' => t('الراتب الأساسي يجب أن لا يقل عن صفر.'),
            'allowances.numeric' => t('البدلات يجب أن تكون رقماً.'),
            'allowances.min' => t('البدلات يجب أن لا تقل عن صفر.'),
            'deductions.numeric' => t('الاستقطاعات يجب أن تكون رقماً.'),
            'deductions.min' => t('الاستقطاعات يجب أن لا تقل عن صفر.'),
            'hire_date.required' => t('تاريخ التعيين مطلوب.'),
            'hire_date.date' => t('تاريخ التعيين غير صالح.'),
            'status.required' => t('حالة الموظف مطلوبة.'),
            'status.in' => t('حالة الموظف غير صالحة.'),
        ]);

        $basicSalary = Money::round((float) $validated['basic_salary']);
        $allowances = Money::round((float) ($validated['allowances'] ?? 0));
        $deductions = Money::round((float) ($validated['deductions'] ?? 0));
        $netSalary = max(0.0, Money::round(($basicSalary + $allowances) - $deductions));
        $phone = isset($validated['phone']) && trim((string) $validated['phone']) !== ''
            ? trim((string) $validated['phone'])
            : null;

        $insert = [
            'tenant_id' => $tenantId,
            'emp_code' => trim((string) $validated['emp_code']),
            'name' => $validated['name'],
            'job_title' => $validated['job_title'],
            'department' => $validated['department'],
            'national_id' => $validated['national_id'] ?? null,
            'phone' => $phone,
            'basic_salary' => $basicSalary,
            'allowances' => $allowances,
            'deductions' => $deductions,
            'net_salary' => $netSalary,
            'hire_date' => $validated['hire_date'],
            'status' => $validated['status'],
            'created_at' => now(),
            'updated_at' => now()
        ];
        if (Schema::hasColumn('employees', 'mobile')) {
            $insert['mobile'] = $phone;
        }

        DB::table('employees')->insert($insert);

        return redirect()->route('erp.hr')->with('success', t('تم حفظ بطاقة الموظف بنجاح في سجلات شؤون الموظفين!'));
    }

    public function deactivateEmployee(int $id)
    {
        $tenantId = (int) ($this->getTenant()?->id ?? 1);
        $emp = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$emp) {
            abort(404, t('الموظف غير موجود في هذه المنشأة.'));
        }

        DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update([
                'status' => 'terminated',
                'stop_work_date' => now()->toDateString(),
                'updated_at' => now(),
            ]);

        AuditService::log(
            'hr.employee.deactivated',
            'employee',
            $id,
            ['status' => $emp->status ?? 'active'],
            ['status' => 'terminated'],
            null,
            $tenantId
        );

        return redirect()->route('erp.hr')->with('success', t('تم إيقاف الموظف (:name) بنجاح.', ['name' => $emp->name]));
    }

    public function deleteHrTaxExempt(string $id)
    {
        $tenantId = (int) ($this->getTenant()?->id ?? 1);

        if (!Schema::hasTable('system_preferences')) {
            return redirect()->route('erp.hr.tax_exempt')->with('error', t('سند الإعفاء غير موجود.'));
        }

        $removed = false;
        DB::transaction(function () use ($tenantId, $id, &$removed): void {
            $raw = DB::table('system_preferences')
                ->where('tenant_id', $tenantId)
                ->where('key', 'hr_tax_exemptions')
                ->value('value');

            $list = is_string($raw) ? json_decode($raw, true) : [];
            if (!is_array($list)) {
                return;
            }
            $list = array_values(array_filter($list, 'is_array'));

            $filtered = [];
            foreach ($list as $idx => $item) {
                $vNo = (string) ($item['voucher_no'] ?? '');
                if (!$removed && ($vNo === $id || (ctype_digit($id) && (int) $id === $idx))) {
                    $removed = true;
                    continue;
                }
                $filtered[] = $item;
            }

            if ($removed) {
                DB::table('system_preferences')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'key' => 'hr_tax_exemptions'],
                    [
                        'value' => json_encode(array_values($filtered), JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }
        });

        if (!$removed) {
            return redirect()->route('erp.hr.tax_exempt')->with('error', t('سند الإعفاء الضريبي غير موجود في هذه المنشأة.'));
        }

        return redirect()->route('erp.hr.tax_exempt')->with('success', t('تم حذف سند الإعفاء الضريبي بنجاح.'));
    }

    public function salaryEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $employees = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->orderBy('name')->get();
        $adjustments = DB::table('salary_adjustments')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get();

        $nextSeq = DB::table('salary_adjustments')->where('tenant_id', $tenantId)->count() + 1;
        while (DB::table('salary_adjustments')
            ->where('tenant_id', $tenantId)
            ->where('voucher_no', 'SAL-VCH-' . sprintf('%04d', $nextSeq))
            ->exists()) {
            $nextSeq++;
        }
        $nextNo = $nextSeq;
        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;

        return view('erp.hr.salary_editor', compact('tenant', 'employees', 'adjustments', 'nextNo', 'hrSettings'));
    }


    public function storeSalaryEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $validated = $request->validate([
            'voucher_no' => [
                'required',
                'string',
                'max:50',
                Rule::unique('salary_adjustments', 'voucher_no')->where('tenant_id', $tenantId),
            ],
            'date' => 'required|date',
            'effective_from' => 'nullable|date',
            'employee_name' => 'required|string|max:150',
            'monthly_salary' => 'required|numeric|min:0',
            'daily_salary' => 'nullable|numeric|min:0',
            'hourly_salary' => 'nullable|numeric|min:0',
            'overtime_rate' => 'nullable|numeric|min:0',
            'sales_commission' => 'nullable|numeric|min:0|max:100',
            'collection_commission' => 'nullable|numeric|min:0|max:100',
            'weekend_day_1' => 'nullable|string|max:40',
            'weekend_day_2' => 'nullable|string|max:40',
            'classification' => 'nullable|string|max:100',
            'payslip_mode' => 'nullable|string|max:100',
            'currency' => 'nullable|string|max:10',
            'department' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ], [
            'voucher_no.required' => t('رقم السند مطلوب.'),
            'voucher_no.unique' => t('رقم سند تعديل الراتب مسجل مسبقاً في هذه المنشأة.'),
            'date.required' => t('تاريخ السند مطلوب.'),
            'date.date' => t('تاريخ السند غير صالح.'),
            'employee_name.required' => t('يرجى اختيار الموظف.'),
            'monthly_salary.required' => t('الراتب الشهري مطلوب.'),
            'monthly_salary.numeric' => t('الراتب الشهري يجب أن يكون رقماً.'),
            'monthly_salary.min' => t('الراتب الشهري يجب أن لا يقل عن صفر.'),
        ]);

        $employee = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where('name', $validated['employee_name'])
            ->first();

        if (!$employee) {
            return back()->withInput()->with('error', t('الموظف غير موجود في هذه المنشأة.'));
        }

        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;
        $daysPerMonth = max(1.0, (float) ($hrSettings->days_per_month ?? 30.4375));
        $newBasic = Money::round((float) $validated['monthly_salary']);
        $dailySalary = isset($validated['daily_salary']) && $validated['daily_salary'] !== null && $validated['daily_salary'] !== ''
            ? Money::round((float) $validated['daily_salary'])
            : Money::round($newBasic / $daysPerMonth);
        $hourlySalary = isset($validated['hourly_salary']) && $validated['hourly_salary'] !== null && $validated['hourly_salary'] !== ''
            ? Money::round((float) $validated['hourly_salary'])
            : Money::round($dailySalary / 8);
        $overtimeMultiplier = !empty($hrSettings?->count_leave_day_as_overtime) ? 1.5 : 1.25;
        $overtimeRate = isset($validated['overtime_rate']) && $validated['overtime_rate'] !== null && $validated['overtime_rate'] !== ''
            ? Money::round((float) $validated['overtime_rate'])
            : Money::round($hourlySalary * $overtimeMultiplier);

        $noteParts = [];
        if (!empty($validated['effective_from'])) {
            $noteParts[] = t('احتساب من:') . ' ' . $validated['effective_from'];
        }
        if (!empty($validated['classification'])) {
            $noteParts[] = $validated['classification'];
        }
        if (!empty($validated['payslip_mode'])) {
            $noteParts[] = $validated['payslip_mode'];
        }
        if (!empty($validated['notes'])) {
            $noteParts[] = trim((string) $validated['notes']);
        }
        $combinedNotes = !empty($noteParts) ? mb_substr(implode(' | ', $noteParts), 0, 500) : null;

        DB::transaction(function () use ($tenant, $tenantId, $validated, $employee, $newBasic, $dailySalary, $hourlySalary, $overtimeRate, $combinedNotes): void {
            DB::table('salary_adjustments')->insert([
                'tenant_id' => $tenantId,
                'voucher_no' => trim((string) $validated['voucher_no']),
                'date' => $validated['date'],
                'employee_code' => $employee->emp_code ?? null,
                'employee_name' => $employee->name,
                'monthly_salary' => $newBasic,
                'daily_salary' => $dailySalary,
                'hourly_salary' => $hourlySalary,
                'overtime_rate' => $overtimeRate,
                'sales_commission' => isset($validated['sales_commission']) ? (float) $validated['sales_commission'] : 0.0,
                'collection_commission' => isset($validated['collection_commission']) ? (float) $validated['collection_commission'] : 0.0,
                'department' => $validated['department'] ?? $employee->department,
                'currency' => $validated['currency'] ?? ($tenant->currency ?? 'JOD'),
                'weekend_day_1' => $validated['weekend_day_1'] ?? 'الجمعة',
                'weekend_day_2' => $validated['weekend_day_2'] ?? 'السبت',
                'notes' => $combinedNotes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $allowances = (float) ($employee->allowances ?? 0);
            $deductions = (float) ($employee->deductions ?? 0);
            $newNet = max(0.0, Money::round($newBasic + $allowances - $deductions));

            $update = [
                'basic_salary' => $newBasic,
                'net_salary' => $newNet,
                'daily_salary' => $dailySalary,
                'hourly_rate' => $hourlySalary,
                'overtime_hourly_rate' => $overtimeRate,
                'updated_at' => now(),
            ];
            if (isset($validated['sales_commission']) && $validated['sales_commission'] !== null) {
                $update['sales_commission_pct'] = (float) $validated['sales_commission'];
            }
            if (!empty($validated['department'])) {
                $update['department'] = $validated['department'];
            }

            DB::table('employees')->where('tenant_id', $tenantId)->where('id', $employee->id)->update($update);
        });

        return redirect()->route('erp.hr.salary_editor')->with('success', t('تم حفظ تعديل راتب الموظف وتحديث بطاقة الرواتب بنجاح!'));
    }

    public function employeeEditor($id = null)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $employee = null;
        if ($id) {
            $employee = DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $id)->first();
            if (!$employee) {
                abort(404, t('الموظف غير موجود في هذه المنشأة.'));
            }
        }
        $nextCode = DB::table('employees')->where('tenant_id', $tenantId)->count() + 1;
        $payrollSettings = PayrollRules::settingsFor($tenantId, date('Y-m'));
        $sscConfigured = PayrollRules::configuredFor($tenantId, date('Y-m'));
        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;

        return view('erp.hr.employee_editor', compact('tenant', 'employee', 'nextCode', 'payrollSettings', 'sscConfigured', 'hrSettings'));
    }


    public function storeEmployeeEditor(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $existing = $request->filled('id')
            ? DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $request->id)->first()
            : null;
        if ($request->filled('id') && !$existing) {
            abort(403, t('الموظف غير موجود في هذه المنشأة.'));
        }

        $empCodeUnique = Rule::unique('employees', 'emp_code')->where('tenant_id', $tenantId);
        if ($existing) {
            $empCodeUnique = $empCodeUnique->ignore($existing->id);
        }

        // The employee card posts a fixed set of fields; anything else in the request
        // must never reach the insert (an unknown key is a SQL error, not a warning).
        $validated = $request->validate([
            'id' => 'nullable|integer',
            'emp_code' => ['required', 'string', 'max:32', $empCodeUnique],
            'name' => 'required|string|max:150',
            'job_title' => 'required|string|max:120',
            'basic_salary' => 'required|numeric|min:0',
            'account_name' => 'nullable|string|max:150',
            'department' => 'nullable|string|max:100',
            'national_id' => 'nullable|string|max:32',
            'birth_date' => 'nullable|date',
            'hire_date' => 'nullable|date',
            'social_security_no' => 'nullable|string|max:32',
            'email' => 'nullable|email|max:150',
            'mobile' => 'nullable|string|max:32',
            'phone' => 'nullable|string|max:32',
            'city' => 'nullable|string|max:80',
            'nationality' => 'nullable|string|max:80',
            'gender' => 'nullable|string|max:16',
            'marital_status' => 'nullable|string|max:16',
            'status' => 'nullable|in:active,on_leave,terminated',
            'work_nature' => 'nullable|string|max:80',
            'is_resident' => 'nullable|in:0,1',
            'notes' => 'nullable|string|max:1000',
            'currency_code' => 'nullable|string|max:8',
            'payment_method' => 'nullable|string|max:32',
            'bank_name' => 'nullable|string|max:120',
            'bank_account_no' => 'nullable|string|max:64',
            'allowances' => 'nullable|numeric|min:0',
            'deductions' => 'nullable|numeric|min:0',
            'daily_salary' => 'nullable|numeric|min:0',
            'hourly_rate' => 'nullable|numeric|min:0',
            'overtime_hourly_rate' => 'nullable|numeric|min:0',
            'sales_commission_pct' => 'nullable|numeric|min:0|max:100',
        ], [
            'emp_code.required' => t('الرقم الوظيفي مطلوب.'),
            'emp_code.unique' => t('الرقم الوظيفي مسجل مسبقاً لموظف آخر في هذه المنشأة.'),
            'name.required' => t('اسم الموظف الرباعي مطلوب.'),
            'job_title.required' => t('المسمى الوظيفي مطلوب.'),
            'basic_salary.required' => t('الراتب الأساسي مطلوب.'),
            'basic_salary.numeric' => t('الراتب الأساسي يجب أن يكون رقماً.'),
            'basic_salary.min' => t('الراتب الأساسي يجب أن لا يقل عن صفر.'),
            'allowances.numeric' => t('البدلات يجب أن تكون رقماً.'),
            'allowances.min' => t('البدلات يجب أن لا تقل عن صفر.'),
            'deductions.numeric' => t('الاستقطاعات يجب أن تكون رقماً.'),
            'deductions.min' => t('الاستقطاعات يجب أن لا تقل عن صفر.'),
            'status.in' => t('حالة الموظف غير صالحة.'),
            'email.email' => t('صيغة البريد الإلكتروني غير صحيحة.'),
        ]);

        unset($validated['id']);

        // Unify phone & mobile fields cleanly (QA-101)
        $unifiedPhone = trim((string) ($validated['mobile'] ?? $validated['phone'] ?? ''));
        if ($unifiedPhone !== '') {
            $validated['mobile'] = $unifiedPhone;
            $validated['phone'] = $unifiedPhone;
        } elseif (array_key_exists('mobile', $validated) || array_key_exists('phone', $validated)) {
            $validated['mobile'] = null;
            $validated['phone'] = null;
        }

        // Preserve existing department if not supplied; default status safely
        $validated['emp_code'] = trim((string) $validated['emp_code']);
        $validated['status'] = $validated['status'] ?? ($existing->status ?? 'active');
        $validated['hire_date'] = $validated['hire_date'] ?? ($existing->hire_date ?? now()->toDateString());
        $validated['basic_salary'] = Money::round((float) $validated['basic_salary']);
        $validated['allowances'] = array_key_exists('allowances', $validated) && $validated['allowances'] !== null
            ? Money::round((float) $validated['allowances'])
            : Money::round((float) ($existing->allowances ?? 0));
        $validated['deductions'] = array_key_exists('deductions', $validated) && $validated['deductions'] !== null
            ? Money::round((float) $validated['deductions'])
            : Money::round((float) ($existing->deductions ?? 0));
        foreach (['daily_salary', 'hourly_rate', 'overtime_hourly_rate'] as $moneyCol) {
            if (array_key_exists($moneyCol, $validated) && $validated[$moneyCol] !== null) {
                $validated[$moneyCol] = Money::round((float) $validated[$moneyCol]);
            }
        }
        $validated['net_salary'] = max(0.0, Money::round(
            $validated['basic_salary'] + $validated['allowances'] - $validated['deductions']
        ));
        $validated['updated_at'] = now();

        if ($existing) {
            DB::table('employees')
                ->where('tenant_id', $tenantId)
                ->where('id', $existing->id)
                ->update($validated);
            $msg = t('تم تحديث بيانات بطاقة الموظف بنجاح!');
        } else {
            $validated['tenant_id'] = $tenantId;
            $validated['created_at'] = now();
            DB::table('employees')->insert($validated);
            $msg = t('تم حفظ الموظف الجديد في سجلات وثيق HR بنجاح!');
        }

        return redirect()->route('erp.hr')->with('success', $msg);
    }

    public function hrSettings()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $settings = DB::table('hr_settings')->where('tenant_id', $tenantId)->first();
        $sscIncludeAllowances = in_array(
            strtolower((string) InventoryService::pref('ssc_include_allowances', '0', $tenantId)),
            ['1', 'true', 'yes', 'on'],
            true
        );

        return view('erp.hr.settings', compact('tenant', 'settings', 'sscIncludeAllowances'));
    }


    public function storeHrSettings(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'total_allowed_vacation_days' => 'required|integer|min:0|max:365',
            'paid_sick_leave_days' => 'required|integer|min:0|max:365',
            'half_paid_sick_leave_days' => 'required|integer|min:0|max:365',
            'late_entry_multiplier' => 'nullable|numeric|min:0|max:10',
            'early_exit_multiplier' => 'nullable|numeric|min:0|max:10',
            'annual_resident_exemption' => 'nullable|numeric|min:0',
            'non_resident_exemption_pct' => 'nullable|numeric|min:0|max:100',
            'days_per_month' => 'required|numeric|min:1|max:31',
        ], [
            'total_allowed_vacation_days.required' => t('عدد أيام الإجازة السنوية المسموح مطلوب.'),
            'total_allowed_vacation_days.integer' => t('عدد أيام الإجازة السنوية يجب أن يكون رقماً صحيحاً.'),
            'total_allowed_vacation_days.min' => t('عدد أيام الإجازة السنوية يجب أن لا يقل عن صفر.'),
            'total_allowed_vacation_days.max' => t('عدد أيام الإجازة السنوية يجب ألا يتجاوز 365 يوماً.'),
            'paid_sick_leave_days.required' => t('أيام الإجازة المرضية مدفوعة الأجر مطلوبة.'),
            'paid_sick_leave_days.integer' => t('أيام الإجازة المرضية مدفوعة الأجر يجب أن تكون رقماً صحيحاً.'),
            'paid_sick_leave_days.min' => t('أيام الإجازة المرضية يجب أن لا تقل عن صفر.'),
            'half_paid_sick_leave_days.required' => t('أيام الإجازة المرضية نصف مدفوعة مطلوبة.'),
            'half_paid_sick_leave_days.integer' => t('أيام الإجازة المرضية نصف مدفوعة يجب أن تكون رقماً صحيحاً.'),
            'half_paid_sick_leave_days.min' => t('أيام الإجازة المرضية نصف مدفوعة يجب أن لا تقل عن صفر.'),
            'days_per_month.required' => t('عدد أيام الشهر مطلوب.'),
            'days_per_month.numeric' => t('عدد أيام الشهر يجب أن يكون رقماً.'),
            'days_per_month.min' => t('عدد أيام الشهر يجب أن يكون 1 على الأقل.'),
            'days_per_month.max' => t('عدد أيام الشهر يجب ألا يتجاوز 31.'),
            'annual_resident_exemption.numeric' => t('الإعفاء السنوي للمقيم يجب أن يكون رقماً.'),
            'annual_resident_exemption.min' => t('الإعفاء السنوي للمقيم يجب أن لا يقل عن صفر.'),
        ]);

        $exists = DB::table('hr_settings')->where('tenant_id', $tenantId)->first();
        $data = [
            'total_allowed_vacation_days' => (int) $validated['total_allowed_vacation_days'],
            'paid_sick_leave_days' => (int) $validated['paid_sick_leave_days'],
            'half_paid_sick_leave_days' => (int) $validated['half_paid_sick_leave_days'],
            'late_entry_multiplier' => isset($validated['late_entry_multiplier'])
                ? (float) $validated['late_entry_multiplier']
                : (float) ($exists->late_entry_multiplier ?? 1.0),
            'early_exit_multiplier' => isset($validated['early_exit_multiplier'])
                ? (float) $validated['early_exit_multiplier']
                : (float) ($exists->early_exit_multiplier ?? 1.0),
            'annual_resident_exemption' => isset($validated['annual_resident_exemption'])
                ? Money::round((float) $validated['annual_resident_exemption'])
                : Money::round((float) ($exists->annual_resident_exemption ?? 9000.0)),
            'non_resident_exemption_pct' => isset($validated['non_resident_exemption_pct'])
                ? (float) $validated['non_resident_exemption_pct']
                : (float) ($exists->non_resident_exemption_pct ?? 0.0),
            'days_per_month' => (float) $validated['days_per_month'],
            'count_leave_day_as_overtime' => $request->has('count_leave_day_as_overtime') ? 1 : 0,
            'updated_at' => now(),
        ];

        if ($exists) {
            DB::table('hr_settings')->where('tenant_id', $tenantId)->where('id', $exists->id)->update($data);
        } else {
            $data['tenant_id'] = $tenantId;
            $data['created_at'] = now();
            DB::table('hr_settings')->insert($data);
        }

        if (($request->has('ssc_include_allowances') || $request->has('ssc_include_allowances_present'))
            && Schema::hasTable('system_preferences')) {
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => $tenantId, 'key' => 'ssc_include_allowances'],
                [
                    'value' => $request->boolean('ssc_include_allowances') ? '1' : '0',
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }

        return redirect()->route('erp.hr.settings')->with('success', t('تم تحديث معايير وخصائص ضبط الدوام والإجازات بنجاح!'));
    }

    // Hesabate HR Employee Service Termination (إنهاء خدمة موظف)

    public function employeeTermination()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $employees = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereNull('status')->orWhereIn('status', ['active', 'on_leave']);
            })
            ->orderBy('name')->get();
        $terminations = DB::table('employee_terminations')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get();
        $nextNo = DB::table('employee_terminations')->where('tenant_id', $tenantId)->count() + 1;
        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;
        $annualLimit = (int) ($hrSettings->total_allowed_vacation_days ?? 14);
        $daysPerMonth = max(1.0, (float) ($hrSettings->days_per_month ?? 30.4375));

        $currentYear = date('Y');
        $usedAnnualByEmp = Schema::hasTable('employee_leaves')
            ? DB::table('employee_leaves')
                ->where('tenant_id', $tenantId)
                ->where('leave_type', 'annual')
                ->where('status', 'approved')
                ->where('start_date', 'like', $currentYear . '-%')
                ->selectRaw('employee_id, COALESCE(SUM(days), 0) as used_days')
                ->groupBy('employee_id')
                ->pluck('used_days', 'employee_id')
                ->all()
            : [];

        return view('erp.hr.termination', compact(
            'tenant', 'employees', 'terminations', 'nextNo', 'annualLimit', 'daysPerMonth', 'usedAnnualByEmp'
        ));
    }


    public function storeEmployeeTermination(Request $request, JournalService $journals)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'termination_no' => 'required|string|max:50',
            'termination_date' => 'required|date',
            'employee_id' => 'required|integer',
            'employee_name' => 'nullable|string|max:150',
            'status' => 'required|string|max:60',
            'include_eos' => 'nullable|boolean',
            'custom_eos_amount' => 'nullable|numeric|min:0',
            'unused_leave_days' => 'nullable|numeric|min:0|max:365',
            'post_settlement_gl' => 'nullable|boolean',
            'settlement_payment_method' => 'nullable|in:payable,cash,bank',
            'notes' => 'nullable|string|max:1000',
        ], [
            'termination_no.required' => t('رقم السند مطلوب.'),
            'termination_date.required' => t('تاريخ إنهاء الخدمة مطلوب.'),
            'termination_date.date' => t('تاريخ إنهاء الخدمة غير صالح.'),
            'employee_id.required' => t('يرجى اختيار الموظف.'),
            'status.required' => t('حالة الإنهاء مطلوبة.'),
        ]);

        $emp = DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $validated['employee_id'])->first();
        if (!$emp) {
            abort(403, t('الموظف غير موجود في هذه المنشأة.'));
        }

        // Derive employee_name authoritatively from DB record (never trust spoofed form input) (QA-062)
        $authoritativeName = (string) $emp->name;

        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;
        $daysPerMonth = max(1.0, (float) ($hrSettings->days_per_month ?? 30.4375));
        $annualLimit = (int) ($hrSettings->total_allowed_vacation_days ?? 14);

        $grossSalary = Money::round((float) ($emp->basic_salary ?? 0) + (float) ($emp->allowances ?? 0));
        $hireDate = !empty($emp->hire_date) ? Carbon::parse($emp->hire_date) : Carbon::parse($validated['termination_date']);
        $termDate = Carbon::parse($validated['termination_date']);
        $serviceDays = max(0, $hireDate->diffInDays($termDate, false));
        $serviceYears = round($serviceDays / 365.25, 4);

        $usedAnnual = Schema::hasTable('employee_leaves')
            ? (float) DB::table('employee_leaves')
                ->where('tenant_id', $tenantId)
                ->where('employee_id', (int) $emp->id)
                ->where('leave_type', 'annual')
                ->where('status', 'approved')
                ->where('start_date', 'like', $termDate->format('Y') . '-%')
                ->sum('days')
            : 0.0;
        $defaultUnusedLeave = max(0.0, $annualLimit - $usedAnnual);
        $unusedLeaveDays = isset($validated['unused_leave_days']) && $validated['unused_leave_days'] !== ''
            ? (float) $validated['unused_leave_days']
            : $defaultUnusedLeave;

        // Jordan Labor Law Art. 32: 1 month's gross wage per year of service (non-SSC or elected)
        $includeEos = $request->boolean('include_eos', true);
        if (isset($validated['custom_eos_amount']) && $validated['custom_eos_amount'] !== null && $validated['custom_eos_amount'] !== '') {
            $eosIndemnity = Money::round((float) $validated['custom_eos_amount']);
        } elseif ($includeEos) {
            $eosIndemnity = Money::round($grossSalary * $serviceYears);
        } else {
            $eosIndemnity = 0.0;
        }
        $leavePayout = Money::round($unusedLeaveDays * ($grossSalary / $daysPerMonth));
        $totalSettlement = Money::round($eosIndemnity + $leavePayout);

        $postGl = $request->boolean('post_settlement_gl');
        $payMethod = (string) ($validated['settlement_payment_method'] ?? 'payable');

        try {
            $jeEntryNo = null;
            DB::transaction(function () use (
                $tenantId, $validated, $emp, $authoritativeName, $serviceYears,
                $eosIndemnity, $unusedLeaveDays, $leavePayout, $totalSettlement,
                $postGl, $payMethod, $journals, &$jeEntryNo
            ): void {
                $summaryParts = [
                    t('سنوات الخدمة:') . ' ' . number_format($serviceYears, 2),
                    t('مكافأة نهاية الخدمة:') . ' ' . number_format($eosIndemnity, 3),
                    t('بدل إجازات غير مستعملة:') . ' ' . number_format($leavePayout, 3) . ' (' . rtrim(rtrim(number_format($unusedLeaveDays, 2, '.', ''), '0'), '.') . ' ' . t('يوم') . ')',
                    t('إجمالي التصفية:') . ' ' . number_format($totalSettlement, 3),
                ];

                $termId = DB::table('employee_terminations')->insertGetId([
                    'tenant_id' => $tenantId,
                    'termination_no' => trim((string) $validated['termination_no']),
                    'termination_date' => $validated['termination_date'],
                    'employee_id' => (int) $emp->id,
                    'employee_name' => $authoritativeName,
                    'status' => $validated['status'],
                    'reason' => implode(' | ', $summaryParts),
                    'notes' => $validated['notes'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('employees')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $emp->id)
                    ->update([
                        'status' => 'terminated',
                        'stop_work_date' => $validated['termination_date'],
                        'updated_at' => now(),
                    ]);

                if ($postGl && $totalSettlement >= 0.001) {
                    $creditRole = match ($payMethod) {
                        'cash' => 'cash',
                        'bank' => 'bank',
                        default => 'salaries_payable',
                    };
                    $jeId = $journals->post(
                        $tenantId,
                        $validated['termination_date'],
                        t('تصفية مستحقات نهاية خدمة (:no) — :name', ['no' => $validated['termination_no'], 'name' => $authoritativeName]),
                        [
                            ['role' => 'salaries_expense', 'debit' => $totalSettlement, 'description' => t('مكافأة نهاية خدمة وبدل إجازات — ') . $authoritativeName],
                            ['role' => $creditRole, 'credit' => $totalSettlement, 'description' => t('مستحقات نهاية خدمة — ') . $validated['termination_no']],
                        ],
                        [
                            'source_type' => 'employee_termination',
                            'source_id' => $termId,
                            'posting_key' => "employee_termination:{$tenantId}:{$termId}",
                        ]
                    );
                    $jeEntryNo = DB::table('journal_entries')->where('id', $jeId)->value('entry_no');
                    if ($jeEntryNo) {
                        DB::table('employee_terminations')->where('id', $termId)->update([
                            'reason' => implode(' | ', array_merge($summaryParts, [t('القيد:') . ' ' . $jeEntryNo])),
                            'updated_at' => now(),
                        ]);
                    }
                }

                AuditService::log(
                    'hr.employee.terminated',
                    'employee_termination',
                    $termId,
                    ['status' => $emp->status ?? 'active'],
                    [
                        'employee_id' => (int) $emp->id,
                        'status' => 'terminated',
                        'eos_indemnity' => $eosIndemnity,
                        'leave_payout' => $leavePayout,
                        'total_settlement' => $totalSettlement,
                        'journal_entry_no' => $jeEntryNo,
                    ],
                    $validated['notes'] ?? null,
                    $tenantId
                );
            });
        } catch (AccountingException $e) {
            return back()->withInput()->with('error', ErrorSanitizer::message($e, 'hr.termination.store'));
        }

        return redirect()->route('erp.hr.termination')->with('success', t('تم حفظ سند إنهاء خدمة الموظف واحتساب التصفية وتحديث حالته في السجلات بنجاح!'));
    }

    // Hesabate POS Options (خيارات الـ POS المتقدمة)

    public function threeWayMatching()
    {
        $tenant = $this->getTenant();
        $grnRecords = DB::table('goods_receipt_notes')
            ->where('goods_receipt_notes.tenant_id', $tenant->id)
            ->leftJoin('purchase_orders', 'goods_receipt_notes.purchase_order_id', '=', 'purchase_orders.id')
            ->leftJoin('contacts', 'goods_receipt_notes.supplier_id', '=', 'contacts.id')
            ->select('goods_receipt_notes.*', 'purchase_orders.po_no', 'contacts.name as supplier_name')
            ->orderBy('goods_receipt_notes.id', 'desc')
            ->get();

        $suppliers = DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['supplier', 'both'])->orderBy('name')->get();
        $purchaseOrders = DB::table('purchase_orders')->where('tenant_id', $tenant->id)->where('status', 'approved')->orderBy('id', 'desc')->get();

        return view('erp.procurement.three_way_matching', compact('grnRecords', 'suppliers', 'purchaseOrders'));
    }


    public function biometricAttendance()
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
                ->select('biometric_attendance_logs.*', 'employees.name as employee_name', 'employees.emp_code')
                ->orderBy('biometric_attendance_logs.id', 'desc')
                ->limit(100)
                ->get()
            : collect();

        $employees = DB::table('employees')->where('tenant_id', $tenantId)->orderBy('name')->get();

        return view('erp.hr.biometric', compact('tenant', 'punches', 'employees'));
    }


}
