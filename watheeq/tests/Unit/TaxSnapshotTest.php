<?php

namespace Tests\Unit;

use App\Services\Accounting\TaxSnapshotService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TaxSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
    }

    public function test_snapshot_groups_lines_by_rate_and_keeps_the_base_and_tax(): void
    {
        $lines = [
            ['net' => 100.000, 'tax' => 16.000, 'tax_rate' => 16],
            ['net' => 50.000, 'tax' => 8.000, 'tax_rate' => 16],
            ['net' => 20.000, 'tax' => 0.000, 'tax_rate' => 0],
        ];

        $written = TaxSnapshotService::recordInvoice(1, 'invoice_sale', 77, $lines, '2026-06-01');
        $rows = TaxSnapshotService::explain(1, 'invoice_sale', 77)
            ->keyBy(fn ($r) => (string) (float) $r->rate);

        $this->assertSame(2, $written);
        $this->assertEquals(150.0, (float) $rows['16']->taxable_base);
        $this->assertEquals(24.0, (float) $rows['16']->tax_amount);
        $this->assertSame('VAT', $rows['16']->tax_code);
        $this->assertSame('EXEMPT', $rows['0']->tax_code);
        $this->assertEquals(0.0, (float) $rows['0']->tax_amount);
    }

    public function test_resolved_rule_is_frozen_with_the_snapshot(): void
    {
        $rule = (object) ['rule_id' => 9, 'code' => 'VAT', 'category' => 'standard', 'rate' => 16.0];

        TaxSnapshotService::recordInvoice(1, 'invoice_sale', 88, [
            ['net' => 200.000, 'tax' => 32.000, 'tax_rate' => 16],
        ], '2026-06-01', $rule);

        $row = TaxSnapshotService::explain(1, 'invoice_sale', 88)->first();
        $this->assertSame(9, (int) $row->tax_rule_id);
    }

    public function test_document_snapshots_are_isolated_per_tenant(): void
    {
        TaxSnapshotService::recordInvoice(1, 'invoice_sale', 99, [
            ['net' => 10.000, 'tax' => 1.600, 'tax_rate' => 16],
        ], '2026-06-01');

        $this->assertCount(1, TaxSnapshotService::explain(1, 'invoice_sale', 99));
        $this->assertCount(0, TaxSnapshotService::explain(2, 'invoice_sale', 99));
    }
}
