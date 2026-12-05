<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Procurement\ProcurementService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProcurementChainTest extends TestCase
{
    private ProcurementService $procurement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->procurement = new ProcurementService();

        Schema::create('document_sequences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('doc_type', 40);
            $t->unsignedInteger('year');
            $t->unsignedInteger('next_number')->default(1);
            $t->timestamps();
        });
        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('name');
            $t->string('type')->default('supplier');
            $t->string('phone')->nullable();
        });
        Schema::create('purchase_requisitions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('req_no', 50);
            $t->unsignedBigInteger('requested_by');
            $t->string('status', 30)->default('draft');
            $t->string('title', 180)->nullable();
            $t->text('description')->nullable();
            $t->date('needed_by')->nullable();
            $t->decimal('estimated_total', 15, 3)->default(0);
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_requisition_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('requisition_id');
            $t->string('description', 255);
            $t->decimal('qty', 15, 3)->default(1);
            $t->decimal('unit_price', 15, 3)->default(0);
            $t->decimal('line_total', 15, 3)->default(0);
            $t->timestamps();
        });
        Schema::create('rfqs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('requisition_id')->nullable();
            $t->string('rfq_no', 50);
            $t->string('status', 30)->default('open');
            $t->date('due_date')->nullable();
            $t->json('invited_suppliers')->nullable();
            $t->unsignedBigInteger('awarded_quote_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('supplier_quotes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('rfq_id');
            $t->unsignedBigInteger('supplier_id');
            $t->decimal('quoted_total', 15, 3)->default(0);
            $t->boolean('selected')->default(false);
            $t->unsignedInteger('lead_days')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('purchase_order_id')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('po_no')->unique();
            $t->date('po_date');
            $t->unsignedBigInteger('supplier_id')->nullable();
            $t->decimal('total_amount', 15, 3)->default(0);
            $t->decimal('tax_amount', 15, 3)->default(0);
            $t->string('status', 30)->default('approved');
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('requisition_id')->nullable();
            $t->unsignedBigInteger('quote_id')->nullable();
            $t->timestamps();
        });

        DB::table('contacts')->insert([
            ['id' => 1, 'tenant_id' => 1, 'name' => 'مورد أ', 'type' => 'supplier'],
            ['id' => 2, 'tenant_id' => 1, 'name' => 'مورد ب', 'type' => 'supplier'],
            ['id' => 3, 'tenant_id' => 2, 'name' => 'مورد الشركة الأخرى', 'type' => 'supplier'],
        ]);
    }

    public function test_full_chain_produces_numbered_documents_in_order(): void
    {
        $req = $this->procurement->createRequisition(1, 7, ['title' => 'أجهزة حاسوب'], [
            ['description' => 'لابتوب', 'qty' => 2, 'unit_price' => 750],
            ['description' => 'شاشة', 'qty' => 3, 'unit_price' => 100],
        ]);

        $this->assertSame('submitted', $req->status);
        $this->assertStringStartsWith('PR-', $req->req_no);
        $this->assertEquals(1800.0, (float) $req->estimated_total);
        $this->assertCount(2, DB::table('purchase_requisition_lines')->where('requisition_id', $req->id)->get());

        $this->procurement->approveRequisition(1, $req->id, 9);
        $this->assertSame('approved', DB::table('purchase_requisitions')->where('id', $req->id)->value('status'));

        $rfq = $this->procurement->openRfq(1, $req->id, '2026-12-20', [1, 2]);
        $this->assertStringStartsWith('RFQ-', $rfq->rfq_no);
        $this->assertSame('sourcing', DB::table('purchase_requisitions')->where('id', $req->id)->value('status'));

        $cheap = $this->procurement->recordQuote(1, $rfq->id, 1, 2500, 14);
        $dear = $this->procurement->recordQuote(1, $rfq->id, 2, 3200, 7);

        $this->procurement->award(1, $cheap->id);
        $this->assertTrue((bool) DB::table('supplier_quotes')->where('id', $cheap->id)->value('selected'));
        $this->assertFalse((bool) DB::table('supplier_quotes')->where('id', $dear->id)->value('selected'));
        $this->assertSame('awarded', DB::table('rfqs')->where('id', $rfq->id)->value('status'));

        $po = $this->procurement->createPurchaseOrder(1, $cheap->id);

        $this->assertStringStartsWith('PO-', $po->po_no);
        $this->assertEquals(2500.0, (float) $po->total_amount);
        $this->assertEquals(1, (int) $po->supplier_id);
        $this->assertEquals($req->id, (int) $po->requisition_id);
        $this->assertSame('closed', DB::table('rfqs')->where('id', $rfq->id)->value('status'));
        $this->assertSame('ordered', DB::table('purchase_requisitions')->where('id', $req->id)->value('status'));
        $this->assertEquals($po->id, (int) DB::table('supplier_quotes')->where('id', $cheap->id)->value('purchase_order_id'));
    }

    public function test_rfq_requires_an_approved_requisition(): void
    {
        $req = $this->procurement->createRequisition(1, 7, ['title' => 'توريد'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 10],
        ]);

        $this->expectException(AccountingException::class);
        $this->procurement->openRfq(1, $req->id, null, [1]);
    }

    public function test_a_supplier_from_another_tenant_cannot_be_invited(): void
    {
        $req = $this->procurement->createRequisition(1, 7, ['title' => 'توريد'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 10],
        ]);
        $this->procurement->approveRequisition(1, $req->id, 9);

        $this->expectException(AccountingException::class);
        $this->procurement->openRfq(1, $req->id, null, [3]);
    }

    public function test_another_tenants_requisition_is_invisible(): void
    {
        $req = $this->procurement->createRequisition(2, 7, ['title' => 'خاص بالشركة الثانية'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 99],
        ]);

        $this->expectException(ModelNotFoundException::class);
        $this->procurement->approveRequisition(1, $req->id, 9);
    }

    public function test_a_quote_cannot_be_recorded_twice_for_the_same_supplier(): void
    {
        $req = $this->procurement->createRequisition(1, 7, ['title' => 'توريد'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 10],
        ]);
        $this->procurement->approveRequisition(1, $req->id, 9);
        $rfq = $this->procurement->openRfq(1, $req->id, null, [1]);
        $this->procurement->recordQuote(1, $rfq->id, 1, 100);

        $this->expectException(AccountingException::class);
        $this->procurement->recordQuote(1, $rfq->id, 1, 90);
    }

    public function test_purchase_order_requires_award_and_is_issued_once(): void
    {
        $req = $this->procurement->createRequisition(1, 7, ['title' => 'توريد'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 10],
        ]);
        $this->procurement->approveRequisition(1, $req->id, 9);
        $rfq = $this->procurement->openRfq(1, $req->id, null, [1]);
        $quote = $this->procurement->recordQuote(1, $rfq->id, 1, 100);

        // Exception text is Arabic in the Arabic interface.
        app()->setLocale('ar');

        try {
            $this->procurement->createPurchaseOrder(1, $quote->id);
            $this->fail('A PO must not be issued from an unawarded quote.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('مُرسَّى', $e->getMessage());
        }

        $this->procurement->award(1, $quote->id);
        $this->procurement->createPurchaseOrder(1, $quote->id);

        $this->expectException(AccountingException::class);
        $this->procurement->createPurchaseOrder(1, $quote->id);
    }

    public function test_document_numbers_are_independent_per_tenant(): void
    {
        $mine = $this->procurement->createRequisition(1, 7, ['title' => 'أ'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 1],
        ]);
        $theirs = $this->procurement->createRequisition(2, 8, ['title' => 'ب'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 1],
        ]);

        // Each tenant has its own sequence: tenant 2's first request is 000001,
        // not 000002 just because tenant 1 already consumed a number.
        $this->assertStringEndsWith('000001', $mine->req_no);
        $this->assertStringEndsWith('000001', $theirs->req_no);

        $mineSecond = $this->procurement->createRequisition(1, 7, ['title' => 'ج'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 1],
        ]);
        $theirsSecond = $this->procurement->createRequisition(2, 8, ['title' => 'د'], [
            ['description' => 'بند', 'qty' => 1, 'unit_price' => 1],
        ]);
        $this->assertStringEndsWith('000002', $mineSecond->req_no);
        $this->assertStringEndsWith('000002', $theirsSecond->req_no);
    }
}
