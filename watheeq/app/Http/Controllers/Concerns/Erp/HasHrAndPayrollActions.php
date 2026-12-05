<?php

namespace App\Http\Controllers\Concerns\Erp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\JoFotaraService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\DocumentNumberService;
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

        // SSC cards come from the same engine that posts payroll (never recomputed in the view).
        $sscConfigured = \App\Services\Accounting\PayrollService::configured();
        $employeeSscShare = $companySscShare = $totalSscLiability = null;
        if ($sscConfigured && $totalEmployees > 0) {
            try {
                $p = $payroll->preview($tid, date('Y-m'));
                $employeeSscShare = $p['totals_display']['ssc_employee'];
                $companySscShare = $p['totals_display']['ssc_employer'];
                $totalSscLiability = $employeeSscShare + $companySscShare;
                $totalPayroll = $p['totals_display']['net'];
            } catch (AccountingException $e) {
                // card stays empty; the payroll screen shows the reason
            }
        }

        return view('erp.hr', compact(
            'tenant', 'employees', 'totalPayroll', 'totalEmployees',
            'employeeSscShare', 'companySscShare', 'totalSscLiability', 'sscConfigured'
        ));
    }

    /** Payroll screen: rates, preview (writes nothing), post, history. */

    public function payroll(Request $request, \App\Services\Accounting\PayrollService $payroll)
    {
        $tenant = $this->getTenant();
        $tid = (int) $tenant->id;
        $month = $request->input('month', date('Y-m'));
        $settings = \App\Services\Accounting\PayrollService::settings();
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

        return view('erp.hr.payroll', compact('tenant', 'month', 'settings', 'preview', 'previewError', 'runs', 'runLines', 'rules', 'activeRule'));
    }


    public function savePayrollRates(Request $request)
    {
        $v = $request->validate([
            'ssc_employee_rate' => 'required|numeric|min:0|max:100',
            'ssc_employer_rate' => 'required|numeric|min:0|max:100',
            'ssc_ceiling' => 'nullable|numeric|min:0',
            'income_tax_monthly_exemption' => 'nullable|numeric|min:0',
            'income_tax_brackets' => 'nullable|json',
        ]);
        $tenant = $this->getTenant();
        foreach ([
            'ssc_employee_rate' => $v['ssc_employee_rate'], 'ssc_employer_rate' => $v['ssc_employer_rate'],
            'ssc_ceiling' => $v['ssc_ceiling'] ?? 0, 'income_tax_monthly_exemption' => $v['income_tax_monthly_exemption'] ?? 0,
            'income_tax_brackets' => $v['income_tax_brackets'] ?? '[]',
        ] as $k => $val) {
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
        $validated = $request->validate(['payroll_date' => 'required|date']);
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
        ]);

        $allowances = $validated['allowances'] ?? 0;
        $deductions = $validated['deductions'] ?? 0;
        $netSalary = ($validated['basic_salary'] + $allowances) - $deductions;

        DB::table('employees')->insert([
            'tenant_id' => (int) $this->getTenant()->id,
            'emp_code' => $validated['emp_code'],
            'name' => $validated['name'],
            'job_title' => $validated['job_title'],
            'department' => $validated['department'],
            'national_id' => $validated['national_id'],
            'phone' => $validated['phone'],
            'basic_salary' => $validated['basic_salary'],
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
        $employees = DB::table('employees')->get();
        $adjustments = DB::table('salary_adjustments')->orderBy('id', 'desc')->get();
        $nextNo = $adjustments->count() + 1;

        return view('erp.hr.salary_editor', compact('tenant', 'employees', 'adjustments', 'nextNo'));
    }


    public function storeSalaryEditor(Request $request)
    {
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
        ]);

        DB::table('salary_adjustments')->insert(array_merge($validated, [
            'created_at' => now(),
            'updated_at' => now()
        ]));

        return redirect()->route('erp.hr.salary_editor')->with('success', t('تم حفظ تعديل راتب الموظف في بطاقة الرواتب بنجاح!'));
    }

    // 7. Hotel Guests Registry & Blacklist (سجل النزلاء واستعلام الفنادق - hotel/h0_8ii.php)

    public function employeeEditor($id = null)
    {
        $tenant = $this->getTenant();
        $employee = $id ? DB::table('employees')->where('id', $id)->first() : null;
        $nextCode = (DB::table('employees')->max('id') ?? 0) + 1;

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
        ]);

        unset($validated['id']);
        // hire_date is NOT NULL and the card offers it as optional, so default it.
        $validated['hire_date'] = $validated['hire_date'] ?? now()->toDateString();
        $validated['net_salary'] = ($validated['basic_salary'] ?? 0)
            + ($validated['allowances'] ?? 0)
            - ($validated['deductions'] ?? 0);
        $validated['updated_at'] = now();

        if ($request->filled('id')) {
            DB::table('employees')->where('id', $request->id)->update($validated);
            $msg = t('تم تحديث بيانات بطاقة الموظف بنجاح!');
        } else {
            $validated['tenant_id'] = (int) (session('active_tenant_id') ?: optional($this->getTenant())->id ?: 1);
            $validated['created_at'] = now();
            DB::table('employees')->insert($validated);
            $msg = t('تم حفظ الموظف الجديد في بطاقات حساباتي HR بنجاح!');
        }

        return redirect()->route('erp.hr')->with('success', $msg);
    }

    // Hesabate HR Employee Vouchers (سندات الموظفين المالية)

    public function hrSettings()
    {
        $tenant = $this->getTenant();
        $settings = DB::table('hr_settings')->first();

        return view('erp.hr.settings', compact('tenant', 'settings'));
    }


    public function storeHrSettings(Request $request)
    {
        $data = $request->except(['_token']);
        $data['count_leave_day_as_overtime'] = $request->has('count_leave_day_as_overtime');
        $data['updated_at'] = now();

        $exists = DB::table('hr_settings')->first();
        if ($exists) {
            DB::table('hr_settings')->where('id', $exists->id)->update($data);
        } else {
            $data['tenant_id'] = 1;
            $data['created_at'] = now();
            DB::table('hr_settings')->insert($data);
        }

        return redirect()->route('erp.hr.settings')->with('success', t('تم تحديث معايير وخصائص ضبط الدوام والإجازات بنجاح!'));
    }

    // Hesabate HR Employee Service Termination (إنهاء خدمة موظف)

    public function employeeTermination()
    {
        $tenant = $this->getTenant();
        $employees = DB::table('employees')->get();
        $nextNo = (DB::table('employee_terminations')->count()) + 1;

        return view('erp.hr.termination', compact('tenant', 'employees', 'nextNo'));
    }


    public function storeEmployeeTermination(Request $request)
    {
        $validated = $request->validate([
            'termination_no' => 'required|string',
            'termination_date' => 'required|date',
            'employee_id' => 'required|integer',
            'employee_name' => 'required|string',
            'status' => 'required|string',
            'notes' => 'nullable|string'
        ]);

        $validated['tenant_id'] = 1;
        $validated['created_at'] = now();
        $validated['updated_at'] = now();

        DB::table('employee_terminations')->insert($validated);

        // Update employee status in master table
        DB::table('employees')->where('id', $validated['employee_id'])->update([
            'status' => 'terminated',
            'stop_work_date' => $validated['termination_date']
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
        $punches = DB::table('biometric_attendance_logs')
            ->where('biometric_attendance_logs.tenant_id', $tenant->id)
            ->leftJoin('employees', 'biometric_attendance_logs.employee_id', '=', 'employees.id')
            ->select('biometric_attendance_logs.*', 'employees.name as employee_name')
            ->orderBy('biometric_attendance_logs.id', 'desc')
            ->limit(50)
            ->get();

        $employees = DB::table('employees')->where('tenant_id', $tenant->id)->orderBy('name')->get();

        return view('erp.hr.biometric', compact('punches', 'employees'));
    }


}
