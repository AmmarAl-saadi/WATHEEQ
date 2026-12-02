<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AgingAndCreditService;
use App\Services\Accounting\YearEndCloseService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase1ServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('fiscal_years', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('title');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status')->default('open');
        });
    }

    public function test_year_end_close_locks_fiscal_year_and_returns_net_profit(): void
    {
        $fyId = DB::table('fiscal_years')->insertGetId([
            'tenant_id' => 1,
            'title' => 'FY 2025',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'status' => 'open',
        ]);

        $netProfit = YearEndCloseService::closeYear(1, $fyId, 10000.000, 6500.000);

        $this->assertSame(3500.0, $netProfit);
        $this->assertSame('closed', DB::table('fiscal_years')->where('id', $fyId)->value('status'));
    }

    public function test_aging_buckets_and_credit_limit_enforcement(): void
    {
        $this->assertSame('current', AgingAndCreditService::bucket('2026-12-01', '2026-12-01'));
        $this->assertSame('1_30', AgingAndCreditService::bucket('2026-11-01', '2026-12-01'));
        $this->assertSame('90_plus', AgingAndCreditService::bucket('2026-08-01', '2026-12-01'));

        $this->expectException(AccountingException::class);
        AgingAndCreditService::checkCreditLimit(800.0, 300.0, 1000.0);
    }
}
