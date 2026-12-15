<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RealWorldFullErpHttpScenariosTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/scenario_copy.sqlite');
        copy($src, $this->tempDb);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->tempDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $admin = DB::table('users')->where('role', 'admin')->first() ?? DB::table('users')->first();
        $this->withSession([
            'active_user_id' => $admin->id ?? 1,
            'active_tenant_id' => $admin->tenant_id ?? 1,
            'locale' => 'en',
        ]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if ($this->tempDb && file_exists($this->tempDb)) {
            @unlink($this->tempDb);
        }
        parent::tearDown();
    }

    public function test_complete_real_world_accountant_workflow_over_http(): void
    {
        $today = '2026-12-10';

        // 1. Create a real Customer via POST /contacts
        $resCustomer = $this->post('/contacts', [
            'name' => 'Amman Real Estate QA Customer',
            'type' => 'customer',
            'phone' => '0790001122',
            'email' => 'qa.customer@example.jo',
            'tax_id' => '100999881',
            'credit_limit' => '15000.000',
            'balance' => '0.000',
        ]);
        $this->assertLessThan(400, $resCustomer->getStatusCode(), 'POST /contacts (customer) failed');
        $customer = DB::table('contacts')->where('name', 'Amman Real Estate QA Customer')->first();
        $this->assertNotNull($customer, 'Customer was not saved to DB');

        // 2. Create a real Supplier via POST /contacts
        $resSupplier = $this->post('/contacts', [
            'name' => 'Jordan Industrial QA Supplier',
            'type' => 'supplier',
            'phone' => '0790003344',
            'email' => 'qa.supplier@example.jo',
            'tax_id' => '100999882',
            'credit_limit' => '0.000',
            'balance' => '0.000',
        ]);
        $this->assertLessThan(400, $resSupplier->getStatusCode(), 'POST /contacts (supplier) failed');
        $supplier = DB::table('contacts')->where('name', 'Jordan Industrial QA Supplier')->first();
        $this->assertNotNull($supplier, 'Supplier was not saved to DB');

        // 3. Create a real Product via POST /products
        $resProduct = $this->post('/products', [
            'name' => 'Enterprise Server Rack QA',
            'category' => 'Electronics',
            'unit' => 'Unit',
            'cost_price' => '50.000',
            'sale_price' => '120.000',
            'quantity' => '0',
            'min_quantity' => '2',
            'warehouse' => 'المستودع الرئيسي',
        ]);
        $this->assertLessThan(400, $resProduct->getStatusCode(), 'POST /products failed');
        $product = DB::table('products')->where('name', 'Enterprise Server Rack QA')->first();
        $this->assertNotNull($product, 'Product was not saved to DB');

        // 4. Create an Account via POST /accounts and verify balance is forced to 0.000
        $resAccount = $this->post('/accounts', [
            'code' => '599',
            'name' => 'QA Audit Expense',
            'type' => 'expense',
            'balance' => '99999.000',
        ]);
        $this->assertLessThan(400, $resAccount->getStatusCode(), 'POST /accounts failed');
        $acc = DB::table('accounts')->where('code', '599')->first();
        $this->assertNotNull($acc, 'Account 599 was not saved');
        $this->assertEquals(0.0, (float) $acc->balance, 'Account initial balance must be forced to 0.000');

        // 5. Purchase Invoice via POST /invoices (10 units @ 50.000, 16% VAT = 80.000, Gross = 580.000)
        $resPurchase = $this->post('/invoices', [
            'type' => 'purchase',
            'payment_method' => 'credit',
            'date' => $today,
            'contact_id' => $supplier->id,
            'contact_name' => $supplier->name,
            'items' => [
                [
                    'code' => $product->code,
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'qty' => 10,
                    'price' => 50.000,
                    'tax_rate' => 16,
                    'unit' => 'Unit',
                ],
            ],
        ]);
        $this->assertLessThan(400, $resPurchase->getStatusCode(), 'POST /invoices (purchase) failed');
        $this->assertEquals(10, (int) DB::table('products')->where('id', $product->id)->value('quantity'), 'Stock did not increase to 10 after purchase');

        // 6. Payment Voucher to settle supplier (580.000 JOD)
        $resPay = $this->post('/vouchers', [
            'type' => 'payment',
            'date' => $today,
            'contact_name' => $supplier->name,
            'amount' => '580.000',
            'payment_type' => 'cash',
            'statement' => 'QA Supplier Settlement',
        ]);
        $this->assertLessThan(400, $resPay->getStatusCode(), 'POST /vouchers (payment) failed');

        // 7. Sales Invoice via POST /invoices (4 units @ 120.000, 16% VAT = 76.800, Gross = 556.800)
        $resSale = $this->post('/invoices', [
            'type' => 'sale',
            'payment_method' => 'credit',
            'date' => $today,
            'contact_id' => $customer->id,
            'contact_name' => $customer->name,
            'items' => [
                [
                    'code' => strtolower($product->code), // test case-insensitive lookup!
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'qty' => 4,
                    'price' => 120.000,
                    'tax_rate' => 16,
                    'unit' => 'Unit',
                ],
            ],
        ]);
        $this->assertLessThan(400, $resSale->getStatusCode(), 'POST /invoices (sale) failed');
        $this->assertEquals(6, (int) DB::table('products')->where('id', $product->id)->value('quantity'), 'Stock did not decrease to 6 after sale');

        // Verify A4 Print View for the new Sales Invoice
        $saleInv = DB::table('invoices')->where('contact_id', $customer->id)->orderByDesc('id')->first();
        $this->assertNotNull($saleInv, 'Sales invoice not found in DB');
        $resPrint = $this->get('/invoices/' . $saleInv->id . '/print');
        $resPrint->assertOk();
        $this->assertStringContainsString('556.800', (string) $resPrint->getContent());

        // 8. Receipt Voucher from customer (556.800 JOD)
        $resRec = $this->post('/vouchers', [
            'type' => 'receipt',
            'date' => $today,
            'contact_name' => $customer->name,
            'amount' => '556.800',
            'payment_type' => 'cash',
            'statement' => 'QA Customer Settlement',
        ]);
        $this->assertLessThan(400, $resRec->getStatusCode(), 'POST /vouchers (receipt) failed');

        // 9. Balanced Manual Journal Entry (125.500 DR / 125.500 CR)
        $cashAcc = DB::table('accounts')->where('code', '101')->first();
        $resJv = $this->post('/journals', [
            'date' => $today,
            'narration' => 'QA Audit Fee Expense',
            'lines' => [
                ['account_id' => $acc->id, 'debit' => '125.500', 'credit' => '0.000', 'description' => 'Audit fee'],
                ['account_id' => $cashAcc->id, 'debit' => '0.000', 'credit' => '125.500', 'description' => 'Cash paid'],
            ],
        ]);
        $this->assertLessThan(400, $resJv->getStatusCode(), 'POST /journals (balanced) failed');

        // 10. Unbalanced Journal Entry MUST BE REJECTED
        $beforeCount = DB::table('journal_entries')->count();
        $resBadJv = $this->post('/journals', [
            'date' => $today,
            'narration' => 'Unbalanced Attempt',
            'lines' => [
                ['account_id' => $acc->id, 'debit' => '100.000', 'credit' => '0.000', 'description' => 'Bad DR'],
                ['account_id' => $cashAcc->id, 'debit' => '0.000', 'credit' => '50.000', 'description' => 'Bad CR'],
            ],
        ]);
        $this->assertEquals($beforeCount, DB::table('journal_entries')->count(), 'Unbalanced journal entry was NOT rejected!');

        // 11. Final Financial Reports Check: Balanced Trial Balance + Zero Cache Drift
        $resReports = $this->get('/reports');
        $resReports->assertOk();
        $resReports->assertViewHas('balanced', true);
        $resReports->assertViewHas('cacheDrift', 0.0);
    }
}
