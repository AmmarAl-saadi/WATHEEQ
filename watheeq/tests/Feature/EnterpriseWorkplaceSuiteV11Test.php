<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnterpriseWorkplaceSuiteV11Test extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Cache::flush();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/v11_suite_' . uniqid('', true) . '.sqlite');
        copy($src, $this->tempDb);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->tempDb);
        Config::set('database.connections.sqlite.busy_timeout', 5000);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement('PRAGMA busy_timeout = 5000');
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

    private function asRole(string $role): void
    {
        $user = DB::table('users')->where('role', $role)->first();
        $this->withSession([
            'active_user_id' => $user->id ?? 1,
            'active_tenant_id' => 1,
            'locale' => 'en',
        ]);
    }

    public function test_all_four_v11_workplace_packs_and_zero_ledger_drift(): void
    {
        $this->asRole('admin');

        // Pack 1: Restaurant / Café Floor & Table Map
        $this->get('/pos/tables')->assertOk()->assertSee('Floor &amp; Table Map', false);
        $this->post('/pos/tables', ['zone' => 'Rooftop', 'name' => 'RT-01', 'capacity' => 6])->assertRedirect(route('erp.pos.tables'));
        $tbl = DB::table('pos_tables')->where('table_number', 'RT-01')->first();
        $this->assertNotNull($tbl);
        $this->post("/pos/tables/{$tbl->id}/status", ['status' => 'occupied'])->assertRedirect(route('erp.pos.tables'));
        $this->assertEquals('occupied', DB::table('pos_tables')->where('id', $tbl->id)->value('status'));

        // Pack 2A: Pharmacy / Food Batch & Expiry Tracking
        $prod = DB::table('products')->first();
        $this->assertNotNull($prod);
        $this->post('/reports/expiry/update', [
            'product_id' => $prod->id,
            'batch_no' => 'BATCH-2026-A',
            'expiry_date' => now()->addDays(15)->toDateString(),
        ])->assertRedirect(route('erp.reports.expiry'));
        $this->get('/reports/expiry')->assertOk()->assertSee('BATCH-2026-A');

        // Pack 2B: Physical Stocktaking Reconciliation + Balanced GL Entry + Zero Drift
        $oldQty = (float) $prod->quantity;
        $newQty = $oldQty + 2;
        $this->get('/inventory/stocktake')->assertOk()->assertSee('Physical Stocktaking Reconciliation');
        $this->post('/inventory/stocktake', [
            'date' => '2026-12-12',
            'warehouse' => $prod->warehouse ?: 'المستودع الرئيسي',
            'counted' => [$prod->id => $newQty],
            'notes' => 'E2E surplus test',
        ])->assertRedirect(route('erp.inventory.stocktake'));
        $this->assertEquals($newQty, (float) DB::table('products')->where('id', $prod->id)->value('quantity'));
        $stk = DB::table('stocktakes')->orderByDesc('id')->first();
        $this->assertNotNull($stk);
        $this->assertNotNull($stk->journal_entry_id);

        // Verify Trial Balance stays balanced and cacheDrift stays EXACT 0.000 after stocktake GL posting!
        $this->get('/reports')->assertOk()->assertViewHas('balanced', true)->assertViewHas('cacheDrift', 0.0);

        // Pack 3: Hotel Housekeeping 1-Click Status Flip
        $room = DB::table('hotel_rooms')->first();
        if ($room) {
            $this->post("/hotels/rooms/{$room->id}/status", ['status' => 'cleaning'])->assertRedirect(route('erp.hotels'));
            $this->assertEquals('cleaning', DB::table('hotel_rooms')->where('id', $room->id)->value('status'));
        }

        // Pack 4: Cost Center P&L Report + 1-Click Industry Profile Switcher + Notifications Bell
        $this->get('/reports/cost-centers')->assertOk()->assertSee('Cost Centers P&amp;L', false);
        $this->post('/admin/industry-profile', ['industry_profile' => 'pharmacy'])->assertRedirect(route('erp.admin'));
        $this->assertEquals('pharmacy', DB::table('tenants')->where('id', 1)->value('industry_profile'));
        $this->get('/')->assertOk()->assertSee('Live Alert Center');

        // RBAC Enforcement: HR cannot access POS tables, stocktake, or industry profile
        $this->asRole('hr');
        $this->get('/pos/tables')->assertForbidden();
        $this->get('/inventory/stocktake')->assertForbidden();
        $this->get('/reports/cost-centers')->assertForbidden();
        $this->post('/admin/industry-profile', ['industry_profile' => 'all'])->assertRedirect(route('erp.dashboard'));
    }

    public function test_v11_1_hr_leaves_payslip_six_col_trial_balance_and_audit_log(): void
    {
        $this->asRole('admin');

        $emp = DB::table('employees')->where('tenant_id', 1)->first();
        $this->assertNotNull($emp, 'Seeded employee must exist for v11.1 HR tests');

        // 1. HR Leave Management & Approvals
        $this->get('/hr')->assertOk()->assertSee('Payslip');
        $this->get('/hr/leaves')->assertOk()->assertSee('Employee Leave Management');
        $this->post('/hr/leaves', [
            'employee_id' => $emp->id,
            'leave_type' => 'annual',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-22',
            'reason' => 'Family trip',
        ])->assertRedirect(route('erp.hr.leaves'));

        $leave = DB::table('employee_leaves')->orderByDesc('id')->first();
        $this->assertNotNull($leave);
        $this->assertEquals(3, (int) $leave->days);
        $this->assertEquals('pending', $leave->status);

        $this->post("/hr/leaves/{$leave->id}/status", ['status' => 'approved'])->assertRedirect(route('erp.hr.leaves'));
        $this->assertEquals('approved', DB::table('employee_leaves')->where('id', $leave->id)->value('status'));

        // 2. Official Printable Employee Payslip (3-decimal JOD + 7.5% SSC + 14.25% Employer Disclosure)
        $this->get("/hr/payslip/{$emp->id}")
            ->assertOk()
            ->assertSee('Official Salary Payslip')
            ->assertSee($emp->name)
            ->assertSee('7.5%')
            ->assertSee('14.25%');

        // 3. 6-Column Comprehensive Trial Balance (Opening + Period Movements + Closing — Balanced)
        $this->get('/reports/trial-balance-6col')
            ->assertOk()
            ->assertSee('Comprehensive Trial Balance')
            ->assertViewHas('balanced', true);

        // 4. Searchable Immutable Accounting Audit Trail Viewer
        $this->get('/reports/audit-log')
            ->assertOk()
            ->assertSee('Immutable Accounting Audit Trail');

        // 5. RBAC Department Separation Verification
        $this->asRole('cashier');
        $this->get('/hr/leaves')->assertForbidden();
        $this->get("/hr/payslip/{$emp->id}")->assertForbidden();
        $this->get('/reports/trial-balance-6col')->assertForbidden();
        $this->get('/reports/audit-log')->assertForbidden();

        $this->asRole('hr');
        $this->get('/hr/leaves')->assertOk();
        $this->get("/hr/payslip/{$emp->id}")->assertOk();
        $this->get('/reports/trial-balance-6col')->assertForbidden();
        $this->get('/reports/audit-log')->assertForbidden();
    }

    public function test_v11_2_qa_polish_accountant_workspace_and_print_options(): void
    {
        // 1. Accountant Department Full End-to-End Verification
        $this->asRole('accountant');
        $this->get('/accounts')->assertOk();
        $this->get('/journals/create-editor')->assertOk();
        $this->get('/vouchers')->assertOk();
        $this->get('/vouchers/receipt-editor')->assertOk(); // Previously 404 — fixed!
        $this->get('/vouchers/payment-editor')->assertOk();
        $this->get('/invoices/create-editor')->assertOk()->assertSee('Sales invoice')->assertSee('401 - ');
        $this->get('/invoices/create-editor?type=purchase')->assertOk()->assertSee('Purchase Account:')->assertSee('501 - Purchases');
        $this->get('/reports')->assertOk()->assertViewHas('balanced', true)->assertViewHas('cacheDrift', 0.0);
        $this->get('/reports/trial-balance-6col')->assertOk()->assertViewHas('balanced', true);
        $this->get('/reports/audit-log')->assertOk();
        $this->get('/fixed-assets')->assertOk();
        $this->get(route('erp.fiscal.index'))->assertOk();

        // Accountant RBAC isolation: blocked from HR & Admin
        $this->get('/hr/leaves')->assertForbidden();
        $this->get('/admin')->assertRedirect(route('erp.dashboard'));

        // Payment Editor now posts a real balanced GL entry via PostingService -> View Posted Entry works 100%!
        $this->post('/vouchers/payment-editor', [
            'voucher_no' => 'PV-QA-999',
            'date' => '2026-12-12',
            'expense_account' => 'مصروفات عمومية وإدارية',
            'cash_amount' => 55.250,
            'cheque_amount' => 0,
            'notes' => 'QA balanced payment test',
        ])->assertRedirect(route('erp.vouchers'));
        $pv = DB::table('vouchers')->orderByDesc('id')->first();
        $this->assertEquals('posted', $pv->document_status);
        $this->getJson("/accounting/source-entry/voucher/{$pv->id}")
            ->assertOk()
            ->assertJson(['found' => true])
            ->assertJsonPath('entries.0.balanced', true)
            ->assertJsonPath('entries.0.sum_debit', '55.250');

        // 2. Super Admin checks: Print Options live save & render, Hotels visible, DB Backup on /admin, Expiry sort, Dashboard cheques, HR math, clean <title>
        $this->asRole('admin');
        $this->get('/')->assertOk()
            ->assertSee('Hotels &amp; Rooms', false)
            ->assertViewHas('upcomingCheques', fn ($c) => $c->count() === 3);

        $this->get('/admin')->assertOk()
            ->assertSee('Backup')
            ->assertDontSee('> 103 </textarea>', false);

        // Print Options save + live invoice print verification (signatures enabled + accent color + custom footer terms)
        $this->post('/settings/print-options', [
            'document_type' => 'sales_invoice',
            'header_color' => '#0f766e',
            'header_html' => '[COMPANY_NAME] — QA Header',
            'notes_html' => 'QA Custom Footer Terms',
            'header_fields' => ['company_logo' => '1', 'doc_type' => '1', 'date' => '1', 'account_name' => '1'],
            'content_fields' => ['name' => '1', 'qty' => '1', 'price' => '1', 'tax' => '1', 'total_all' => '1'],
            'footer_fields' => [
                'employee_signature' => '1',
                'receiver_name_signature' => '1',
                'written_amount' => '1',
                'current_balance' => '1',
                'notes' => '1',
            ],
        ])->assertRedirect();
        $inv = DB::table('invoices')->where('type', 'sale')->orderByDesc('id')->first();
        if ($inv) {
            $this->get("/invoices/{$inv->id}/print")
                ->assertOk()
                ->assertSee('#0f766e')
                ->assertSee('QA Header')
                ->assertSee('QA Custom Footer Terms');
        }

        // HR table net pay matches payslip & PayrollService engine (1,308.750 for Employee #1: 1500 gross - 93.750 SSC on 1250 basic - 97.500 deductions)
        $this->get('/hr')->assertOk()->assertSee('1,308.750');
        $this->get('/hr/payslip/1')->assertOk()->assertSee('1,308.750');

        // English <title> has NO double-escaped &amp;amp;
        $this->get('/hr/leaves')->assertOk()->assertDontSee('&amp;amp;', false);
        $this->get('/pos/tables')->assertOk()->assertDontSee('&amp;amp;', false);

        // Expiry report puts dated/expiring products BEFORE NULL expiry dates
        $prod = DB::table('products')->orderByDesc('id')->first();
        DB::table('products')->where('id', $prod->id)->update(['expiry_date' => '2026-12-20', 'batch_no' => 'SORT-FIRST']);
        $this->get('/reports/expiry')->assertOk()->assertViewHas('allProducts', fn ($list) => $list->first()->id === $prod->id);
    }

    public function test_v11_3_totp_2fa_jofotara_endpoint_and_backup(): void
    {
        // 1. Pure-PHP RFC 6238 TOTP & Offline QR SVG unit checks
        $secret = \App\Services\Security\TotpService::generateSecret();
        $this->assertEquals(32, strlen($secret));
        $code = \App\Services\Security\TotpService::getCode($secret);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertTrue(\App\Services\Security\TotpService::verifyCode($secret, $code));
        $this->assertFalse(\App\Services\Security\TotpService::verifyCode($secret, '000000' === $code ? '999999' : '000000'));
        $svg = \App\Services\Security\TotpService::renderQrSvg(\App\Services\Security\TotpService::otpauthUri('Watheeq ERP', 'qa@watheeq.jo', $secret));
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<path', $svg);

        // 2. Self-Service 2FA Enrollment + Login Challenge + Recovery Code Single-Use + Admin Reset
        $this->asRole('accountant');
        $accUser = DB::table('users')->where('role', 'accountant')->first();
        $this->assertNotNull($accUser);
        DB::table('users')->where('id', $accUser->id)->update([
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass123!'),
            'mfa_enabled' => false,
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
        ]);

        // Visit /security/2fa -> generates local SVG QR & pending secret in session
        $this->get('/security/2fa')->assertOk()->assertSee('<svg', false);
        $pendingSecret = session('mfa_setup_secret');
        $this->assertNotEmpty($pendingSecret);

        // Wrong code rejected
        $this->post('/security/2fa/confirm', ['code' => '000000'])->assertRedirect();
        $this->assertFalse((bool) DB::table('users')->where('id', $accUser->id)->value('mfa_enabled'));

        // Valid TOTP code enables 2FA and returns 8 recovery codes
        $validCode = \App\Services\Security\TotpService::getCode($pendingSecret);
        $this->post('/security/2fa/confirm', ['code' => $validCode])->assertRedirect(route('erp.security.2fa'));
        $this->assertTrue((bool) DB::table('users')->where('id', $accUser->id)->value('mfa_enabled'));
        $freshCodes = session('mfa_fresh_recovery_codes');
        $this->assertCount(8, $freshCodes);

        // Logout & Login -> must redirect to /login/mfa without setting active_user_id
        \Illuminate\Support\Facades\Cache::flush();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->post('/login', [
            'login' => $accUser->username ?: $accUser->email,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('login.mfa'));
        $this->assertNull(session('active_user_id'));

        // Verify with real 6-digit TOTP code -> logs in!
        $this->get('/login/mfa')->assertOk();
        $mfaCode = \App\Services\Security\TotpService::getCode($pendingSecret, time());
        $this->post('/login/mfa', ['otp' => $mfaCode])
            ->assertRedirect(route('erp.dashboard'));
        $this->assertEquals($accUser->id, session('active_user_id'));

        // Logout & Login with Emergency Recovery Code -> works ONCE, fails on reuse!
        \Illuminate\Support\Facades\Cache::flush();
        $this->post('/logout');
        $this->post('/login', [
            'login' => $accUser->username ?: $accUser->email,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('login.mfa'));
        $rc = $freshCodes[0];
        $this->post('/login/mfa', ['otp' => $rc])->assertRedirect(route('erp.dashboard'));
        $this->assertEquals($accUser->id, session('active_user_id'));

        \Illuminate\Support\Facades\Cache::flush();
        $this->post('/logout');
        $this->post('/login', [
            'login' => $accUser->username ?: $accUser->email,
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('login.mfa'));
        $this->post('/login/mfa', ['otp' => $rc])->assertRedirect(); // Reuse rejected!
        $this->assertNull(session('active_user_id'));

        // Admin 1-click Reset 2FA for locked-out user
        $this->asRole('admin');
        $this->post("/admin/users/{$accUser->id}/reset-2fa")->assertRedirect(route('erp.admin'));
        $this->assertFalse((bool) DB::table('users')->where('id', $accUser->id)->value('mfa_enabled'));

        // 3. JoFotara Live Endpoint Resolution + Settings Save + Safe Test Connection
        $jf = app(\App\Services\JoFotaraService::class);
        $tenant = DB::table('tenants')->where('id', 1)->first();
        $this->assertEquals('https://backend.jofotara.gov.jo/core/invoices/', $jf->resolveEndpoint($tenant));

        $this->post('/jofotara/settings', [
            'jofotara_environment' => 'production',
            'jofotara_activity_no' => '1',
            'jofotara_endpoint' => 'https://backend.jofotara.gov.jo/core/invoices/',
            'jofotara_client_id' => '',
            'jofotara_secret_key' => '',
        ])->assertRedirect(route('erp.jofotara.hub'));
        $this->assertEquals('https://backend.jofotara.gov.jo/core/invoices/', DB::table('tenants')->where('id', 1)->value('jofotara_endpoint'));

        // Test connection without credentials cleanly warns without crashing
        $this->post('/jofotara/test-connection')->assertRedirect(route('erp.jofotara.hub'))->assertSessionHas('error');

        // 4. Backup Download returns 200 OK
        $this->get('/admin/backup-download')->assertOk();
    }

    public function test_v12_0_saas_signup_approval_module_isolation_user_controls_and_portable_backup(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Mail::fake();

        // 1. Public /register page renders 6 modules and accepts new company sign-up (HR-only package)
        $this->get('/register')->assertOk()->assertSee('إنشاء حساب شركة جديد');

        $unique = 'noor_' . time();
        $regRes = $this->post('/register', [
            'company_name' => 'شركة النور للتجارة والموارد',
            'tax_number' => '9988776655',
            'currency' => 'JOD',
            'name' => 'سارة الخطيب',
            'username' => $unique,
            'email' => $unique . '@example.com',
            'phone' => '0791234567',
            'password' => 'ClientPass123!',
            'password_confirmation' => 'ClientPass123!',
            'modules' => ['hr'],
        ]);
        $regRes->assertRedirect(route('login'))->assertSessionHas('success');

        $newUser = DB::table('users')->where('username', $unique)->first();
        $this->assertNotNull($newUser);
        $this->assertEquals('pending', $newUser->approval_status);
        $this->assertEquals(0, (int) $newUser->is_active);
        $newTenantId = (int) $newUser->tenant_id;
        $this->assertGreaterThan(1, $newTenantId);

        // 2. Pending user CANNOT log in before Platform Admin approves
        $this->post('/login', [
            'login' => $unique,
            'password' => 'ClientPass123!',
        ])->assertRedirect();
        $this->assertNull(session('active_user_id'));

        // 3. Platform Super Admin opens /platform/approvals and approves the company
        $this->asRole('admin');
        $this->get('/platform/approvals')
            ->assertOk()
            ->assertSee('شركة النور للتجارة والموارد')
            ->assertSee($unique);

        $this->post("/platform/tenants/{$newTenantId}/approve", [
            'modules' => ['hr'],
        ])->assertRedirect(route('erp.platform.approvals'))->assertSessionHas('success');

        // Verify clean auto-provisioning for the new company (COA, roles, fiscal year)
        $this->assertGreaterThanOrEqual(20, DB::table('accounts')->where('tenant_id', $newTenantId)->count());
        $this->assertGreaterThanOrEqual(5, DB::table('roles')->where('tenant_id', $newTenantId)->count());
        $this->assertEquals('approved', DB::table('tenants')->where('id', $newTenantId)->value('approval_status'));
        $this->assertEquals(1, (int) DB::table('users')->where('id', $newUser->id)->value('is_active'));

        // 4. Approved HR-only company owner logs in
        \Illuminate\Support\Facades\Cache::flush();
        $this->post('/logout');
        $this->post('/login', [
            'login' => $unique,
            'password' => 'ClientPass123!',
        ])->assertRedirect(route('erp.dashboard'));
        $this->assertEquals($newUser->id, session('active_user_id'));
        $this->assertEquals($newTenantId, session('active_tenant_id'));

        // Module enforcement: HR allowed (200), Hotels/POS/Accounting/Inventory locked (403)
        $this->get('/hr')->assertOk();
        $this->get('/hr/leaves')->assertOk();
        $this->get('/hotels')->assertStatus(403)->assertSee('هذا القسم غير مشمول في باقتك الحالية');
        $this->get('/pos')->assertStatus(403);
        $this->get('/accounts')->assertStatus(403);
        $this->get('/products')->assertStatus(403);

        // Platform Approvals console is STRICTLY blocked for client admins (403)
        $this->get('/platform/approvals')->assertStatus(403);

        // Company Admin page shows ONLY Tenant 2's users (never leaks Tenant 1 users)
        $adminResp = $this->get('/admin')->assertOk()->assertSee('سارة الخطيب');
        $t1User = DB::table('users')->where('tenant_id', 1)->first();
        if ($t1User) {
            $adminResp->assertDontSee($t1User->email);
        }

        // 5. Tenant-Isolated Portable Backup Export & 1-Click Cross-Laptop Restore
        $t1EmployeeCountBefore = DB::table('employees')->where('tenant_id', 1)->count();
        DB::table('employees')->insert([
            'tenant_id' => $newTenantId,
            'emp_code' => 'EMP-T2-ISO',
            'name' => 'موظف خاص بشركة النور فقط',
            'job_title' => 'منسق موارد بشرية',
            'basic_salary' => 650,
            'allowances' => 50,
            'deductions' => 0,
            'net_salary' => 700,
            'hire_date' => now()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/company/backup')->assertOk()->assertSee('تصدير واستيراد بيانات شركتك');
        $exportRes = $this->get('/company/backup/export')->assertOk();
        $rawJson = $exportRes->getContent();
        $decoded = json_decode($rawJson, true);
        $this->assertIsArray($decoded);
        $this->assertEquals('watheeq_tenant_backup_v1', $decoded['format'] ?? null);
        $this->assertNotEmpty($decoded['sha256'] ?? null);

        // Strict isolation: JSON contains Tenant 2's employee and ZERO Tenant 1 records
        $this->assertStringContainsString('EMP-T2-ISO', $rawJson);
        $this->assertStringContainsString('موظف خاص بشركة النور فقط', $rawJson);
        $t1FirstProduct = DB::table('products')->where('tenant_id', 1)->value('name');
        if ($t1FirstProduct) {
            $this->assertStringNotContainsString($t1FirstProduct, $rawJson);
        }

        // Wipe Tenant 2's employees (simulating fresh laptop/server), then 1-Click Restore!
        DB::table('employees')->where('tenant_id', $newTenantId)->delete();
        $this->assertEquals(0, DB::table('employees')->where('tenant_id', $newTenantId)->count());

        $upload = \Illuminate\Http\UploadedFile::fake()->createWithContent('backup.watheeq.json', $rawJson);
        $this->post('/company/backup/restore', ['backup_file' => $upload])
            ->assertRedirect(route('erp.company.backup'))
            ->assertSessionHas('success');

        // Restored cleanly & Tenant 1 completely untouched!
        $this->assertTrue(DB::table('employees')->where('tenant_id', $newTenantId)->where('emp_code', 'EMP-T2-ISO')->exists());
        $this->assertEquals($t1EmployeeCountBefore, DB::table('employees')->where('tenant_id', 1)->count());

        // Tampered backup rejected by SHA-256 verification
        $tampered = str_replace('EMP-T2-ISO', 'EMP-HACKED', $rawJson);
        $badUpload = \Illuminate\Http\UploadedFile::fake()->createWithContent('tampered.watheeq.json', $tampered);
        $this->post('/company/backup/restore', ['backup_file' => $badUpload])
            ->assertRedirect()
            ->assertSessionHas('error');

        // 6. Platform Super Admin Global User Controls: Deactivate, Activate, Reset Password, Delete
        $this->asRole('admin');

        // إلغاء التفعيل
        $this->post("/platform/users/{$newUser->id}/toggle-active")->assertRedirect(route('erp.platform.approvals'));
        $this->assertEquals(0, (int) DB::table('users')->where('id', $newUser->id)->value('is_active'));

        // Suspended user cannot log in
        \Illuminate\Support\Facades\Cache::flush();
        $this->post('/logout');
        $this->post('/login', [
            'login' => $unique,
            'password' => 'ClientPass123!',
        ])->assertRedirect();
        $this->assertNull(session('active_user_id'));

        // Reactivate + Reset Password + Delete as Platform Admin
        $this->asRole('admin');
        $this->post("/platform/users/{$newUser->id}/toggle-active")->assertRedirect(route('erp.platform.approvals'));
        $this->assertEquals(1, (int) DB::table('users')->where('id', $newUser->id)->value('is_active'));

        // إعادة تعيين كلمة المرور
        $this->post("/platform/users/{$newUser->id}/reset-password", [
            'password' => 'ResetPass2026!',
        ])->assertRedirect(route('erp.platform.approvals'))->assertSessionHas('success');
        $updatedHash = DB::table('users')->where('id', $newUser->id)->value('password');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('ResetPass2026!', $updatedHash));

        // حذف الحساب
        $this->delete("/platform/users/{$newUser->id}")->assertRedirect(route('erp.platform.approvals'))->assertSessionHas('success');
        $this->assertNull(DB::table('users')->where('id', $newUser->id)->first());
    }
}
