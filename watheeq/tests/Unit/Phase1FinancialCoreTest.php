<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\ApprovalService;
use App\Services\Accounting\TaxEngineService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase1FinancialCoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('approval_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('document_type');
            $t->unsignedBigInteger('document_id');
            $t->string('action');
            $t->unsignedBigInteger('actor_id');
            $t->string('material_hash')->nullable();
            $t->text('reason')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('tax_codes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('code');
            $t->string('name');
            $t->string('category');
            $t->timestamps();
        });

        Schema::create('tax_rules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('tax_code_id');
            $t->decimal('rate', 8, 4);
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('legal_reference')->nullable();
            $t->timestamps();
        });
    }

    public function test_maker_checker_rejects_self_approval(): void
    {
        $fields = ['total' => 1160.000, 'customer_id' => 5];
        ApprovalService::submit(1, 'invoice', 101, 1, $fields);

        $this->expectException(AccountingException::class);
        ApprovalService::approve(1, 'invoice', 101, 1, $fields);
    }

    public function test_approval_succeeds_for_different_checker_and_unchanged_fields(): void
    {
        $fields = ['total' => 1160.000, 'customer_id' => 5];
        ApprovalService::submit(1, 'invoice', 102, 1, $fields);
        ApprovalService::approve(1, 'invoice', 102, 2, $fields);

        $this->assertTrue(
            DB::table('approval_logs')
                ->where('document_id', 102)
                ->where('action', 'approved')
                ->exists()
        );
    }

    public function test_effective_dated_tax_rule_resolves_historically(): void
    {
        $codeId = DB::table('tax_codes')->insertGetId([
            'tenant_id' => 1,
            'code' => 'GST16',
            'name' => 'General Sales Tax',
            'category' => 'standard',
        ]);

        DB::table('tax_rules')->insert([
            ['tenant_id' => 1, 'tax_code_id' => $codeId, 'rate' => 16.0, 'effective_from' => '2020-01-01', 'effective_to' => '2026-12-31', 'is_active' => true],
            ['tenant_id' => 1, 'tax_code_id' => $codeId, 'rate' => 18.0, 'effective_from' => '2027-01-01', 'effective_to' => null, 'is_active' => true],
        ]);

        $old = TaxEngineService::resolveRule(1, 'GST16', '2026-06-01');
        $new = TaxEngineService::resolveRule(1, 'GST16', '2027-02-01');

        $this->assertEquals(16.0, (float) $old->rate);
        $this->assertEquals(18.0, (float) $new->rate);
    }
}
