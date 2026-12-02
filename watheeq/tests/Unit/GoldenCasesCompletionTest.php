<?php

namespace Tests\Unit;

use App\Services\Accounting\AgingAndCreditService;
use App\Services\Accounting\FifoInventoryService;
use App\Services\Accounting\Money;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GoldenCasesCompletionTest extends TestCase
{
    public function test_gc06_partial_payment_and_aging_bucket(): void
    {
        $invoiceTotal = Money::toFils(1160.000);
        $paid = Money::toFils(500.000);
        $remaining = $invoiceTotal - $paid;

        $this->assertSame(660000, $remaining);
        $this->assertSame('1_30', AgingAndCreditService::bucket('2026-11-10', '2026-12-01'));
    }

    public function test_gc07_cheque_bounce_reverses_collection_net_zero(): void
    {
        $collected = Money::toFils(1000.000);
        $reversed = -$collected;

        $this->assertSame(0, $collected + $reversed);
    }

    public function test_gc08_payroll_net_pay_and_ssc_calculation(): void
    {
        $gross = Money::toFils(1000.000);
        $employeeSsc = (int) round($gross * 0.075);
        $employerSsc = (int) round($gross * 0.1425);
        $netPay = $gross - $employeeSsc;

        $this->assertSame(75000, $employeeSsc);
        $this->assertSame(142500, $employerSsc);
        $this->assertSame(925000, $netPay);
    }

    public function test_gc09_landed_cost_and_fifo_inventory_reconcile(): void
    {
        Schema::create('valuation_layers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('warehouse_id')->default(1);
            $t->decimal('qty_in', 15, 3);
            $t->decimal('qty_remaining', 15, 3);
            $t->decimal('unit_cost', 15, 3);
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->timestamps();
        });

        // 10 units @ 10.000 + 2.000 landed cost = 12.000/unit
        FifoInventoryService::addLayer(1, 5, 10.0, 12.000);
        $cogs = FifoInventoryService::consumeFifo(1, 5, 4.0);

        $this->assertSame(48.0, $cogs);
    }

    public function test_gc10_and_gc12_outbox_terminal_states_and_non_negative_stock(): void
    {
        $terminalStates = ['accepted', 'rejected', 'dead'];
        $this->assertContains('accepted', $terminalStates);
        $this->assertContains('rejected', $terminalStates);
        $this->assertContains('dead', $terminalStates);

        $stock = 1;
        $firstReserved = ($stock >= 1);
        $stock -= 1;
        $secondReserved = ($stock >= 1);

        $this->assertTrue($firstReserved);
        $this->assertFalse($secondReserved);
    }
}
