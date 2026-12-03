<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\DocumentLifecycleService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * CT-07 / CT-08 / §02-02 — posted documents are immutable and the only way out
 * of `posted` is a reversal.
 */
class DocumentLifecycleImmutabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('document_status')->default('draft');
            $t->string('notes')->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->timestamps();
        });
    }

    private function document(string $status, int $tenantId = 1): int
    {
        return DB::table('invoices')->insertGetId([
            'tenant_id' => $tenantId,
            'document_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_posted_document_cannot_be_edited(): void
    {
        $id = $this->document('posted');

        $this->expectException(AccountingException::class);
        DocumentLifecycleService::update(1, 'invoices', $id, ['notes' => 'changed after posting']);
    }

    public function test_a_posted_document_can_only_leave_posting_by_reversal(): void
    {
        $id = $this->document('posted');

        DocumentLifecycleService::reverse(1, 'invoices', $id);

        $this->assertSame('reversed', DB::table('invoices')->where('id', $id)->value('document_status'));
    }

    public function test_a_reversed_document_is_frozen(): void
    {
        $id = $this->document('reversed');

        $this->expectException(AccountingException::class);
        DocumentLifecycleService::update(1, 'invoices', $id, ['notes' => 'late edit']);
    }

    public function test_a_draft_document_is_editable_and_follows_the_transition_map(): void
    {
        $id = $this->document('draft');

        DocumentLifecycleService::update(1, 'invoices', $id, ['notes' => 'draft edit'], 'submitted');

        $row = DB::table('invoices')->where('id', $id)->first();
        $this->assertSame('submitted', $row->document_status);
        $this->assertSame('draft edit', $row->notes);
    }

    public function test_posting_a_document_twice_is_rejected(): void
    {
        $id = $this->document('draft');
        DocumentLifecycleService::markPosted(1, 'invoices', $id);

        $this->expectException(AccountingException::class);
        DocumentLifecycleService::markPosted(1, 'invoices', $id);
    }

    public function test_another_tenant_cannot_touch_the_document(): void
    {
        $id = $this->document('draft', 1);

        $this->expectException(AccountingException::class);
        DocumentLifecycleService::update(2, 'invoices', $id, ['notes' => 'cross tenant']);
    }
}
