<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Module6ProjectsRemediationTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/m6_projects_' . uniqid('', true) . '.sqlite');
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

    private function createSecondaryTenantAdmin(): array
    {
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'Tenant Two Construction',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['projects']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $u2Id = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'Tenant 2 Admin',
            'username' => 't2_admin_' . uniqid(),
            'email' => 't2_' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$t2Id, $u2Id];
    }

    public function test_projects_boq_crud_variance_and_ltr_rendering(): void
    {
        $projectId = DB::table('projects')->insertGetId([
            'tenant_id' => 1,
            'code' => 'PRJ-BOQ-100',
            'name' => 'BOQ Test Tower',
            'contract_value' => 50000.000,
            'expected_cost' => 30000.000,
            'actual_cost' => 500.250,
            'retention_rate' => 10.00,
            'retention_amount' => 5000.000,
            'status' => 'in_progress',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->post(route('erp.projects.boq.store', ['id' => $projectId]), [
                'item_code' => 'BOQ-E01',
                'description' => 'Structural Concrete Supply',
                'unit' => 'm3',
                'quantity' => 12.5,
                'estimated_unit_cost' => 80.125,
                'selling_unit_price' => 110.250,
                'progress_percentage' => 40,
            ])
            ->assertRedirect(route('erp.projects'));

        $boqItem = DB::table('project_boq_items')->where('project_id', $projectId)->first();
        $this->assertNotNull($boqItem);
        $this->assertSame('BOQ-E01', $boqItem->item_code);
        $this->assertEquals(1001.563, round((float) $boqItem->total_estimated_cost, 3));
        $this->assertEquals(1378.125, round((float) $boqItem->total_selling_price, 3));
        if (Schema::hasColumn('project_boq_items', 'tenant_id')) {
            $this->assertSame(1, (int) $boqItem->tenant_id);
        }

        // Verify EN (LTR) page renders BOQ data without hardcoded RTL style or alert() stub
        $page = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get(route('erp.projects'))
            ->assertOk();

        $html = $page->getContent();
        $this->assertStringNotContainsString('style="direction: rtl; text-align: right;"', $html);
        $this->assertStringContainsString('Structural Concrete Supply', $html);
        $this->assertStringContainsString(route('erp.projects.print', ['id' => $projectId]), $html);
        $this->assertStringContainsString('501.313', $html); // 1001.563 - 500.250 variance
    }

    public function test_a4_print_templates_for_project_field_service_bom_and_operations(): void
    {
        $projectId = DB::table('projects')->insertGetId([
            'tenant_id' => 1,
            'code' => 'PRJ-PRT-200',
            'name' => 'Printable Project Alpha',
            'contract_value' => 15000.000,
            'expected_cost' => 10000.000,
            'actual_cost' => 1200.500,
            'status' => 'in_progress',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('project_boq_items')->insert([
            'tenant_id' => 1,
            'project_id' => $projectId,
            'item_code' => 'BOQ-P1',
            'description' => 'Cabling Works',
            'unit' => 'm',
            'quantity' => 100.000,
            'estimated_unit_cost' => 12.500,
            'selling_unit_price' => 18.000,
            'total_estimated_cost' => 1250.000,
            'total_selling_price' => 1800.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fsoId = DB::table('field_service_orders')->insertGetId([
            'tenant_id' => 1,
            'order_no' => 'FSO-PRT-01',
            'customer_name' => 'Amman Logistics Co',
            'technician_name' => 'Tariq Mansour',
            'service_type' => 'maintenance',
            'scheduled_date' => '2026-12-18',
            'service_fee' => 95.375,
            'status' => 'scheduled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bomId = DB::table('manufacturing_boms')->insertGetId([
            'tenant_id' => 1,
            'bom_code' => 'BOM-PRT-01',
            'product_name' => 'Control Panel V2',
            'quantity_produced' => 4.000,
            'material_cost' => 300.000,
            'labor_cost' => 100.500,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $session = ['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'];

        $prjHtml = $this->withSession($session)->get(route('erp.projects.print', ['id' => $projectId]))->assertOk()->getContent();
        $this->assertStringContainsString('Printable Project Alpha', $prjHtml);
        $this->assertStringContainsString('Cabling Works', $prjHtml);
        $this->assertStringContainsString('1,250.000', $prjHtml);
        $this->assertStringContainsString('watheeqPrint', $prjHtml);
        $this->assertStringNotContainsString('api.qrserver.com', $prjHtml);

        $fsoHtml = $this->withSession($session)->get(route('erp.field_service.print', ['id' => $fsoId]))->assertOk()->getContent();
        $this->assertStringContainsString('FSO-PRT-01', $fsoHtml);
        $this->assertStringContainsString('Amman Logistics Co', $fsoHtml);
        $this->assertStringContainsString('95.375', $fsoHtml);
        $this->assertStringContainsString('watheeqPrint', $fsoHtml);
        $this->assertStringNotContainsString('api.qrserver.com', $fsoHtml);

        $bomHtml = $this->withSession($session)->get(route('erp.manufacturing.bom.print', ['id' => $bomId]))->assertOk()->getContent();
        $this->assertStringContainsString('BOM-PRT-01', $bomHtml);
        $this->assertStringContainsString('Control Panel V2', $bomHtml);
        $this->assertStringContainsString('400.500', $bomHtml);
        $this->assertStringContainsString('100.125', $bomHtml); // 400.500 / 4
        $this->assertStringContainsString('watheeqPrint', $bomHtml);
        $this->assertStringNotContainsString('api.qrserver.com', $bomHtml);

        // Operations page includes A4 Work Order print targets
        $opsHtml = $this->withSession($session)->get(route('erp.operations'))->assertOk()->getContent();
        $this->assertStringContainsString('printableSingleWorkOrderA4', $opsHtml);
    }

    public function test_tenant_isolation_returns_404_across_tenants(): void
    {
        $projectId = DB::table('projects')->insertGetId([
            'tenant_id' => 1,
            'code' => 'PRJ-T1-ISO',
            'name' => 'Tenant 1 Secret Project',
            'contract_value' => 1000.000,
            'expected_cost' => 800.000,
            'status' => 'in_progress',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fsoId = DB::table('field_service_orders')->insertGetId([
            'tenant_id' => 1,
            'order_no' => 'FSO-T1-ISO',
            'customer_name' => 'T1 Client',
            'service_type' => 'repair',
            'service_fee' => 50.000,
            'status' => 'scheduled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bomId = DB::table('manufacturing_boms')->insertGetId([
            'tenant_id' => 1,
            'bom_code' => 'BOM-T1-ISO',
            'product_name' => 'T1 Secret Assembly',
            'quantity_produced' => 1.000,
            'material_cost' => 10.000,
            'labor_cost' => 5.000,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        [$t2Id, $u2Id] = $this->createSecondaryTenantAdmin();
        $t2Session = ['active_user_id' => $u2Id, 'active_tenant_id' => $t2Id, 'locale' => 'ar'];

        $this->withSession($t2Session)
            ->post(route('erp.projects.boq.store', ['id' => $projectId]), [
                'description' => 'Cross Tenant Inject',
                'quantity' => 1,
                'estimated_unit_cost' => 10,
            ])
            ->assertStatus(404);

        $this->assertDatabaseMissing('project_boq_items', ['description' => 'Cross Tenant Inject']);

        $this->withSession($t2Session)->get(route('erp.projects.print', ['id' => $projectId]))->assertStatus(404);
        $this->withSession($t2Session)->get(route('erp.field_service.print', ['id' => $fsoId]))->assertStatus(404);
        $this->withSession($t2Session)->get(route('erp.manufacturing.bom.print', ['id' => $bomId]))->assertStatus(404);
    }

    public function test_commercial_empty_quotation_guard_and_manufacturing_zero_default(): void
    {
        // Clear tenant 1 quotations to simulate empty state
        DB::table('quotation_versions')->delete();
        DB::table('quotations')->where('tenant_id', 1)->delete();

        $commHtml = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get(route('erp.sales.commercial'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('/commercial/quotations//versions', $commHtml);
        $this->assertStringContainsString('id="versionSubmitBtn"', $commHtml);
        $this->assertStringContainsString('disabled', $commHtml);

        // Manufacturing voucher must not prefill hardcoded 125.000 or dead toolbar buttons
        $mfgHtml = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get(route('erp.manufacturing'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('125.000', $mfgHtml);
        $this->assertStringNotContainsString('|&lt;&lt;', $mfgHtml);
        $this->assertStringNotContainsString('&gt;&gt;|', $mfgHtml);
    }
}
