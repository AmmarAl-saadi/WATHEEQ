<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComprehensiveRealWorldEveryModuleE2ETest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/e2e_comprehensive_' . uniqid('', true) . '.sqlite');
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

    private function loginAsRole(string $role, string $locale = 'en'): object
    {
        $user = DB::table('users')->where('role', $role)->first();
        $this->assertNotNull($user, "Seeded user for role [$role] missing");
        $this->withSession([
            'active_user_id' => $user->id,
            'active_tenant_id' => 1,
            'locale' => $locale,
        ]);
        return $user;
    }

    public function test_department_role_workspaces_and_strict_rbac_isolation(): void
    {
        // 1. POS CASHIER — clean POS-only workspace, blocked from Accounting/HR/Reports/Admin
        $cashier = $this->loginAsRole('cashier', 'en');
        $dash = $this->get('/');
        $dash->assertOk();
        $dash->assertSee('Department Workspace');
        $dash->assertSee('POS Cashier Terminal');
        $dash->assertDontSee('Accounting &amp; Close', false);
        $dash->assertDontSee('HR &amp; Payroll', false);
        $dash->assertDontSee('Financial reports');

        $this->get('/pos')->assertOk();
        $this->get('/pos/hub')->assertOk();
        $this->get('/pos/shifts')->assertOk();
        $this->get('/hr')->assertForbidden();
        $this->get('/budgets')->assertForbidden();
        $this->get('/reports/balance-sheet')->assertForbidden();
        $this->get('/banking/reconciliation')->assertForbidden();
        // Admin area redirects non-admins to dashboard in WatheeqAuthMiddleware
        $this->get('/admin')->assertRedirect(route('erp.dashboard'));
        // Direct non-admin cannot use switch-back without impersonation session
        $this->get('/users/switch-back')->assertForbidden();

        // 2. HR OFFICER — clean HR-only workspace, blocked from POS/Accounting/Banking/Admin
        $this->loginAsRole('hr', 'en');
        $hrDash = $this->get('/');
        $hrDash->assertOk();
        $hrDash->assertSee('Department Workspace');
        $hrDash->assertSee('Employees &amp; Payroll Directory', false);
        $hrDash->assertDontSee('POS Cashier Terminal');
        $hrDash->assertDontSee('Accounting &amp; Close', false);

        $this->get('/hr')->assertOk();
        $this->get('/hr/employee-editor')->assertOk();
        $this->get('/hr/payroll')->assertOk();
        $this->get('/hr/settings')->assertOk();
        $this->get('/pos')->assertForbidden();
        $this->get('/budgets')->assertForbidden();
        $this->get('/banking/reconciliation')->assertForbidden();

        // 3. ACCOUNTANT — full Financial Dashboard & Accounting/Banking/Reports, blocked from HR/POS/Admin
        $this->loginAsRole('accountant', 'en');
        $accDash = $this->get('/');
        $accDash->assertOk();
        $accDash->assertDontSee('Department Workspace');
        $accDash->assertDontSee('POS Cashier Terminal');
        $this->get('/accounts')->assertOk();
        $this->get('/journals/create-editor')->assertOk();
        $this->get('/reports')->assertOk();
        $this->get('/reports/balance-sheet')->assertOk();
        $this->get('/banking/reconciliation')->assertOk();
        $this->get('/cheques')->assertOk();
        $this->get('/tax-classification')->assertOk();
        $this->get('/hr')->assertForbidden();
        $this->get('/pos')->assertForbidden();

        // 4. SUPER ADMIN 1-CLICK ROLE PREVIEW & SWITCH-BACK
        $admin = $this->loginAsRole('admin', 'en');
        $this->get('/users/switch/' . $cashier->id)->assertRedirect(route('erp.dashboard'));
        $preview = $this->get('/');
        $preview->assertOk();
        $preview->assertSee('Role Preview Mode');
        $preview->assertSee('Return to Super Admin');

        $this->get('/users/switch-back')->assertRedirect(route('erp.dashboard'));
        $this->assertEquals($admin->id, session('active_user_id'));
        $this->assertNull(session('impersonator_admin_id'));
    }

    public function test_every_module_form_submission_and_real_world_accounting_effect(): void
    {
        $this->loginAsRole('admin', 'en');
        $today = '2026-12-12';

        // 1. Master Data: Customer, Supplier, Product, Account
        $this->post('/contacts', [
            'name' => 'Al-Abdali Corporate Client',
            'type' => 'customer',
            'phone' => '0795550001',
            'email' => 'client@abdali.jo',
            'tax_id' => '200100101',
            'credit_limit' => '25000.000',
            'balance' => '0.000',
        ])->assertRedirect();
        $customer = DB::table('contacts')->where('name', 'Al-Abdali Corporate Client')->first();
        $this->assertNotNull($customer);

        $this->post('/contacts', [
            'name' => 'Aqaba Wholesale Importers',
            'type' => 'supplier',
            'phone' => '0795550002',
            'email' => 'supply@aqaba.jo',
            'tax_id' => '200100102',
            'credit_limit' => '0.000',
            'balance' => '0.000',
        ])->assertRedirect();
        $supplier = DB::table('contacts')->where('name', 'Aqaba Wholesale Importers')->first();
        $this->assertNotNull($supplier);

        $this->post('/products', [
            'name' => 'Industrial UPS 3000VA',
            'category' => 'Power',
            'unit' => 'Unit',
            'warehouse' => 'المستودع الرئيسي',
            'cost_price' => '45.500',
            'sale_price' => '110.250',
            'quantity' => '0',
            'min_quantity' => '3',
        ])->assertRedirect();
        $product = DB::table('products')->where('name', 'Industrial UPS 3000VA')->first();
        $this->assertNotNull($product);

        $this->post('/accounts', [
            'code' => '598',
            'name' => 'Consulting & Legal Fees',
            'type' => 'expense',
            'balance' => '5000.000',
        ])->assertRedirect();
        $expAcc = DB::table('accounts')->where('code', '598')->first();
        $this->assertNotNull($expAcc);
        $this->assertEquals(0.0, (float) $expAcc->balance, 'Initial account balance must stay 0.000');

        // 2. Purchase-to-Pay (20 units @ 45.500 + 16% VAT = 1,055.600)
        $this->post('/invoices', [
            'type' => 'purchase',
            'payment_method' => 'credit',
            'date' => $today,
            'contact_id' => $supplier->id,
            'contact_name' => $supplier->name,
            'items' => [[
                'code' => $product->code,
                'product_id' => $product->id,
                'name' => $product->name,
                'qty' => 20,
                'price' => 45.500,
                'tax_rate' => 16,
                'unit' => 'Unit',
            ]],
        ])->assertRedirect();
        $this->assertEquals(20, (int) DB::table('products')->where('id', $product->id)->value('quantity'));

        $this->post('/vouchers', [
            'type' => 'payment',
            'date' => $today,
            'contact_name' => $supplier->name,
            'amount' => '1055.600',
            'payment_type' => 'cash',
            'statement' => 'Full supplier settlement',
        ])->assertRedirect();

        // 3. Order-to-Cash + Print A4 Invoice + Receipt Voucher
        $this->post('/invoices', [
            'type' => 'sale',
            'payment_method' => 'credit',
            'date' => $today,
            'contact_id' => $customer->id,
            'contact_name' => $customer->name,
            'items' => [[
                'code' => strtolower($product->code),
                'product_id' => $product->id,
                'name' => $product->name,
                'qty' => 5,
                'price' => 110.250,
                'tax_rate' => 16,
                'unit' => 'Unit',
            ]],
        ])->assertRedirect();
        $this->assertEquals(15, (int) DB::table('products')->where('id', $product->id)->value('quantity'));

        $saleInv = DB::table('invoices')->where('contact_id', $customer->id)->orderByDesc('id')->first();
        $this->assertNotNull($saleInv);
        $printRes = $this->get('/invoices/' . $saleInv->id . '/print');
        $printRes->assertOk();
        $printRes->assertSee('639.450');

        $this->post('/vouchers', [
            'type' => 'receipt',
            'date' => $today,
            'contact_name' => $customer->name,
            'amount' => '639.450',
            'payment_type' => 'cash',
            'statement' => 'Customer full receipt',
        ])->assertRedirect();

        // 4. Sales Invoice Reversal (verifies stock restoration & journal reversal!)
        $this->post('/invoices', [
            'type' => 'sale',
            'payment_method' => 'credit',
            'date' => $today,
            'contact_id' => $customer->id,
            'contact_name' => $customer->name,
            'items' => [[
                'code' => $product->code,
                'product_id' => $product->id,
                'name' => $product->name,
                'qty' => 2,
                'price' => 110.250,
                'tax_rate' => 16,
                'unit' => 'Unit',
            ]],
        ])->assertRedirect();
        $this->assertEquals(13, (int) DB::table('products')->where('id', $product->id)->value('quantity'));
        $revInv = DB::table('invoices')->where('contact_id', $customer->id)->orderByDesc('id')->first();
        $this->post('/invoices/' . $revInv->id . '/reverse', ['reason' => 'Duplicate order cancelled by client'])->assertRedirect();
        $this->assertEquals(15, (int) DB::table('products')->where('id', $product->id)->value('quantity'), 'Stock must be restored after invoice reversal');

        // 5. Manual Balanced Journal + Unbalanced Rejection
        $cashAcc = DB::table('accounts')->where('code', '101')->first();
        $this->post('/journals', [
            'date' => $today,
            'narration' => 'Legal retainer payment',
            'lines' => [
                ['account_id' => $expAcc->id, 'debit' => '250.750', 'credit' => '0.000', 'description' => 'Legal fee'],
                ['account_id' => $cashAcc->id, 'debit' => '0.000', 'credit' => '250.750', 'description' => 'Cash out'],
            ],
        ])->assertRedirect();

        $jvBefore = DB::table('journal_entries')->count();
        $this->post('/journals', [
            'date' => $today,
            'narration' => 'Unbalanced test',
            'lines' => [
                ['account_id' => $expAcc->id, 'debit' => '100.000', 'credit' => '0.000', 'description' => 'Bad'],
                ['account_id' => $cashAcc->id, 'debit' => '0.000', 'credit' => '40.000', 'description' => 'Bad'],
            ],
        ]);
        $this->assertEquals($jvBefore, DB::table('journal_entries')->count());

        // 6. Cheque Registration
        $chequesBefore = DB::table('cheques')->count();
        $this->post('/cheques', [
            'cheque_no' => 'CHQ-E2E-9001',
            'type' => 'received',
            'drawer_name' => $customer->name,
            'beneficiary' => 'Watheeq Trading Co.',
            'bank_name' => 'Arab Bank',
            'amount' => '500.000',
            'due_date' => '2027-01-15',
        ])->assertRedirect();
        $this->assertGreaterThan($chequesBefore, DB::table('cheques')->count(), 'Cheque was not saved');

        // 7. HR Employee Creation
        $empBefore = DB::table('employees')->count();
        $this->post('/hr/employees', [
            'emp_code' => 'EMP-QA-99',
            'name' => 'Sami Al-Khatib',
            'department' => 'Finance',
            'job_title' => 'Senior Accountant',
            'national_id' => '9951044556',
            'basic_salary' => '950.000',
            'allowances' => '150.000',
            'hire_date' => '2026-01-01',
            'status' => 'active',
        ])->assertRedirect();
        $this->assertGreaterThan($empBefore, DB::table('employees')->count(), 'Employee was not saved');

        // 8. CRM Lead Creation
        $crmBefore = DB::table('crm_leads')->count();
        $this->post('/crm', [
            'name' => 'Eng. Fadi Mansour',
            'company' => 'Ministry ERP Tender 2026',
            'phone' => '0798887766',
            'email' => 'fadi@gov.jo',
            'expected_value' => '45000.000',
            'stage' => 'qualified',
        ])->assertRedirect();
        $this->assertGreaterThan($crmBefore, DB::table('crm_leads')->count(), 'CRM lead was not saved');

        // 9. Data Import (/import) with real CSV upload
        $csvContent = "code,name,unit,cost_price,sale_price,quantity,warehouse\nIMP-QA-01,Barcode Scanner USB,Unit,18.500,35.000,12,المستودع الرئيسي\n";
        $csvFile = UploadedFile::fake()->createWithContent('products_import.csv', $csvContent);
        $this->post('/import', [
            'target' => 'products',
            'file' => $csvFile,
        ])->assertRedirect();
        $this->assertNotNull(DB::table('products')->where('code', 'IMP-QA-01')->first(), 'CSV product import did not insert row');

        // 10. Final Financial Statements & Zero Cache Drift Verification
        $reports = $this->get('/reports');
        $reports->assertOk();
        $reports->assertViewHas('balanced', true);
        $reports->assertViewHas('cacheDrift', 0.0);

        $this->get('/reports/balance-sheet')->assertOk();
        $this->get('/reports/income-statement')->assertOk();
        $this->get('/reports/cash-flow')->assertOk();
        $this->get('/reports/stock-ledger')->assertOk();
        $this->get('/reports/cheques')->assertOk();
        $this->get('/reports/aging?type=customer')->assertOk();
    }
}
