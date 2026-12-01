<?php

namespace Tests\Unit;

use App\Services\Integrations\EcommerceSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase5EcommerceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('ecommerce_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('external_order_id');
            $t->string('channel')->default('web');
            $t->decimal('total_amount', 15, 3)->default(0);
            $t->string('status')->default('imported');
            $t->timestamps();
            $t->unique(['tenant_id', 'external_order_id']);
        });
    }

    public function test_ecommerce_import_prevents_duplicate_orders(): void
    {
        $first = EcommerceSyncService::importOrder(1, 'WC-1001', 45.500, 'woocommerce');
        $second = EcommerceSyncService::importOrder(1, 'WC-1001', 45.500, 'woocommerce');

        $this->assertTrue($first);
        $this->assertFalse($second);
    }
}
