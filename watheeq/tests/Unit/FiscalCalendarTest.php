<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\PeriodClosedException;
use App\Services\Accounting\PeriodGuard;
use App\Services\Accounting\YearEndCloseService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * §02-04 — `fiscal_periods` is now read by PeriodGuard and written by the
 * fiscal calendar; year-end close closes the year and every period inside it.
 */
class FiscalCalendarTest extends TestCase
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
            $t->timestamps();
        });

        Schema::create('fiscal_periods', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('fiscal_year_id');
            $t->string('name');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status')->default('open');
            $t->timestamps();
        });
    }

    private function year(): int
    {
        return DB::table('fiscal_years')->insertGetId([
            'tenant_id' => 1,
            'title' => 'السنة المالية 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'open',
        ]);
    }

    public function test_closing_a_period_blocks_a_posting_inside_it(): void
    {
        $yearId = $this->year();
        DB::table('fiscal_periods')->insert([
            'tenant_id' => 1,
            'fiscal_year_id' => $yearId,
            'name' => 'كانون الثاني 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'status' => 'closed',
        ]);

        $this->expectException(PeriodClosedException::class);
        PeriodGuard::assertOpen('2026-01-15', 1);
    }

    public function test_a_date_in_an_open_period_still_posts(): void
    {
        $yearId = $this->year();
        DB::table('fiscal_periods')->insert([
            'tenant_id' => 1,
            'fiscal_year_id' => $yearId,
            'name' => 'شباط 2026',
            'start_date' => '2026-02-01',
            'end_date' => '2026-02-28',
            'status' => 'open',
        ]);

        PeriodGuard::assertOpen('2026-02-10', 1);
        $this->assertTrue(true);
    }

    public function test_year_end_close_closes_the_year_and_every_period(): void
    {
        $yearId = $this->year();
        DB::table('fiscal_periods')->insert([
            'tenant_id' => 1,
            'fiscal_year_id' => $yearId,
            'name' => 'Q1',
            'start_date' => '2026-01-01',
            'end_date' => '2026-03-31',
            'status' => 'open',
        ]);

        $net = YearEndCloseService::closeYear(1, $yearId, 1000.500, 400.250);

        $this->assertSame(600.25, $net);
        $this->assertSame('closed', DB::table('fiscal_years')->where('id', $yearId)->value('status'));
        $this->assertSame('closed', DB::table('fiscal_periods')->where('fiscal_year_id', $yearId)->value('status'));
    }

    public function test_a_closed_year_cannot_be_closed_twice(): void
    {
        $yearId = $this->year();
        YearEndCloseService::closeYear(1, $yearId, 10, 5);

        $this->expectException(AccountingException::class);
        YearEndCloseService::closeYear(1, $yearId, 10, 5);
    }

    public function test_another_tenant_cannot_close_the_year(): void
    {
        $yearId = $this->year();

        $this->expectException(AccountingException::class);
        YearEndCloseService::closeYear(2, $yearId, 10, 5);
    }
}
