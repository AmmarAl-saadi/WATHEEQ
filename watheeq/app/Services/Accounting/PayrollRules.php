<?php

namespace App\Services\Accounting;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §09-02: social-security rates are statutory and change by decree. They live in
 * payroll_rules with effective dates, so a back-dated payroll month is computed
 * with the rule that was in force then, not with today's rate.
 *
 * Fallback: when no rule covers the month, the tenant preferences are used
 * (that is what older installs have), so behaviour never silently changes.
 */
class PayrollRules
{
    /** The rule in force for a whole month, if one is recorded. */
    public static function effectiveFor(int $tenantId, string $month): ?object
    {
        if (!Schema::hasTable('payroll_rules')) {
            return null;
        }

        $first = $month . '-01';
        $last = date('Y-m-t', strtotime($first));

        return DB::table('payroll_rules')
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where('effective_from', '<=', $last)
            ->where(function ($q) use ($first) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $first);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /** PayrollService::settings() shape, with the statutory rule taking precedence. */
    public static function settingsFor(int $tenantId, ?string $month = null): array
    {
        $settings = PayrollService::settings($tenantId);
        $rule = self::effectiveFor($tenantId, $month ?? date('Y-m'));

        if ($rule) {
            $settings['ssc_employee_rate'] = (float) $rule->employee_ssc_pct;
            $settings['ssc_employer_rate'] = (float) $rule->employer_ssc_pct;
            $settings['ssc_ceiling'] = $rule->ssc_cap !== null ? (float) $rule->ssc_cap : 0.0;
            $settings['rule_id'] = (int) $rule->id;
            $settings['rule_name'] = (string) $rule->rule_name;
            $settings['rule_effective_from'] = (string) $rule->effective_from;
        }

        return $settings;
    }

    public static function configuredFor(int $tenantId, ?string $month = null): bool
    {
        $s = self::settingsFor($tenantId, $month);

        return $s['ssc_employee_rate'] !== null && $s['ssc_employer_rate'] !== null
            && is_numeric($s['ssc_employee_rate']) && is_numeric($s['ssc_employer_rate']);
    }

    /**
     * @param array{rule_name:string,employee_ssc_pct:float,employer_ssc_pct:float,ssc_cap?:float|null,effective_from:string,effective_to?:string|null,auto_close_predecessor?:bool} $v
     * @return int payroll_rules.id
     */
    public static function store(int $tenantId, array $v, bool $autoClosePredecessor = false): int
    {
        $from = (string) $v['effective_from'];
        $to = !empty($v['effective_to']) ? (string) $v['effective_to'] : null;
        $shouldAutoClose = $autoClosePredecessor || !empty($v['auto_close_predecessor']);

        if ($to !== null && $to < $from) {
            throw new AccountingException(t('تاريخ انتهاء القاعدة لا يمكن أن يسبق تاريخ بدايتها.'));
        }

        return (int) DB::transaction(function () use ($tenantId, $v, $from, $to, $shouldAutoClose): int {
            if ($shouldAutoClose) {
                $predecessors = DB::table('payroll_rules')
                    ->where('tenant_id', $tenantId)
                    ->where('is_active', true)
                    ->whereNull('effective_to')
                    ->where('effective_from', '<', $from)
                    ->lockForUpdate()
                    ->get();

                if ($predecessors->isNotEmpty()) {
                    $closeDate = \Carbon\Carbon::parse($from)->subDay()->toDateString();
                    foreach ($predecessors as $pred) {
                        if ($closeDate >= (string) $pred->effective_from) {
                            DB::table('payroll_rules')
                                ->where('tenant_id', $tenantId)
                                ->where('id', (int) $pred->id)
                                ->update([
                                    'effective_to' => $closeDate,
                                    'updated_at' => now(),
                                ]);
                        }
                    }
                }
            }

            $overlap = DB::table('payroll_rules')
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->where('effective_from', '<=', $to ?? '9999-12-31')
                ->where(function ($q) use ($from) {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from);
                })
                ->exists();

            if ($overlap) {
                throw new AccountingException(t('توجد قاعدة رواتب سارية في هذه الفترة. أغلق القاعدة السابقة بتاريخ انتهاء أولاً حتى لا تتضارب النسب.'));
            }

            return (int) DB::table('payroll_rules')->insertGetId([
                'tenant_id' => $tenantId,
                'rule_name' => (string) $v['rule_name'],
                'employee_ssc_pct' => (float) $v['employee_ssc_pct'],
                'employer_ssc_pct' => (float) $v['employer_ssc_pct'],
                'ssc_cap' => isset($v['ssc_cap']) && $v['ssc_cap'] !== '' ? (float) $v['ssc_cap'] : null,
                'effective_from' => $from,
                'effective_to' => $to,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /** Close an active statutory rule by setting its effective_to date (QA-059). */
    public static function closeRule(int $tenantId, int $ruleId, string $effectiveTo): void
    {
        DB::transaction(function () use ($tenantId, $ruleId, $effectiveTo): void {
            $rule = DB::table('payroll_rules')
                ->where('tenant_id', $tenantId)
                ->where('id', $ruleId)
                ->lockForUpdate()
                ->first();

            if (!$rule) {
                throw new AccountingException(t('قاعدة الرواتب غير موجودة في هذه المنشأة.'));
            }

            if ($effectiveTo < (string) $rule->effective_from) {
                throw new AccountingException(t('تاريخ انتهاء القاعدة لا يمكن أن يسبق تاريخ بدايتها.'));
            }

            $overlap = DB::table('payroll_rules')
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->where('id', '!=', $ruleId)
                ->where('effective_from', '<=', $effectiveTo)
                ->where(function ($q) use ($rule) {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', (string) $rule->effective_from);
                })
                ->exists();

            if ($overlap) {
                throw new AccountingException(t('تاريخ الإغلاق يتقاطع مع قاعدة رواتب أخرى سارية.'));
            }

            DB::table('payroll_rules')
                ->where('tenant_id', $tenantId)
                ->where('id', $ruleId)
                ->update([
                    'effective_to' => $effectiveTo,
                    'updated_at' => now(),
                ]);
        });
    }

    /** @return Collection<int,object> newest first */
    public static function history(int $tenantId): Collection
    {
        if (!Schema::hasTable('payroll_rules')) {
            return collect();
        }

        return DB::table('payroll_rules')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
    }
}
