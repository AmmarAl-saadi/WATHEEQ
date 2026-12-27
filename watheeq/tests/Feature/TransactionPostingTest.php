<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Accounting\PostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The live end-to-end pass found that these transactions had never been exercised:
 * a sale invoice crashed on an unbound closure variable, the payment voucher wrote
 * columns that do not exist, the employee card wrote an uncreated column and the BOM
 * form posted to the production-voucher endpoint. Each case is pinned here.
 */
class TransactionPostingTest extends TestCase
{
    use RefreshDatabase;

    private object $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->tenant = DB::table('tenants')->first();

        // The seeder ships the demo company data, not login accounts.
        DB::table('users')->insert([
            'name' => 'Test Admin', 'username' => 'testadmin',
            'email' => 'testadmin@local.test',
            'password' => bcrypt('TempCheck2026!'),
            'role' => 'admin', 'role_name_ar' => 'مدير النظام',
            'tenant_id' => $this->tenant->id, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function sessionFor(User $user): void
    {
        $this->withSession([
            'active_user_id' => $user->id,
            'active_tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_sale_invoice_posts_a_balanced_journal_entry(): void
    {
        $service = app(PostingService::class);
        $contact = DB::table('contacts')->where('tenant_id', $this->tenant->id)->first();

        $invoiceId = $service->createInvoice($this->tenant, [
            'type' => 'sale',
            'payment_method' => 'credit',
            'date' => now()->toDateString(),
            'contact_id' => $contact->id,
            'currency_code' => 'JOD',
            'warehouse_id' => 1,
            'items' => [[
                'name' => 'Consulting service',
                'qty' => 1,
                'price' => 100,
                'tax_rate' => 16,
                'unit' => 'قطعة',
            ]],
        ]);

        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();

        $this->assertNotNull($invoice, 'the invoice row must exist');
        $this->assertSame('posted', $invoice->document_status);
        $this->assertEqualsWithDelta(100.0, (float) $invoice->subtotal, 0.001);
        $this->assertEqualsWithDelta(16.0, (float) $invoice->tax_total, 0.001);
        $this->assertEqualsWithDelta(116.0, (float) $invoice->grand_total, 0.001);

        $entry = DB::table('journal_entries')
            ->where('source_type', 'invoice')->where('source_id', $invoiceId)->first();
        $this->assertNotNull($entry, 'posting the invoice must create a journal entry');

        $lines = DB::table('journal_entry_lines')->where('journal_entry_id', $entry->id)->get();
        $this->assertGreaterThanOrEqual(2, $lines->count());
        $this->assertEqualsWithDelta(
            (float) $lines->sum('debit'),
            (float) $lines->sum('credit'),
            0.0005,
            'the invoice entry must balance'
        );

        $this->assertDatabaseHas('tax_snapshots', [
            'document_id' => $invoiceId,
            'document_type' => 'invoice_sale',
        ]);
    }

    public function test_payment_voucher_creates_a_voucher_row(): void
    {
        $user = $this->admin();
        $this->sessionFor($user);

        $before = DB::table('vouchers')->count();

        $response = $this->post('/vouchers/payment-editor', [
            'voucher_no' => 'PV-TEST-001',
            'date' => now()->toDateString(),
            'expense_account' => 'مصروفات عمومية وإدارية',
            'cash_amount' => '250.000',
            'notes' => 'regression test',
        ]);

        $response->assertRedirect();
        $this->assertSame($before + 1, DB::table('vouchers')->count());
        $voucher = DB::table('vouchers')->where('voucher_no', 'PV-TEST-001')->first();
        $this->assertSame('payment', $voucher->type);
        $this->assertEqualsWithDelta(250.0, (float) $voucher->amount, 0.001);
    }

    public function test_payment_voucher_requires_an_amount(): void
    {
        $user = $this->admin();
        $this->sessionFor($user);

        $before = DB::table('vouchers')->count();
        $this->post('/vouchers/payment-editor', [
            'voucher_no' => 'PV-TEST-002',
            'date' => now()->toDateString(),
            'expense_account' => 'مصروفات عمومية وإدارية',
            'cash_amount' => '0',
        ])->assertSessionHasErrors('cash_amount');

        $this->assertSame($before, DB::table('vouchers')->count());
    }

    public function test_employee_card_saves_with_an_account_name(): void
    {
        $user = $this->admin();
        $this->sessionFor($user);

        $this->post('/hr/employee-editor', [
            'emp_code' => 'E-TEST-1',
            'name' => 'موظف اختبار',
            'job_title' => 'محاسب',
            'basic_salary' => '900',
            'allowances' => '100',
            'deductions' => '50',
            'account_name' => 'رواتب مستحقة',
            'mobile' => '0790000000',
        ])->assertRedirect();

        $employee = DB::table('employees')->where('emp_code', 'E-TEST-1')->first();
        $this->assertNotNull($employee);
        $this->assertSame('رواتب مستحقة', $employee->account_name);
        $this->assertEqualsWithDelta(950.0, (float) $employee->net_salary, 0.001);
    }

    public function test_employee_card_rejects_an_unknown_field_instead_of_crashing(): void
    {
        $user = $this->admin();
        $this->sessionFor($user);

        $response = $this->post('/hr/employee-editor', [
            'emp_code' => 'E-TEST-2',
            'name' => 'موظف اختبار',
            'job_title' => 'محاسب',
            'basic_salary' => '500',
            'not_a_real_column' => 'x',
        ]);

        $response->assertRedirect();
        $employee = DB::table('employees')->where('emp_code', 'E-TEST-2')->first();
        $this->assertNotNull($employee, 'an extra request field must not block the save');
        $this->assertSame('موظف اختبار', $employee->name);
    }

    public function test_bom_form_posts_to_the_bom_endpoint(): void
    {
        $user = $this->admin();
        $this->sessionFor($user);

        $this->get('/manufacturing/bom')
            ->assertOk()
            ->assertSee('action="' . route('erp.manufacturing.bom.store') . '"', false);

        $prod = DB::table('products')->where('tenant_id', $user->tenant_id)->first();
        $this->assertNotNull($prod);

        $this->post('/manufacturing/bom', [
            'bom_code' => 'BOM-TEST-1',
            'product_id' => $prod->id,
            'product_name' => $prod->name,
            'quantity_produced' => '10',
            'material_cost' => '100',
            'labor_cost' => '50',
        ])->assertRedirect();

        $this->assertDatabaseHas('manufacturing_boms', ['bom_code' => 'BOM-TEST-1']);
    }

    public function test_hotel_booking_without_a_phone_still_checks_the_guest_in(): void
    {
        $user = $this->admin();
        $this->sessionFor($user);

        $room = DB::table('hotel_rooms')->where('status', 'available')->first() ?? DB::table('hotel_rooms')->first();
        $today = now()->toDateString();

        $this->post('/hotels/bookings', [
            'room_id' => $room->id,
            'guest_name' => 'نزيل اختبار',
            'check_in' => $today,
            'check_out' => now()->addDays(2)->toDateString(),
            'paid_amount' => '50',
        ])->assertRedirect();

        $booking = DB::table('hotel_bookings')->where('guest_name', 'نزيل اختبار')->first();
        $this->assertNotNull($booking);
        $this->assertSame('checked_in', $booking->status);
    }
}
