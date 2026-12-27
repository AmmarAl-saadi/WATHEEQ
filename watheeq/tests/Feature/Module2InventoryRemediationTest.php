<?php

namespace Tests\Feature;

use App\Services\Procurement\ThreeWayMatchingService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Module2InventoryRemediationTest extends TestCase
{
    private string $tempDb;

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/m2_remediation_' . uniqid() . '.sqlite');
        copy($src, $this->tempDb);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->tempDb]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'ar']);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        @unlink($this->tempDb);
        parent::tearDown();
    }

    private function createIsolatedTenantUser(): array
    {
        $t2Id = DB::table('tenants')->insertGetId([
            'name' => 'شركة مخزون ثانية',
            'name_en' => 'Second Inventory Co',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'approval_status' => 'approved',
            'subscribed_modules' => json_encode(['accounting', 'inventory']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $u2Id = DB::table('users')->insertGetId([
            'tenant_id' => $t2Id,
            'name' => 'Tenant 2 Admin',
            'username' => 't2_m2_' . uniqid(),
            'email' => 't2_m2_' . uniqid() . '@example.com',
            'password' => bcrypt('Secret123!'),
            'role' => 'admin',
            'role_name_ar' => 'مدير النظام',
            'is_active' => 1,
            'is_platform_admin' => 0,
            'approval_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$t2Id, $u2Id];
    }

    public function test_contacts_page_renders_statement_links_clean_modal_print_and_crud_actions(): void
    {
        $contactId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'CUST-M2-1',
            'name' => 'عميل تدقيق M2',
            'type' => 'customer',
            'phone' => '0790001122',
            'credit_limit' => 2500.000,
            'balance' => 125.500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $html = $this->get('/contacts')->assertOk()->getContent();

        $this->assertStringContainsString(route('erp.contacts.statement', $contactId), $html);
        $this->assertStringContainsString("watheeqPrint('printableContactStatement', 'a4')", $html);
        $this->assertStringContainsString('id="editContactModal"', $html);
        $this->assertStringContainsString(route('erp.contacts.delete', $contactId), $html);
        $this->assertStringContainsString('<table class="w-full text-start text-xs" id="contactTable">', $html);
        $this->assertStringNotContainsString('id="statementModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print"', $html);
        $this->assertStringNotContainsString('text-right', (string) file_get_contents(resource_path('views/erp/contacts.blade.php')));
    }

    public function test_contacts_update_delete_guards_and_tenant_isolation(): void
    {
        // 1. Create clean zero-balance contact in Tenant 1
        $cleanId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'CUST-CLN-1',
            'name' => 'Clean Contact',
            'type' => 'customer',
            'phone' => '0791112233',
            'credit_limit' => 1000.000,
            'balance' => 0.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Update contact in Tenant 1
        $this->put("/contacts/{$cleanId}", [
            'name' => 'Updated Clean Contact',
            'type' => 'both',
            'phone' => '0799998877',
            'email' => 'updated@example.com',
            'tax_id' => '99887766',
            'credit_limit' => 4500.125,
            'address' => 'Amman',
        ])->assertRedirect(route('erp.contacts'))->assertSessionHas('success');

        $updated = DB::table('contacts')->where('id', $cleanId)->first();
        $this->assertSame('Updated Clean Contact', $updated->name);
        $this->assertSame('both', $updated->type);
        $this->assertEqualsWithDelta(4500.125, (float) $updated->credit_limit, 0.001);

        // 2. Non-zero balance contact cannot be deleted
        $balId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'CUST-BAL-1',
            'name' => 'Balance Contact',
            'type' => 'customer',
            'phone' => '0791110000',
            'credit_limit' => 500.000,
            'balance' => 50.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->delete("/contacts/{$balId}")
            ->assertRedirect(route('erp.contacts'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('contacts', ['id' => $balId]);

        // 3. Contact linked to an invoice cannot be deleted even with 0.000 balance
        $invContactId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'CUST-INV-1',
            'name' => 'Invoiced Contact',
            'type' => 'customer',
            'phone' => '0792220000',
            'credit_limit' => 500.000,
            'balance' => 0.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('invoices')->insert([
            'tenant_id' => 1,
            'invoice_no' => 'INV-M2-GUARD-1',
            'type' => 'sale',
            'contact_id' => $invContactId,
            'contact_name' => 'Invoiced Contact',
            'date' => date('Y-m-d'),
            'status' => 'paid',
            'payment_method' => 'cash',
            'subtotal' => 10.000,
            'tax_total' => 1.600,
            'discount_total' => 0.000,
            'grand_total' => 11.600,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->delete("/contacts/{$invContactId}")
            ->assertRedirect(route('erp.contacts'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('contacts', ['id' => $invContactId]);

        // 4. Contact linked to a voucher cannot be deleted even with 0.000 balance
        $vchContactId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'CUST-VCH-1',
            'name' => 'Vouchered Contact M2',
            'type' => 'customer',
            'phone' => '0793330000',
            'credit_limit' => 500.000,
            'balance' => 0.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('vouchers')->insert([
            'tenant_id' => 1,
            'voucher_no' => 'RV-M2-GUARD-1',
            'type' => 'receipt',
            'date' => date('Y-m-d'),
            'contact_name' => 'Vouchered Contact M2',
            'amount' => 25.000,
            'currency' => 'JOD',
            'payment_type' => 'cash',
            'statement' => 'Guard test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->delete("/contacts/{$vchContactId}")
            ->assertRedirect(route('erp.contacts'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('contacts', ['id' => $vchContactId]);

        // 5. Delete the clean zero-balance contact in Tenant 1
        $this->delete("/contacts/{$cleanId}")
            ->assertRedirect(route('erp.contacts'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('contacts', ['id' => $cleanId]);
    }

    public function test_contacts_cross_tenant_isolation_blocks_update_and_delete(): void
    {
        $t1ContactId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'CUST-ISO-1',
            'name' => 'Tenant 1 Protected Contact',
            'type' => 'customer',
            'phone' => '0791112233',
            'credit_limit' => 1000.000,
            'balance' => 0.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        [$t2Id, $u2Id] = $this->createIsolatedTenantUser();
        $this->withSession(['active_user_id' => $u2Id, 'active_tenant_id' => $t2Id, 'locale' => 'ar']);

        $this->put("/contacts/{$t1ContactId}", [
            'name' => 'Hijacked Name',
            'type' => 'customer',
            'phone' => '0790000000',
            'credit_limit' => 100,
        ])->assertRedirect(route('erp.contacts'))->assertSessionHas('error');
        $this->assertDatabaseHas('contacts', ['id' => $t1ContactId, 'name' => 'Tenant 1 Protected Contact']);

        $this->delete("/contacts/{$t1ContactId}")
            ->assertRedirect(route('erp.contacts'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('contacts', ['id' => $t1ContactId]);
    }

    public function test_three_way_matching_computes_variances_automatically_and_has_clean_ui(): void
    {
        $supplierId = DB::table('contacts')->insertGetId([
            'tenant_id' => 1,
            'code' => 'SUP-TWM-1',
            'name' => 'مورد المطابقة M2',
            'type' => 'supplier',
            'phone' => '0795556677',
            'credit_limit' => 10000.000,
            'balance' => 0.000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Case A: Exact 3-way match (PO 100.000 == GRN 100.000 == Invoice 100.000)
        $po1Id = DB::table('purchase_orders')->insertGetId([
            'tenant_id' => 1,
            'po_no' => 'PO-TWM-MATCH',
            'po_date' => date('Y-m-d'),
            'supplier_id' => $supplierId,
            'total_amount' => 100.000,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $grn1Id = DB::table('goods_receipt_notes')->insertGetId([
            'tenant_id' => 1,
            'grn_no' => 'GRN-TWM-MATCH',
            'purchase_order_id' => $po1Id,
            'supplier_id' => $supplierId,
            'receipt_date' => date('Y-m-d'),
            'total_received_value' => 100.000,
            'matching_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('invoices')->insert([
            'tenant_id' => 1,
            'invoice_no' => 'BILL-TWM-MATCH',
            'type' => 'purchase',
            'contact_id' => $supplierId,
            'contact_name' => 'مورد المطابقة M2',
            'date' => date('Y-m-d'),
            'status' => 'paid',
            'payment_method' => 'credit',
            'subtotal' => 100.000,
            'tax_total' => 0.000,
            'discount_total' => 0.000,
            'grand_total' => 100.000,
            'notes' => 'PO-TWM-MATCH',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Case B: Variance detected even if DB matching_status claimed 'matched'
        $po2Id = DB::table('purchase_orders')->insertGetId([
            'tenant_id' => 1,
            'po_no' => 'PO-TWM-VAR',
            'po_date' => date('Y-m-d'),
            'supplier_id' => $supplierId,
            'total_amount' => 200.000,
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $grn2Id = DB::table('goods_receipt_notes')->insertGetId([
            'tenant_id' => 1,
            'grn_no' => 'GRN-TWM-VAR',
            'purchase_order_id' => $po2Id,
            'supplier_id' => $supplierId,
            'receipt_date' => date('Y-m-d'),
            'total_received_value' => 175.000,
            'matching_status' => 'matched',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $board = app(ThreeWayMatchingService::class)->buildMatchingBoard(1);
        $recMatch = $board['grnRecords']->firstWhere('id', $grn1Id);
        $recVar = $board['grnRecords']->firstWhere('id', $grn2Id);

        $this->assertSame('matched', $recMatch->computed_status);
        $this->assertEqualsWithDelta(0.000, (float) $recMatch->po_grn_variance, 0.001);
        $this->assertEqualsWithDelta(0.000, (float) $recMatch->grn_inv_variance, 0.001);

        $this->assertSame('variance_detected', $recVar->computed_status);
        $this->assertEqualsWithDelta(-25.000, (float) $recVar->po_grn_variance, 0.001);

        $html = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/procurement/matching')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('style="direction: rtl; text-align: right;"', $html);
        $this->assertStringNotContainsString('alert(', $html);
        $this->assertStringContainsString('id="matchingReportModal"', $html);
        $this->assertStringContainsString('GRN-TWM-VAR', $html);
        $this->assertStringContainsString('-25.000', $html);
    }

    public function test_price_adjustment_renders_dynamic_categories_and_applies_category_adjustment(): void
    {
        $cat = 'تصنيف-مخصص-M2';
        $p1Id = DB::table('products')->insertGetId([
            'tenant_id' => 1,
            'code' => 'PA-M2-01',
            'name' => 'Samsung Monitor 27',
            'category' => $cat,
            'brand' => 'Samsung',
            'unit' => 'قطعة',
            'cost_price' => 100.000,
            'sale_price' => 200.000,
            'quantity' => 5,
            'min_quantity' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $html = $this->get('/inventory/price-adjustment')->assertOk()->getContent();
        $this->assertStringContainsString($cat, $html);
        $this->assertStringContainsString('name="category"', $html);
        $this->assertStringContainsString('name="brand"', $html);
        $this->assertStringContainsString('name="product_id"', $html);

        $this->post('/inventory/price-adjustment', [
            'voucher_no' => 'PRC-ADJ-M2-01',
            'from_date' => date('Y-m-d'),
            'to_date' => date('Y-m-d', strtotime('+10 days')),
            'category' => $cat,
            'brand' => 'Samsung',
            'price_target' => 'sale_price',
            'adjustment_mode' => 'fixed_increase',
            'adjustment_value' => 12.345,
            'notes' => 'M2 category test',
        ])->assertRedirect(route('erp.price_adjustment.editor'));

        $this->assertEqualsWithDelta(212.345, (float) DB::table('products')->where('id', $p1Id)->value('sale_price'), 0.001);
    }

    public function test_dispatches_and_products_views_have_clean_en_localization_and_no_rtl_table_hardcode(): void
    {
        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en']);

        $dispatchesHtml = $this->get('/dispatches')->assertOk()->getContent();
        $this->assertStringContainsString('<html lang="en" dir="ltr"', $dispatchesHtml);
        $this->assertStringNotContainsString('المستودع المصدر ->', $dispatchesHtml);
        $this->assertStringContainsString('<table class="w-full text-start text-xs">', $dispatchesHtml);
        $this->assertStringNotContainsString('text-right', (string) file_get_contents(resource_path('views/erp/dispatches.blade.php')));

        $productsHtml = $this->get('/products')->assertOk()->getContent();
        $this->assertStringContainsString('<table class="w-full text-start text-xs" id="productTable">', $productsHtml);
        $this->assertStringNotContainsString('text-right', (string) file_get_contents(resource_path('views/erp/products.blade.php')));
    }
}
