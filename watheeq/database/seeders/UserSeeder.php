<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = (int) (DB::table('tenants')->orderBy('id')->value('id') ?? 1);

        // Update Tenant branding
        DB::table('tenants')->where('id', $tenantId)->update([
            'system_name' => 'وثيق',
            'system_tagline' => 'منظومة وثيق لإدارة الأعمال | Watheeq ERP',
            'enabled_modules' => json_encode([
                'accounting', 'inventory', 'pos', 'hr', 'hotels', 'projects'
            ]),
            'enabled_tools' => json_encode([
                'jofotara', 'sales_invoice', 'purchase_invoice', 'receipt_voucher',
                'payment_voucher', 'journal_voucher', 'price_adjustment', 'salary_editor',
                'hotel_guests', 'cheques', 'dispatches', 'phonebook', 'notepad', 'pos', 'reports'
            ])
        ]);

        if (DB::table('users')->count() === 0) {
            DB::table('users')->insert([
                [
                    'name' => 'المدير العام',
                    'email' => 'admin@watheeq.local',
                    'password' => Hash::make('Admin@123456'),
                    'role' => 'admin',
                    'role_name_ar' => 'مدير النظام (Super Admin)',
                    'enabled_modules' => json_encode([
                        'dashboard', 'definitions', 'invoicing', 'hr', 'hotels', 'pos', 'reports', 'customizer'
                    ]),
                    'enabled_tools' => json_encode([
                        'jofotara', 'sales_invoice', 'purchase_invoice', 'receipt_voucher',
                        'payment_voucher', 'journal_voucher', 'price_adjustment', 'salary_editor',
                        'hotel_guests', 'cheques', 'dispatches', 'phonebook', 'notepad', 'pos', 'reports'
                    ]),
                    'is_active' => true,
                    'avatar_color' => '#1F2E4A',
                    'created_at' => now(),
                    'updated_at' => now()
                ],
                [
                    'name' => 'محمود السعدي',
                    'email' => 'accountant@watheeq.jo',
                    'password' => Hash::make('user123'),
                    'role' => 'accountant',
                    'role_name_ar' => 'محاسب مالي معتمد',
                    'enabled_modules' => json_encode([
                        'dashboard', 'definitions', 'invoicing', 'reports'
                    ]),
                    'enabled_tools' => json_encode([
                        'jofotara', 'sales_invoice', 'purchase_invoice', 'receipt_voucher',
                        'payment_voucher', 'journal_voucher', 'cheques', 'reports', 'notepad'
                    ]),
                    'is_active' => true,
                    'avatar_color' => '#0F766E',
                    'created_at' => now(),
                    'updated_at' => now()
                ],
                [
                    'name' => 'طارق كاشير',
                    'email' => 'cashier@watheeq.jo',
                    'password' => Hash::make('user123'),
                    'role' => 'cashier',
                    'role_name_ar' => 'كاشير مبيعات ونقاط بيع',
                    'enabled_modules' => json_encode([
                        'dashboard', 'pos', 'invoicing'
                    ]),
                    'enabled_tools' => json_encode([
                        'pos', 'sales_invoice', 'receipt_voucher'
                    ]),
                    'is_active' => true,
                    'avatar_color' => '#2563EB',
                    'created_at' => now(),
                    'updated_at' => now()
                ],
                [
                    'name' => 'رانية كمال',
                    'email' => 'hr@watheeq.jo',
                    'password' => Hash::make('user123'),
                    'role' => 'hr',
                    'role_name_ar' => 'مسؤولة شؤون الموظفين (HR)',
                    'enabled_modules' => json_encode([
                        'dashboard', 'hr', 'reports'
                    ]),
                    'enabled_tools' => json_encode([
                        'salary_editor', 'phonebook', 'notepad', 'reports'
                    ]),
                    'is_active' => true,
                    'avatar_color' => '#7C3AED',
                    'created_at' => now(),
                    'updated_at' => now()
                ],
                [
                    'name' => 'عمر الفندقي',
                    'email' => 'hotel@watheeq.jo',
                    'password' => Hash::make('user123'),
                    'role' => 'hotel',
                    'role_name_ar' => 'موظف استقبال وضيافة',
                    'enabled_modules' => json_encode([
                        'dashboard', 'hotels', 'invoicing'
                    ]),
                    'enabled_tools' => json_encode([
                        'hotel_guests', 'receipt_voucher', 'phonebook', 'notepad'
                    ]),
                    'is_active' => true,
                    'avatar_color' => '#D97706',
                    'created_at' => now(),
                    'updated_at' => now()
                ]
            ]);

            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'tenant_id')) {
                DB::table('users')->where(function ($q) {
                    $q->where('tenant_id', 1)->orWhereNull('tenant_id');
                })->update(['tenant_id' => $tenantId]);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'approval_status')) {
                DB::table('users')->update(['approval_status' => 'approved']);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'is_platform_admin')) {
                DB::table('users')->where('email', 'admin@watheeq.local')->update(['is_platform_admin' => 1]);
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('roles') && \Illuminate\Support\Facades\Schema::hasTable('user_roles')) {
                $rolesByName = DB::table('roles')->where('tenant_id', $tenantId)->pluck('id', 'name');
                if ($rolesByName->isEmpty()) {
                    $roleDefs = [
                        'admin' => ['label' => 'مدير النظام', 'modules' => null],
                        'accountant' => ['label' => 'محاسب مالي', 'modules' => ['dashboard', 'accounting', 'invoicing', 'taxes', 'cheques', 'expenses', 'banking', 'assets', 'reports', 'contacts']],
                        'cashier' => ['label' => 'كاشير نقاط بيع', 'modules' => ['dashboard', 'pos', 'invoicing']],
                        'hr' => ['label' => 'الموارد البشرية', 'modules' => ['dashboard', 'hr']],
                        'hotel' => ['label' => 'إدارة الفنادق', 'modules' => ['dashboard', 'hotels']],
                    ];
                    $permsByModule = \Illuminate\Support\Facades\Schema::hasTable('permissions')
                        ? DB::table('permissions')->get()->groupBy('module')
                        : collect();
                    foreach ($roleDefs as $rName => $rMeta) {
                        $rId = DB::table('roles')->insertGetId([
                            'tenant_id' => $tenantId,
                            'name' => $rName,
                            'label' => $rMeta['label'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $rolesByName[$rName] = $rId;
                        if (\Illuminate\Support\Facades\Schema::hasTable('role_permissions') && $rMeta['modules'] !== null) {
                            foreach ($rMeta['modules'] as $mod) {
                                foreach ($permsByModule->get($mod, collect()) as $perm) {
                                    DB::table('role_permissions')->insertOrIgnore([
                                        'role_id' => $rId,
                                        'permission_id' => $perm->id,
                                    ]);
                                }
                            }
                        }
                    }
                }
                foreach (DB::table('users')->get() as $u) {
                    $roleId = $rolesByName[$u->role] ?? null;
                    if ($roleId) {
                        DB::table('user_roles')->insertOrIgnore([
                            'user_id' => $u->id,
                            'role_id' => $roleId,
                            'tenant_id' => $tenantId,
                        ]);
                    }
                }
            }
        }
    }
}

