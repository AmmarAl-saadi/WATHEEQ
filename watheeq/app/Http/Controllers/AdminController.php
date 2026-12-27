<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $actor = DB::table('users')->where('id', (int) session('active_user_id', 0))->first();
        $isPlatformAdmin = \App\Services\Platform\ModuleSubscriptionService::isPlatformAdmin($actor);
        $users = DB::table('users')
            ->when($tenant, fn ($q) => $q->where('tenant_id', (int) $tenant->id))
            ->orderBy('id', 'asc')
            ->get();

        $modulesCatalog = [
            'dashboard' => ['title' => 'الواجهة الرئيسية (Dashboard)', 'desc' => 'المؤشرات المالية، الإحصائيات، والرسوم البيانية'],
            'definitions' => ['title' => 'التعريفات والمخزون', 'desc' => 'الأصناف، فئات الأسعار، شجرة الحسابات، ودليل العملاء'],
            'invoicing' => ['title' => 'الفواتير والسندات', 'desc' => 'فواتير المبيعات، المشتريات، سندات القبض، الصرف، والقيود'],
            'taxes' => ['title' => 'إدارة الضرائب والإقرار الضريبي', 'desc' => 'حساب ضريبة المبيعات 16%، ضريبة المدخلات والمخرجات، ونموذج الإقرار الرسمي ISTD'],
            'hr' => ['title' => 'الموارد البشرية (HR)', 'desc' => 'إدارة الموظفين، الرواتب، وساعات الدوام'],
            'hotels' => ['title' => 'إدارة الفنادق والضيافة', 'desc' => 'حجوزات الغرف، تسكين النزلاء، وإشغال الشقق'],
            'pos' => ['title' => 'نقاط البيع السريعة (POS)', 'desc' => 'كاشير التجزئة، حملات الخصومات، والورديات'],
            'reports' => ['title' => 'التقارير المالية والختامية', 'desc' => 'ميزان المراجعة، الأرباح والخسائر، وكشوف الحسابات'],
            'jofotara' => ['title' => 'الفوترة الوطنية (JoFotara)', 'desc' => 'الاعتماد الفوري لدى ضريبة الدخل والمبيعات ISTD'],
            'customizer' => ['title' => 'تخصيص النظام والمسؤول', 'desc' => 'إعدادات الشركة، المستخدمين، وهوية النظام']
        ];

        $toolsCatalog = [
            'jofotara' => 'الفوترة الوطنية (JoFotara)',
            'taxes' => 'الضرائب والإقرار الضريبي',
            'sales_invoice' => 'فاتورة مبيعات',
            'purchase_invoice' => 'فاتورة مشتريات',
            'receipt_voucher' => 'سند قبض مالي',
            'payment_voucher' => 'سند صرف ودفع',
            'journal_voucher' => 'سند قيد يومية',
            'price_adjustment' => 'تعديل أسعار البيع',
            'salary_editor' => 'تعديل راتب موظف',
            'hotel_guests' => 'سجل النزلاء (فنادق)',
            'cheques' => 'حافظة الشيكات',
            'dispatches' => 'إرساليات البضاعة',
            'phonebook' => t('دليل الهاتف'),
            'notepad' => 'المفكرة والمواعيد',
            'pos' => 'نقطة البيع (POS)',
            'reports' => 'التقارير والميزان'
        ];

        return view('erp.admin', compact('tenant', 'users', 'modulesCatalog', 'toolsCatalog'));
    }

    private const PERMISSION_SCREENS = [
        'فاتورة مبيعات',
        'فاتورة مشتريات',
        'مردودات مبيعات',
        'سند قبض نقدي',
        'سند صرف نقدي',
        'سند قبض شيكات',
        'سند دفع شيكات',
        'كاشير نقاط البيع (POS)',
        'تسليم عهدة الكاشير',
        'التحويل بين المستودعات',
        'سند التصنيع والإنتاج',
        'بطاقة الموظف وسندات HR',
        'حجوزات الفنادق والغرف',
        'التقارير المالية والضريبية',
    ];

    private const PERMISSION_ACTIONS = ['save', 'edit', 'post', 'print', 'cancel', 'query', 'view', 'attachments'];

    private function defaultMatrixForRole(string $role): array
    {
        $matrix = [];
        foreach (array_keys(self::PERMISSION_SCREENS) as $idx) {
            foreach (self::PERMISSION_ACTIONS as $act) {
                $allowed = match ($role) {
                    'admin' => true,
                    'accountant', 'finance_manager' => in_array($idx, [0, 1, 2, 3, 4, 5, 6, 13], true) && $act !== 'cancel',
                    'cashier' => in_array($idx, [0, 2, 7, 8], true) && in_array($act, ['save', 'print', 'query', 'view'], true),
                    'hr' => $idx === 11 && $act !== 'cancel',
                    'storekeeper', 'warehouse' => in_array($idx, [1, 9, 10], true) && $act !== 'cancel',
                    'hotel' => $idx === 12 && $act !== 'cancel',
                    'sales' => in_array($idx, [0, 2], true) && $act !== 'cancel',
                    'auditor' => in_array($act, ['print', 'query', 'view'], true),
                    default => $act !== 'cancel',
                };
                $matrix[(string) $idx][$act] = $allowed;
            }
        }
        return $matrix;
    }

    public function permissions(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;
        $users = DB::table('users')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'asc')
            ->get();

        $savedPrefs = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('system_preferences')) {
            $prefRows = DB::table('system_preferences')
                ->where('tenant_id', $tenantId)
                ->where('key', 'like', 'user_perm_matrix_%')
                ->get();
            foreach ($prefRows as $row) {
                $decoded = is_string($row->value) ? json_decode($row->value, true) : null;
                if (is_array($decoded)) {
                    $savedPrefs[$row->key] = $decoded;
                }
            }
        }

        $userPermissionProfiles = [];
        foreach ($users as $u) {
            $role = (string) ($u->role ?? 'accountant');
            $defaultMatrix = $this->defaultMatrixForRole($role);
            $saved = $savedPrefs['user_perm_matrix_' . $u->id] ?? [];
            $savedMatrix = is_array($saved['matrix'] ?? null) ? $saved['matrix'] : null;

            $resolvedMatrix = [];
            foreach (array_keys(self::PERMISSION_SCREENS) as $idx) {
                $k = (string) $idx;
                foreach (self::PERMISSION_ACTIONS as $act) {
                    $resolvedMatrix[$k][$act] = $savedMatrix !== null
                        ? (bool) ($savedMatrix[$k][$act] ?? $savedMatrix[$idx][$act] ?? false)
                        : (bool) ($defaultMatrix[$k][$act] ?? false);
                }
            }

            $userPermissionProfiles[(string) $u->id] = [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'email' => (string) ($u->email ?? ''),
                'role' => $role,
                'default_warehouse' => (string) ($saved['default_warehouse'] ?? 'المستودع الرئيسي'),
                'default_cash_box' => (string) ($saved['default_cash_box'] ?? 'صندوق الكاشير 1'),
                'price_tier' => (string) ($saved['price_tier'] ?? 'retail'),
                'max_discount_pct' => (string) ($saved['max_discount_pct'] ?? '5.0'),
                'matrix' => $resolvedMatrix,
            ];
        }

        $selectedUserId = (int) $request->query('user_id', (int) ($users->first()->id ?? 0));
        if (!$users->contains('id', $selectedUserId)) {
            $selectedUserId = (int) ($users->first()->id ?? 0);
        }

        $screens = self::PERMISSION_SCREENS;
        $actions = self::PERMISSION_ACTIONS;

        return view('erp.admin_permissions', compact(
            'tenant',
            'users',
            'screens',
            'actions',
            'userPermissionProfiles',
            'selectedUserId'
        ));
    }

    public function storePermissions(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $redirectParams = [];

        if ($request->filled('user_id')) {
            $userId = (int) $request->input('user_id');
            $targetUser = DB::table('users')
                ->where('id', $userId)
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$targetUser) {
                abort(403, t('ليس لديك صلاحية تعديل مستخدم يتبع لمنشأة أخرى.'));
            }

            $submittedMatrix = (array) $request->input('matrix', []);
            $normalizedMatrix = [];
            foreach (array_keys(self::PERMISSION_SCREENS) as $idx) {
                $k = (string) $idx;
                foreach (self::PERMISSION_ACTIONS as $act) {
                    $normalizedMatrix[$k][$act] = !empty($submittedMatrix[$idx][$act]) || !empty($submittedMatrix[$k][$act]);
                }
            }

            $payload = [
                'default_warehouse' => (string) $request->input('default_warehouse', 'المستودع الرئيسي'),
                'default_cash_box' => (string) $request->input('default_cash_box', 'صندوق الكاشير 1'),
                'price_tier' => in_array($request->input('price_tier'), ['retail', 'wholesale'], true) ? $request->input('price_tier') : 'retail',
                'max_discount_pct' => number_format(max(0, min(100, (float) $request->input('max_discount_pct', 5))), 1, '.', ''),
                'matrix' => $normalizedMatrix,
            ];

            if (\Illuminate\Support\Facades\Schema::hasTable('system_preferences')) {
                DB::table('system_preferences')->updateOrInsert(
                    ['tenant_id' => $tenantId, 'key' => 'user_perm_matrix_' . $userId],
                    [
                        'value' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            $allowedRoles = ['admin', 'accountant', 'finance_manager', 'sales', 'warehouse', 'storekeeper', 'auditor', 'cashier', 'hr', 'hotel', 'custom'];
            $newRole = (string) $request->input('role', '');
            if ($newRole !== '' && in_array($newRole, $allowedRoles, true) && (int) $targetUser->id !== 1 && empty($targetUser->is_platform_admin)) {
                DB::table('users')->where('id', $userId)->where('tenant_id', $tenantId)->update([
                    'role' => $newRole,
                    'updated_at' => now(),
                ]);

                if (\Illuminate\Support\Facades\Schema::hasTable('roles') && \Illuminate\Support\Facades\Schema::hasTable('user_roles')) {
                    $mappedRoleName = $newRole === 'storekeeper' ? 'warehouse' : $newRole;
                    $roleId = DB::table('roles')->where('tenant_id', $tenantId)->where('name', $mappedRoleName)->value('id');
                    if ($roleId) {
                        DB::table('user_roles')->where('tenant_id', $tenantId)->where('user_id', $userId)->delete();
                        DB::table('user_roles')->insertOrIgnore([
                            'tenant_id' => $tenantId,
                            'user_id' => $userId,
                            'role_id' => $roleId,
                        ]);
                    }
                }
            }

            $redirectParams['user_id'] = $userId;
        }

        if ($request->filled('role_id') && \Illuminate\Support\Facades\Schema::hasTable('role_permissions')) {
            $roleId = (int) $request->input('role_id');
            $roleExists = DB::table('roles')->where('id', $roleId)->where('tenant_id', $tenantId)->exists();
            if ($roleExists) {
                DB::table('role_permissions')->where('role_id', $roleId)->delete();
                $permIds = array_map('intval', (array) $request->input('permissions', []));
                foreach ($permIds as $pid) {
                    DB::table('role_permissions')->insertOrIgnore([
                        'role_id' => $roleId,
                        'permission_id' => $pid,
                    ]);
                }
            }
        }

        return redirect()->route('erp.admin.permissions', $redirectParams)->with('success', t('تم حفظ وتحديث مصفوفة الصلاحيات بنجاح!'));
    }

    public function updateCustomizer(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'name_en' => 'nullable|string|max:100',
            'tax_number' => 'nullable|string|max:50',
            'commercial_record' => 'nullable|string|max:50',
            'currency' => 'required|string|max:10',
            'tax_rate' => 'required|numeric',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'print_format' => 'required|in:A4,Thermal80mm,A5',
            'invoice_notes' => 'nullable|string|max:500'
        ]);

        DB::table('tenants')->where('id', $tenantId)->update($validated);
        return redirect()->route('erp.customizer')->with('success', t('تم حفظ إعدادات المنشأة وتحديث الهوية بنجاح!'));
    }

    public function switchUser($id)
    {
        $activeUserId = session('active_user_id');
        $actor = $activeUserId ? DB::table('users')->where('id', $activeUserId)->first() : null;
        if (!$actor || ($actor->role ?? '') !== 'admin') {
            abort(403, t('غير مصرح لك بتبديل المستخدمين.'));
        }

        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return redirect()->route('erp.dashboard')->with('error', t('المستخدم غير موجود'));
        }
        // Strict tenant isolation: no user (including Platform Admin) may impersonate a user in another company.
        if ((int) ($user->tenant_id ?? 0) !== (int) ($actor->tenant_id ?? 0)) {
            abort(403, t('غير مصرح لك بتبديل المستخدمين خارج شركتك.'));
        }

        if ((int) $user->id !== (int) $actor->id) {
            session(['impersonator_admin_id' => $actor->id]);
        } else {
            session()->forget('impersonator_admin_id');
        }

        session(['active_user_id' => $user->id]);
        if (!empty($user->tenant_id)) {
            session(['active_tenant_id' => $user->tenant_id]);
        }

        return redirect()->route('erp.dashboard')->with('success', t('تم تبديل المستخدم الحالي إلى: :name (:role) - تم تخصيص الواجهة فوراً!', ['name' => $user->name, 'role' => $user->role_name_ar]));
    }

    public function switchBackToAdmin()
    {
        $adminId = session('impersonator_admin_id');
        if (!$adminId) {
            abort(403, t('لا توجد جلسة مشرف للعودة إليها.'));
        }

        $admin = DB::table('users')->where('id', $adminId)->where('role', 'admin')->where('is_active', true)->first();
        if (!$admin) {
            session()->forget('impersonator_admin_id');
            abort(403, t('حساب المشرف غير صالح.'));
        }

        session()->forget('impersonator_admin_id');
        session(['active_user_id' => $admin->id]);
        if (!empty($admin->tenant_id)) {
            session(['active_tenant_id' => $admin->tenant_id]);
        }

        return redirect()->route('erp.dashboard')->with('success', t('تمت العودة إلى حساب مدير النظام (Super Admin) بنجاح.'));
    }

    public function switchTenant($id)
    {
        $activeUserId = session('active_user_id');
        if (!$activeUserId) {
            return redirect()->route('login')->with('error', t('يرجى تسجيل الدخول أولاً لتبديل الشركة.'));
        }

        $user = DB::table('users')->where('id', $activeUserId)->first();
        if (!$user) {
            return redirect()->route('login')->with('error', t('المستخدم غير صالح.'));
        }

        $tenant = DB::table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return redirect()->route('erp.dashboard')->with('error', t('الشركة المطلوبة غير موجودة.'));
        }

        // Strict tenant isolation: no user (including Platform Admin) may enter another company's workspace/data.
        if ((int) ($user->tenant_id ?? 0) !== (int) $tenant->id) {
            return redirect()->route('erp.dashboard')->with('error', t('ليس لديك صلاحية الوصول إلى هذه المنشأة.'));
        }

        session(['active_tenant_id' => $tenant->id]);

        return redirect()->route('erp.dashboard')->with('success', t('تم تبديل المنشأة النشطة إلى: :name بنجاح!', ['name' => $tenant->name]));
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|string',
            'role_name_ar' => 'nullable|string',
            'modules' => 'nullable|array',
            'tools' => 'nullable|array'
        ], [
            'username.required' => t('اسم المستخدم مطلوب للدخول.'),
            'username.unique' => t('اسم المستخدم مستخدم مسبقاً، يرجى اختيار اسم آخر.'),
            'username.alpha_dash' => t('اسم المستخدم يجب أن يحتوي على أحرف وأرقام وشرطات فقط.'),
            'email.unique' => t('البريد الإلكتروني مسجل مسبقاً.'),
            'password.min' => t('كلمة المرور يجب أن لا تقل عن 8 خانات.')
        ]);

        $rolePresets = [
            'admin' => [
                'role_name_ar' => 'مدير النظام (Super Admin)',
                'modules' => ['dashboard', 'definitions', 'invoicing', 'taxes', 'hr', 'hotels', 'pos', 'reports', 'jofotara', 'customizer'],
                'color' => '#1F2E4A'
            ],
            'accountant' => [
                'role_name_ar' => 'محاسب مالي معتمد',
                'modules' => ['dashboard', 'definitions', 'invoicing', 'taxes', 'reports', 'jofotara'],
                'color' => '#0F766E'
            ],
            'cashier' => [
                'role_name_ar' => 'كاشير مبيعات ونقاط بيع',
                'modules' => ['dashboard', 'pos', 'invoicing'],
                'color' => '#2563EB'
            ],
            'hr' => [
                'role_name_ar' => 'مسؤول شؤون الموظفين (HR)',
                'modules' => ['dashboard', 'hr'],
                'color' => '#7C3AED'
            ],
            'sales' => [
                'role_name_ar' => 'موظف مبيعات وعلاقات عملاء (Sales & CRM)',
                'modules' => ['dashboard', 'invoicing'],
                'color' => '#0284C7'
            ],
            'warehouse' => [
                'role_name_ar' => 'أمين مستودع ومشتريات (Warehouse)',
                'modules' => ['dashboard', 'definitions', 'reports'],
                'color' => '#B45309'
            ],
            'finance_manager' => [
                'role_name_ar' => 'مدير مالي (Finance Manager)',
                'modules' => ['dashboard', 'definitions', 'invoicing', 'taxes', 'reports', 'jofotara'],
                'color' => '#0F766E'
            ],
            'auditor' => [
                'role_name_ar' => 'مدقق مالي (Auditor - قراءة فقط)',
                'modules' => ['dashboard', 'reports'],
                'color' => '#334155'
            ],
            'hotel' => [
                'role_name_ar' => 'موظف استقبال وضيافة',
                'modules' => ['dashboard', 'hotels', 'invoicing'],
                'color' => '#D97706'
            ],
            'custom' => [
                'role_name_ar' => $validated['role_name_ar'] ?: 'مستخدم مخصص',
                'modules' => $validated['modules'] ?? ['dashboard'],
                'color' => '#4B5563'
            ]
        ];

        $preset = $rolePresets[$validated['role']] ?? $rolePresets['custom'];
        $modules = !empty($validated['modules']) ? $validated['modules'] : $preset['modules'];
        $tools = !empty($validated['tools']) ? $validated['tools'] : ['sales_invoice', 'receipt_voucher', 'reports'];

        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

        $insertData = [
            'tenant_id' => $tenantId,
            'name' => $validated['name'],
            'username' => strtolower(trim($validated['username'])),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'role_name_ar' => $validated['role_name_ar'] ?: $preset['role_name_ar'],
            'enabled_modules' => json_encode(array_values($modules)),
            'enabled_tools' => json_encode(array_values($tools)),
            'avatar_color' => $preset['color'],
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'approval_status')) {
            $insertData['approval_status'] = 'approved';
        }
        $newUserId = DB::table('users')->insertGetId($insertData);

        // Auto-bind strict RBAC role in user_roles
        if (\Illuminate\Support\Facades\Schema::hasTable('roles') && \Illuminate\Support\Facades\Schema::hasTable('user_roles')) {
            $roleId = DB::table('roles')->where('tenant_id', $tenantId)->where('name', $validated['role'])->value('id');
            if ($roleId) {
                DB::table('user_roles')->insertOrIgnore([
                    'user_id' => $newUserId,
                    'tenant_id' => $tenantId,
                    'role_id' => $roleId,
                ]);
            }
        }

        return redirect()->route('erp.admin')->with('success', t('تم إنشاء حساب المستخدم [:name] وتخصيص واجهته بنجاح!', ['name' => $validated['name']]));
    }

    public function updateUser(Request $request, $id)
    {
        $userId = (int) $id;
        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return redirect()->back()->with('error', t('المستخدم غير موجود'));
        }
        if ((int) ($user->tenant_id ?? 0) !== (int) ($this->getTenant()->id ?? 0)) {
            abort(403, t('ليس لديك صلاحية تعديل مستخدم يتبع لمنشأة أخرى.'));
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'username' => "nullable|string|max:50|alpha_dash|unique:users,username,{$userId}",
            'email' => "nullable|email|unique:users,email,{$userId}",
            'password' => 'nullable|string|min:8',
            'role_name_ar' => 'nullable|string',
            'modules' => 'nullable|array',
            'tools' => 'nullable|array',
            'is_active' => 'nullable|boolean'
        ], [
            'password.min' => t('كلمة المرور يجب أن لا تقل عن 8 خانات.'),
        ]);

        $modules = $validated['modules'] ?? [];
        if (empty($modules)) {
            $modules = ['dashboard'];
        }
        $tools = $validated['tools'] ?? [];

        $updateData = [
            'name' => $validated['name'],
            'role_name_ar' => $validated['role_name_ar'] ?: $user->role_name_ar,
            'enabled_modules' => json_encode(array_values($modules)),
            'enabled_tools' => json_encode(array_values($tools)),
            'updated_at' => now()
        ];

        if (!empty($validated['username'])) {
            $updateData['username'] = strtolower(trim($validated['username']));
        }
        if (!empty($validated['email'])) {
            $updateData['email'] = strtolower(trim($validated['email']));
        }
        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        if ($id != 1) {
            $updateData['is_active'] = $request->has('is_active') ? (bool) $request->is_active : true;
        } else {
            $updateData['is_active'] = true;
        }

        DB::table('users')->where('id', $id)->update($updateData);

        return redirect()->route('erp.admin')->with('success', t('تم تحديث بيانات وصلاحيات المستخدم [:name] بنجاح!', ['name' => $user->name]));
    }

    public function deleteUser($id)
    {
        $totalUsers = DB::table('users')->count();
        if ($totalUsers <= 1) {
            return redirect()->back()->with('error', t('لا يمكن حذف الحساب الوحيد المتبقي في النظام!'));
        }

        $user = DB::table('users')->where('id', $id)->first();
        if ($user) {
            if ((int) ($user->tenant_id ?? 0) !== (int) ($this->getTenant()->id ?? 0)) {
                abort(403, t('ليس لديك صلاحية حذف مستخدم يتبع لمنشأة أخرى.'));
            }
            if ((int) $user->id === 1 || !empty($user->is_platform_admin)) {
                return redirect()->back()->with('error', t('لا يمكن حذف حساب مدير المنصة الرئيسي.'));
            }
            DB::table('users')->where('id', $id)->delete();
            if (session('active_user_id') == $id) {
                session()->forget('active_user_id');
            }
        }

        return redirect()->route('erp.admin')->with('success', t('تم حذف حساب المستخدم بنجاح.'));
    }
}
