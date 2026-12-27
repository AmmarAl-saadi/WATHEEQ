<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly payroll: preview (no writes) -> post (run + lines + one balanced journal + audit row).
 *
 * Rates are NEVER hardcoded: they are tenant settings entered by the accountant
 * (system_preferences: ssc_employee_rate, ssc_employer_rate, ssc_ceiling,
 *  income_tax_monthly_exemption, income_tax_brackets as JSON [{"upto":500,"rate":5},{"upto":null,"rate":10}]).
 * Without ssc_employee_rate and ssc_employer_rate configured, payroll refuses to run.
 *
 * Journal (all in fils, exact):
 *   DR salaries_expense          gross + employer SSC
 *   CR salaries_payable          net
 *   CR ssc_payable               employee SSC + employer SSC
 *   CR income_tax_payable        income tax            (if > 0)
 *   CR other_deductions_payable  other deductions      (if > 0)
 */
class PayrollService
{
    public function __construct(private JournalService $journals)
    {
    }

    public static function settings(?int $tenantId = null): array
    {
        $brackets = json_decode((string) InventoryService::pref('income_tax_brackets', '[]', $tenantId), true);

        return [
            'ssc_employee_rate' => InventoryService::pref('ssc_employee_rate', null, $tenantId),
            'ssc_employer_rate' => InventoryService::pref('ssc_employer_rate', null, $tenantId),
            'ssc_ceiling' => (float) InventoryService::pref('ssc_ceiling', 0, $tenantId),
            'ssc_include_allowances' => in_array(strtolower((string) InventoryService::pref('ssc_include_allowances', '0', $tenantId)), ['1', 'true', 'yes', 'on'], true),
            'income_tax_monthly_exemption' => (float) InventoryService::pref('income_tax_monthly_exemption', 0, $tenantId),
            'income_tax_brackets' => is_array($brackets) ? $brackets : [],
        ];
    }

    public static function configured(?int $tenantId = null): bool
    {
        $s = self::settings($tenantId);

        return $s['ssc_employee_rate'] !== null && $s['ssc_employer_rate'] !== null
            && is_numeric($s['ssc_employee_rate']) && is_numeric($s['ssc_employer_rate']);
    }

    /** @return array{month:string,lines:array,totals:array} */
    public function preview(int $tenantId, string $month): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new AccountingException(t('صيغة الشهر غير صحيحة، المطلوب YYYY-MM.'));
        }
        if ($month > date('Y-m')) {
            throw new AccountingException(t('لا يمكن إعداد مسير رواتب لشهر مستقبلي.'));
        }
        if (!PayrollRules::configuredFor($tenantId, $month)) {
            throw new AccountingException(t('نسب الضمان الاجتماعي غير مضبوطة. أدخل نسبة الموظف ونسبة المنشأة المعتمدة من المحاسب القانوني أولاً.'));
        }

        // §09-02: statutory rules effective for THIS month, falling back to preferences.
        $s = PayrollRules::settingsFor($tenantId, $month);
        $includeAllowances = !empty($s['ssc_include_allowances']);
        $empExemptions = $this->employeeTaxExemptionsByMonth($tenantId, $month);
        $hasExplicitMonthlyExemption = Schema::hasTable('system_preferences')
            && DB::table('system_preferences')->where('tenant_id', $tenantId)->where('key', 'income_tax_monthly_exemption')->exists();
        $hrSettings = Schema::hasTable('hr_settings')
            ? DB::table('hr_settings')->where('tenant_id', $tenantId)->first()
            : null;
        $employees = DB::table('employees')->where('tenant_id', $tenantId)->where('status', 'active')->orderBy('id')->get();
        if ($employees->isEmpty()) {
            throw new AccountingException(t('لا يوجد موظفون نشطون في كشف الرواتب.'));
        }

        $lines = [];
        $t = ['gross' => 0, 'ssc_employee' => 0, 'ssc_employer' => 0, 'income_tax' => 0, 'other_deductions' => 0, 'net' => 0];
        foreach ($employees as $e) {
            $basic = Money::toFils($e->basic_salary);
            $allow = Money::toFils($e->allowances ?? 0);
            $other = Money::toFils($e->deductions ?? 0);
            $gross = $basic + $allow;

            // data-corruption guard: the stored net can never exceed gross pay
            if (Money::toFils($e->net_salary ?? 0) > $gross) {
                throw new AccountingException(t('بيانات الموظف :code (:name) غير صحيحة: الصافي المسجل أكبر من الإجمالي.', ['code' => $e->emp_code, 'name' => $e->name]));
            }

            $sscSubject = $includeAllowances ? ($basic + $allow) : $basic;
            $base = $s['ssc_ceiling'] > 0 ? min($sscSubject, Money::toFils($s['ssc_ceiling'])) : $sscSubject;
            $sscEe = (int) round($base * ((float) $s['ssc_employee_rate']) / 100);
            $sscEr = (int) round($base * ((float) $s['ssc_employer_rate']) / 100);
            $empExemptionFils = $empExemptions[(int) $e->id] ?? 0;
            $baseMonthlyExemptionFils = Money::toFils($s['income_tax_monthly_exemption']);
            if (!$hasExplicitMonthlyExemption && $hrSettings) {
                $isResident = !isset($e->is_resident) || (int) $e->is_resident === 1;
                if ($isResident && (float) ($hrSettings->annual_resident_exemption ?? 0) > 0) {
                    $baseMonthlyExemptionFils = (int) round(Money::toFils((float) $hrSettings->annual_resident_exemption) / 12);
                } elseif (!$isResident && (float) ($hrSettings->non_resident_exemption_pct ?? 0) > 0) {
                    $baseMonthlyExemptionFils = (int) round($gross * ((float) $hrSettings->non_resident_exemption_pct) / 100);
                }
            }
            $taxableFils = max(0, $gross - $sscEe - $baseMonthlyExemptionFils - $empExemptionFils);
            $tax = $this->incomeTax($taxableFils, $s['income_tax_brackets']);
            $net = $gross - $sscEe - $tax - $other;

            if ($net < 0) {
                throw new AccountingException(t('صافي راتب الموظف :code (:name) سالب: الاقتطاعات تتجاوز الإجمالي.', ['code' => $e->emp_code, 'name' => $e->name]));
            }

            $lines[] = [
                'employee_id' => (int) $e->id, 'emp_code' => $e->emp_code, 'name' => $e->name,
                'basic' => Money::fromFils($basic), 'allowances' => Money::fromFils($allow),
                'ssc_employee' => Money::fromFils($sscEe), 'ssc_employer' => Money::fromFils($sscEr),
                'income_tax' => Money::fromFils($tax), 'other_deductions' => Money::fromFils($other),
                'net' => Money::fromFils($net),
                '_f' => ['gross' => $gross, 'ee' => $sscEe, 'er' => $sscEr, 'tax' => $tax, 'other' => $other, 'net' => $net],
            ];
            $t['gross'] += $gross; $t['ssc_employee'] += $sscEe; $t['ssc_employer'] += $sscEr;
            $t['income_tax'] += $tax; $t['other_deductions'] += $other; $t['net'] += $net;
        }

        return ['month' => $month, 'lines' => $lines, 'totals' => $t, 'totals_display' => array_map(fn ($v) => Money::fromFils($v), $t)];
    }

    /** @return int payroll_runs.id */
    public function post(int $tenantId, string $date): int
    {
        $month = date('Y-m', strtotime($date));

        return DB::transaction(function () use ($tenantId, $date, $month) {
            PeriodGuard::assertOpen($date, $tenantId);
            $activeExists = DB::table('payroll_runs')
                ->where('tenant_id', $tenantId)
                ->where('month', $month)
                ->whereNull('reversed_at')
                ->where('status', '!=', 'reversed')
                ->lockForUpdate()
                ->exists();
            if ($activeExists) {
                throw new AccountingException(t('تم ترحيل مسير رواتب شهر :month مسبقاً. للتصحيح اعكس المسير أولاً ثم أعد الإعداد.', ['month' => $month]));
            }

            $priorCount = (int) DB::table('payroll_runs')
                ->where('tenant_id', $tenantId)
                ->where('month', $month)
                ->count();
            $postingKey = $priorCount > 0
                ? "payroll:{$tenantId}:{$month}:v" . ($priorCount + 1)
                : "payroll:{$tenantId}:{$month}";

            $p = $this->preview($tenantId, $month);
            $t = $p['totals'];

            $credits = [
                ['role' => 'salaries_payable', 'credit' => Money::fromFils($t['net']), 'description' => "صافي رواتب {$month}"],
                ['role' => 'ssc_payable', 'credit' => Money::fromFils($t['ssc_employee'] + $t['ssc_employer']), 'description' => "الضمان الاجتماعي (موظف + منشأة) {$month}"],
            ];
            if ($t['income_tax'] > 0) {
                $credits[] = ['role' => 'income_tax_payable', 'credit' => Money::fromFils($t['income_tax']), 'description' => "ضريبة دخل رواتب {$month}"];
            }
            if ($t['other_deductions'] > 0) {
                $credits[] = ['role' => 'other_deductions_payable', 'credit' => Money::fromFils($t['other_deductions']), 'description' => "استقطاعات موظفين أخرى {$month}"];
            }
            $lines = array_merge([
                ['role' => 'salaries_expense', 'debit' => Money::fromFils($t['gross'] + $t['ssc_employer']), 'description' => "رواتب {$month} + حصة المنشأة من الضمان"],
            ], array_values(array_filter($credits, fn ($l) => $l['credit'] > 0)));

            $jeId = $this->journals->post($tenantId, $date, "مسير رواتب شهر {$month}", $lines,
                ['source_type' => 'payroll', 'posting_key' => $postingKey]);

            $runId = DB::table('payroll_runs')->insertGetId([
                'tenant_id' => $tenantId, 'month' => $month, 'status' => 'posted',
                'employees_count' => count($p['lines']),
                'gross' => Money::fromFils($t['gross']), 'employee_ssc' => Money::fromFils($t['ssc_employee']),
                'employer_ssc' => Money::fromFils($t['ssc_employer']), 'income_tax' => Money::fromFils($t['income_tax']),
                'other_deductions' => Money::fromFils($t['other_deductions']), 'net' => Money::fromFils($t['net']),
                'journal_entry_id' => $jeId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($p['lines'] as $l) {
                unset($l['_f']);
                DB::table('payroll_run_lines')->insert($l + ['payroll_run_id' => $runId, 'created_at' => now(), 'updated_at' => now()]);
            }
            AuditService::log('payroll.posted', 'payroll_run', $runId, null,
                ['month' => $month, 'totals' => $p['totals_display'], 'journal_entry_id' => $jeId], null, $tenantId);

            return $runId;
        });
    }

    /**
     * Reverse a posted payroll run and its linked GL journal atomically (QA-058).
     * Once reversed, the same month can be re-previewed and re-posted cleanly.
     *
     * @return int reversal journal_entries.id
     */
    public function reverse(int $tenantId, int $runId, string $reason): int
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new AccountingException(t('سبب عكس مسير الرواتب إلزامي.'));
        }

        return DB::transaction(function () use ($tenantId, $runId, $reason): int {
            $run = DB::table('payroll_runs')
                ->where('tenant_id', $tenantId)
                ->where('id', $runId)
                ->lockForUpdate()
                ->first();

            if (!$run) {
                throw new AccountingException(t('مسير الرواتب غير موجود في هذه المنشأة.'));
            }
            if ($run->status === 'reversed' || !empty($run->reversed_at)) {
                throw new AccountingException(t('تم عكس مسير الرواتب هذا مسبقاً.'));
            }

            $reversalJeId = $this->journals->reverse(
                (int) $run->journal_entry_id,
                $reason,
                date('Y-m-d'),
                true
            );

            $update = [
                'status' => 'reversed',
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('payroll_runs', 'reversed_at')) {
                $update['reversed_at'] = now();
            }
            if (Schema::hasColumn('payroll_runs', 'reversal_journal_entry_id')) {
                $update['reversal_journal_entry_id'] = $reversalJeId;
            }
            if (Schema::hasColumn('payroll_runs', 'reversal_reason')) {
                $update['reversal_reason'] = mb_substr($reason, 0, 500);
            }

            DB::table('payroll_runs')
                ->where('tenant_id', $tenantId)
                ->where('id', $runId)
                ->update($update);

            AuditService::log(
                'payroll.reversed',
                'payroll_run',
                $runId,
                ['status' => 'posted', 'month' => $run->month, 'journal_entry_id' => $run->journal_entry_id],
                ['status' => 'reversed', 'reversal_journal_entry_id' => $reversalJeId],
                $reason,
                $tenantId
            );

            return $reversalJeId;
        });
    }

    /** Progressive monthly slabs, fils in / fils out. */
    private function incomeTax(int $taxableFils, array $brackets): int
    {
        if ($taxableFils <= 0 || !$brackets) {
            return 0;
        }
        $tax = 0.0;
        $prev = 0;
        foreach ($brackets as $b) {
            $upto = isset($b['upto']) && $b['upto'] !== null && $b['upto'] !== '' ? Money::toFils((float) $b['upto']) : PHP_INT_MAX;
            $slice = min($taxableFils, $upto) - $prev;
            if ($slice > 0) {
                $tax += $slice * ((float) ($b['rate'] ?? 0)) / 100;
            }
            $prev = $upto;
            if ($taxableFils <= $upto) {
                break;
            }
        }

        return (int) round($tax);
    }

    /**
     * Monthly tax exemptions (annual_amount / 12 in fils) from hr_tax_exemptions for the target year.
     *
     * @return array<int, int>
     */
    private function employeeTaxExemptionsByMonth(int $tenantId, string $month): array
    {
        if (!Schema::hasTable('system_preferences')) {
            return [];
        }

        $raw = (string) InventoryService::pref('hr_tax_exemptions', '[]', $tenantId);
        $list = json_decode($raw, true);
        if (!is_array($list) || !$list) {
            return [];
        }

        $targetYear = (int) substr($month, 0, 4);
        $annualFilsByEmp = [];

        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $empId = (int) ($item['employee_id'] ?? 0);
            $annual = (float) ($item['annual_amount'] ?? $item['exemption_amount'] ?? 0);
            if ($empId <= 0 || $annual <= 0) {
                continue;
            }

            $itemYear = isset($item['year']) && is_numeric($item['year'])
                ? (int) $item['year']
                : (!empty($item['voucher_date']) ? (int) substr((string) $item['voucher_date'], 0, 4) : $targetYear);

            if ($itemYear !== $targetYear) {
                continue;
            }

            $annualFilsByEmp[$empId] = ($annualFilsByEmp[$empId] ?? 0) + Money::toFils($annual);
        }

        $monthly = [];
        foreach ($annualFilsByEmp as $empId => $annualFils) {
            $monthly[$empId] = (int) round($annualFils / 12);
        }

        return $monthly;
    }
}
