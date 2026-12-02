<?php

namespace App\Services\Accounting;

/**
 * Money helpers. JOD has 3 decimals (fils). All ledger arithmetic is done on
 * integer fils so that sums of lines can be compared exactly (no float drift).
 */
final class Money
{
    public const DECIMALS = 3;

    public static function round(float|int|string|null $v, int $dp = self::DECIMALS): float
    {
        return round((float) $v, $dp, PHP_ROUND_HALF_UP);
    }

    public static function toFils(float|int|string|null $v): int
    {
        return (int) round(self::round($v) * 1000);
    }

    public static function fromFils(int $fils): float
    {
        return $fils / 1000;
    }

    public static function format(float|int|string|null $v, int $dp = self::DECIMALS): string
    {
        return number_format(self::round($v, $dp), $dp, '.', ',');
    }
}
