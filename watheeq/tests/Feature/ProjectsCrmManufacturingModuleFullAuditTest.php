<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exhaustive Section-by-Section Senior QA Audit of Module #6:
 * PROJECTS, CRM, COMMERCIAL CYCLE, CUSTOMER PORTAL, FIELD SERVICE & MANUFACTURING.
 */
class ProjectsCrmManufacturingModuleFullAuditTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/projects_full_audit_' . uniqid() . '.sqlite');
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

    public function test_module6_projects_only_company_full_lifecycle_and_gl_integration(): void
    {
        // Provision Tenant #2 subscribed ONLY to ['projects']
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'شركة البناء والمقاولات QA',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['projects']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $t2UserId = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'مدير المشاريع والعمليات',
            'username' => 'prjonly_' . time(),
            'email' => 'prjonly_' . time() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير المشاريع',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(\App\Services\Platform\TenantProvisioningService::class)->provisionCleanCompany($t2Id, $t2UserId);

        // Seed 1 customer & 1 finished product for Tenant #2
        $custId = DB::table('contacts')->insertGetId([
            'tenant_id' => $t2Id,
            'code' => 'CUST-P2-1',
            'name' => 'أمانة عمان الكبرى',
            'type' => 'customer',
            'phone' => '065001122',
            'balance' => 0,
            'credit_limit' => 50000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $fgProdId = DB::table('products')->insertGetId([
            'tenant_id' => $t2Id,
            'code' => 'FG-BLOCK-01',
            'barcode' => '6257770001112',
            'name' => 'طوب إسمنتي معزول',
            'category' => 'مواد بناء',
            'unit' => 'حبة',
            'warehouse' => 'المستودع الرئيسي',
            'cost_price' => 0.500,
            'sale_price' => 0.900,
            'quantity' => 100,
            'min_quantity' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Act strictly as Projects-only Tenant #2
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar']);

        // 1. All Module #6 screens return 200 OK; non-Projects modules return 403!
        foreach (['/projects', '/crm', '/crm/pipeline', '/commercial', '/customer-portal', '/field-service', '/manufacturing', '/manufacturing/bom', '/operations'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/hr')->assertStatus(403);
        $this->get('/hotels')->assertStatus(403);
        $this->get('/pos')->assertStatus(403);

        // 2. Projects + Auto-Code + Project Cost GL Posting
        $this->post('/projects', [
            'name' => 'مشروع صيانة جسر عبدون',
            'customer_id' => $custId,
            'contract_value' => 25000.000,
            'expected_cost' => 18000.000,
            'retention_rate' => 10,
        ])->assertRedirect(route('erp.projects'));
        $proj = DB::table('projects')->where('tenant_id', $t2Id)->orderByDesc('id')->first();
        $this->assertNotNull($proj);
        $this->assertNotEmpty($proj->code);

        $je0 = DB::table('journal_entries')->where('tenant_id', $t2Id)->count();
        $this->post("/projects/{$proj->id}/costs", [
            'cost_type' => 'material',
            'amount' => 1500.000,
            'cost_date' => date('Y-m-d'),
            'payment_method' => 'cash',
            'paid_to' => 'مورد إسمنت',
            'description' => 'مواد بناء دفعة 1',
        ])->assertRedirect(route('erp.projects'));
        $this->assertEquals($je0 + 1, DB::table('journal_entries')->where('tenant_id', $t2Id)->count());
        $this->assertEquals(1500.0, round((float) DB::table('projects')->where('id', $proj->id)->value('actual_cost'), 3));

        // 3. CRM Leads & Sales Pipeline
        $this->post('/crm', [
            'name' => 'مهندس خالد الرواشدة',
            'company' => 'شركة الإعمار',
            'stage' => 'proposal',
            'expected_value' => 12000.000,
        ])->assertRedirect(route('erp.crm.index'));
        $this->assertTrue(DB::table('crm_leads')->where('tenant_id', $t2Id)->where('name', 'مهندس خالد الرواشدة')->exists());

        // 4. Field Service Ticket -> Complete posts balanced Revenue GL (idempotent!)
        $this->post('/field-service', [
            'customer_name' => 'أمانة عمان الكبرى',
            'technician_name' => 'فني صيانة أول',
            'service_type' => 'صيانة أنظمة إنارة',
            'service_fee' => 320.000,
        ])->assertRedirect();
        $fsoId = (int) DB::table('field_service_orders')->where('tenant_id', $t2Id)->orderByDesc('id')->value('id');
        $jeBeforeFso = DB::table('journal_entries')->where('tenant_id', $t2Id)->count();
        $this->post("/field-service/{$fsoId}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertEquals('completed', DB::table('field_service_orders')->where('id', $fsoId)->value('status'));
        $this->assertEquals($jeBeforeFso + 1, DB::table('journal_entries')->where('tenant_id', $t2Id)->count());
        // Calling completed again must NOT duplicate GL (idempotent posting_key!)
        $this->post("/field-service/{$fsoId}/status", ['status' => 'completed'])->assertRedirect();
        $this->assertEquals($jeBeforeFso + 1, DB::table('journal_entries')->where('tenant_id', $t2Id)->count());

        // 5. Manufacturing Voucher -> receives finished goods (+50 -> 150) & posts balanced GL!
        $jeBeforeMfg = DB::table('journal_entries')->where('tenant_id', $t2Id)->count();
        $this->post('/manufacturing', [
            'voucher_no' => 'MFG-T2-001',
            'voucher_date' => date('Y-m-d'),
            'target_warehouse' => 'المستودع الرئيسي',
            'output_product_name' => 'طوب إسمنتي معزول',
            'output_quantity' => 50,
            'output_unit' => 'حبة',
            'unit_cost' => 0.500,
            'total_cost' => 25.000,
        ])->assertRedirect(route('erp.manufacturing'));
        $this->assertEquals(150.0, (float) DB::table('products')->where('id', $fgProdId)->value('quantity'));
        $this->assertEquals($jeBeforeMfg + 1, DB::table('journal_entries')->where('tenant_id', $t2Id)->count());

        // 6. Manufacturing BOM -> posts balanced GL!
        $jeBeforeBom = DB::table('journal_entries')->where('tenant_id', $t2Id)->count();
        $this->post('/manufacturing/bom', [
            'bom_code' => 'BOM-T2-01',
            'product_name' => 'طوب إسمنتي معزول',
            'quantity_produced' => 200,
            'material_cost' => 80.000,
            'labor_cost' => 20.000,
        ])->assertRedirect(route('erp.manufacturing.bom'));
        $this->assertEquals($jeBeforeBom + 1, DB::table('journal_entries')->where('tenant_id', $t2Id)->count());

        // 7. Tenant #2 Ledger Balanced to 0.000
        $tot = DB::table('journal_entry_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.tenant_id', $t2Id)
            ->selectRaw('ROUND(COALESCE(SUM(jl.debit),0),3) as d, ROUND(COALESCE(SUM(jl.credit),0),3) as c')
            ->first();
        $this->assertEquals((float) $tot->d, (float) $tot->c);
    }
}
