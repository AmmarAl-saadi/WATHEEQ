<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Procurement\DuplicateInvoiceDetectionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase2And3BatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('type')->default('purchase');
            $t->unsignedBigInteger('contact_id');
            $t->string('invoice_number');
        });
    }

    public function test_duplicate_supplier_invoice_reference_is_blocked(): void
    {
        DB::table('invoices')->insert([
            'tenant_id' => 1,
            'type' => 'purchase',
            'contact_id' => 9,
            'invoice_number' => 'SUP-2026-99',
        ]);

        $this->expectException(AccountingException::class);
        DuplicateInvoiceDetectionService::assertNotDuplicate(1, 9, 'SUP-2026-99');
    }
}
