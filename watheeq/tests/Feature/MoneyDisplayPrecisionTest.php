<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * CT-02 / CT-16 / §01-04 / §02-06 — JOD has three decimals (fils). Blade used to
 * print 124 money figures with two, so a stored 100.123 rendered as 100.12 and
 * column totals did not add up on screen.
 */
class MoneyDisplayPrecisionTest extends TestCase
{
    public function test_no_view_renders_money_with_two_decimals(): void
    {
        $offenders = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'))
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $source = file_get_contents($file->getPathname());
            if (preg_match_all('/number_format\(([^)]*), 2\)/', $source, $matches)) {
                foreach ($matches[0] as $match) {
                    $offenders[] = $file->getFilename() . ': ' . $match;
                }
            }
        }

        $this->assertSame([], $offenders, 'Money must render with 3 decimals (JOD fils): ' . implode(' | ', $offenders));
    }

    public function test_money_formatter_is_the_three_decimal_standard(): void
    {
        $this->assertSame('1,234.568', \App\Services\Accounting\Money::format(1234.5678));
        $this->assertSame('0.001', \App\Services\Accounting\Money::format(0.0005));
    }
}
