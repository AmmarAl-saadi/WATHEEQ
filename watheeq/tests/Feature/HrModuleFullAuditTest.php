<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exhaustive Section-by-Section Senior QA Audit of Module #4: HR & PAYROLL.
 */
class HrModuleFullAuditTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/hr_full_audit_' . uniqid() . '.sqlite');
        copy($src, $this->tempDb);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->tempDb]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'watheeq_locale' => 'ar']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        @unlink($this->tempDb);
        parent::tearDown();
    }

    public function test_module4_hr_only_company_complete_lifecycle_and_strict_cross_tenant_isolation(): void
    {
        // Snapshot Tenant #1's first employee to prove ZERO cross-tenant tampering
        $t1Emp = DB::table('employees')->where('tenant_id', 1)->first();
        $t1EmpStatusBefore = $t1Emp ? $t1Emp->status : null;
        $t1EmpSalaryBefore = $t1Emp ? (float) $t1Emp->basic_salary : null;

        // Provision Tenant #2 subscribed ONLY to ['hr']
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'شركة الرواد للموارد البشرية HR QA',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['hr']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $t2UserId = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'مديرة الموارد البشرية',
            'username' => 'hronly_' . time(),
            'email' => 'hronly_' . time() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير الموارد البشرية',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(\App\Services\Platform\TenantProvisioningService::class)->provisionCleanCompany($t2Id, $t2UserId);

        // Act strictly as HR-only Tenant #2
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar']);

        // 1. All HR screens return 200 OK; non-HR modules return 403!
        foreach (['/hr', '/hr/payroll', '/hr/employee-editor', '/hr/vouchers/payment', '/hr/settings', '/hr/termination', '/hr/salary-editor', '/hr/tax-exempt', '/hr/leaves'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/pos')->assertStatus(403);
        $this->get('/hotels')->assertStatus(403);
        $this->get('/accounts')->assertStatus(403);

        // 2. Cross-tenant isolation: Tenant #2 CANNOT view, edit, or terminate Tenant #1's employee!
        if ($t1Emp) {
            $this->get("/hr/employee-editor/{$t1Emp->id}")->assertStatus(404);
            $this->post('/hr/employee-editor', [
                'id' => $t1Emp->id,
                'emp_code' => $t1Emp->emp_code,
                'name' => 'HACKED',
                'job_title' => 'HACKED',
                'basic_salary' => 99999,
            ])->assertStatus(403);
            $this->post('/hr/termination', [
                'termination_no' => 'TRM-HACK',
                'termination_date' => date('Y-m-d'),
                'employee_id' => $t1Emp->id,
                'employee_name' => $t1Emp->name,
                'status' => 'terminated',
            ])->assertStatus(403);

            $this->assertEquals($t1EmpStatusBefore, DB::table('employees')->where('id', $t1Emp->id)->value('status'));
            $this->assertEquals($t1EmpSalaryBefore, (float) DB::table('employees')->where('id', $t1Emp->id)->value('basic_salary'));
        }

        // 3. Create Employee in Tenant #2 via Employee Editor
        $this->post('/hr/employee-editor', [
            'emp_code' => 'T2-EMP-01',
            'name' => 'رامي عبدالله السالم',
            'job_title' => 'مهندس برمجيات',
            'department' => 'التقنية',
            'basic_salary' => 1000.000,
            'allowances' => 100.000,
            'deductions' => 0,
            'hire_date' => date('Y-01-01'),
            'status' => 'active',
        ])->assertRedirect(route('erp.hr'));
        $emp = DB::table('employees')->where('tenant_id', $t2Id)->where('emp_code', 'T2-EMP-01')->first();
        $this->assertNotNull($emp);

        // 4. Salary Adjustment actually updates employees.basic_salary (1000 -> 1200) & net_salary (1100 -> 1300)!
        $this->post('/hr/salary-editor', [
            'voucher_no' => 'SAL-QA-1',
            'date' => date('Y-m-d'),
            'employee_name' => 'رامي عبدالله السالم',
            'monthly_salary' => 1200.000,
        ])->assertRedirect(route('erp.hr.salary_editor'));
        $this->assertEquals(1200.0, (float) DB::table('employees')->where('id', $emp->id)->value('basic_salary'));
        $this->assertEquals(1300.0, (float) DB::table('employees')->where('id', $emp->id)->value('net_salary'));

        // 5. HR Settings save strictly under Tenant #2 (never touching Tenant #1!)
        $this->post('/hr/settings', [
            'total_allowed_vacation_days' => 21,
            'paid_sick_leave_days' => 14,
            'half_paid_sick_leave_days' => 14,
            'days_per_month' => 30,
        ])->assertRedirect(route('erp.hr.settings'));
        $this->assertEquals(21, (int) DB::table('hr_settings')->where('tenant_id', $t2Id)->value('total_allowed_vacation_days'));

        // 6. Save Jordan SSC Rates (7.5% EE / 14.25% ER) & Run Monthly Payroll -> posts balanced GL!
        $this->post('/hr/payroll/rates', [
            'ssc_employee_rate' => 7.5,
            'ssc_employer_rate' => 14.25,
            'ssc_ceiling' => 3000,
            'income_tax_monthly_exemption' => 750,
            'income_tax_brackets' => '[]',
        ])->assertRedirect(route('erp.hr.payroll'));
        $this->assertTrue(\App\Services\Accounting\PayrollService::configured($t2Id));

        $this->post('/hr/run-payroll', ['payroll_date' => date('Y-m-d')])->assertRedirect();
        $run = DB::table('payroll_runs')->where('tenant_id', $t2Id)->orderByDesc('id')->first();
        $this->assertNotNull($run, 'Monthly payroll run must post for Tenant #2');
        // Gross = 1200 + 100 = 1300; EE SSC = 7.5% of 1200 = 90.000; ER SSC = 14.25% of 1200 = 171.000; Net = 1210.000!
        $this->assertEquals(1300.0, round((float) $run->gross, 3));
        $this->assertEquals(90.0, round((float) $run->employee_ssc, 3));
        $this->assertEquals(171.0, round((float) $run->employer_ssc, 3));
        $this->assertEquals(1210.0, round((float) $run->net, 3));

        // 7. Official A4 Payslip renders 200 OK with employee name & SSC
        $this->get("/hr/payslip/{$emp->id}")->assertOk()->assertSee('رامي عبدالله السالم');

        // 8. Employee Leaves: request & approve
        $this->post('/hr/leaves', [
            'employee_id' => $emp->id,
            'leave_type' => 'annual',
            'start_date' => date('Y-m-01'),
            'end_date' => date('Y-m-03'),
            'reason' => 'إجازة سنوية QA',
        ])->assertRedirect(route('erp.hr.leaves'));
        $leaveId = (int) DB::table('employee_leaves')->where('tenant_id', $t2Id)->orderByDesc('id')->value('id');
        $this->post("/hr/leaves/{$leaveId}/status", ['status' => 'approved'])->assertRedirect(route('erp.hr.leaves'));
        $this->assertEquals('approved', DB::table('employee_leaves')->where('id', $leaveId)->value('status'));

        // 9. Employee Financial Voucher -> stored under Tenant #2 (NOT Tenant #1!) AND posts balanced GL!
        $jeBeforeEv = DB::table('journal_entries')->where('tenant_id', $t2Id)->count();
        $this->post('/hr/vouchers', [
            'voucher_type' => 'payment',
            'voucher_no' => 'EV-T2-001',
            'voucher_date' => date('Y-m-d'),
            'employee_id' => $emp->id,
            'employee_name' => $emp->name,
            'amount' => 150.000,
        ])->assertRedirect();
        $this->assertTrue(DB::table('employee_vouchers')->where('tenant_id', $t2Id)->where('voucher_no', 'EV-T2-001')->exists());
        $this->assertEquals($jeBeforeEv + 1, DB::table('journal_entries')->where('tenant_id', $t2Id)->count());

        // 10. Tax Exemption saves to Tenant #2 preferences
        $this->post('/hr/tax-exempt', ['employee_id' => $emp->id, 'exemption_amount' => 9000])
            ->assertRedirect(route('erp.hr'));
        $this->assertTrue(DB::table('system_preferences')->where('tenant_id', $t2Id)->where('key', 'hr_tax_exemptions')->exists());

        // 11. Employee Termination updates Tenant #2 employee status -> terminated
        $this->post('/hr/termination', [
            'termination_no' => 'TRM-T2-01',
            'termination_date' => date('Y-m-d'),
            'employee_id' => $emp->id,
            'employee_name' => $emp->name,
            'status' => 'terminated',
        ])->assertRedirect(route('erp.hr.termination'));
        $this->assertEquals('terminated', DB::table('employees')->where('id', $emp->id)->value('status'));

        // 12. Tenant #2 Ledger Balanced to 0.000
        $tot = DB::table('journal_entry_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.tenant_id', $t2Id)
            ->selectRaw('ROUND(COALESCE(SUM(jl.debit),0),3) as d, ROUND(COALESCE(SUM(jl.credit),0),3) as c')
            ->first();
        $this->assertEquals((float) $tot->d, (float) $tot->c);
    }
}
