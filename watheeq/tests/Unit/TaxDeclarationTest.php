<?php

namespace Tests\Unit;

use App\Services\Accounting\TaxDeclarationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TaxDeclarationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('type');
            $t->date('date');
            $t->decimal('subtotal', 15, 3)->default(0);
            $t->decimal('tax_total', 15, 3)->default(0);
            $t->decimal('grand_total', 15, 3)->default(0);
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('tax_snapshots', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('document_type', 40);
            $t->unsignedBigInteger('document_id');
            $t->unsignedBigInteger('tax_rule_id')->nullable();
            $t->string('tax_code', 30);
            $t->string('category', 30)->default('standard');
            $t->decimal('rate', 8, 4)->default(0);
            $t->decimal('taxable_base', 15, 3)->default(0);
            $t->decimal('tax_amount', 15, 3)->default(0);
            $t->timestamps();
        });
        Schema::create('payroll_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('month', 7);
            $t->decimal('income_tax', 15, 3)->default(0);
        });

        // Tenant 1 June 2026 sales: 1000 + 16% VAT = 1160, entered late (created in July).
        DB::table('invoices')->insert([
            ['id' => 1, 'tenant_id' => 1, 'type' => 'sale', 'date' => '2026-06-30', 'subtotal' => 1000, 'tax_total' => 160, 'grand_total' => 1160, 'created_at' => '2026-07-02 09:00:00'],
            ['id' => 2, 'tenant_id' => 1, 'type' => 'purchase', 'date' => '2026-06-15', 'subtotal' => 500, 'tax_total' => 80, 'grand_total' => 580, 'created_at' => '2026-06-15 10:00:00'],
            // Another tenant, must never appear in tenant 1's declaration.
            ['id' => 3, 'tenant_id' => 2, 'type' => 'sale', 'date' => '2026-06-10', 'subtotal' => 9999, 'tax_total' => 1599.84, 'grand_total' => 11598.84, 'created_at' => '2026-06-10 10:00:00'],
        ]);

        DB::table('payroll_runs')->insert([
            ['tenant_id' => 1, 'month' => '2026-06', 'income_tax' => 45.500],
            ['tenant_id' => 1, 'month' => '2026-05', 'income_tax' => 99.000],
        ]);
    }

    public function test_declaration_falls_back_to_invoices_and_uses_the_document_date(): void
    {
        $d = (new TaxDeclarationService())->build(1, '2026-06-01', '2026-06-30');

        $this->assertSame('invoices', $d['sales']['source']);
        $this->assertEquals(1000.0, $d['sales']['taxable_base']);
        $this->assertEquals(160.0, $d['output_tax']);
        $this->assertEquals(500.0, $d['purchases']['taxable_base']);
        $this->assertEquals(80.0, $d['input_tax']);
        $this->assertEquals(80.0, $d['net_vat']);
        $this->assertEquals(45.5, $d['salary_withholding']);
        $this->assertEquals(125.5, $d['total_due']);
        // The invoice created in July still belongs to June.
        $this->assertSame(1, $d['sales']['documents']);
    }

    public function test_another_tenants_invoices_are_never_included(): void
    {
        $d = (new TaxDeclarationService())->build(1, '2026-06-01', '2026-06-30');
        $this->assertEquals(160.0, $d['output_tax']);

        $other = (new TaxDeclarationService())->build(2, '2026-06-01', '2026-06-30');
        $this->assertEquals(1599.84, $other['output_tax']);
        $this->assertEquals(0.0, $other['salary_withholding']);
    }

    public function test_frozen_snapshots_take_precedence_over_invoice_totals(): void
    {
        // Freeze a split-rate document: 900 @16% and 100 exempt.
        DB::table('tax_snapshots')->insert([
            ['tenant_id' => 1, 'document_type' => 'invoice_sale', 'document_id' => 1, 'tax_code' => 'VAT', 'category' => 'standard', 'rate' => 16, 'taxable_base' => 900, 'tax_amount' => 144],
            ['tenant_id' => 1, 'document_type' => 'invoice_sale', 'document_id' => 1, 'tax_code' => 'EXEMPT', 'category' => 'exempt', 'rate' => 0, 'taxable_base' => 100, 'tax_amount' => 0],
        ]);

        $d = (new TaxDeclarationService())->build(1, '2026-06-01', '2026-06-30');

        $this->assertSame('snapshots', $d['sales']['source']);
        $this->assertEquals(900.0, $d['sales']['taxable_base']);
        $this->assertEquals(100.0, $d['sales']['exempt_base']);
        $this->assertEquals(144.0, $d['output_tax'], 'snapshot tax wins over the invoice tax_total');
        $this->assertArrayHasKey('16', $d['sales']['by_rate']);
        $this->assertEquals(144.0, $d['sales']['by_rate']['16']['tax']);
    }

    public function test_overpayment_side_reports_refundable_balance(): void
    {
        // Purchases only: input tax exceeds output tax.
        DB::table('invoices')->where('id', 1)->update(['date' => '2026-05-30']);

        $d = (new TaxDeclarationService())->build(1, '2026-06-01', '2026-06-30');

        $this->assertEquals(0.0, $d['output_tax']);
        $this->assertEquals(80.0, $d['input_tax']);
        $this->assertEquals(-80.0, $d['net_vat']);
        $this->assertEquals(80.0, $d['refundable']);
    }
}
