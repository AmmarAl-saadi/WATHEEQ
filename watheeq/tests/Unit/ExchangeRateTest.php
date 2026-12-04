<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Corporate\ExchangeRateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExchangeRateTest extends TestCase
{
    private ExchangeRateService $fx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new ExchangeRateService();

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('currency', 10)->default('JOD');
            $t->timestamps();
        });
        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('currency', 10);
            $t->string('base_currency', 10)->default('JOD');
            $t->decimal('rate', 18, 8);
            $t->date('effective_from');
            $t->timestamps();
        });

        DB::table('tenants')->insert(['id' => 1, 'name' => 'شركة الأردن', 'currency' => 'JOD']);
        DB::table('tenants')->insert(['id' => 2, 'name' => 'شركة دولية', 'currency' => 'USD']);
    }

    public function test_the_base_currency_is_always_one(): void
    {
        $this->assertSame(1.0, $this->fx->rate(1, 'JOD'));
        $this->assertSame(1.0, $this->fx->rate(1, 'jod'));
    }

    public function test_a_document_uses_the_rate_effective_on_its_own_date(): void
    {
        $this->fx->upsertRate(1, 'USD', 0.705, '2026-01-01');
        $this->fx->upsertRate(1, 'USD', 0.710, '2026-07-01');

        $this->assertSame(0.705, $this->fx->rate(1, 'USD', '2026-03-15'));
        $this->assertSame(0.710, $this->fx->rate(1, 'USD', '2026-09-15'));
    }

    public function test_a_later_rate_supersedes_an_earlier_one_but_does_not_rewrite_it(): void
    {
        $this->fx->upsertRate(1, 'EUR', 0.780, '2026-01-01');
        $this->fx->upsertRate(1, 'EUR', 0.790, '2026-02-01');

        $this->assertSame(0.780, $this->fx->rate(1, 'EUR', '2026-01-20'));
        $this->assertSame(0.790, $this->fx->rate(1, 'EUR', '2026-02-20'));
    }

    public function test_a_historical_rate_cannot_be_rewritten_but_the_same_value_is_idempotent(): void
    {
        $id = $this->fx->upsertRate(1, 'USD', 0.705, '2026-01-01');
        $this->assertSame($id, $this->fx->upsertRate(1, 'USD', 0.705, '2026-01-01'));

        $this->expectException(AccountingException::class);
        $this->fx->upsertRate(1, 'USD', 0.99, '2026-01-01');
    }

    public function test_a_rate_for_the_base_currency_is_refused(): void
    {
        $this->expectException(AccountingException::class);
        $this->fx->upsertRate(1, 'JOD', 1.0);
    }

    public function test_an_unknown_currency_has_no_rate(): void
    {
        $this->expectException(AccountingException::class);
        $this->fx->rate(1, 'GBP', '2026-01-01');
    }

    public function test_conversion_goes_through_the_base_currency(): void
    {
        $this->fx->upsertRate(1, 'USD', 0.708, '2026-01-01');
        $this->fx->upsertRate(1, 'EUR', 0.780, '2026-01-01');

        // 100 USD = 70.800 JOD; 70.800 JOD / 0.780 = 90.769 EUR
        $this->assertSame(70.8, $this->fx->convert(1, 100, 'USD', 'JOD', '2026-02-01'));
        $this->assertSame(90.769, $this->fx->convert(1, 100, 'USD', 'EUR', '2026-02-01'));
        $this->assertSame(100.0, $this->fx->convert(1, 100, 'USD', 'USD'));
    }

    public function test_rates_are_isolated_per_tenant(): void
    {
        $this->fx->upsertRate(1, 'USD', 0.708, '2026-01-01');

        $this->expectException(AccountingException::class);
        // Tenant 2's base currency is USD, so the same lookup is a foreign one for it.
        $this->fx->rate(2, 'EUR', '2026-02-01');
    }
}
