<?php

namespace Tests\Unit;

use App\Services\Accounting\FifoInventoryService;
use App\Services\Accounting\ThreeWayMatchService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase2SupplyChainTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
    }

    public function test_fifo_consumes_oldest_layer_first(): void
    {
        FifoInventoryService::addLayer(1, 10, 5.0, 10.000);
        FifoInventoryService::addLayer(1, 10, 5.0, 15.000);

        $cogs = FifoInventoryService::consumeFifo(1, 10, 7.0);

        // 5 * 10.000 + 2 * 15.000 = 80.000
        $this->assertSame(80.0, $cogs);
    }

    public function test_three_way_match_detects_tolerance_and_variance(): void
    {
        $ok = ThreeWayMatchService::match(10, 10, 10, 100.0, 101.5, 2.0);
        $fail = ThreeWayMatchService::match(10, 10, 10, 100.0, 105.0, 2.0);

        $this->assertTrue($ok['matched']);
        $this->assertFalse($fail['matched']);
    }
}
