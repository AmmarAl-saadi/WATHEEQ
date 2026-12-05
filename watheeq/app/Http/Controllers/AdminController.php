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
        $users = DB::table('users')->orderBy('id', 'asc')->get();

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
            'phonebook' => 'دليل الهاتف',
            'notepad' => 'المفكرة والمواعيد',
            'pos' => 'نقطة البيع (POS)',
            'reports' => 'التقارير والميزان'
        ];

        return view('erp.admin', compact('tenant', 'users', 'modulesCatalog', 'toolsCatalog'));
    }

    public function permissions()
    {
        $tenant = $this->getTenant();
        $users = DB::table('users')->get();
        return view('erp.admin_permissions', compact('tenant', 'users'));
    }

    public function storePermissions(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? (int) $tenant->id : 1;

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

        return redirect()->route('erp.admin.permissions')->with('success', t('تم حفظ وتحديث مصفوفة الصلاحيات بنجاح!'));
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

        session(['active_user_id' => $user->id]);
        if (!empty($user->tenant_id)) {
            session(['active_tenant_id' => $user->tenant_id]);
        }

        return redirect()->route('erp.dashboard')->with('success', t('تم تبديل المستخدم الحالي إلى: :name (:role) - تم تخصيص الواجهة فوراً!', ['name' => $user->name, 'role' => $user->role_name_ar]));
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

        if (($user->role ?? '') !== 'admin' && !empty($user->tenant_id) && (int) $user->tenant_id !== (int) $tenant->id) {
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
            'password' => 'required|string|min:4',
            'role' => 'required|string',
            'role_name_ar' => 'nullable|string',
            'modules' => 'nullable|array',
            'tools' => 'nullable|array'
        ], [
            'username.required' => t('اسم المستخدم مطلوب للدخول.'),
            'username.unique' => t('اسم المستخدم مستخدم مسبقاً، يرجى اختيار اسم آخر.'),
            'username.alpha_dash' => t('اسم المستخدم يجب أن يحتوي على أحرف وأرقام وشرطات فقط.'),
            'email.unique' => t('البريد الإلكتروني مسجل مسبقاً.')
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
                'modules' => ['dashboard', 'hr', 'reports'],
                'color' => '#7C3AED'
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

        DB::table('users')->insert([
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
        ]);

        return redirect()->route('erp.admin')->with('success', t('تم إنشاء حساب المستخدم [:name] وتخصيص واجهته بنجاح!', ['name' => $validated['name']]));
    }

    public function updateUser(Request $request, $id)
    {
        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return redirect()->back()->with('error', t('المستخدم غير موجود'));
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'username' => "nullable|string|max:50|alpha_dash|unique:users,username,{$id}",
            'email' => "nullable|email|unique:users,email,{$id}",
            'password' => 'nullable|string|min:4',
            'role_name_ar' => 'nullable|string',
            'modules' => 'nullable|array',
            'tools' => 'nullable|array',
            'is_active' => 'nullable|boolean'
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
            DB::table('users')->where('id', $id)->delete();
            if (session('active_user_id') == $id) {
                session()->forget('active_user_id');
            }
        }

        return redirect()->route('erp.admin')->with('success', t('تم حذف حساب المستخدم بنجاح.'));
    }
}
