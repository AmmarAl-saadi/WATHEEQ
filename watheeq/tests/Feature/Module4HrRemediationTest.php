<?php

namespace Tests\Feature;

use App\Services\Accounting\PayrollService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Module4HrRemediationTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/m4_hr_remediation_' . uniqid('', true) . '.sqlite');
        copy($src, $this->tempDb);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->tempDb);
        Config::set('database.connections.sqlite.busy_timeout', 5000);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement('PRAGMA busy_timeout = 5000');

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'ar']);
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                $path = $this->tempDb ? ($this->tempDb . $suffix) : '';
                if ($path && file_exists($path)) {
                    @unlink($path);
                }
            }
            parent::tearDown();
        }
    }

    private function createIsolatedHrTenant(): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'شركة عزل الموارد البشرية',
            'name_en' => 'Isolated HR Corp',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['hr']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userId = DB::table('users')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'HR Admin',
            'username' => 'hr_adm_' . uniqid(),
            'email' => 'hr_adm_' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير الموارد البشرية',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(\App\Services\Platform\TenantProvisioningService::class)->provisionCleanCompany($tenantId, $userId);

        return [$tenantId, $userId];
    }

    public function test_hr01_quick_create_modal_creates_employee_and_localizes_validation_errors(): void
    {
        $hrHtml = $this->get('/hr')->assertOk()->getContent();
        $this->assertStringContainsString('name="emp_code"', $hrHtml);
        $this->assertStringContainsString('name="job_title"', $hrHtml);
        $this->assertStringContainsString('name="basic_salary"', $hrHtml);
        $this->assertStringContainsString('step="0.001"', $hrHtml);
        $this->assertStringNotContainsString('name="position"', $hrHtml);
        $this->assertStringNotContainsString('name="salary"', $hrHtml);

        // Localized validation errors (no raw validation.required key)
        $badRes = $this->from('/hr')->post('/hr/employees', [
            'name' => '',
            'job_title' => '',
            'basic_salary' => '',
        ]);
        $badRes->assertRedirect('/hr');
        $badRes->assertSessionHasErrors(['emp_code', 'name', 'job_title', 'basic_salary', 'department', 'hire_date', 'status']);
        $errorsBag = session('errors')->all();
        foreach ($errorsBag as $err) {
            $this->assertStringNotContainsString('validation.', $err);
        }

        // Valid quick-create payload
        $this->post('/hr/employees', [
            'emp_code' => 'EMP-QA-01',
            'name' => 'ليلى محمود الحسن',
            'national_id' => '9980001122',
            'phone' => '0791234567',
            'department' => 'المالية والمحاسبة',
            'job_title' => 'محاسبة رواتب',
            'basic_salary' => '900.125',
            'allowances' => '100.000',
            'deductions' => '25.000',
            'hire_date' => date('Y-m-d'),
            'status' => 'active',
        ])->assertRedirect(route('erp.hr'));

        $emp = DB::table('employees')->where('tenant_id', 1)->where('emp_code', 'EMP-QA-01')->first();
        $this->assertNotNull($emp);
        $this->assertSame('محاسبة رواتب', $emp->job_title);
        $this->assertEqualsWithDelta(900.125, (float) $emp->basic_salary, 0.0005);
        $this->assertEqualsWithDelta(975.125, (float) $emp->net_salary, 0.0005);
    }

    public function test_hr02_tax_exempt_persists_structured_vouchers_enforces_tenancy_and_wires_into_payroll(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedHrTenant();
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'ar']);

        $this->post('/hr/employees', [
            'emp_code' => 'T2-EX-01',
            'name' => 'طارق نبيل',
            'job_title' => 'مدير مالي',
            'department' => 'المالية والمحاسبة',
            'basic_salary' => '2000.000',
            'allowances' => '0.000',
            'deductions' => '0.000',
            'hire_date' => date('Y-01-01'),
            'status' => 'active',
        ])->assertRedirect(route('erp.hr'));
        $emp = DB::table('employees')->where('tenant_id', $t2Id)->where('emp_code', 'T2-EX-01')->first();
        $this->assertNotNull($emp);

        // Configure SSC + tax brackets (flat 10% above 0 exemption)
        $this->post('/hr/payroll/rates', [
            'ssc_employee_rate' => 7.5,
            'ssc_employer_rate' => 14.25,
            'ssc_ceiling' => 3000,
            'income_tax_monthly_exemption' => 0,
            'income_tax_brackets' => json_encode([['upto' => null, 'rate' => 10]]),
        ])->assertRedirect(route('erp.hr.payroll'));

        $month = date('Y-m');
        $beforePreview = app(PayrollService::class)->preview($t2Id, $month);
        // Gross = 2000, SSC = 150, Taxable = 1850, Tax = 185.000
        $this->assertEqualsWithDelta(185.000, (float) $beforePreview['lines'][0]['income_tax'], 0.001);

        // Verify GET /hr/tax-exempt renders all 7 named fields and no dead toolbar buttons
        $formHtml = $this->get('/hr/tax-exempt')->assertOk()->getContent();
        foreach (['voucher_no', 'voucher_date', 'voucher_book', 'exemption_type', 'employee_id', 'annual_amount', 'notes'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $formHtml);
        }
        $this->assertStringNotContainsString('&gt;|', $formHtml);
        $this->assertStringContainsString('EX-' . date('Ymd') . '-001', $formHtml);

        // Cross-tenant employee_id is blocked with 403
        $t1EmpId = (int) DB::table('employees')->where('tenant_id', 1)->value('id');
        $this->post('/hr/tax-exempt', [
            'voucher_no' => 'EX-' . date('Ymd') . '-001',
            'voucher_date' => date('Y-m-d'),
            'employee_id' => $t1EmpId,
            'annual_amount' => 1200,
        ])->assertStatus(403);

        // Save 2,400.000 annual exemption (200.000 / month)
        $this->post('/hr/tax-exempt', [
            'voucher_no' => 'EX-' . date('Ymd') . '-001',
            'voucher_date' => date('Y-m-d'),
            'voucher_book' => 'الدفتر الرئيسي للإعفاءات',
            'exemption_type' => 'إعفاء شخصي / عائلي',
            'employee_id' => $emp->id,
            'annual_amount' => 2400.000,
            'notes' => 'إعفاء سنوي معتمد',
        ])->assertRedirect(route('erp.hr'));

        // Next sequential voucher number increments to -002
        $secondFormHtml = $this->get('/hr/tax-exempt')->assertOk()->getContent();
        $this->assertStringContainsString('EX-' . date('Ymd') . '-002', $secondFormHtml);

        // Taxable drops from 1850 to 1650 -> Tax = 165.000
        $afterPreview = app(PayrollService::class)->preview($t2Id, $month);
        $this->assertEqualsWithDelta(165.000, (float) $afterPreview['lines'][0]['income_tax'], 0.001);
    }

    public function test_hr03_ssc_include_allowances_setting_toggles_between_basic_and_gross(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedHrTenant();
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'ar']);

        $this->post('/hr/employees', [
            'emp_code' => 'T2-SSC-01',
            'name' => 'عمر سامي',
            'job_title' => 'مهندس',
            'department' => 'التقنية',
            'basic_salary' => '650.000',
            'allowances' => '120.000',
            'deductions' => '0.000',
            'hire_date' => date('Y-01-01'),
            'status' => 'active',
        ])->assertRedirect(route('erp.hr'));

        $this->post('/hr/payroll/rates', [
            'ssc_employee_rate' => 7.5,
            'ssc_employer_rate' => 14.25,
            'ssc_ceiling' => 3000,
            'income_tax_monthly_exemption' => 0,
            'income_tax_brackets' => '[]',
        ])->assertRedirect(route('erp.hr.payroll'));

        $month = date('Y-m');

        // Default = false (basic only: 650 * 7.5% = 48.750, ER = 92.625)
        $basicOnly = app(PayrollService::class)->preview($t2Id, $month);
        $this->assertEqualsWithDelta(48.750, (float) $basicOnly['lines'][0]['ssc_employee'], 0.001);
        $this->assertEqualsWithDelta(92.625, (float) $basicOnly['lines'][0]['ssc_employer'], 0.001);

        // Enable ssc_include_allowances via /hr/settings
        $this->post('/hr/settings', [
            'total_allowed_vacation_days' => 21,
            'paid_sick_leave_days' => 14,
            'half_paid_sick_leave_days' => 14,
            'days_per_month' => 30.4375,
            'ssc_include_allowances_present' => '1',
            'ssc_include_allowances' => '1',
        ])->assertRedirect(route('erp.hr.settings'));

        // Now SSC uses basic + allowances = 770 * 7.5% = 57.750, ER = 109.725
        $withAllow = app(PayrollService::class)->preview($t2Id, $month);
        $this->assertEqualsWithDelta(57.750, (float) $withAllow['lines'][0]['ssc_employee'], 0.001);
        $this->assertEqualsWithDelta(109.725, (float) $withAllow['lines'][0]['ssc_employer'], 0.001);

        $payrollHtml = $this->get('/hr/payroll')->assertOk()->getContent();
        $this->assertStringContainsString('الأساسي + البدلات', $payrollHtml);
    }

    public function test_hr04_employee_editor_formats_three_decimals_and_persists_allowances_and_deductions(): void
    {
        $emp = DB::table('employees')->where('tenant_id', 1)->first();
        $this->assertNotNull($emp);

        DB::table('employees')->where('id', $emp->id)->update([
            'basic_salary' => 1000.5,
            'allowances' => 125.25,
            'deductions' => 30.125,
        ]);

        $editorHtml = $this->get("/hr/employee-editor/{$emp->id}")->assertOk()->getContent();
        $this->assertStringContainsString('value="1000.500"', $editorHtml);
        $this->assertStringContainsString('name="allowances"', $editorHtml);
        $this->assertStringContainsString('value="125.250"', $editorHtml);
        $this->assertStringContainsString('name="deductions"', $editorHtml);
        $this->assertStringContainsString('value="30.125"', $editorHtml);

        $this->post('/hr/employee-editor', [
            'id' => $emp->id,
            'emp_code' => $emp->emp_code,
            'name' => $emp->name,
            'job_title' => $emp->job_title,
            'basic_salary' => '1100.500',
            'allowances' => '200.250',
            'deductions' => '50.125',
        ])->assertRedirect(route('erp.hr'));

        $updated = DB::table('employees')->where('id', $emp->id)->first();
        $this->assertEqualsWithDelta(1100.500, (float) $updated->basic_salary, 0.0005);
        $this->assertEqualsWithDelta(200.250, (float) $updated->allowances, 0.0005);
        $this->assertEqualsWithDelta(50.125, (float) $updated->deductions, 0.0005);
        $this->assertEqualsWithDelta(1250.625, (float) $updated->net_salary, 0.0005);
    }

    public function test_hr05_biometric_route_enforces_tenant_isolation_and_imports_csv(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedHrTenant();
        $t1Emp = DB::table('employees')->where('tenant_id', 1)->first();
        $this->assertNotNull($t1Emp);

        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'ar']);

        $this->get('/hr/biometric')->assertOk();
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'en'])
            ->get('/hr/biometric')->assertOk();

        // Create Tenant 2 employee
        $this->post('/hr/employees', [
            'emp_code' => 'T2-BIO-01',
            'name' => 'سعيد البصمة',
            'job_title' => 'موظف',
            'department' => 'الإدارة العامة',
            'basic_salary' => '500.000',
            'hire_date' => date('Y-m-d'),
            'status' => 'active',
        ])->assertRedirect(route('erp.hr'));
        $t2Emp = DB::table('employees')->where('tenant_id', $t2Id)->where('emp_code', 'T2-BIO-01')->first();

        // Cross-tenant single punch rejected with 403
        $this->post('/hr/biometric/import', [
            'employee_id' => $t1Emp->id,
            'punch_time' => '2026-12-17 08:00:00',
            'punch_type' => 'check_in',
        ])->assertStatus(403);
        $this->assertSame(0, DB::table('biometric_attendance_logs')->where('tenant_id', $t2Id)->count());

        // CSV batch upload: 1 valid Tenant 2 row + 1 Tenant 1 employee code (must be ignored!)
        $csv = "employee_code,punch_at,direction\n"
            . "T2-BIO-01,2026-12-17 08:30:00,check_in\n"
            . "{$t1Emp->emp_code},2026-12-17 09:00:00,check_in\n";
        $file = UploadedFile::fake()->createWithContent('punches.csv', $csv);

        $this->post('/hr/biometric/import', [
            'file' => $file,
            'device_ip' => '10.0.0.50',
        ])->assertRedirect(route('erp.hr.biometric'));

        $logs = DB::table('biometric_attendance_logs')->where('tenant_id', $t2Id)->get();
        $this->assertCount(1, $logs);
        $this->assertSame((int) $t2Emp->id, (int) $logs[0]->employee_id);
        $this->assertSame('check_in', $logs[0]->punch_type);
    }

    public function test_hr06_to_hr08_payroll_unsaved_tax_warning_and_localized_rule_validation(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedHrTenant();
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'ar']);

        $payrollHtml = $this->get('/hr/payroll')->assertOk()->getContent();
        $this->assertStringContainsString('قيم افتراضية للمعاينة فقط', $payrollHtml);
        $this->assertStringContainsString('سندات الموظفين المالية خلال الشهر', $payrollHtml);

        // Save tax config -> warning disappears
        $this->post('/hr/payroll/rates', [
            'ssc_employee_rate' => 7.5,
            'ssc_employer_rate' => 14.25,
            'ssc_ceiling' => 3000,
            'income_tax_monthly_exemption' => 750,
            'income_tax_brackets' => json_encode([['upto' => 416.667, 'rate' => 5]]),
        ])->assertRedirect(route('erp.hr.payroll'));

        $afterHtml = $this->get('/hr/payroll')->assertOk()->getContent();
        $this->assertStringNotContainsString('قيم افتراضية للمعاينة فقط', $afterHtml);

        // Rule validation after_or_equal is localized (never raw validation.after_or_equal)
        $badRule = $this->from('/hr/payroll')->post('/hr/payroll/rules', [
            'rule_name' => 'Bad Dates',
            'employee_ssc_pct' => 7.5,
            'employer_ssc_pct' => 14.25,
            'effective_from' => '2026-06-01',
            'effective_to' => '2026-05-01',
        ]);
        $badRule->assertRedirect('/hr/payroll');
        $badRule->assertSessionHasErrors(['effective_to']);
        $this->assertStringNotContainsString('validation.', implode(' ', session('errors')->all()));
    }
}
