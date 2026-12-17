<?php

namespace App\Http\Controllers\Concerns\Erp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\Accounting\Money;
use App\Services\Accounting\InventoryService;
use App\Services\Accounting\AccountingException;
use App\Support\ErrorSanitizer;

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
        $preview = null;
        $previewError = null;
        if ($request->boolean('preview') || $request->has('month')) {
            try {
                $preview = $payroll->preview($tid, $month);
            } catch (AccountingException $e) {
                $previewError = ErrorSanitizer::message($e, 'payroll.preview', false);
            }
        }
        $runs = DB::table('payroll_runs')->where('tenant_id', $tid)->orderByDesc('month')->get();
        $runLines = $request->filled('run')
            ? DB::table('payroll_run_lines')->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_run_lines.payroll_run_id')
                ->where('payroll_runs.tenant_id', $tid)->where('payroll_run_lines.payroll_run_id', (int) $request->input('run'))
                ->select('payroll_run_lines.*')->get()
            : collect();

        $rules = \App\Services\Accounting\PayrollRules::history($tid);
        $activeRule = \App\Services\Accounting\PayrollRules::effectiveFor($tid, $month);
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
            'tenant', 'month', 'settings', 'preview', 'previewError', 'runs', 'runLines',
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
            \App\Services\Accounting\PayrollRules::store((int) $this->getTenant()->id, $v);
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
        $validated = $request->validate([
            'emp_code' => 'required|string|max:50',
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

        DB::table('employees')->insert([
            'tenant_id' => (int) $this->getTenant()->id,
            'emp_code' => $validated['emp_code'],
            'name' => $validated['name'],
            'job_title' => $validated['job_title'],
            'department' => $validated['department'],
            'national_id' => $validated['national_id'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'basic_salary' => $basicSalary,
            'allowances' => $allowances,
            'deductions' => $deductions,
            'net_salary' => $netSalary,
            'hire_date' => $validated['hire_date'],
            'status' => $validated['status'],
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.hr')->with('success', t('تم حفظ بطاقة الموظف بنجاح في سجلات شؤون الموظفين!'));
    }

    // Hesabate Hotels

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
        $empNames = $employees->pluck('name')->all();
        $adjustments = empty($empNames)
            ? collect()
            : DB::table('salary_adjustments')->whereIn('employee_name', $empNames)->orderBy('id', 'desc')->get();
        $nextNo = (DB::table('salary_adjustments')->max('id') ?? 0) + 1;

        return view('erp.hr.salary_editor', compact('tenant', 'employees', 'adjustments', 'nextNo'));
    }


    public function storeSalaryEditor(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'voucher_no' => 'required|string',
            'date' => 'required|date',
            'employee_name' => 'required|string',
            'monthly_salary' => 'required|numeric|min:0',
            'daily_salary' => 'nullable|numeric|min:0',
            'hourly_salary' => 'nullable|numeric|min:0',
            'overtime_rate' => 'nullable|numeric|min:0',
            'sales_commission' => 'nullable|numeric|min:0',
            'department' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500'
        ], [
            'voucher_no.required' => t('رقم السند مطلوب.'),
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

        DB::transaction(function () use ($tenantId, $validated, $employee): void {
            DB::table('salary_adjustments')->insert(array_merge($validated, [
                'employee_code' => $employee->emp_code ?? null,
                'created_at' => now(),
                'updated_at' => now()
            ]));

            $newBasic = \App\Services\Accounting\Money::round((float) $validated['monthly_salary']);
            $allowances = (float) ($employee->allowances ?? 0);
            $deductions = (float) ($employee->deductions ?? 0);
            $newNet = max(0.0, \App\Services\Accounting\Money::round($newBasic + $allowances - $deductions));

            $update = [
                'basic_salary' => $newBasic,
                'net_salary' => $newNet,
                'updated_at' => now(),
            ];
            if (isset($validated['daily_salary']) && $validated['daily_salary'] !== null) {
                $update['daily_salary'] = (float) $validated['daily_salary'];
            }
            if (isset($validated['hourly_salary']) && $validated['hourly_salary'] !== null) {
                $update['hourly_rate'] = (float) $validated['hourly_salary'];
            }
            if (isset($validated['overtime_rate']) && $validated['overtime_rate'] !== null) {
                $update['overtime_hourly_rate'] = (float) $validated['overtime_rate'];
            }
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

    // 7. Hotel Guests Registry & Blacklist (سجل النزلاء واستعلام الفنادق - hotel/h0_8ii.php)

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

        return view('erp.hr.employee_editor', compact('tenant', 'employee', 'nextCode'));
    }


    public function storeEmployeeEditor(Request $request)
    {
        // The employee card posts a fixed set of fields; anything else in the request
        // must never reach the insert (an unknown key is a SQL error, not a warning).
        $validated = $request->validate([
            'id' => 'nullable|integer',
            'emp_code' => 'required|string|max:32',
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
            'city' => 'nullable|string|max:80',
            'nationality' => 'nullable|string|max:80',
            'gender' => 'nullable|string|max:16',
            'marital_status' => 'nullable|string|max:16',
            'status' => 'nullable|string|max:24',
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
            'name.required' => t('اسم الموظف الرباعي مطلوب.'),
            'job_title.required' => t('المسمى الوظيفي مطلوب.'),
            'basic_salary.required' => t('الراتب الأساسي مطلوب.'),
            'basic_salary.numeric' => t('الراتب الأساسي يجب أن يكون رقماً.'),
            'basic_salary.min' => t('الراتب الأساسي يجب أن لا يقل عن صفر.'),
            'allowances.numeric' => t('البدلات يجب أن تكون رقماً.'),
            'allowances.min' => t('البدلات يجب أن لا تقل عن صفر.'),
            'deductions.numeric' => t('الاستقطاعات يجب أن تكون رقماً.'),
            'deductions.min' => t('الاستقطاعات يجب أن لا تقل عن صفر.'),
            'email.email' => t('صيغة البريد الإلكتروني غير صحيحة.'),
        ]);

        unset($validated['id']);
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $existing = $request->filled('id')
            ? DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $request->id)->first()
            : null;
        if ($request->filled('id') && !$existing) {
            abort(403, t('الموظف غير موجود في هذه المنشأة.'));
        }

        // hire_date is NOT NULL and the card offers it as optional, so default it.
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

    // Hesabate HR Employee Vouchers (سندات الموظفين المالية)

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
        $allowedCols = [
            'total_allowed_vacation_days', 'paid_sick_leave_days', 'half_paid_sick_leave_days',
            'late_entry_multiplier', 'early_exit_multiplier', 'annual_resident_exemption',
            'non_resident_exemption_pct', 'days_per_month',
        ];
        $data = $request->only($allowedCols);
        $data['count_leave_day_as_overtime'] = $request->has('count_leave_day_as_overtime') ? 1 : 0;
        $data['updated_at'] = now();

        $exists = DB::table('hr_settings')->where('tenant_id', $tenantId)->first();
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
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->orderBy('name')->get();
        $nextNo = DB::table('employee_terminations')->where('tenant_id', $tenantId)->count() + 1;

        return view('erp.hr.termination', compact('tenant', 'employees', 'nextNo'));
    }


    public function storeEmployeeTermination(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'termination_no' => 'required|string',
            'termination_date' => 'required|date',
            'employee_id' => 'required|integer',
            'employee_name' => 'required|string',
            'status' => 'required|string',
            'notes' => 'nullable|string'
        ], [
            'termination_no.required' => t('رقم السند مطلوب.'),
            'termination_date.required' => t('تاريخ إنهاء الخدمة مطلوب.'),
            'termination_date.date' => t('تاريخ إنهاء الخدمة غير صالح.'),
            'employee_id.required' => t('يرجى اختيار الموظف.'),
            'employee_name.required' => t('اسم الموظف مطلوب.'),
            'status.required' => t('حالة الإنهاء مطلوبة.'),
        ]);

        $emp = DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $validated['employee_id'])->first();
        if (!$emp) {
            abort(403, t('الموظف غير موجود في هذه المنشأة.'));
        }

        $validated['tenant_id'] = $tenantId;
        $validated['created_at'] = now();
        $validated['updated_at'] = now();

        DB::table('employee_terminations')->insert($validated);

        // Update employee status strictly inside current tenant
        DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $validated['employee_id'])->update([
            'status' => 'terminated',
            'stop_work_date' => $validated['termination_date'],
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.hr.termination')->with('success', t('تم حفظ سند إنهاء خدمة الموظف وتحديث حالته في السجلات بنجاح!'));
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
