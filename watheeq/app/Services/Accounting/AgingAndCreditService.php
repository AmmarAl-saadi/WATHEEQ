<?php

namespace App\Services\Accounting;

use Carbon\Carbon;

class AgingAndCreditService
{
    public static function bucket(string $dueDate, string $asOfDate): string
    {
        $days = Carbon::parse($dueDate)->diffInDays(Carbon::parse($asOfDate), false);

        if ($days <= 0) {
            return 'current';
        }
        if ($days <= 30) {
            return '1_30';
        }
        if ($days <= 60) {
            return '31_60';
        }
        if ($days <= 90) {
            return '61_90';
        }
        return '90_plus';
    }

    public static function checkCreditLimit(float $currentBalance, float $newAmount, float $creditLimit): void
    {
        if ($creditLimit > 0 && ($currentBalance + $newAmount) > $creditLimit) {
            throw new AccountingException(t('تجاوز حد الائتمان المسموح به للعميل.'));
        }
    }
}
