<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HesabateParityWorkflowsTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/v10_parity_copy.sqlite');
        copy($src, $this->tempDb);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->tempDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if ($this->tempDb && file_exists($this->tempDb)) {
            @unlink($this->tempDb);
        }
        parent::tearDown();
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

    public function test_hesabate_parity_workflows_and_accounting_integrity(): void
    {
        $this->asRole('admin');

        // 1. 1-Click View Accounting Entry for a posted invoice
        $invId = (int) DB::table('journal_entries')->where('source_type', 'invoice')->value('source_id');
        if ($invId <= 0) {
            $product = DB::table('products')->where('tenant_id', 1)->first();
            $invId = app(\App\Services\Accounting\PostingService::class)->createInvoice(
                DB::table('tenants')->where('id', 1)->first(),
                [
                    'contact_id' => 1,
                    'type' => 'sale',
                    'payment_method' => 'credit',
                    'date' => date('Y-m-d'),
                    'items' => [['product_id' => $product->id, 'name' => $product->name, 'qty' => 1, 'price' => 25.000]],
                ]
            );
        }
        $this->assertGreaterThan(0, $invId);
        $jeRes = $this->getJson("/accounting/source-entry/invoice/{$invId}");
        $jeRes->assertOk()->assertJson(['found' => true]);
        $entries = $jeRes->json('entries');
        $this->assertNotEmpty($entries);
        $this->assertTrue($entries[0]['balanced']);

        // 2. Real |<< << Query >> >>| Invoice & Voucher Navigation
        $this->getJson('/invoices/lookup?dir=first&type=sale')
            ->assertOk()
            ->assertJson(['found' => true]);
        $this->getJson('/invoices/lookup?dir=last&type=sale')
            ->assertOk()
            ->assertJson(['found' => true]);
        $this->getJson('/vouchers/lookup?dir=last&type=receipt')
            ->assertOk()
            ->assertJson(['found' => true]);

        // 3. Inline Quick-Add Contact (+)
        $qc = $this->postJson('/contacts/quick-store', [
            'name' => 'Quick Add Amman Trading',
            'type' => 'customer',
            'phone' => '0791112233',
            'tax_id' => '100777888',
        ]);
        $qc->assertOk()->assertJson(['ok' => true]);
        $this->assertEquals('0.000', $qc->json('contact.balance'));
        $this->assertNotNull(DB::table('contacts')->where('name', 'Quick Add Amman Trading')->first());

        // 4. 1-Click Excel UTF-8 BOM CSV Export (Trial, Income, Balance)
        foreach (['trial', 'income', 'balance'] as $stmt) {
            $csvRes = $this->get("/reports/export-csv?statement={$stmt}");
            $csvRes->assertOk();
            $body = (string) $csvRes->getContent();
            $this->assertTrue(str_starts_with($body, "\xEF\xBB\xBF"), "CSV for {$stmt} missing UTF-8 BOM");
        }

        // 5. Cashbox-to-Cashbox / Treasury Transfer (posts balanced GL entry, 0 drift!)
        $cashAcc = DB::table('accounts')->where('code', '101')->first();
        $bankAcc = DB::table('accounts')->where('code', '102')->first();
        $this->assertNotNull($cashAcc);
        $this->assertNotNull($bankAcc);
        $cashBefore = (float) $cashAcc->balance;
        $bankBefore = (float) $bankAcc->balance;

        $this->post('/treasury/transfer', [
            'date' => '2026-12-12',
            'from_account_id' => $bankAcc->id,
            'to_account_id' => $cashAcc->id,
            'amount' => '250.000',
            'narration' => 'Petty cash replenishment from Arab Bank',
        ])->assertRedirect(route('erp.vouchers'));

        $this->assertEquals(round($cashBefore + 250.0, 3), round((float) DB::table('accounts')->where('id', $cashAcc->id)->value('balance'), 3));
        $this->assertEquals(round($bankBefore - 250.0, 3), round((float) DB::table('accounts')->where('id', $bankAcc->id)->value('balance'), 3));

        // Verify Trial Balance stays balanced and cacheDrift stays exact 0.000!
        $reports = $this->get('/reports');
        $reports->assertOk()
            ->assertViewHas('balanced', true)
            ->assertViewHas('cacheDrift', 0.0);

        // 6. RBAC Enforcement: Cashier cannot access GL viewer, CSV statements, or Treasury transfer
        $this->asRole('cashier');
        $this->getJson("/accounting/source-entry/invoice/{$invId}")->assertForbidden();
        $this->get('/reports/export-csv?statement=trial')->assertForbidden();
        $this->post('/treasury/transfer', [
            'date' => '2026-12-12',
            'from_account_id' => $bankAcc->id,
            'to_account_id' => $cashAcc->id,
            'amount' => '10.000',
        ])->assertForbidden();
    }

    public function test_print_options_save_and_apply_live_to_invoice_print_plus_profit_and_backup(): void
    {
        $this->asRole('admin');
        $saleInvId = (int) DB::table('invoices')->where('type', 'sale')->orderByDesc('id')->value('id');
        $this->assertGreaterThan(0, $saleInvId);

        // Save customized Print Options for sales_invoice
        $this->post('/settings/print-options', [
            'document_type' => 'sales_invoice',
            'header_color' => '#B91C1C',
            'header_html' => '[COMPANY_NAME] — VIP CUSTOM HEADER',
            'notes_html' => 'Custom 7-day Jordanian warranty terms',
            'header_fields' => [
                'company_logo' => '1',
                'licensed_operator' => '1',
                'voucher_type' => '1',
                'voucher_no' => '1',
                'date' => '1',
                'account_name' => '1',
            ],
            'content_fields' => [
                'row_number' => '1',
                'item_no' => '1',
                'item_name' => '1',
                // intentionally omit 'unit' to verify column hiding works live!
                'quantity' => '1',
                'price' => '1',
                'total_before_tax' => '1',
                'tax' => '1',
                'total' => '1',
                'total_quantities' => '1',
            ],
            'footer_fields' => [
                'current_balance' => '1',
                'spell_out_amount' => '1',
                'employee_signature' => '1',
                'receiver_name_signature' => '1',
                'notes' => '1',
                'qr_tlv' => '1',
                'user' => '1',
            ],
        ])->assertRedirect();

        // Reload /settings/print-options and verify saved text appears (no stray 85/305)
        $optsPage = $this->get('/settings/print-options?type=sales_invoice');
        $optsPage->assertOk();
        $optsPage->assertSee('VIP CUSTOM HEADER');
        $optsPage->assertSee('Custom 7-day Jordanian warranty terms');
        $optsPage->assertSee('#B91C1C');

        // Render /invoices/{id}/print and verify EVERY Print Option applied live!
        $printPage = $this->get("/invoices/{$saleInvId}/print");
        $printPage->assertOk();
        $printPage->assertSee('#B91C1C');
        $printPage->assertSee('VIP CUSTOM HEADER');
        $printPage->assertSee('Custom 7-day Jordanian warranty terms');
        $printPage->assertSee('Employee / Accountant Signature');
        $printPage->assertSee('Receiver Name &amp; Signature', false);
        $printPage->assertSee('Jordanian Dinars');
        $printPage->assertSee('Total Quantities:');
        $printPage->assertDontSee('>Unit<', false);

        // Sales Profit & Margin Report
        $this->get('/reports/sales-profit')->assertOk()->assertSee('Sales Profit');

        // Backup Download (allowed for Super Admin, blocked for Cashier)
        $this->get('/admin/backup-download')->assertOk();
        $this->asRole('cashier');
        $this->get('/admin/backup-download')->assertRedirect(route('erp.dashboard'));
        $this->get('/reports/sales-profit')->assertForbidden();
    }
}
