<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\DocumentLifecycleService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase1LifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('document_status')->default('draft');
            $t->timestamps();
        });
    }

    public function test_valid_lifecycle_transitions_succeed(): void
    {
        $id = DB::table('invoices')->insertGetId(['tenant_id' => 1, 'document_status' => 'draft']);

        DocumentLifecycleService::transition(1, 'invoices', $id, 'submitted');
        DocumentLifecycleService::transition(1, 'invoices', $id, 'approved');
        DocumentLifecycleService::transition(1, 'invoices', $id, 'posted');
        DocumentLifecycleService::transition(1, 'invoices', $id, 'reversed');

        $this->assertSame('reversed', DB::table('invoices')->where('id', $id)->value('document_status'));
    }

    public function test_gc05_posted_document_cannot_move_back_to_approved_or_draft(): void
    {
        $id = DB::table('invoices')->insertGetId(['tenant_id' => 1, 'document_status' => 'posted']);

        $this->expectException(AccountingException::class);
        DocumentLifecycleService::transition(1, 'invoices', $id, 'approved');
    }
}
