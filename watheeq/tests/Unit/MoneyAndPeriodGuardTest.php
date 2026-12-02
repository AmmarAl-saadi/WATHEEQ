<?php

namespace Tests\Unit;

use App\Services\Accounting\Money;
use App\Services\Accounting\PeriodClosedException;
use App\Services\Accounting\PeriodGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MoneyAndPeriodGuardTest extends TestCase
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

        Schema::create('fiscal_periods', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('fiscal_year_id');
            $t->string('name');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status')->default('open');
        });
    }

    public function test_money_renders_three_decimals_for_jod(): void
    {
        $this->assertSame('1,160.000', Money::format(1160));
        $this->assertSame('0.001', Money::format(0.001));
    }

    public function test_period_guard_rejects_closed_fiscal_period(): void
    {
        $fyId = DB::table('fiscal_years')->insertGetId([
            'tenant_id' => 1,
            'title' => 'FY 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
        ]);

        DB::table('fiscal_periods')->insert([
            'tenant_id' => 1,
            'fiscal_year_id' => $fyId,
            'name' => 'Nov 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'status' => 'closed',
        ]);

        $this->expectException(PeriodClosedException::class);
        PeriodGuard::assertOpen('2026-11-15', 1);
    }
}
