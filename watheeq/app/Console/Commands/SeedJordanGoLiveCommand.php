<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Stage 3: Seed baseline Jordanian go-live configuration (fiscal periods, tax codes/rules,
 * exemption reasons, payroll rule template, and RBAC roles) ready for accountant review & sign-off.
 */
class SeedJordanGoLiveCommand extends Command
{
    protected $signature = 'jordan:seed-go-live {--tenant=1 : Tenant ID}';
    protected $description = 'Seed Jordanian go-live fiscal periods, tax codes/rules, payroll rule template, and roles';

    public function handle(): int
    {
        $tenantId = (int) $this->option('tenant');

        DB::transaction(function () use ($tenantId): void {
            // 1. Fiscal Year 2026 + 12 open monthly periods
            $fy = DB::table('fiscal_years')->where('tenant_id', $tenantId)->first();
            $fyId = $fy ? (int) $fy->id : (int) DB::table('fiscal_years')->insertGetId([
                'tenant_id' => $tenantId,
                'title' => 'FY 2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            for ($m = 1; $m <= 12; $m++) {
                $start = Carbon::create(2026, $m, 1);
                $name = $start->format('Y-m');
                DB::table('fiscal_periods')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'fiscal_year_id' => $fyId, 'name' => $name],
                    [
                        'start_date' => $start->toDateString(),
                        'end_date' => $start->copy()->endOfMonth()->toDateString(),
                        'status' => 'open',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }

            // 2. Standard Jordanian VAT Tax Codes & Effective-Dated Rules (pending tax-advisor sign-off)
            $codes = [
                ['code' => 'VAT16', 'name' => 'ضريبة مبيعات عامة 16% / General Sales Tax 16%', 'category' => 'vat', 'classification' => 'standard', 'requires_reason' => false, 'rate' => 16.00, 'ref' => 'Jordan General Sales Tax Law (Pending Tax Advisor Sign-off)'],
                ['code' => 'VAT0', 'name' => 'خاضع بنسبة الصفر / Zero-Rated 0%', 'category' => 'vat', 'classification' => 'zero_rated', 'requires_reason' => true, 'rate' => 0.00, 'ref' => 'Jordan GST Law — Zero-Rated Schedule'],
                ['code' => 'EXEMPT', 'name' => 'معفى من الضريبة / Tax Exempt', 'category' => 'vat', 'classification' => 'exempt', 'requires_reason' => true, 'rate' => 0.00, 'ref' => 'Jordan GST Law — Exempt Schedule'],
                ['code' => 'OOS', 'name' => 'خارج نطاق الضريبة / Out of Scope', 'category' => 'vat', 'classification' => 'out_of_scope', 'requires_reason' => false, 'rate' => 0.00, 'ref' => 'Out of Scope'],
            ];

            foreach ($codes as $c) {
                $tcId = DB::table('tax_codes')->where('tenant_id', $tenantId)->where('code', $c['code'])->value('id');
                if (! $tcId) {
                    $tcId = DB::table('tax_codes')->insertGetId([
                        'tenant_id' => $tenantId,
                        'code' => $c['code'],
                        'name' => $c['name'],
                        'category' => $c['category'],
                        'classification' => $c['classification'],
                        'requires_reason' => $c['requires_reason'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('tax_rules')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'tax_code_id' => $tcId, 'effective_from' => '2026-01-01'],
                    [
                        'rate' => $c['rate'],
                        'effective_to' => null,
                        'is_active' => true,
                        'legal_reference' => $c['ref'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }

            // 3. Standard Tax Exemption Reasons
            $reasons = [
                ['code' => 'EXPORT', 'name_ar' => 'تصدير خارج المملكة', 'name_en' => 'Export outside Jordan'],
                ['code' => 'MEDICAL', 'name_ar' => 'خدمات ومستلزمات طبية', 'name_en' => 'Medical goods and services'],
                ['code' => 'EDUCATION', 'name_ar' => 'خدمات تعليمية', 'name_en' => 'Educational services'],
                ['code' => 'FOODSTUFF', 'name_ar' => 'سلع غذائية أساسية', 'name_en' => 'Qualifying basic foodstuffs'],
            ];
            foreach ($reasons as $r) {
                DB::table('tax_exemption_reasons')->updateOrInsert(
                    ['code' => $r['code']],
                    [
                        'tenant_id' => $tenantId,
                        'name_ar' => $r['name_ar'],
                        'name_en' => $r['name_en'],
                        'active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }

            // 4. Baseline Jordanian Payroll Rule Template (SSC 7.5% employee / 14.25% employer — pending sign-off)
            DB::table('payroll_rules')->updateOrInsert(
                ['tenant_id' => $tenantId, 'rule_name' => 'Jordan SSC Standard 2026 (Pending Sign-off)'],
                [
                    'employee_ssc_pct' => 7.50,
                    'employer_ssc_pct' => 14.25,
                    'ssc_cap' => 3000.000,
                    'effective_from' => '2026-01-01',
                    'effective_to' => null,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            // 5. Standard Commercial ERP RBAC Roles & Department Permission Matrix
            $roles = [
                ['name' => 'admin', 'label' => 'مدير النظام / System Admin'],
                ['name' => 'accountant', 'label' => 'محاسب / Accountant'],
                ['name' => 'finance_manager', 'label' => 'مدير مالي / Finance Manager'],
                ['name' => 'sales', 'label' => 'مبيعات / Sales & CRM'],
                ['name' => 'warehouse', 'label' => 'أمين مستودع / Warehouse & Inventory'],
                ['name' => 'hr', 'label' => 'موارد بشرية / HR Officer'],
                ['name' => 'cashier', 'label' => 'كاشير نقاط البيع / POS Cashier'],
                ['name' => 'hotel', 'label' => 'استقبال وفنادق / Hotel Front Desk'],
                ['name' => 'auditor', 'label' => 'مدقق / Auditor (Read-Only)'],
            ];
            $roleIds = [];
            foreach ($roles as $role) {
                DB::table('roles')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'name' => $role['name']],
                    [
                        'label' => $role['label'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
                $roleIds[$role['name']] = (int) DB::table('roles')
                    ->where('tenant_id', $tenantId)
                    ->where('name', $role['name'])
                    ->value('id');
            }

            $allPerms = DB::table('permissions')->pluck('id', 'name')->all();
            if (!empty($allPerms)) {
                $matrix = [
                    'admin' => array_keys($allPerms),
                    'accountant' => [
                        'dashboard.view',
                        'accounting.view', 'accounting.create', 'accounting.manage', 'accounting.reverse',
                        'invoicing.view', 'invoicing.create', 'invoicing.reverse',
                        'purchasing.view', 'purchasing.create', 'purchasing.approve',
                        'banking.view', 'banking.manage',
                        'cheques.view', 'cheques.manage',
                        'expenses.view', 'expenses.create',
                        'assets.view', 'assets.manage',
                        'taxes.view', 'taxes.manage',
                        'jofotara.view', 'jofotara.submit', 'jofotara.manage',
                        'reports.view', 'reports.export',
                        'contacts.view', 'contacts.manage',
                        'definitions.view',
                        'inventory.view',
                        'ai.view', 'utilities.view',
                    ],
                    'finance_manager' => [
                        'dashboard.view',
                        'accounting.view', 'accounting.create', 'accounting.manage', 'accounting.reverse',
                        'invoicing.view', 'invoicing.create', 'invoicing.reverse',
                        'purchasing.view', 'purchasing.create', 'purchasing.approve',
                        'banking.view', 'banking.manage',
                        'cheques.view', 'cheques.manage',
                        'expenses.view', 'expenses.create',
                        'assets.view', 'assets.manage',
                        'taxes.view', 'taxes.manage',
                        'jofotara.view', 'jofotara.submit', 'jofotara.manage',
                        'reports.view', 'reports.export',
                        'contacts.view', 'contacts.manage',
                        'definitions.view', 'inventory.view',
                        'hr.view', 'projects.view', 'settings.view',
                        'ai.view', 'utilities.view',
                    ],
                    'hr' => [
                        'dashboard.view',
                        'hr.view', 'hr.manage',
                        'ai.view', 'utilities.view',
                    ],
                    'cashier' => [
                        'dashboard.view',
                        'pos.view', 'pos.manage',
                        'invoicing.view', 'invoicing.create',
                        'contacts.view', 'inventory.view',
                    ],
                    'sales' => [
                        'dashboard.view',
                        'crm.view', 'crm.create',
                        'invoicing.view', 'invoicing.create',
                        'contacts.view', 'contacts.manage',
                        'inventory.view', 'jofotara.view',
                        'utilities.view',
                    ],
                    'warehouse' => [
                        'dashboard.view',
                        'inventory.view', 'inventory.manage',
                        'purchasing.view', 'purchasing.create',
                        'manufacturing.view', 'manufacturing.create',
                        'contacts.view', 'reports.view',
                        'utilities.view',
                    ],
                    'hotel' => [
                        'dashboard.view',
                        'hotels.view', 'hotels.manage',
                        'invoicing.view', 'invoicing.create',
                        'contacts.view', 'contacts.manage',
                        'utilities.view',
                    ],
                    'auditor' => [
                        'dashboard.view',
                        'accounting.view', 'invoicing.view', 'purchasing.view',
                        'banking.view', 'cheques.view', 'expenses.view',
                        'assets.view', 'taxes.view', 'jofotara.view',
                        'reports.view', 'reports.export',
                        'hr.view', 'inventory.view', 'contacts.view',
                        'definitions.view', 'projects.view',
                    ],
                ];

                foreach ($matrix as $roleName => $permNames) {
                    $rid = $roleIds[$roleName] ?? null;
                    if (!$rid) {
                        continue;
                    }
                    DB::table('role_permissions')->where('role_id', $rid)->delete();
                    foreach ($permNames as $pName) {
                        if (isset($allPerms[$pName])) {
                            DB::table('role_permissions')->insertOrIgnore([
                                'role_id' => $rid,
                                'permission_id' => $allPerms[$pName],
                            ]);
                        }
                    }
                }

                // Bind every existing user to their matching RBAC role in user_roles
                $users = DB::table('users')->get();
                foreach ($users as $u) {
                    $slug = $u->role ?? 'accountant';
                    if (isset($roleIds[$slug])) {
                        DB::table('user_roles')->insertOrIgnore([
                            'user_id' => $u->id,
                            'tenant_id' => $tenantId,
                            'role_id' => $roleIds[$slug],
                        ]);
                    }
                }
            }
        });

        $this->info("Stage 3 Jordanian go-live baseline seeded for tenant #{$tenantId}.");
        return self::SUCCESS;
    }
}
