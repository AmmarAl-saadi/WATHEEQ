<?php

namespace Tests\Unit;

use App\Services\Accounting\FinancialStatementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinancialStatementTest extends TestCase
{
    private FinancialStatementService $statements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->statements = new FinancialStatementService();

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('currency', 10)->default('JOD');
            $t->timestamps();
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('code');
            $t->string('name');
            $t->string('type');
            $t->decimal('balance', 15, 3)->default(0);
            $t->string('currency', 10)->default('JOD');
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->timestamps();
        });
        Schema::create('posting_rules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('role', 40);
            $t->string('account_code', 20);
            $t->timestamps();
        });
        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('entry_no', 50);
            $t->date('date');
            $t->string('narration')->nullable();
            $t->string('status', 20)->default('posted');
            $t->string('source_type', 40)->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->timestamps();
        });
        Schema::create('journal_entry_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('journal_entry_id');
            $t->unsignedBigInteger('account_id');
            $t->decimal('debit', 15, 3)->default(0);
            $t->decimal('credit', 15, 3)->default(0);
            $t->string('description')->nullable();
            $t->timestamps();
        });

        DB::table('tenants')->insert(['id' => 1, 'name' => 'شركة الاختبار', 'currency' => 'JOD']);

        foreach ([
            ['code' => '101', 'name' => 'الصندوق', 'type' => 'asset'],
            ['code' => '104', 'name' => 'الذمم المدينة', 'type' => 'asset'],
            ['code' => '302', 'name' => 'الأرباح المحتجزة', 'type' => 'equity'],
            ['code' => '401', 'name' => 'إيرادات المبيعات', 'type' => 'revenue'],
            ['code' => '501', 'name' => 'تكلفة البضاعة المباعة', 'type' => 'expense'],
        ] as $i => $account) {
            DB::table('accounts')->insert($account + [
                'id' => $i + 1, 'tenant_id' => 1, 'balance' => 0, 'currency' => 'JOD', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // 2025-12-31 capital injection: opening cash 5,000
        $this->entry('2025-12-31', 'إيداع رأس المال', 'capital', [
            ['101', 5000, 0], ['302', 0, 5000],
        ]);
        // 2026-01-10 credit sale: cash 1,000 / revenue 1,000
        $this->entry('2026-01-10', 'فاتورة مبيعات INV-1', 'invoice', [
            ['101', 1000, 0], ['401', 0, 1000],
        ]);
        // 2026-02-10 expense paid in cash: 400
        $this->entry('2026-02-10', 'مصروف نقدي', 'expense', [
            ['501', 400, 0], ['101', 0, 400],
        ]);
        // 2026-03-01 shareholder loan: financing inflow 2,000
        $this->entry('2026-03-01', 'قرض من الشريك', 'capital', [
            ['101', 2000, 0], ['302', 0, 2000],
        ]);
    }

    private function entry(string $date, string $narration, string $sourceType, array $lines): void
    {
        $id = DB::table('journal_entries')->insertGetId([
            'tenant_id' => 1, 'entry_no' => 'JV-' . uniqid(), 'date' => $date,
            'narration' => $narration, 'status' => 'posted', 'source_type' => $sourceType,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as [$code, $debit, $credit]) {
            $accountId = DB::table('accounts')->where('code', $code)->value('id');
            DB::table('journal_entry_lines')->insert([
                'journal_entry_id' => $id, 'account_id' => $accountId,
                'debit' => $debit, 'credit' => $credit, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_the_balance_sheet_balances_and_includes_the_current_period_profit(): void
    {
        // The row labels are looked up by their Arabic source text.
        app()->setLocale('ar');

        $bs = $this->statements->balanceSheet(1, '2026-12-31');

        $this->assertTrue($bs['balanced'], 'Assets must equal liabilities plus equity.');
        // Cash: 5,000 + 1,000 - 400 + 2,000 = 7,600
        $this->assertSame(7600.0, $bs['totals']['assets']);
        // Capital 5,000 + loan 2,000 + unclosed profit 600
        $this->assertSame(7600.0, $bs['totals']['equity']);
        $this->assertSame(0.0, $bs['totals']['liabilities']);

        $profitRows = array_values(array_filter($bs['equity'], fn ($row) => str_contains($row['name'], 'أرباح الفترة')));
        $this->assertCount(1, $profitRows);
        $this->assertSame(600.0, $profitRows[0]['amount']);
    }

    public function test_the_balance_sheet_excludes_entries_after_the_as_of_date(): void
    {
        $bs = $this->statements->balanceSheet(1, '2026-01-31');

        // cash 5,000 + 1,000 = 6,000, profit 1,000, capital 5,000
        $this->assertSame(6000.0, $bs['totals']['assets']);
        $this->assertTrue($bs['balanced']);
    }

    public function test_the_income_statement_nets_revenue_against_expenses_in_the_window(): void
    {
        $is = $this->statements->incomeStatement(1, '2026-01-01', '2026-02-28');

        $this->assertSame(1000.0, $is['totals']['revenue']);
        $this->assertSame(400.0, $is['totals']['expenses']);
        $this->assertSame(600.0, $is['totals']['net']);
        $this->assertCount(1, $is['revenue']);
        $this->assertSame('إيرادات المبيعات', $is['revenue'][0]['name']);
    }

    public function test_cash_flow_classifies_operating_and_financing_movements(): void
    {
        $cf = $this->statements->cashFlow(1, '2026-01-01', '2026-12-31');

        $this->assertSame(5000.0, $cf['opening']);
        $this->assertSame(600.0, $cf['totals']['operating']);
        $this->assertSame(2000.0, $cf['totals']['financing']);
        $this->assertSame(0.0, $cf['totals']['investing']);
        $this->assertSame(2600.0, $cf['net']);
        $this->assertSame(7600.0, $cf['closing']);
        // The invoice inflow and the cash expense; the capital line is financing.
        $this->assertCount(2, $cf['operating']);
    }

    public function test_cash_flow_without_a_mapped_cash_account_returns_zeroes(): void
    {
        Schema::drop('posting_rules');

        $cf = $this->statements->cashFlow(1, '2026-01-01', '2026-12-31');

        $this->assertSame(0.0, $cf['closing']);
        $this->assertSame([], $cf['operating']);
    }
}
