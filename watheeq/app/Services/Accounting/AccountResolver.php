<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/** Maps posting roles (receivable, revenue, ...) to chart-of-accounts rows (ACC-03). */
class AccountResolver
{
    public const DEFAULT_RULES = [
        'cash' => '101', 'bank' => '102', 'cheques_in' => '103', 'receivable' => '104',
        'inventory' => '105', 'input_tax' => '106', 'accumulated_depreciation' => '107',
        'fixed_asset' => '108', 'work_in_progress' => '109', 'retention_receivable' => '110',
        'payable' => '201', 'cheques_out' => '202', 'output_tax' => '203',
        'retained_earnings' => '302', 'revenue' => '401', 'cogs' => '501',
        'rent_expense' => '503', 'utilities_expense' => '504', 'general_expense' => '505',
        'depreciation_expense' => '506',
        'salaries_expense' => '502', 'salaries_payable' => '204', 'ssc_payable' => '205',
        'income_tax_payable' => '206', 'other_deductions_payable' => '207',
        'gain_on_disposal' => '402', 'loss_on_disposal' => '507',
    ];

    public const ROLE_LABELS = [
        'cash' => 'الصندوق', 'bank' => 'البنك', 'cheques_in' => 'شيكات برسم التحصيل',
        'receivable' => 'الذمم المدينة (العملاء)', 'inventory' => 'المخزون',
        'input_tax' => 'ضريبة المدخلات القابلة للاسترداد',         'accumulated_depreciation' => 'مجمع الإهلاك',
        'fixed_asset' => 'الأصول الثابتة (التكلفة)',
        'work_in_progress' => 'إنتاج تحت التشغيل',
        'retention_receivable' => 'محتجزات مستحقة لدى العملاء',
        'gain_on_disposal' => 'أرباح بيع الأصول الثابتة',
        'loss_on_disposal' => 'خسائر بيع الأصول الثابتة',
        'payable' => 'الذمم الدائنة (الموردون)', 'cheques_out' => 'شيكات مؤجلة الدفع',
        'output_tax' => 'ضريبة المخرجات (أمانات المبيعات)', 'retained_earnings' => 'الأرباح المحتجزة',
        'revenue' => 'إيرادات المبيعات', 'cogs' => 'تكلفة البضاعة المباعة',
        'rent_expense' => 'مصروف الإيجار', 'utilities_expense' => 'مصروف الكهرباء والمياه والاتصالات',
        'general_expense' => 'مصاريف عامة', 'depreciation_expense' => 'مصروف الإهلاك',
        'salaries_expense' => 'مصروف الرواتب والأجور', 'salaries_payable' => 'رواتب مستحقة الدفع',
        'ssc_payable' => 'مستحقات الضمان الاجتماعي', 'income_tax_payable' => 'ضريبة دخل الرواتب المستحقة',
        'other_deductions_payable' => 'استقطاعات موظفين أخرى مستحقة',
    ];

    private const BASE_ACCOUNTS = [
        '101' => ['الصندوق الرئيسي (النقدية في الخزينة)', 'asset'],
        '102' => ['بنك الاتحاد - الحساب الجاري التشغيلي', 'asset'],
        '103' => ['شيكات برسم التحصيل (شيكات واردة)', 'asset'],
        '104' => ['الذمم المدينة (العملاء التجاريون)', 'asset'],
        '105' => ['بضاعة المخزون والمستودع العام', 'asset'],
        '106' => ['ضريبة المدخلات القابلة للاسترداد (مشتريات)', 'asset'],
        '107' => ['مجمع إهلاك الأصول الثابتة', 'asset'],
        '108' => ['الأصول الثابتة (التكلفة)', 'asset'],
        '109' => ['إنتاج تحت التشغيل', 'asset'],
        '110' => ['محتجزات مستحقة لدى العملاء', 'asset'],
        '201' => ['الذمم الدائنة (الموردين والشركاء)', 'liability'],
        '202' => ['شيكات مؤجلة الدفع (شيكات صادرة)', 'liability'],
        '203' => ['أمانات ضريبة المبيعات المحصلة (المخرجات)', 'liability'],
        '204' => ['رواتب مستحقة الدفع', 'liability'],
        '205' => ['مستحقات الضمان الاجتماعي', 'liability'],
        '206' => ['ضريبة دخل الرواتب المستحقة', 'liability'],
        '207' => ['استقطاعات موظفين أخرى مستحقة', 'liability'],
        '301' => ['رأس المال المدفوع والمصرح به', 'equity'],
        '302' => ['الأرباح المحتجزة (المبقاة)', 'equity'],
        '401' => ['إيرادات المبيعات والخدمات', 'revenue'],
        '402' => ['أرباح بيع الأصول الثابتة', 'revenue'],
        '501' => ['تكلفة البضاعة المباعة (COGS)', 'expense'],
        '502' => ['رواتب وأجور الموظفين والكادر', 'expense'],
        '503' => ['إيجارات الفروع والمباني والمستودعات', 'expense'],
        '504' => ['مصاريف تشغيلية وطاقة واتصالات', 'expense'],
        '505' => ['مصاريف بنكية وإدارية متنوعة', 'expense'],
        '506' => ['مصروف إهلاك الأصول الثابتة', 'expense'],
        '507' => ['خسائر بيع الأصول الثابتة', 'expense'],
    ];

    private static array $cache = [];

    /** Provision default rules + required accounts the first time a tenant posts. */
    public static function ensureDefaults(int $tenantId): void
    {
        // Fast path: every default role already has a rule for this tenant.
        if (DB::table('posting_rules')->where('tenant_id', $tenantId)->count() >= count(self::DEFAULT_RULES)) {
            return;
        }
        $currency = DB::table('tenants')->where('id', $tenantId)->value('currency') ?: 'JOD';

        // 1. Ensure all base chart-of-accounts exist
        foreach (self::BASE_ACCOUNTS as $code => $info) {
            if (!DB::table('accounts')->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
                DB::table('accounts')->insert([
                    'tenant_id' => $tenantId, 'code' => $code, 'name' => $info[0], 'type' => $info[1],
                    'balance' => 0.000, 'currency' => $currency, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // 2. Provision any missing role (never overwrites a rule the accountant re-mapped)
        $have = DB::table('posting_rules')->where('tenant_id', $tenantId)->pluck('role')->all();
        foreach (self::DEFAULT_RULES as $role => $code) {
            if (!in_array($role, $have, true)) {
                DB::table('posting_rules')->insert([
                    'tenant_id' => $tenantId, 'role' => $role, 'account_code' => $code,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        unset(self::$cache[$tenantId]);
    }
    public static function forget(int $tenantId): void
    {
        unset(self::$cache[$tenantId]);
    }

    /** @return object{id:int,code:string,type:string,name:string} */
    public static function account(int $tenantId, string $role): object
    {
        self::ensureDefaults($tenantId);
        $code = self::$cache[$tenantId][$role] ??= DB::table('posting_rules')
            ->where('tenant_id', $tenantId)->where('role', $role)->value('account_code');

        if (!$code) {
            throw new UnmappedPostingRoleException(t('لم يتم ربط الدور المحاسبي (:role) بحساب. راجع قواعد الترحيل في شاشة الضوابط المحاسبية.', ['role' => self::ROLE_LABELS[$role] ?? $role]));
        }
        $acc = DB::table('accounts')->where('tenant_id', $tenantId)->where('code', $code)->first();
        if (!$acc) {
            throw new UnmappedPostingRoleException(t('الحساب رقم :code المرتبط بالدور (:role) غير موجود في دليل الحسابات.', ['code' => $code, 'role' => self::ROLE_LABELS[$role] ?? $role]));
        }

        return $acc;
    }

    /** @return array<string,string> roles with no valid account (go-live completeness check). */
    public static function missingRoles(int $tenantId): array
    {
        $missing = [];
        foreach (array_keys(self::DEFAULT_RULES) as $role) {
            try {
                self::account($tenantId, $role);
            } catch (UnmappedPostingRoleException $e) {
                $missing[$role] = $e->getMessage();
            }
        }

        return $missing;
    }
}


