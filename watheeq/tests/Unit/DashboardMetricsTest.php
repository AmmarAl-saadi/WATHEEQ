<?php

namespace Tests\Unit;

use App\Services\Reporting\DashboardMetricsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * §16-01 — the executive dashboard's six figures come from the ledger and the
 * operational tables, not from constants, and the project card is derived from
 * the contract itself.
 */
class DashboardMetricsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('type')->default('sale');
            $t->date('date');
            $t->decimal('grand_total', 15, 3)->default(0);
            $t->string('jofotara_status')->nullable();
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('code');
            $t->string('type');
            $t->decimal('balance', 15, 3)->default(0);
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('type')->default('customer');
            $t->decimal('balance', 15, 3)->default(0);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->decimal('cost_price', 15, 3)->default(0);
            $t->integer('quantity')->default(0);
            $t->integer('min_quantity')->default(5);
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->date('date');
        });

        Schema::create('journal_entry_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('journal_entry_id');
            $t->unsignedBigInteger('account_id');
            $t->decimal('debit', 15, 3)->default(0);
            $t->decimal('credit', 15, 3)->default(0);
        });

        Schema::create('cheques', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('cheque_no');
            $t->string('drawer_name');
            $t->decimal('amount', 15, 3)->default(0);
            $t->date('due_date');
            $t->string('status')->default('under_collection');
            $t->string('type')->default('received');
        });

        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('contract_value', 15, 3)->default(0);
            $t->decimal('expected_cost', 15, 3)->default(0);
            $t->decimal('actual_cost', 15, 3)->default(0);
            $t->decimal('cash_collected', 15, 3)->default(0);
            $t->integer('completion_percentage')->default(0);
        });
    }

    private function ledgerEntry(int $tenantId, int $accountId, float $debit, float $credit): void
    {
        $entryId = DB::table('journal_entries')->insertGetId(['tenant_id' => $tenantId, 'date' => now()->toDateString()]);
        DB::table('journal_entry_lines')->insert([
            'journal_entry_id' => $entryId,
            'account_id' => $accountId,
            'debit' => $debit,
            'credit' => $credit,
        ]);
    }

    public function test_profit_figures_are_derived_from_the_ledger(): void
    {
        $revenue = DB::table('accounts')->insertGetId(['tenant_id' => 1, 'code' => '401', 'type' => 'revenue', 'balance' => 0]);
        $expense = DB::table('accounts')->insertGetId(['tenant_id' => 1, 'code' => '505', 'type' => 'expense', 'balance' => 0]);
        $cogs = DB::table('accounts')->insertGetId(['tenant_id' => 1, 'code' => '501', 'type' => 'expense', 'balance' => 600]);

        $this->ledgerEntry(1, $revenue, 0, 1000);
        $this->ledgerEntry(1, $expense, 150, 0);
        $this->ledgerEntry(1, $cogs, 600, 0);

        $metrics = DashboardMetricsService::forTenant(1);

        $this->assertSame(1000.0, $metrics['revenue']);
        $this->assertSame(400.0, $metrics['gross_profit']);   // 1000 − 600 COGS
        $this->assertSame(250.0, $metrics['net_profit']);     // 1000 − 600 − 150
    }

    public function test_without_revenue_postings_sales_are_the_fallback(): void
    {
        DB::table('invoices')->insert([
            'tenant_id' => 1, 'type' => 'sale', 'date' => now()->toDateString(), 'grand_total' => 2500,
        ]);

        $metrics = DashboardMetricsService::forTenant(1);

        $this->assertSame(2500.0, $metrics['total_sales']);
        $this->assertSame(2500.0, $metrics['gross_profit']);
    }

    public function test_inventory_value_is_quantity_times_cost(): void
    {
        DB::table('products')->insert(['tenant_id' => 1, 'cost_price' => 3.5, 'quantity' => 10, 'min_quantity' => 2]);
        DB::table('products')->insert(['tenant_id' => 1, 'cost_price' => 2, 'quantity' => 1, 'min_quantity' => 4]);

        $metrics = DashboardMetricsService::forTenant(1);

        $this->assertSame(37.0, $metrics['inventory_value']);
        $this->assertSame(1, $metrics['low_stock']);
    }

    public function test_monthly_series_covers_six_months_in_order(): void
    {
        $metrics = DashboardMetricsService::forTenant(1);

        $this->assertCount(6, $metrics['monthly_sales']);
        $this->assertSame(now()->format('M'), $metrics['monthly_sales'][5]['short']);
    }

    public function test_the_project_card_reports_margin_and_progress(): void
    {
        $customer = DB::table('contacts')->insertGetId(['tenant_id' => 1, 'type' => 'customer', 'balance' => 0]);
        DB::table('projects')->insert([
            'code' => 'P-1', 'name' => 'برج الأعمال', 'customer_id' => $customer,
            'contract_value' => 25000, 'expected_cost' => 16000, 'actual_cost' => 10880,
            'cash_collected' => 15000, 'completion_percentage' => 75,
        ]);

        $card = DashboardMetricsService::projectCard(1);

        $this->assertNotNull($card);
        $this->assertSame(9000.0, $card['gross_profit']);
        $this->assertSame(36.0, $card['margin']);
        $this->assertSame(75, $card['completion']);
        $this->assertSame(68.0, $card['budget_consumed']);
        $this->assertSame(60.0, $card['cash_collected']);
    }

    public function test_another_tenant_sees_none_of_the_figures(): void
    {
        DB::table('invoices')->insert(['tenant_id' => 2, 'type' => 'sale', 'date' => now()->toDateString(), 'grand_total' => 999]);
        $customer = DB::table('contacts')->insertGetId(['tenant_id' => 2, 'type' => 'customer', 'balance' => 0]);
        DB::table('projects')->insert([
            'code' => 'P-2', 'name' => 'مشروع آخر', 'customer_id' => $customer,
            'contract_value' => 5000, 'expected_cost' => 4000,
        ]);

        $metrics = DashboardMetricsService::forTenant(1);

        $this->assertSame(0.0, $metrics['total_sales']);
        $this->assertNull($metrics['project']);
    }
}
