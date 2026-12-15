<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exhaustive Section-by-Section Senior QA Audit of Module #3: POS & RESTAURANTS.
 */
class PosModuleFullAuditTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/pos_full_audit_' . uniqid() . '.sqlite');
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

    public function test_module3_pos_only_company_complete_lifecycle_checkout_shifts_tables_options_reports(): void
    {
        // Create a brand-new Tenant #2 subscribed ONLY to ['pos'] (ZERO contacts initially!)
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'مطعم ومقهى الشام POS QA',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['pos']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $t2UserId = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'كاشير مطعم الشام',
            'username' => 'posonly_' . time(),
            'email' => 'posonly_' . time() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير نقاط البيع',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(\App\Services\Platform\TenantProvisioningService::class)->provisionCleanCompany($t2Id, $t2UserId);

        // Seed 1 menu item for Tenant #2
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $t2Id,
            'code' => 'CAFE-01',
            'barcode' => '6250001112223',
            'name' => 'قهوة عربية فاخرة',
            'category' => 'مشروبات',
            'unit' => 'كوب',
            'warehouse' => 'المستودع الرئيسي',
            'cost_price' => 1.000,
            'sale_price' => 5.000,
            'quantity' => 50,
            'min_quantity' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Act strictly as POS-only Tenant #2
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar']);

        // 1. All POS pages return 200 OK; non-POS modules return 403!
        foreach (['/pos', '/pos/hub', '/pos/shifts', '/pos/tables', '/pos/campaigns', '/pos/options', '/pos/reports'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/hr')->assertStatus(403);
        $this->get('/hotels')->assertStatus(403);
        $this->get('/accounts')->assertStatus(403);

        // 2. Barcode lookup works on POS-only subscription
        $this->get('/api/products/lookup?q=6250001112223')->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('product.code', 'CAFE-01');

        // 3. Restaurant Floor & Table Map: add table, mark occupied
        $this->post('/pos/tables', ['zone' => 'الصالة الداخلية', 'name' => 'T-10', 'capacity' => 4])
            ->assertRedirect(route('erp.pos.tables'));
        $tableId = (int) DB::table('pos_tables')->where('tenant_id', $t2Id)->where('table_number', 'T-10')->value('id');
        $this->post("/pos/tables/{$tableId}/status", ['status' => 'occupied'])->assertRedirect(route('erp.pos.tables'));
        $this->assertEquals('occupied', DB::table('pos_tables')->where('id', $tableId)->value('status'));

        // 4. Open Cashier Shift (50.000 JOD opening float)
        $this->post('/pos/shifts/open', ['opening_balance' => 50.000, 'notes' => 'وردية صباحية'])
            ->assertRedirect(route('erp.pos.shifts'));
        $this->assertTrue(DB::table('pos_shifts')->where('tenant_id', $t2Id)->where('status', 'open')->exists());

        // 5. Complete REAL POS Cash Sale (2 x 5.000 = 10.000 + 16% VAT = 11.600) linked to table T-10!
        $this->post('/pos/checkout', [
            'payment_method' => 'cash',
            'table_id' => $tableId,
            'items' => [
                ['product_id' => $prodId, 'name' => 'قهوة عربية فاخرة', 'unit' => 'كوب', 'qty' => 2, 'price' => 5.000],
            ],
        ])->assertRedirect(route('erp.pos'))->assertSessionHas('success');

        // Verify: stock deducted (50 -> 48), table freed -> available, balanced GL posted!
        $this->assertEquals(48.0, (float) DB::table('products')->where('id', $prodId)->value('quantity'));
        $this->assertEquals('available', DB::table('pos_tables')->where('id', $tableId)->value('status'));
        $this->assertEquals(1, DB::table('journal_entries')->where('tenant_id', $t2Id)->where('status', 'posted')->count());

        // 6. Complete REAL POS Card Sale (1 x 5.000 + 16% VAT = 5.800)
        $this->post('/pos/checkout', [
            'payment_method' => 'card',
            'items' => [
                ['product_id' => $prodId, 'name' => 'قهوة عربية فاخرة', 'unit' => 'كوب', 'qty' => 1, 'price' => 5.000],
            ],
        ])->assertRedirect(route('erp.pos'))->assertSessionHas('success');

        // 7. Close Shift -> Z-Report MUST record cash_sales=11.600, card_sales=5.800, expected_cash=61.600!
        $this->post('/pos/shifts/close', ['actual_cash' => 61.600, 'notes' => 'إقفال متطابق'])
            ->assertRedirect(route('erp.pos.shifts'));
        $closedShift = DB::table('pos_shifts')->where('tenant_id', $t2Id)->where('status', 'closed')->orderByDesc('id')->first();
        $this->assertNotNull($closedShift);
        $this->assertEquals(11.6, round((float) $closedShift->cash_sales, 3));
        $this->assertEquals(5.8, round((float) $closedShift->card_sales, 3));
        $this->assertEquals(61.6, round((float) $closedShift->expected_cash, 3));
        $this->assertEquals(0.0, round((float) $closedShift->difference, 3));

        // Closing again when no open shift exists must cleanly warn!
        $this->post('/pos/shifts/close', ['actual_cash' => 0])
            ->assertRedirect(route('erp.pos.shifts'))
            ->assertSessionHas('error');

        // 8. POS Options Persistence (actually persists & reloads!)
        $this->post('/pos/options', [
            'print_header_1' => 'أهلاً بكم في مقهى الشام',
            'auto_print_after_pay' => '0',
            'logo_width' => '95',
        ])->assertRedirect(route('erp.pos.options'));
        $this->get('/pos/options')->assertOk()
            ->assertSee('أهلاً بكم في مقهى الشام')
            ->assertSee('value="95"', false);

        // 9. POS Promotional Campaigns
        $this->post('/pos/campaigns', [
            'title' => 'خصم الصباح 10%',
            'type' => 'period_discount',
            'discount_rate' => 10,
            'points_multiplier' => 1,
            'start_date' => date('Y-m-d'),
            'end_date' => date('Y-m-d', strtotime('+7 days')),
        ])->assertRedirect(route('erp.pos.campaigns'));
        $this->assertTrue(DB::table('pos_campaigns')->where('tenant_id', $t2Id)->where('title', 'خصم الصباح 10%')->exists());

        // 10. POS Reports Filtering (Cash only vs Card only)
        $this->get('/pos/reports?payment_method=cash')->assertOk()->assertSee('11.600')->assertDontSee('5.800');
        $this->get('/pos/reports?payment_method=card')->assertOk()->assertSee('5.800');

        // 11. Tenant #2 Ledger Balanced to 0.000
        $tot = DB::table('journal_entry_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.tenant_id', $t2Id)
            ->selectRaw('ROUND(COALESCE(SUM(jl.debit),0),3) as d, ROUND(COALESCE(SUM(jl.credit),0),3) as c')
            ->first();
        $this->assertEquals((float) $tot->d, (float) $tot->c);
    }
}
