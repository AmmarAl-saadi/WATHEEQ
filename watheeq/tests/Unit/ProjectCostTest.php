<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Projects\ProjectCostService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProjectCostTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('currency')->default('JOD');
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('code');
            $t->string('name');
            $t->string('type')->default('asset');
            $t->decimal('balance', 15, 3)->default(0);
            $t->string('currency')->default('JOD');
            $t->timestamps();
        });
        Schema::create('posting_rules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('role');
            $t->string('account_code');
            $t->timestamps();
        });
        Schema::create('document_sequences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('doc_type');
            $t->integer('year');
            $t->integer('next_number')->default(1);
            $t->timestamps();
        });
        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('entry_no');
            $t->date('date');
            $t->string('narration');
            $t->decimal('total_debit', 15, 3)->default(0);
            $t->decimal('total_credit', 15, 3)->default(0);
            $t->string('status')->default('posted');
            $t->string('document_status')->nullable();
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('source_posting_key')->nullable();
            $t->unsignedBigInteger('reversal_of_id')->nullable();
            $t->timestamp('posted_at')->nullable();
            $t->string('created_by')->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->string('reversal_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('journal_entry_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('journal_entry_id');
            $t->unsignedBigInteger('account_id');
            $t->unsignedBigInteger('cost_center_id')->nullable();
            $t->decimal('debit', 15, 3)->default(0);
            $t->decimal('credit', 15, 3)->default(0);
            $t->string('description')->nullable();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('action');
            $t->string('auditable_type')->nullable();
            $t->unsignedBigInteger('auditable_id')->nullable();
            $t->text('before_json')->nullable();
            $t->text('after_json')->nullable();
            $t->text('reason')->nullable();
            $t->string('ip')->nullable();
            $t->string('user_agent')->nullable();
            $t->string('correlation_id')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('fiscal_years', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('title');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status')->default('open');
        });
        Schema::create('system_preferences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
        });
        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('name');
            $t->string('type')->default('customer');
            $t->decimal('balance', 15, 3)->default(0);
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('code');
            $t->string('name');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('contract_value', 15, 3)->default(0);
            $t->decimal('expected_cost', 15, 3)->default(0);
            $t->decimal('actual_cost', 15, 3)->default(0);
            $t->string('status')->default('in_progress');
        });
        Schema::create('project_costs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('project_id');
            $t->string('cost_type');
            $t->decimal('amount', 15, 3)->default(0);
            $t->unsignedBigInteger('journal_entry_id')->nullable();
            $t->date('cost_date');
            $t->timestamps();
        });

        DB::table('tenants')->insert(['id' => 1, 'name' => 'Tenant A', 'currency' => 'JOD']);
        DB::table('tenants')->insert(['id' => 2, 'name' => 'Tenant B', 'currency' => 'JOD']);

        DB::table('accounts')->insert([
            ['id' => 1, 'tenant_id' => 1, 'code' => '101', 'name' => 'Cash', 'type' => 'asset', 'balance' => 0],
            ['id' => 2, 'tenant_id' => 1, 'code' => '505', 'name' => 'General expense', 'type' => 'expense', 'balance' => 0],
            ['id' => 3, 'tenant_id' => 1, 'code' => '201', 'name' => 'Payable', 'type' => 'liability', 'balance' => 0],
        ]);
        DB::table('posting_rules')->insert([
            ['tenant_id' => 1, 'role' => 'cash', 'account_code' => '101'],
            ['tenant_id' => 1, 'role' => 'general_expense', 'account_code' => '505'],
            ['tenant_id' => 1, 'role' => 'payable', 'account_code' => '201'],
        ]);

        DB::table('projects')->insert([
            ['id' => 10, 'tenant_id' => 1, 'code' => 'PRJ-1', 'name' => 'Tower A', 'contract_value' => 10000, 'expected_cost' => 6000, 'actual_cost' => 0, 'status' => 'in_progress'],
            ['id' => 20, 'tenant_id' => 2, 'code' => 'PRJ-B', 'name' => 'Other tenant project', 'contract_value' => 5000, 'expected_cost' => 1000, 'actual_cost' => 0, 'status' => 'in_progress'],
        ]);
    }

    public function test_project_cost_posts_a_balanced_journal_and_updates_actual_cost(): void
    {
        $id = app(ProjectCostService::class)->add(1, 10, [
            'cost_type' => 'material',
            'amount' => 1250.500,
            'cost_date' => date('Y-m-d'),
            'payment_method' => 'cash',
            'description' => 'Steel delivery',
        ]);

        $cost = DB::table('project_costs')->where('id', $id)->first();
        $this->assertNotNull($cost->journal_entry_id, 'cost must be linked to a ledger entry');

        $entry = DB::table('journal_entries')->where('id', $cost->journal_entry_id)->first();
        $this->assertSame('project_cost', $entry->source_type);
        $this->assertEquals(1250.5, (float) $entry->total_debit);
        $this->assertEquals(1250.5, (float) $entry->total_credit);
        $this->assertSame(2, DB::table('journal_entry_lines')->where('journal_entry_id', $entry->id)->count());

        $this->assertEquals(1250.5, (float) DB::table('projects')->where('id', 10)->value('actual_cost'));
        // Cash is debit-nature: paying out reduces it.
        $this->assertEquals(-1250.5, (float) DB::table('accounts')->where('id', 1)->value('balance'));
        $this->assertEquals(1250.5, (float) DB::table('accounts')->where('id', 2)->value('balance'));
    }

    public function test_project_cost_rejects_a_zero_amount(): void
    {
        $this->expectException(AccountingException::class);
        app(ProjectCostService::class)->add(1, 10, ['amount' => 0, 'cost_date' => date('Y-m-d')]);
    }

    public function test_project_cost_cannot_touch_another_tenants_project(): void
    {
        $this->expectException(AccountingException::class);
        app(ProjectCostService::class)->add(1, 20, ['amount' => 100, 'cost_date' => date('Y-m-d')]);
    }

    public function test_summary_reports_posted_cost_margin_and_budget_consumption(): void
    {
        // Contract 10000, budget 6000, posted cost 3000 => margin 7000, 50% of budget.
        foreach ([1000, 2000] as $amount) {
            app(ProjectCostService::class)->add(1, 10, [
                'cost_type' => 'labor', 'amount' => $amount, 'cost_date' => date('Y-m-d'), 'payment_method' => 'payable',
            ]);
        }

        $summary = app(ProjectCostService::class)->summary(1, 10);

        $this->assertEquals(3000.0, $summary['cost_posted']);
        $this->assertEquals(3000.0, $summary['by_type']['labor']);
        $this->assertEquals(7000.0, $summary['margin']);
        $this->assertEquals(50.0, $summary['budget_consumed']);
        $this->assertSame(2, $summary['entries']);
    }
}
