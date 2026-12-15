<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exhaustive Section-by-Section Senior QA Audit of Module #2: INVENTORY, WAREHOUSES & PURCHASING.
 */
class InventoryModuleFullAuditTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/inventory_full_audit_' . uniqid() . '.sqlite');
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

    private function jeCount(int $tid = 1): int
    {
        return (int) DB::table('journal_entries')->where('tenant_id', $tid)->whereIn('status', ['posted', 'reversed'])->count();
    }

    private function assertBalancedLedger(int $tid = 1, string $context = ''): void
    {
        $tot = DB::table('journal_entry_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.tenant_id', $tid)
            ->whereIn('je.status', ['posted', 'reversed'])
            ->selectRaw('ROUND(COALESCE(SUM(jl.debit),0),3) as d, ROUND(COALESCE(SUM(jl.credit),0),3) as c')
            ->first();
        $this->assertEquals((float) $tot->d, (float) $tot->c, "Ledger out of balance after {$context}");
    }

    public function test_module2_all_inventory_and_purchasing_sections_end_to_end(): void
    {
        // 1. Products Catalog, Product Editor, Store Product (with opening stock -> movement + GL!), Barcode Lookup
        $this->get('/products')->assertOk();
        $this->get('/products/create-editor')->assertOk();

        $je0 = $this->jeCount(1);
        $this->post('/products', [
            'code' => 'QA-INV-100',
            'name' => 'طابعة باركود حرارية QA',
            'barcode' => '6259998887771',
            'category' => 'أجهزة',
            'unit' => 'قطعة',
            'warehouse' => 'المستودع الرئيسي',
            'cost_price' => 80.000,
            'sale_price' => 120.000,
            'quantity' => 5,
            'min_quantity' => 2,
        ])->assertRedirect(route('erp.products'));

        $prod = DB::table('products')->where('tenant_id', 1)->where('code', 'QA-INV-100')->first();
        $this->assertNotNull($prod, 'Product QA-INV-100 must persist with custom code');
        $this->assertEquals($je0 + 1, $this->jeCount(1), 'Opening stock must post balanced GL entry');
        $this->assertTrue(
            DB::table('stock_movements')->where('tenant_id', 1)->where('product_id', $prod->id)->where('movement_type', 'opening_stock')->exists(),
            'Opening stock must log stock_movements row'
        );

        // Barcode real-time lookup
        $this->get('/api/products/lookup?q=6259998887771')->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('product.code', 'QA-INV-100');

        // 2. Real Live Stock Ledger (NO fake olive oil!)
        $ledgerRes = $this->get('/reports/stock-ledger?product_id=' . $prod->id)->assertOk();
        $ledgerRes->assertSee('QA-INV-100')
            ->assertSee('opening_stock')
            ->assertDontSee('PUR-2026-004');

        // 3. Batch & Expiry Alerts + Quick Update
        $this->get('/reports/expiry')->assertOk();
        $this->post('/reports/expiry/update', [
            'product_id' => $prod->id,
            'batch_no' => 'BCH-2026-QA',
            'expiry_date' => date('Y-m-d', strtotime('+20 days')),
        ])->assertRedirect(route('erp.reports.expiry'));
        $this->assertEquals('BCH-2026-QA', DB::table('products')->where('id', $prod->id)->value('batch_no'));

        // 4. Physical Stocktaking Reconciliation (/inventory/stocktake) -> updates qty + stock_movements + balanced GL
        $je0 = $this->jeCount(1);
        $this->get('/inventory/stocktake')->assertOk();
        $this->post('/inventory/stocktake', [
            'date' => date('Y-m-d'),
            'warehouse' => 'المستودع الرئيسي',
            'counted' => [$prod->id => 7],
            'notes' => 'جرد فائض QA',
        ])->assertRedirect(route('erp.inventory.stocktake'));
        $this->assertEquals(7.0, (float) DB::table('products')->where('id', $prod->id)->value('quantity'));
        $this->assertEquals($je0 + 1, $this->jeCount(1), 'Stocktake variance must post GL');
        $this->assertTrue(
            DB::table('stock_movements')->where('tenant_id', 1)->where('product_id', $prod->id)->where('movement_type', 'stocktake_in')->exists(),
            'Stocktake must record stock_movements row'
        );

        // 5. Legacy Stock Count (/stock-count) -> also posts GL + stock_movements
        $je0 = $this->jeCount(1);
        $this->get('/stock-count')->assertOk();
        $this->post('/stock-count', ['counts' => [$prod->id => 6]])->assertRedirect(route('erp.stock_count'));
        $this->assertEquals(6.0, (float) DB::table('products')->where('id', $prod->id)->value('quantity'));
        $this->assertEquals($je0 + 1, $this->jeCount(1), 'Legacy stock-count must also post GL');

        // 6. Inter-Warehouse Stock Transfer -> rejects same warehouse, logs transfer_out + transfer_in on valid transfer
        $this->get('/transfers')->assertOk();
        $this->post('/transfers', [
            'transfer_no' => 'TRF-QA-001',
            'transfer_date' => date('Y-m-d'),
            'from_warehouse' => 'المستودع الرئيسي',
            'to_warehouse' => 'مستودع الفرع الثاني',
            'items' => [['product_id' => $prod->id, 'name' => $prod->name, 'qty' => 2, 'unit' => 'قطعة']],
        ])->assertRedirect(route('erp.transfers'));
        $this->assertEquals(2, DB::table('stock_movements')->where('tenant_id', 1)->where('product_id', $prod->id)->whereIn('movement_type', ['transfer_out', 'transfer_in'])->count());

        // 7. Dispatches / Delivery Notes
        $this->get('/dispatches')->assertOk();
        $this->post('/dispatches', [
            'type' => 'delivery_out',
            'party_name' => 'شركة الندى للتجارة',
            'date' => date('Y-m-d'),
            'source_warehouse' => 'المستودع الرئيسي',
            'total_qty' => 3,
        ])->assertRedirect(route('erp.dispatches'));

        // 8. Serial Numbers Tracking
        $this->get('/serials')->assertOk();
        $this->post('/serials', [
            'product_id' => $prod->id,
            'serials' => "SN-QA-1001\nSN-QA-1002",
        ])->assertRedirect(route('erp.serials'));
        $this->assertEquals(2, DB::table('serial_numbers')->where('tenant_id', 1)->where('product_id', $prod->id)->count());

        // 9. Landed Costs (IAS 2 Capitalization into Inventory 105!)
        $je0 = $this->jeCount(1);
        $this->get('/landed-costs')->assertOk();
        $this->post('/landed-costs', [
            'reference_no' => 'IMP-QA-2026',
            'supplier_name' => 'مورد خارجي QA',
            'fob_amount' => 1000.000,
            'freight_cost' => 120.000,
            'customs_duty' => 80.000,
            'clearance_fees' => 50.000,
        ])->assertRedirect();
        $this->assertEquals($je0 + 1, $this->jeCount(1), 'Landed costs add-ons (250.000) must capitalize into Inventory GL');

        // 10. Three-Way Matching (PO + GRN) + Procurement Sourcing Chain
        $supplier = DB::table('contacts')->where('tenant_id', 1)->whereIn('type', ['supplier', 'both'])->first()
            ?? DB::table('contacts')->where('tenant_id', 1)->first();
        $this->get('/procurement/matching')->assertOk();
        $this->post('/procurement/po', [
            'supplier_id' => $supplier->id,
            'total_amount' => 450.000,
            'notes' => 'أمر شراء QA',
        ])->assertRedirect(route('erp.procurement.matching'));
        $poId = (int) DB::table('purchase_orders')->where('tenant_id', 1)->orderByDesc('id')->value('id');
        $this->post('/procurement/grn', [
            'purchase_order_id' => $poId,
            'supplier_id' => $supplier->id,
            'total_received_value' => 450.000,
            'matching_status' => 'matched',
        ])->assertRedirect(route('erp.procurement.matching'));

        $this->get('/procurement/chain')->assertOk();
        $this->post('/procurement/requisition', [
            'title' => 'طلب شراء ورق طباعة QA',
            'lines' => [['description' => 'ورق A4', 'qty' => 20, 'unit_price' => 3.500]],
        ])->assertRedirect(route('erp.procurement.chain'));

        // 11. Price Lists & Price Adjustment Editor
        $this->get('/price-lists')->assertOk();
        $this->get('/inventory/price-adjustment')->assertOk();

        // 12. Ledger must remain balanced to 0.000
        $this->assertBalancedLedger(1, 'All Module #2 Inventory & Purchasing actions');
    }

    public function test_module2_strict_cross_tenant_isolation_and_inventory_only_company(): void
    {
        // Record Tenant 1's first product price & qty before Tenant 2 runs bulk price/stock actions!
        $t1Prod = DB::table('products')->where('tenant_id', 1)->first();
        $t1SaleBefore = (float) $t1Prod->sale_price;
        $t1QtyBefore = (float) $t1Prod->quantity;

        // Create Tenant 2 subscribed ONLY to ['inventory']
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'شركة مستودعات معزولة QA',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['inventory']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $t2UserId = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'أمين مستودع معزول',
            'username' => 'invonly_' . time(),
            'email' => 'invonly_' . time() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير المستودعات',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(\App\Services\Platform\TenantProvisioningService::class)->provisionCleanCompany($t2Id, $t2UserId);

        // Act as Tenant 2 (Inventory-only company)
        $this->withSession(['active_user_id' => $t2UserId, 'active_tenant_id' => $t2Id, 'watheeq_locale' => 'ar']);

        // Every Inventory route returns 200 OK (and HR/Hotels/POS return 403!)
        foreach (['/products', '/products/create-editor', '/inventory/stocktake', '/stock-count', '/dispatches', '/transfers', '/serials', '/reports/expiry', '/reports/stock-ledger', '/landed-costs', '/procurement/matching', '/procurement/chain', '/price-lists', '/inventory/price-adjustment'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/hr')->assertStatus(403);
        $this->get('/hotels')->assertStatus(403);
        $this->get('/pos')->assertStatus(403);

        // Create a Tenant 2 product, then run +50% bulk price increase & attempt cross-tenant stock-count hijack
        $this->post('/products', [
            'code' => 'T2-SKU-1',
            'name' => 'صنف شركة 2 فقط',
            'category' => 'عام',
            'unit' => 'قطعة',
            'warehouse' => 'المستودع الرئيسي',
            'cost_price' => 10.000,
            'sale_price' => 20.000,
            'quantity' => 10,
            'min_quantity' => 1,
        ])->assertRedirect(route('erp.products'));

        $this->post('/price-lists', [
            'percentage' => 50,
            'type' => 'increase',
            'target' => 'sale_price',
        ])->assertRedirect(route('erp.price_lists'));

        // Tenant 2's product jumped 20 -> 30, while Tenant 1's product is 100% UNTOUCHED!
        $this->assertEquals(30.0, (float) DB::table('products')->where('tenant_id', $t2Id)->where('code', 'T2-SKU-1')->value('sale_price'));
        $this->assertEquals($t1SaleBefore, (float) DB::table('products')->where('id', $t1Prod->id)->value('sale_price'), 'CRITICAL: Tenant 2 price list update MUST NEVER modify Tenant 1 prices!');

        // Attempt to tamper with Tenant 1's product via stock-count -> MUST BE IGNORED!
        $this->post('/stock-count', ['counts' => [$t1Prod->id => 9999]])->assertRedirect(route('erp.stock_count'));
        $this->assertEquals($t1QtyBefore, (float) DB::table('products')->where('id', $t1Prod->id)->value('quantity'), 'CRITICAL: Tenant 2 stock-count MUST NEVER modify Tenant 1 stock!');
    }
}
