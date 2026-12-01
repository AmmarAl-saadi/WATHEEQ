<?php

namespace Tests\Unit;

use App\Services\Accounting\Money;
use PHPUnit\Framework\TestCase;

class GoldenCasesTest extends TestCase
{
    public function test_gc01_sale_of_1000_jod_plus_16_percent_tax_balances(): void
    {
        $net = Money::fromDecimal('1000.000');
        $tax = (int) round($net * 0.16);
        $ar = $net + $tax;
        $cogs = Money::fromDecimal('600.000');

        $totalDebits = $ar + $cogs;
        $totalCredits = $net + $tax + $cogs;

        $this->assertSame(1160000, $ar);
        $this->assertSame(160000, $tax);
        $this->assertSame(1760000, $totalDebits);
        $this->assertSame($totalDebits, $totalCredits);
    }

    public function test_gc02_inclusive_price_116_at_16_percent_gives_base_100_and_tax_16(): void
    {
        $gross = 116.0;
        $net = round($gross / 1.16, 3);
        $tax = round($gross - $net, 3);

        $this->assertSame(100.0, $net);
        $this->assertSame(16.0, $tax);
    }
}
