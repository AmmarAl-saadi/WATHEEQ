<?php

namespace Tests\Feature;

use App\Http\Controllers\EnterpriseWorkplaceController;
use App\Services\Accounting\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Wave2PolishAndBilingualTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/wave2_polish_' . uniqid('', true) . '.sqlite');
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

    private function createIsolatedTenant(array $modules): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'شركة ويف 2 للاختبار',
            'name_en' => 'Wave2 QA Corp',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode($modules),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $userId = DB::table('users')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Wave2 Admin',
            'username' => 'w2_adm_' . uniqid(),
            'email' => 'w2_adm_' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير النظام',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(\App\Services\Platform\TenantProvisioningService::class)->provisionCleanCompany($tenantId, $userId);

        return [$tenantId, $userId];
    }

    public function test_hr_payslip_reads_posted_snapshot_after_salary_edit_and_includes_income_tax(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedTenant(['hr']);
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'en']);

        $this->post('/hr/employees', [
            'emp_code' => 'W2-PAY-01',
            'name' => 'Zaid Al-Mansoor',
            'job_title' => 'Senior Accountant',
            'department' => 'Finance',
            'basic_salary' => '2000.000',
            'allowances' => '200.000',
            'deductions' => '50.000',
            'hire_date' => date('Y-01-01'),
            'status' => 'active',
        ])->assertRedirect(route('erp.hr'));

        $emp = DB::table('employees')->where('tenant_id', $t2Id)->where('emp_code', 'W2-PAY-01')->first();
        $this->assertNotNull($emp);

        // Configure SSC (7.5% / 14.25%) + Income Tax (10% above 500 JOD exemption)
        $this->post('/hr/payroll/rates', [
            'ssc_employee_rate' => 7.5,
            'ssc_employer_rate' => 14.25,
            'ssc_ceiling' => 3000,
            'income_tax_monthly_exemption' => 500,
            'income_tax_brackets' => json_encode([['upto' => null, 'rate' => 10]]),
        ])->assertRedirect(route('erp.hr.payroll'));

        $month = date('Y-m');

        // Live preview before posting includes income_tax:
        // Gross = 2200, EE SSC = 7.5% * 2000 = 150, Taxable = 2200 - 150 - 500 = 1550, Tax = 155.000, Net = 2200 - 150 - 155 - 50 = 1845.000
        $liveRes = $this->get("/hr/payslip/{$emp->id}?month={$month}");
        $liveRes->assertOk()
            ->assertViewHas('isPostedSnapshot', false)
            ->assertViewHas('incomeTax', 155.0)
            ->assertViewHas('netPay', 1845.0)
            ->assertSee('Wave2 QA Corp')
            ->assertSee('155.000')
            ->assertSee('1,845.000');

        // Post payroll run for current month
        app(PayrollService::class)->post($t2Id, date('Y-m-d'));

        // Now edit the employee's live basic_salary to something completely different
        DB::table('employees')->where('id', $emp->id)->update([
            'basic_salary' => 3500.000,
            'allowances' => 500.000,
            'deductions' => 0.000,
            'net_salary' => 4000.000,
        ]);

        // Payslip for the posted month MUST still reflect the historical snapshot (2000 basic, 155.000 tax, 1845.000 net)
        $snapRes = $this->get("/hr/payslip/{$emp->id}?month={$month}");
        $snapRes->assertOk()
            ->assertViewHas('isPostedSnapshot', true)
            ->assertViewHas('basic', 2000.0)
            ->assertViewHas('allowances', 200.0)
            ->assertViewHas('empSsc', 150.0)
            ->assertViewHas('incomeTax', 155.0)
            ->assertViewHas('otherDed', 50.0)
            ->assertViewHas('netPay', 1845.0)
            ->assertSee('Posted Payroll Snapshot')
            ->assertSee('2,000.000')
            ->assertSee('155.000')
            ->assertSee('1,845.000')
            ->assertDontSee('3,500.000');
    }

    public function test_store_hr_leave_returns_localized_validation_errors(): void
    {
        $emp = DB::table('employees')->where('tenant_id', 1)->first();
        $this->assertNotNull($emp);

        // Arabic locale: end_date before start_date
        $arRes = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'ar'])
            ->from('/hr/leaves')
            ->post('/hr/leaves', [
                'employee_id' => $emp->id,
                'leave_type' => 'annual',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-10',
            ]);
        $arRes->assertRedirect('/hr/leaves')->assertSessionHasErrors(['end_date']);
        $arErrors = implode(' ', session('errors')->all());
        $this->assertStringNotContainsString('validation.', $arErrors);
        $this->assertStringContainsString('تاريخ نهاية الإجازة', $arErrors);

        // English locale: end_date before start_date
        $enRes = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->from('/hr/leaves')
            ->post('/hr/leaves', [
                'employee_id' => $emp->id,
                'leave_type' => 'annual',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-10',
            ]);
        $enRes->assertRedirect('/hr/leaves')->assertSessionHasErrors(['end_date']);
        $enErrors = implode(' ', session('errors')->all());
        $this->assertStringNotContainsString('validation.', $enErrors);
        $this->assertSame('Leave end date must be equal to or after the start date.', session('errors')->first('end_date'));
    }

    public function test_update_hotel_room_status_closes_active_bookings_and_clears_open_revenue_kpi(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedTenant(['hotels']);
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'en']);

        $this->post('/hotels/rooms', [
            'room_number' => '701',
            'room_type' => 'Deluxe Suite',
            'floor' => '7',
            'nightly_rate' => 150.000,
        ])->assertRedirect(route('erp.hotels'));

        $room = DB::table('hotel_rooms')->where('tenant_id', $t2Id)->where('room_number', '701')->first();
        $this->assertNotNull($room);

        $this->post('/hotels/bookings', [
            'room_id' => $room->id,
            'guest_name' => 'Karim Haddad',
            'check_in' => date('Y-m-d'),
            'check_out' => date('Y-m-d', strtotime('+2 days')),
            'paid_amount' => 50.000,
        ])->assertRedirect(route('erp.hotels'));

        $booking = DB::table('hotel_bookings')->where('tenant_id', $t2Id)->where('room_id', $room->id)->first();
        $this->assertSame('checked_in', $booking->status);
        $this->get('/hotels')->assertOk()->assertViewHas('totalRev', 300.0)->assertViewHas('openReceivableBalance', 250.0);

        // QA-065: Direct flip to 'cleaning' while unpaid redirects to folio checkout
        $this->post("/hotels/rooms/{$room->id}/status", ['status' => 'cleaning'])
            ->assertRedirect(url("/hotels/bookings/{$booking->id}/folio"));
        $this->assertSame('occupied', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));

        // Settle remaining 250.000 via folio checkout -> room moves to cleaning and KPIs clear
        $this->post("/hotels/bookings/{$booking->id}/checkout", [
            'payment_amount' => 250.000,
        ])->assertRedirect(url("/hotels/bookings/{$booking->id}/folio"));

        $this->assertSame('cleaning', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));
        $this->assertNull(DB::table('hotel_rooms')->where('id', $room->id)->value('current_guest'));
        $this->assertSame('checked_out', DB::table('hotel_bookings')->where('id', $booking->id)->value('status'));
        $this->get('/hotels')->assertOk()->assertViewHas('totalRev', 0.0)->assertViewHas('openReceivableBalance', 0.0);

        // Also test transitioning directly to 'available' after checkout
        $this->post("/hotels/rooms/{$room->id}/status", ['status' => 'available'])
            ->assertRedirect(route('erp.hotels'));
        $this->post('/hotels/bookings', [
            'room_id' => $room->id,
            'guest_name' => 'Nadia Salameh',
            'check_in' => date('Y-m-d'),
            'check_out' => date('Y-m-d', strtotime('+1 day')),
            'paid_amount' => 0.000,
        ])->assertRedirect(route('erp.hotels'));

        $booking2 = DB::table('hotel_bookings')->where('tenant_id', $t2Id)->where('room_id', $room->id)->orderByDesc('id')->first();
        $this->assertSame('checked_in', $booking2->status);

        // QA-065: Direct flip to 'available' while unpaid redirects to folio checkout
        $this->post("/hotels/rooms/{$room->id}/status", ['status' => 'available'])
            ->assertRedirect(url("/hotels/bookings/{$booking2->id}/folio"));
        $this->assertSame('occupied', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));

        // Settle remaining 150.000 via folio checkout, then transition room to 'available'
        $this->post("/hotels/bookings/{$booking2->id}/checkout", [
            'payment_amount' => 150.000,
        ])->assertRedirect(url("/hotels/bookings/{$booking2->id}/folio"));
        $this->post("/hotels/rooms/{$room->id}/status", ['status' => 'available'])
            ->assertRedirect(route('erp.hotels'));

        $this->assertSame('available', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));
        $this->assertSame('checked_out', DB::table('hotel_bookings')->where('id', $booking2->id)->value('status'));
    }

    public function test_import_attendance_supports_both_csv_formats_and_enforces_tenant_emp_code_isolation(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedTenant(['projects', 'hr']);

        // Create a Tenant 1 employee to test cross-tenant rejection
        DB::table('employees')->insert([
            'tenant_id' => 1,
            'emp_code' => 'T1-FOREIGN-99',
            'name' => 'Tenant 1 Employee',
            'job_title' => 'Staff',
            'department' => 'Ops',
            'basic_salary' => 500,
            'allowances' => 0,
            'deductions' => 0,
            'net_salary' => 500,
            'hire_date' => date('Y-m-d'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create a Tenant 2 employee
        $t2EmpId = DB::table('employees')->insertGetId([
            'tenant_id' => $t2Id,
            'emp_code' => 'W2-OPS-01',
            'name' => 'Sami Operations',
            'job_title' => 'Technician',
            'department' => 'Operations',
            'basic_salary' => 600,
            'allowances' => 0,
            'deductions' => 0,
            'net_salary' => 600,
            'hire_date' => date('Y-m-d'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'locale' => 'en']);

        // 1. Format B: biometric punch logs (employee_code,punch_at,direction) with 1 cross-tenant row
        $punchCsv = "employee_code,punch_at,direction\n"
            . "W2-OPS-01,2026-12-17 08:00:00,in\n"
            . "W2-OPS-01,2026-12-17 16:30:00,out\n"
            . "T1-FOREIGN-99,2026-12-17 09:00:00,check_in\n";
        $punchFile = UploadedFile::fake()->createWithContent('punches.csv', $punchCsv);

        $this->post('/operations/attendance-import', [
            'device_name' => 'ZK-Gate-1',
            'file' => $punchFile,
        ])->assertRedirect(route('erp.operations'))->assertSessionHas('success');

        $import1 = DB::table('attendance_imports')->where('tenant_id', $t2Id)->orderByDesc('id')->first();
        $this->assertNotNull($import1);
        $this->assertSame(3, (int) $import1->rows_read);
        $this->assertSame(2, (int) $import1->rows_imported);
        $this->assertSame(1, (int) $import1->rows_skipped);
        $this->assertStringContainsString('T1-FOREIGN-99', (string) $import1->errors_json);
        $this->assertStringContainsString('510', (string) session('success'));

        $bioLogs = DB::table('biometric_attendance_logs')->where('tenant_id', $t2Id)->orderBy('id')->get();
        $this->assertCount(2, $bioLogs);
        $this->assertSame($t2EmpId, (int) $bioLogs[0]->employee_id);
        $this->assertSame('check_in', $bioLogs[0]->punch_type);
        $this->assertSame('check_out', $bioLogs[1]->punch_type);
        $this->assertSame(0, DB::table('biometric_attendance_logs')->where('tenant_id', $t2Id)->where('device_user_id', 'T1-FOREIGN-99')->count());

        // 2. Format A: shift pairs (employee_code,in_time,out_time)
        $shiftCsv = "employee_code,in_time,out_time\n"
            . "W2-OPS-01,2026-12-17 08:00,2026-12-17 16:00\n";
        $shiftFile = UploadedFile::fake()->createWithContent('shifts.csv', $shiftCsv);

        $this->post('/operations/attendance-import', [
            'device_name' => 'Shift-Sheet',
            'file' => $shiftFile,
        ])->assertRedirect(route('erp.operations'))->assertSessionHas('success');
        $this->assertStringContainsString('480', (string) session('success'));

        // 3. Zero imported rows -> localized error message with accepted formats
        $badCsv = "employee_code,punch_at,direction\n"
            . "UNKNOWN-999,2026-12-17 08:00:00,in\n";
        $badFile = UploadedFile::fake()->createWithContent('unknown.csv', $badCsv);

        $this->post('/operations/attendance-import', [
            'device_name' => 'Bad-Import',
            'file' => $badFile,
        ])->assertRedirect(route('erp.operations'))->assertSessionHas('error');
        $this->assertStringContainsString('employee_code,in_time,out_time', (string) session('error'));
    }

    public function test_resolves_tenant_invalidates_cache_when_session_tenant_switches_on_same_controller_instance(): void
    {
        [$t2Id, $t2UserId] = $this->createIsolatedTenant(['hr']);

        $controller = new class extends EnterpriseWorkplaceController {
            public function resolvedTenant(): ?object
            {
                return $this->getTenant();
            }
        };

        // First call under Tenant 1
        session(['active_tenant_id' => 1, 'active_user_id' => 1]);
        $first = $controller->resolvedTenant();
        $this->assertNotNull($first);
        $this->assertSame(1, (int) $first->id);

        // Switch session to Tenant 2 on the EXACT SAME controller instance
        session(['active_tenant_id' => $t2Id, 'active_user_id' => $t2UserId]);
        $second = $controller->resolvedTenant();
        $this->assertNotNull($second);
        $this->assertSame($t2Id, (int) $second->id);

        // Switch via active_user_id change when active_tenant_id is cleared
        session(['active_tenant_id' => null, 'active_user_id' => 1]);
        $third = $controller->resolvedTenant();
        $this->assertNotNull($third);
        $this->assertSame(1, (int) $third->id);

        // Ensure Request helper import doesn't go unused
        $this->assertInstanceOf(Request::class, Request::create('/'));
    }
}
