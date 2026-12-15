<?php

namespace App\Services\Platform;

use App\Services\Security\PermissionCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provisions a brand-new, clean, isolated tenant (company) upon Admin approval:
 *  - Clean Jordanian Chart of Accounts (all 0.000 balances — zero demo clutter)
 *  - All 27 Accounting Posting Rules
 *  - Standard Jordan Tax Codes, Tax Rules & Exemption Reasons
 *  - Open Fiscal Year + 12 Monthly Fiscal Periods
 *  - Default Currencies (JOD primary), Cost Center, and Jordan SSC Payroll Rule
 *  - All 9 Department RBAC Roles & Role Permissions + Owner Role Binding
 */
class TenantProvisioningService
{
    public static function provisionCleanCompany(int $tenantId, ?int $ownerUserId = null): void
    {
        $now = now();
        $year = (int) date('Y');

        // 1. Clean Chart of Accounts (0.000 balances)
        if (Schema::hasTable('accounts') && !DB::table('accounts')->where('tenant_id', $tenantId)->exists()) {
            $coa = [
                ['101', 'الصندوق الرئيسي (نقدية بالصندوق)', 'asset'],
                ['102', 'الحساب البنكي الجاري', 'asset'],
                ['103', 'شيكات برسم التحصيل (شيكات واردة)', 'asset'],
                ['104', 'الذمم المدينة (العملاء)', 'asset'],
                ['105', 'بضاعة المخزون والمستودع العام', 'asset'],
                ['106', 'ضريبة المدخلات القابلة للاسترداد', 'asset'],
                ['107', 'مجمع إهلاك الأصول الثابتة', 'asset'],
                ['108', 'الأصول الثابتة (التكلفة)', 'asset'],
                ['109', 'إنتاج تحت التشغيل', 'asset'],
                ['110', 'محتجزات مستحقة لدى العملاء', 'asset'],
                ['201', 'الذمم الدائنة (الموردين)', 'liability'],
                ['202', 'شيكات مؤجلة الدفع (شيكات صادرة)', 'liability'],
                ['203', 'أمانات ضريبة المبيعات المستحقة (ISTD)', 'liability'],
                ['204', 'رواتب مستحقة الدفع', 'liability'],
                ['205', 'مستحقات الضمان الاجتماعي', 'liability'],
                ['206', 'ضريبة دخل الرواتب المستحقة', 'liability'],
                ['207', 'استقطاعات موظفين أخرى مستحقة', 'liability'],
                ['301', 'رأس المال المدفوع', 'equity'],
                ['302', 'الأرباح المحتجزة (المبقاة)', 'equity'],
                ['401', 'إيرادات المبيعات والخدمات', 'revenue'],
                ['402', 'أرباح بيع الأصول الثابتة', 'revenue'],
                ['501', 'تكلفة البضاعة والخدمات المباعة', 'expense'],
                ['502', 'مصاريف الرواتب والأجور الشهرية', 'expense'],
                ['503', 'مصاريف إيجار المقار والمستودعات', 'expense'],
                ['504', 'مصاريف كهرباء ومياه واتصالات', 'expense'],
                ['505', 'مصاريف عمومية وإدارية وتسويق', 'expense'],
                ['506', 'مصروف إهلاك الأصول الثابتة', 'expense'],
                ['507', 'خسائر بيع الأصول الثابتة', 'expense'],
            ];
            foreach ($coa as [$code, $name, $type]) {
                DB::table('accounts')->insert([
                    'tenant_id' => $tenantId,
                    'code' => $code,
                    'name' => $name,
                    'type' => $type,
                    'balance' => 0.000,
                    'currency' => 'JOD',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Posting Rules
        if (Schema::hasTable('posting_rules') && !DB::table('posting_rules')->where('tenant_id', $tenantId)->exists()) {
            $rules = [
                'cash' => '101', 'bank' => '102', 'cheques_in' => '103', 'receivable' => '104',
                'inventory' => '105', 'input_tax' => '106', 'accumulated_depreciation' => '107',
                'fixed_asset' => '108', 'work_in_progress' => '109', 'retention_receivable' => '110',
                'payable' => '201', 'cheques_out' => '202', 'output_tax' => '203',
                'salaries_payable' => '204', 'ssc_payable' => '205', 'income_tax_payable' => '206',
                'other_deductions_payable' => '207', 'retained_earnings' => '302',
                'revenue' => '401', 'gain_on_disposal' => '402', 'cogs' => '501',
                'salaries_expense' => '502', 'rent_expense' => '503', 'utilities_expense' => '504',
                'general_expense' => '505', 'depreciation_expense' => '506', 'loss_on_disposal' => '507',
            ];
            foreach ($rules as $role => $code) {
                DB::table('posting_rules')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'role' => $role,
                    'account_code' => $code,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 3. Fiscal Year + 12 Open Monthly Periods
        if (Schema::hasTable('fiscal_years') && !DB::table('fiscal_years')->where('tenant_id', $tenantId)->exists()) {
            $fyId = DB::table('fiscal_years')->insertGetId([
                'tenant_id' => $tenantId,
                'title' => "السنة المالية {$year}",
                'start_date' => "{$year}-01-01",
                'end_date' => "{$year}-12-31",
                'status' => 'open',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if (Schema::hasTable('fiscal_periods')) {
                for ($m = 1; $m <= 12; $m++) {
                    $mm = str_pad((string) $m, 2, '0', STR_PAD_LEFT);
                    $start = "{$year}-{$mm}-01";
                    $end = date('Y-m-t', strtotime($start));
                    DB::table('fiscal_periods')->insert([
                        'tenant_id' => $tenantId,
                        'fiscal_year_id' => $fyId,
                        'name' => "{$year}-{$mm}",
                        'start_date' => $start,
                        'end_date' => $end,
                        'status' => 'open',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // 4. Default Currencies & Cost Center
        if (Schema::hasTable('currencies') && !DB::table('currencies')->where('tenant_id', $tenantId)->exists()) {
            foreach ([
                ['JOD', 'دينار أردني', 'Jordanian Dinar', 'د.أ', 1.000, 1],
                ['USD', 'دولار أمريكي', 'US Dollar', '$', 0.709, 0],
                ['EUR', 'يورو أوروبي', 'Euro', '€', 0.768, 0],
                ['SAR', 'ريال سعودي', 'Saudi Riyal', 'ر.س', 0.189, 0],
            ] as [$code, $ar, $en, $sym, $rate, $primary]) {
                DB::table('currencies')->insert([
                    'tenant_id' => $tenantId, 'code' => $code, 'name_ar' => $ar, 'name_en' => $en,
                    'symbol' => $sym, 'exchange_rate' => $rate, 'is_primary' => $primary, 'is_active' => 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        if (Schema::hasTable('cost_centers') && !DB::table('cost_centers')->where('tenant_id', $tenantId)->exists()) {
            DB::table('cost_centers')->insert([
                'tenant_id' => $tenantId, 'code' => 'CC-01', 'name' => 'الفرع الرئيسي - الإدارة العامة',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // 5. Jordan Tax Codes & Tax Rules
        if (Schema::hasTable('tax_codes') && !DB::table('tax_codes')->where('tenant_id', $tenantId)->exists()) {
            $codes = [
                ['VAT16', 'ضريبة مبيعات عامة 16% / General Sales Tax 16%', 'standard', 0, 16.0],
                ['VAT0', 'خاضع بنسبة الصفر / Zero-Rated 0%', 'zero_rated', 1, 0.0],
                ['EXEMPT', 'معفى من الضريبة / Tax Exempt', 'exempt', 1, 0.0],
                ['OOS', 'خارج نطاق الضريبة / Out of Scope', 'out_of_scope', 0, 0.0],
            ];
            foreach ($codes as [$code, $name, $cls, $reqReason, $rate]) {
                $tcId = DB::table('tax_codes')->insertGetId([
                    'tenant_id' => $tenantId, 'code' => $code, 'name' => $name, 'category' => 'vat',
                    'classification' => $cls, 'requires_reason' => $reqReason, 'created_at' => $now, 'updated_at' => $now,
                ]);
                if (Schema::hasTable('tax_rules')) {
                    DB::table('tax_rules')->insert([
                        'tenant_id' => $tenantId, 'tax_code_id' => $tcId, 'rate' => $rate,
                        'effective_from' => "{$year}-01-01", 'is_active' => 1,
                        'legal_reference' => 'Jordan General Sales Tax Law',
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }

        // 6. Default Jordan SSC Payroll Rule
        if (Schema::hasTable('payroll_rules') && !DB::table('payroll_rules')->where('tenant_id', $tenantId)->exists()) {
            DB::table('payroll_rules')->insert([
                'tenant_id' => $tenantId, 'rule_name' => "Jordan SSC Standard {$year}",
                'employee_ssc_pct' => 7.50, 'employer_ssc_pct' => 14.25, 'ssc_cap' => 3000.000,
                'effective_from' => "{$year}-01-01", 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // 7. Seed All 9 Department RBAC Roles & Role Permissions for this tenant
        if (Schema::hasTable('roles') && Schema::hasTable('permissions') && Schema::hasTable('role_permissions')) {
            $permMap = DB::table('permissions')->pluck('id', 'name')->all();
            $presets = method_exists(PermissionCatalogue::class, 'rolePresets')
                ? PermissionCatalogue::rolePresets()
                : [];

            $roleLabels = [
                'admin' => 'مدير الشركة / Company Admin',
                'accountant' => 'محاسب / Accountant',
                'finance_manager' => 'مدير مالي / Finance Manager',
                'sales' => 'مبيعات / Sales & CRM',
                'warehouse' => 'أمين مستودع / Warehouse',
                'hr' => 'موارد بشرية / HR Officer',
                'auditor' => 'مدقق / Auditor (Read-Only)',
                'cashier' => 'كاشير / POS Cashier',
                'hotel' => 'استقبال وفنادق / Hotel Desk',
            ];

            $adminRoleId = null;
            foreach ($roleLabels as $rName => $rLabel) {
                $existing = DB::table('roles')->where('tenant_id', $tenantId)->where('name', $rName)->first();
                $roleId = $existing ? (int) $existing->id : DB::table('roles')->insertGetId([
                    'tenant_id' => $tenantId, 'name' => $rName, 'label' => $rLabel,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($rName === 'admin') {
                    $adminRoleId = $roleId;
                }

                $granted = $rName === 'admin' ? array_keys($permMap) : ($presets[$rName] ?? ['dashboard.view']);
                foreach ($granted as $pName) {
                    if (isset($permMap[$pName])) {
                        DB::table('role_permissions')->insertOrIgnore([
                            'role_id' => $roleId,
                            'permission_id' => $permMap[$pName],
                        ]);
                    }
                }
            }

            if ($ownerUserId && $adminRoleId && Schema::hasTable('user_roles')) {
                DB::table('user_roles')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'user_id' => $ownerUserId,
                    'role_id' => $adminRoleId,
                ]);
            }
        }
    }
}
