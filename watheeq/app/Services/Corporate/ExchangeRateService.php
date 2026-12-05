<?php

namespace App\Services\Corporate;

use App\Services\Accounting\AccountingException;
use Illuminate\Support\Facades\DB;

/**
 * §13-01 — a foreign-currency document must be translated with the rate that
 * was effective on its own date, not with today's rate. Rates are stored per
 * tenant and currency with an effective date, so history stays reproducible.
 */
class ExchangeRateService
{
    public function baseCurrency(int $tenantId): string
    {
        return (string) (DB::table('tenants')->where('id', $tenantId)->value('currency') ?: 'JOD');
    }

    /** Immutable history: a new rate is a new row, never an edit of an old one. */
    public function upsertRate(int $tenantId, string $currency, float $rate, ?string $effectiveFrom = null): int
    {
        $currency = strtoupper(trim($currency));
        if ($currency === '') {
            throw new AccountingException(t('رمز العملة إلزامي.'));
        }
        if ($rate <= 0) {
            throw new AccountingException(t('سعر الصرف يجب أن يكون أكبر من صفر.'));
        }
        if ($currency === $this->baseCurrency($tenantId)) {
            throw new AccountingException(t('لا يمكن تسجيل سعر صرف للعملة الأساسية للمنشأة.'));
        }

        $effectiveFrom = $effectiveFrom ?: date('Y-m-d');

        $existing = DB::table('exchange_rates')
            ->where('tenant_id', $tenantId)
            ->where('currency', $currency)
            ->where('effective_from', $effectiveFrom)
            ->first();

        if ($existing) {
            if (abs((float) $existing->rate - $rate) < 0.0000001) {
                return (int) $existing->id;
            }
            throw new AccountingException(
                t('يوجد سعر صرف مسجّل للعملة :currency بتاريخ :date؛ لا يُعدّل سعر تاريخي. سجّل سعراً بتاريخ لاحق.', ['currency' => $currency, 'date' => $effectiveFrom])
            );
        }

        return (int) DB::table('exchange_rates')->insertGetId([
            'tenant_id' => $tenantId,
            'currency' => $currency,
            'base_currency' => $this->baseCurrency($tenantId),
            'rate' => $rate,
            'effective_from' => $effectiveFrom,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Units of base currency per one unit of $currency, effective on $date. */
    public function rate(int $tenantId, string $currency, ?string $date = null): float
    {
        $currency = strtoupper(trim($currency));
        $base = $this->baseCurrency($tenantId);
        if ($currency === '' || $currency === $base) {
            return 1.0;
        }

        $row = DB::table('exchange_rates')
            ->where('tenant_id', $tenantId)
            ->where('currency', $currency)
            ->where('effective_from', '<=', $date ?: date('Y-m-d'))
            ->orderByDesc('effective_from')
            ->first();

        if (!$row) {
            throw new AccountingException(t('لا يوجد سعر صرف للعملة :currency بتاريخ :date.', ['currency' => $currency, 'date' => $date ?: date('Y-m-d')]));
        }

        return (float) $row->rate;
    }

    public function convert(int $tenantId, float $amount, string $from, string $to, ?string $date = null): float
    {
        if (strtoupper($from) === strtoupper($to)) {
            return $amount;
        }
        $fromRate = $this->rate($tenantId, $from, $date);
        $toRate = $this->rate($tenantId, $to, $date);
        if ($toRate <= 0) {
            throw new AccountingException(t('سعر صرف العملة الهدف غير صالح.'));
        }

        return round($amount * $fromRate / $toRate, 3);
    }

    /** @return array<int,object> */
    public function history(int $tenantId, ?string $currency = null)
    {
        $q = DB::table('exchange_rates')->where('tenant_id', $tenantId);
        if ($currency) {
            $q->where('currency', strtoupper($currency));
        }

        return $q->orderByDesc('effective_from')->orderBy('currency')->get();
    }
}
