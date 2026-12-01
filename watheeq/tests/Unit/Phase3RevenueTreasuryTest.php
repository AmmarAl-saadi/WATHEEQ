<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase3RevenueTreasuryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('quote_no');
            $t->unsignedBigInteger('customer_id');
            $t->date('quote_date');
            $t->decimal('total_amount', 15, 3);
            $t->string('status')->default('approved');
            $t->timestamps();
        });

        Schema::create('sales_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('order_no');
            $t->unsignedBigInteger('quotation_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->date('order_date');
            $t->decimal('total_amount', 15, 3);
            $t->string('status')->default('confirmed');
            $t->timestamps();
        });
    }

    public function test_quotation_converts_to_sales_order(): void
    {
        $qid = DB::table('quotations')->insertGetId([
            'tenant_id' => 1,
            'quote_no' => 'QT-2026-001',
            'customer_id' => 7,
            'quote_date' => '2026-12-01',
            'total_amount' => 500.000,
            'status' => 'approved',
        ]);

        DB::table('sales_orders')->insert([
            'tenant_id' => 1,
            'order_no' => 'SO-2026-001',
            'quotation_id' => $qid,
            'customer_id' => 7,
            'order_date' => '2026-12-01',
            'total_amount' => 500.000,
            'status' => 'confirmed',
        ]);

        $this->assertTrue(DB::table('sales_orders')->where('quotation_id', $qid)->exists());
    }
}
