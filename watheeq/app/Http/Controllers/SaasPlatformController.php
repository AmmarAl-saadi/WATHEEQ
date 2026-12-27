<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AuditService;
use App\Services\Platform\ModuleSubscriptionService;
use App\Services\Platform\TenantProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Multi-Tenant SaaS Registration, Platform Super Admin Approval Console,
 * Global User Controls (Suspend/Activate, Reset Password, Delete Account),
 * Subscribed ERP Module Management, and Live SMTP Email Verification.
 */
class SaasPlatformController extends Controller
{
    use ResolvesTenant;

    // ── PUBLIC SELF-SERVICE REGISTRATION (/register) ─────────────────────────

    public function showRegister()
    {
        if (session('active_user_id')) {
            return redirect()->route('erp.dashboard');
        }
        $modules = ModuleSubscriptionService::catalog();
        $tenant = Schema::hasTable('tenants') ? DB::table('tenants')->orderBy('id')->first() : null;

        return view('auth.register', compact('modules', 'tenant'));
    }

    public function register(Request $request)
    {
        $validKeys = implode(',', ModuleSubscriptionService::allKeys());

        $validated = $request->validate([
            'company_name' => 'required|string|max:150',
            'tax_number' => 'nullable|string|max:50',
            'currency' => 'nullable|in:JOD,USD,EUR,SAR,AED',
            'name' => 'required|string|max:120',
            'username' => 'required|string|max:60|alpha_dash|unique:users,username',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'required|string|max:40',
            'password' => 'required|string|min:8|confirmed',
            'modules' => 'required|array|min:1',
            'modules.*' => "in:{$validKeys}",
        ], [
            'company_name.required' => t('يرجى إدخال اسم الشركة أو المنشأة.'),
            'name.required' => t('يرجى إدخال اسم صاحب الحساب.'),
            'username.unique' => t('اسم المستخدم مسجل مسبقاً.'),
            'email.unique' => t('البريد الإلكتروني مسجل مسبقاً.'),
            'phone.required' => t('يرجى إدخال رقم الهاتف للتواصل والتفعيل.'),
            'password.min' => t('كلمة المرور يجب أن لا تقل عن 8 خانات.'),
            'password.confirmed' => t('كلمتا المرور غير متطابقتين.'),
            'modules.required' => t('يرجى اختيار نظام واحد على الأقل من أنظمة ERP.'),
        ]);

        $selectedModules = array_values(array_unique($validated['modules']));
        $now = now();

        $result = DB::transaction(function () use ($validated, $selectedModules, $now) {
            $tenantId = DB::table('tenants')->insertGetId([
                'name' => trim($validated['company_name']),
                'name_en' => trim($validated['company_name']),
                'tax_number' => $validated['tax_number'] ?? null,
                'phone' => trim($validated['phone']),
                'currency' => $validated['currency'] ?? 'JOD',
                'tax_rate' => 16.000,
                'primary_color' => '#1F2E4A',
                'accent_color' => '#343A40',
                'print_format' => 'A4',
                'system_name' => 'وثيق',
                'system_tagline' => 'منظومة وثيق لإدارة الأعمال | Watheeq ERP',
                'approval_status' => 'pending',
                'subscribed_modules' => json_encode($selectedModules),
                'owner_email' => strtolower(trim($validated['email'])),
                'owner_phone' => trim($validated['phone']),
                'industry_profile' => 'all',
                'uuid' => (string) Str::uuid(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $userId = DB::table('users')->insertGetId([
                'tenant_id' => $tenantId,
                'name' => trim($validated['name']),
                'username' => strtolower(trim($validated['username'])),
                'email' => strtolower(trim($validated['email'])),
                'phone' => trim($validated['phone']),
                'password' => Hash::make($validated['password']),
                'role' => 'admin',
                'role_name_ar' => 'مدير الشركة (Company Owner)',
                'is_platform_admin' => false,
                'is_active' => false,
                'approval_status' => 'pending',
                'avatar_color' => '#1F2E4A',
                'uuid' => (string) Str::uuid(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return [$tenantId, $userId];
        });

        [$tenantId, $userId] = $result;

        // Notify Platform Super Admin(s) AND configured system mail address (e.g. watheeq@dctechjo.com)
        $adminEmails = DB::table('users')
            ->where('is_platform_admin', true)
            ->whereNotNull('email')
            ->pluck('email')
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))
            ->values()
            ->all();

        $fromEmail = strtolower(trim((string) config('mail.from.address', '')));
        if ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $adminEmails[] = $fromEmail;
        }
        $adminEmails = array_values(array_unique($adminEmails));
        if (empty($adminEmails)) {
            $adminEmails = ['watheeq@dctechjo.com'];
        }

        $moduleNames = collect($selectedModules)
            ->map(fn ($k) => ModuleSubscriptionService::catalog()[$k]['name'] ?? $k)
            ->implode(' ، ');

        $bodyHtml = "<p style='margin:0 0 14px;color:#334155;'>تم استلام طلب تسجيل منشأة جديدة عبر البوابة السحابية، وهو بانتظار المراجعة والاعتماد من قبل إدارة المنصة:</p>"
            . "<table role='presentation' width='100%' cellpadding='8' cellspacing='0' style='border-collapse:collapse;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:16px;'>"
            . "<tr><td style='border-bottom:1px solid #e2e8f0;color:#64748b;width:35%;'><strong>اسم الشركة:</strong></td><td style='border-bottom:1px solid #e2e8f0;color:#0f172a;font-weight:bold;'>" . e($validated['company_name']) . "</td></tr>"
            . "<tr><td style='border-bottom:1px solid #e2e8f0;color:#64748b;'><strong>مقدم الطلب:</strong></td><td style='border-bottom:1px solid #e2e8f0;color:#0f172a;'>" . e($validated['name']) . "</td></tr>"
            . "<tr><td style='border-bottom:1px solid #e2e8f0;color:#64748b;'><strong>البريد الإلكتروني:</strong></td><td style='border-bottom:1px solid #e2e8f0;color:#0f172a;'>" . e($validated['email']) . "</td></tr>"
            . "<tr><td style='border-bottom:1px solid #e2e8f0;color:#64748b;'><strong>رقم الهاتف:</strong></td><td style='border-bottom:1px solid #e2e8f0;color:#0f172a;'>" . e($validated['phone']) . "</td></tr>"
            . "<tr><td style='color:#64748b;'><strong>الأنظمة المطلوبة:</strong></td><td style='color:#0f172a;'>" . e($moduleNames) . "</td></tr>"
            . "</table>";

        $adminHtml = $this->buildCorporateEmail(
            'طلب تسجيل منشأة جديدة بانتظار الاعتماد',
            $bodyHtml,
            url('/platform/approvals'),
            'مراجعة واعتماد الطلب'
        );

        foreach ($adminEmails as $recipient) {
            $this->sendSafeHtmlMail(
                $recipient,
                'طلب تسجيل شركة جديدة بانتظار الموافقة — Watheeq ERP',
                $adminHtml
            );
        }

        AuditService::log('saas.signup_submitted', 'tenant', $tenantId, null, [
            'company' => $validated['company_name'],
            'owner_user_id' => $userId,
            'modules' => $selectedModules,
        ], null, $tenantId);

        return redirect()->route('login')->with(
            'success',
            t('تم استلام طلب تسجيل شركتك بنجاح! حسابك الآن قيد المراجعة من قبل إدارة المنصة، وسيصلك بريد إلكتروني فور التفعيل.')
        );
    }

    // ── PLATFORM SUPER ADMIN CONSOLE (/platform/approvals) ───────────────────

    public function approvalsIndex()
    {
        $this->assertPlatformAdmin();

        $tenant = $this->getTenant();
        $tenants = DB::table('tenants')->orderByRaw("CASE WHEN approval_status = 'pending' THEN 0 WHEN approval_status = 'approved' THEN 1 ELSE 2 END")->orderByDesc('id')->get();
        $users = DB::table('users as u')
            ->leftJoin('tenants as t', 't.id', '=', 'u.tenant_id')
            ->select('u.*', 't.name as tenant_name', 't.subscribed_modules as tenant_modules')
            ->orderByDesc('u.id')
            ->get();

        $catalog = ModuleSubscriptionService::catalog();
        $pendingCount = $tenants->where('approval_status', 'pending')->count();
        $activeTenantsCount = $tenants->where('approval_status', 'approved')->count();
        $totalUsersCount = $users->count();
        $mailDriver = (string) config('mail.default', 'log');
        $mailHost = (string) config('mail.mailers.smtp.host', '');

        return view('erp.platform.approvals', compact(
            'tenant', 'tenants', 'users', 'catalog', 'pendingCount', 'activeTenantsCount', 'totalUsersCount', 'mailDriver', 'mailHost'
        ));
    }

    public function approveTenant(Request $request, int $tenantId)
    {
        $this->assertPlatformAdmin();

        $targetTenant = DB::table('tenants')->where('id', $tenantId)->first();
        if (!$targetTenant) {
            return back()->with('error', t('الشركة غير موجودة.'));
        }

        $validKeys = ModuleSubscriptionService::allKeys();
        $modules = $request->has('modules')
            ? array_values(array_intersect($validKeys, (array) $request->input('modules', [])))
            : ModuleSubscriptionService::forTenant($targetTenant);
        if (empty($modules)) {
            $modules = ['accounting'];
        }

        $owner = DB::table('users')->where('tenant_id', $tenantId)->orderBy('id')->first();

        DB::transaction(function () use ($tenantId, $modules, $owner) {
            DB::table('tenants')->where('id', $tenantId)->update([
                'approval_status' => 'approved',
                'rejection_reason' => null,
                'subscribed_modules' => json_encode($modules),
                'updated_at' => now(),
            ]);

            if ($owner) {
                DB::table('users')->where('id', $owner->id)->update([
                    'approval_status' => 'approved',
                    'is_active' => true,
                    'rejection_reason' => null,
                    'updated_at' => now(),
                ]);
            }

            TenantProvisioningService::provisionCleanCompany($tenantId, $owner ? (int) $owner->id : null);
        });

        $recipientEmail = $owner->email ?? $targetTenant->owner_email ?? null;
        $moduleNames = collect($modules)
            ->map(fn ($k) => ModuleSubscriptionService::catalog()[$k]['name'] ?? $k)
            ->implode(' ، ');

        $emailSent = false;
        if ($recipientEmail) {
            $bodyHtml = "<p style='margin:0 0 14px;color:#334155;'>تحية طيبة،</p>"
                . "<p style='margin:0 0 16px;color:#334155;'>يسعدنا إبلاغكم بأنه تمت الموافقة على طلبكم وتفعيل حساب منشأة <strong>" . e($targetTenant->name) . "</strong> في منظومة وثيق لإدارة الأعمال بنجاح.</p>"
                . "<table role='presentation' width='100%' cellpadding='8' cellspacing='0' style='border-collapse:collapse;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:16px;'>"
                . "<tr><td style='border-bottom:1px solid #e2e8f0;color:#64748b;width:35%;'><strong>اسم المنشأة:</strong></td><td style='border-bottom:1px solid #e2e8f0;color:#0f172a;font-weight:bold;'>" . e($targetTenant->name) . "</td></tr>"
                . "<tr><td style='border-bottom:1px solid #e2e8f0;color:#64748b;'><strong>الأنظمة المفعلة:</strong></td><td style='border-bottom:1px solid #e2e8f0;color:#0f172a;'>" . e($moduleNames) . "</td></tr>"
                . "<tr><td style='color:#64748b;'><strong>اسم المستخدم للدخول:</strong></td><td style='color:#0f172a;font-family:monospace;font-weight:bold;'>" . e($owner->username ?? $recipientEmail) . "</td></tr>"
                . "</table>";

            $emailSent = $this->sendSafeHtmlMail(
                $recipientEmail,
                'تم تفعيل حساب شركتك بنجاح — منظومة وثيق ERP',
                $this->buildCorporateEmail(
                    'إشعار تفعيل الحساب',
                    $bodyHtml,
                    url('/login'),
                    'تسجيل الدخول إلى النظام'
                )
            );
        }

        AuditService::log('saas.tenant_approved', 'tenant', $tenantId, null, [
            'modules' => $modules,
            'email_sent' => $emailSent,
        ], null, $tenantId);

        return redirect()->route('erp.platform.approvals')->with(
            'success',
            t('تمت الموافقة على شركة :name وتجهيز دليلها المحاسبي وتفعيل الحساب بنجاح!', ['name' => $targetTenant->name])
        );
    }

    public function rejectTenant(Request $request, int $tenantId)
    {
        $this->assertPlatformAdmin();

        $targetTenant = DB::table('tenants')->where('id', $tenantId)->first();
        if (!$targetTenant || $tenantId === 1) {
            return back()->with('error', t('لا يمكن رفض الشركة الرئيسية للمنصة.'));
        }

        $reason = trim((string) $request->input('reason', '')) ?: t('لم يستوفِ الطلب متطلبات التفعيل الحالية.');

        DB::table('tenants')->where('id', $tenantId)->update([
            'approval_status' => 'rejected',
            'rejection_reason' => $reason,
            'updated_at' => now(),
        ]);

        DB::table('users')->where('tenant_id', $tenantId)->update([
            'approval_status' => 'rejected',
            'is_active' => false,
            'rejection_reason' => $reason,
            'updated_at' => now(),
        ]);

        $owner = DB::table('users')->where('tenant_id', $tenantId)->orderBy('id')->first();
        $recipientEmail = $owner->email ?? $targetTenant->owner_email ?? null;
        if ($recipientEmail) {
            $bodyHtml = "<p style='margin:0 0 14px;color:#334155;'>تحية طيبة،</p>"
                . "<p style='margin:0 0 14px;color:#334155;'>نأسف لإبلاغكم بأنه تعذر تفعيل حساب شركة <strong>" . e($targetTenant->name) . "</strong> في الوقت الحالي.</p>"
                . "<div style='background:#fef2f2;border:1px solid #fecaca;border-radius:6px;padding:12px;color:#991b1b;margin-bottom:14px;'>"
                . "<strong>السبب:</strong> " . e($reason)
                . "</div>"
                . "<p style='margin:0;color:#475569;'>يرجى التواصل مع إدارة المنصة للمزيد من التفاصيل أو استكمال البيانات المطلوبة.</p>";

            $this->sendSafeHtmlMail(
                $recipientEmail,
                'تحديث حول طلب التسجيل — منظومة وثيق ERP',
                $this->buildCorporateEmail(
                    'تحديث بخصوص طلب تفعيل الحساب',
                    $bodyHtml
                )
            );
        }

        AuditService::log('saas.tenant_rejected', 'tenant', $tenantId, null, ['reason' => $reason], $reason, $tenantId);

        return redirect()->route('erp.platform.approvals')->with('success', t('تم رفض طلب شركة :name وإشعار صاحب الطلب.', ['name' => $targetTenant->name]));
    }

    public function updateTenantModules(Request $request, int $tenantId)
    {
        $this->assertPlatformAdmin();

        $validKeys = ModuleSubscriptionService::allKeys();
        $modules = array_values(array_intersect($validKeys, (array) $request->input('modules', [])));
        if (empty($modules)) {
            return back()->with('error', t('يجب اختيار نظام واحد على الأقل للشركة.'));
        }

        DB::table('tenants')->where('id', $tenantId)->update([
            'subscribed_modules' => json_encode($modules),
            'updated_at' => now(),
        ]);

        AuditService::log('saas.tenant_modules_updated', 'tenant', $tenantId, null, ['modules' => $modules], null, $tenantId);

        return redirect()->route('erp.platform.approvals')->with('success', t('تم تحديث الأنظمة المفعّلة للشركة بنجاح.'));
    }

    // ── GLOBAL USER CONTROLS (Suspend/Activate, Reset Password, Delete) ──────

    public function toggleUserActive(int $userId)
    {
        $this->assertPlatformAdmin();

        $actorId = (int) session('active_user_id', 0);
        if ($userId === $actorId) {
            return back()->with('error', t('لا يمكنك إلغاء تفعيل حسابك الشخصي أثناء تسجيل الدخول.'));
        }

        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return back()->with('error', t('المستخدم غير موجود.'));
        }

        $newActive = !$user->is_active;
        DB::table('users')->where('id', $userId)->update([
            'is_active' => $newActive,
            'approval_status' => $newActive ? 'approved' : ($user->approval_status ?? 'approved'),
            'updated_at' => now(),
        ]);

        if ($newActive && !empty($user->email)) {
            $bodyHtml = "<p style='margin:0 0 14px;color:#334155;'>تحية طيبة " . e($user->name) . "،</p>"
                . "<p style='margin:0 0 14px;color:#334155;'>تم تفعيل حسابكم في منظومة وثيق لإدارة الأعمال بنجاح، ويمكنكم الآن تسجيل الدخول ومباشرة العمل.</p>";

            $this->sendSafeHtmlMail(
                $user->email,
                'تم تفعيل حسابك — منظومة وثيق ERP',
                $this->buildCorporateEmail(
                    'تفعيل حساب المستخدم',
                    $bodyHtml,
                    url('/login'),
                    'تسجيل الدخول إلى النظام'
                )
            );
        }

        AuditService::log('saas.user_toggle_active', 'user', $userId, null, ['is_active' => $newActive], null, (int) ($user->tenant_id ?? 1));

        return redirect()->route('erp.platform.approvals')->with(
            'success',
            $newActive ? t('تم تفعيل حساب :name بنجاح.', ['name' => $user->name]) : t('تم إلغاء تفعيل حساب :name بنجاح.', ['name' => $user->name])
        );
    }

    public function resetUserPassword(Request $request, int $userId)
    {
        $this->assertPlatformAdmin();

        $validated = $request->validate([
            'password' => 'required|string|min:8|max:100',
        ], [
            'password.min' => t('كلمة المرور الجديدة يجب أن لا تقل عن 8 خانات.'),
        ]);

        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return back()->with('error', t('المستخدم غير موجود.'));
        }

        DB::table('users')->where('id', $userId)->update([
            'password' => Hash::make($validated['password']),
            'updated_at' => now(),
        ]);

        AuditService::log('saas.user_password_reset', 'user', $userId, null, ['user' => $user->email], null, (int) ($user->tenant_id ?? 1));

        return redirect()->route('erp.platform.approvals')->with('success', t('تمت إعادة تعيين كلمة المرور للمستخدم :name بنجاح.', ['name' => $user->name]));
    }

    public function deleteUser(int $userId)
    {
        $this->assertPlatformAdmin();

        $actorId = (int) session('active_user_id', 0);
        if ($userId === $actorId) {
            return back()->with('error', t('لا يمكنك حذف حسابك الشخصي.'));
        }

        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return back()->with('error', t('المستخدم غير موجود.'));
        }

        $tenantId = (int) ($user->tenant_id ?? 0);

        DB::table('users')->where('id', $userId)->delete();
        if (Schema::hasTable('user_roles')) {
            DB::table('user_roles')->where('user_id', $userId)->delete();
        }

        // If that was the last remaining user of a non-primary company, remove the empty company safely too.
        if ($tenantId > 1 && DB::table('users')->where('tenant_id', $tenantId)->count() === 0) {
            $this->purgeTenantData($tenantId);
        }

        AuditService::log('saas.user_deleted', 'user', $userId, null, ['email' => $user->email, 'name' => $user->name], null, $tenantId ?: 1);

        return redirect()->route('erp.platform.approvals')->with('success', t('تم حذف حساب :name نهائياً بنجاح.', ['name' => $user->name]));
    }

    public function deleteTenant(int $id)
    {
        $this->assertPlatformAdmin();

        if ($id <= 1) {
            return back()->with('error', t('لا يمكن حذف الشركة الرئيسية للمنصة.'));
        }

        $tenant = DB::table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return back()->with('error', t('الشركة غير موجودة.'));
        }

        $this->purgeTenantData($id);

        AuditService::log('saas.tenant_deleted', 'tenant', $id, null, ['name' => $tenant->name], null, 1);

        return redirect()->route('erp.platform.approvals')->with('success', t('تم حذف شركة :name وجميع مستخدميها وبياناتها نهائياً.', ['name' => $tenant->name]));
    }

    /**
     * Atomically and safely purge all data owned by a non-primary tenant across
     * both MySQL and SQLite, preserving the append-only audit_logs table and
     * handling posted-journal immutability triggers (`trg_je_no_delete` / `trg_jel_no_delete`)
     * without dropping global triggers.
     */
    private function purgeTenantData(int $tenantId): void
    {
        if ($tenantId <= 1) {
            return;
        }

        DB::transaction(function () use ($tenantId): void {
            // 1. Transition ONLY this tenant's journal entries away from ('posted','reversed')
            // so trg_jel_no_delete & trg_je_no_delete allow deletion on both MySQL & SQLite.
            if (Schema::hasTable('journal_entries') && Schema::hasColumn('journal_entries', 'tenant_id') && Schema::hasColumn('journal_entries', 'status')) {
                DB::table('journal_entries')
                    ->where('tenant_id', $tenantId)
                    ->update(['status' => 'purging']);
            }

            // 2. Delete multi-level consolidation children first
            if (Schema::hasTable('consolidation_groups') && Schema::hasColumn('consolidation_groups', 'tenant_id')) {
                $groupIds = DB::table('consolidation_groups')->where('tenant_id', $tenantId)->pluck('id')->all();
                if (! empty($groupIds)) {
                    if (Schema::hasTable('consolidation_runs')) {
                        $runIds = DB::table('consolidation_runs')->whereIn('group_id', $groupIds)->pluck('id')->all();
                        if (! empty($runIds) && Schema::hasTable('consolidation_run_lines')) {
                            DB::table('consolidation_run_lines')->whereIn('run_id', $runIds)->delete();
                        }
                        DB::table('consolidation_runs')->whereIn('group_id', $groupIds)->delete();
                    }
                    foreach (['consolidation_members', 'consolidation_account_map'] as $cTbl) {
                        if (Schema::hasTable($cTbl)) {
                            DB::table($cTbl)->whereIn('group_id', $groupIds)->delete();
                        }
                    }
                }
            }

            // 3. Delete direct child tables linked via parent FK (no tenant_id column of their own)
            $childRelations = [
                ['journal_entry_lines', 'journal_entries', 'journal_entry_id'],
                ['invoice_items', 'invoices', 'invoice_id'],
                ['voucher_cheques', 'vouchers', 'voucher_id'],
                ['payroll_run_lines', 'payroll_runs', 'payroll_run_id'],
                ['budget_lines', 'budgets', 'budget_id'],
                ['amortisation_rows', 'amortisation_schedules', 'schedule_id'],
                ['recurring_runs', 'recurring_templates', 'template_id'],
                ['recurring_template_lines', 'recurring_templates', 'template_id'],
                ['write_off_lines', 'write_offs', 'write_off_id'],
                ['write_off_recoveries', 'write_offs', 'write_off_id'],
                ['role_permissions', 'roles', 'role_id'],
                ['user_roles', 'users', 'user_id'],
                ['stock_transfer_items', 'stock_transfers', 'transfer_id'],
                ['manufacturing_items', 'manufacturing_vouchers', 'voucher_id'],
                ['quotation_items', 'quotations', 'quotation_id'],
                ['sales_order_items', 'sales_orders', 'sales_order_id'],
                ['purchase_order_items', 'purchase_orders', 'purchase_order_id'],
                ['stocktake_items', 'stocktakes', 'stocktake_id'],
                ['rfq_quotes', 'procurement_rfqs', 'rfq_id'],
                ['bom_items', 'bom_headers', 'bom_id'],
            ];

            foreach ($childRelations as [$child, $parent, $fk]) {
                if (Schema::hasTable($child) && Schema::hasTable($parent) && Schema::hasColumn($parent, 'tenant_id') && Schema::hasColumn($child, $fk)) {
                    $parentIds = DB::table($parent)->where('tenant_id', $tenantId)->pluck('id')->all();
                    if (! empty($parentIds)) {
                        DB::table($child)->whereIn($fk, $parentIds)->delete();
                    }
                }
            }

            // 4. Discover ALL tables with a tenant_id column (excluding tenants, audit_logs, migrations)
            $driver = DB::connection()->getDriverName();
            $allTables = [];
            if ($driver === 'sqlite') {
                $rows = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
                foreach ($rows as $r) {
                    $allTables[] = (string) $r->name;
                }
            } else {
                $rows = DB::select('SHOW TABLES');
                foreach ($rows as $r) {
                    $allTables[] = (string) array_values((array) $r)[0];
                }
            }

            $skipTables = ['tenants', 'audit_logs', 'migrations', 'users'];
            $tenantScopedTables = [];
            foreach ($allTables as $tbl) {
                if (in_array($tbl, $skipTables, true)) {
                    continue;
                }
                if (Schema::hasColumn($tbl, 'tenant_id')) {
                    $tenantScopedTables[] = $tbl;
                }
            }

            // Delete dependent tables first; retry up to 3 passes to satisfy any FK order cleanly
            $remaining = $tenantScopedTables;
            for ($pass = 0; $pass < 3 && ! empty($remaining); $pass++) {
                $failed = [];
                foreach ($remaining as $tbl) {
                    try {
                        DB::table($tbl)->where('tenant_id', $tenantId)->delete();
                    } catch (\Throwable $e) {
                        $failed[] = $tbl;
                    }
                }
                if (count($failed) === count($remaining)) {
                    break;
                }
                $remaining = $failed;
            }

            // 5. Delete tenant users and finally the tenant record itself
            if (Schema::hasTable('users') && Schema::hasColumn('users', 'tenant_id')) {
                DB::table('users')->where('tenant_id', $tenantId)->delete();
            }
            DB::table('tenants')->where('id', $tenantId)->delete();
        });
    }

    public function toggleTenantActive(int $id)
    {
        $this->assertPlatformAdmin();

        if ($id <= 1) {
            return back()->with('error', t('لا يمكن تجميد الشركة الرئيسية للمنصة.'));
        }

        $tenant = DB::table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return back()->with('error', t('الشركة غير موجودة.'));
        }

        $hasActive = DB::table('users')->where('tenant_id', $id)->where('is_active', true)->exists();
        $newActive = !$hasActive;

        DB::table('users')->where('tenant_id', $id)->update([
            'is_active' => $newActive,
            'updated_at' => now(),
        ]);

        AuditService::log('saas.tenant_toggle_active', 'tenant', $id, null, ['is_active' => $newActive], null, 1);

        return redirect()->route('erp.platform.approvals')->with(
            'success',
            $newActive
                ? t('تم تفعيل جميع حسابات شركة :name بنجاح.', ['name' => $tenant->name])
                : t('تم تجميد وإيقاف جميع حسابات شركة :name بنجاح.', ['name' => $tenant->name])
        );
    }

    public function resetTenantPassword(Request $request, int $id)
    {
        $this->assertPlatformAdmin();

        if ($id <= 1) {
            return back()->with('error', t('لا يمكن إعادة تعيين كلمة مرور الشركة الرئيسية من هنا.'));
        }

        $owner = DB::table('users')
            ->where('tenant_id', $id)
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->first();

        if (!$owner) {
            return back()->with('error', t('لا يوجد مستخدم مسجل لهذه الشركة.'));
        }

        return $this->resetUserPassword($request, (int) $owner->id);
    }

    // ── PHASE 2: LIVE SMTP EMAIL TESTER ──────────────────────────────────────

    public function sendTestEmail(Request $request)
    {
        $this->assertPlatformAdmin();

        $validated = $request->validate([
            'to_email' => 'required|email|max:150',
        ]);

        try {
            Mail::html(
                "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;padding:20px;background:#f8fafc;'>"
                . "<h2 style='color:#1F2E4A;'>✓ اختبار البريد الإلكتروني ناجح — منظومة وثيق ERP</h2>"
                . "<p>إعدادات SMTP على خادمك تعمل بشكل ممتاز! ستصل رسائل تفعيل ورفض الحسابات للعملاء تلقائياً.</p>"
                . "<p style='font-size:12px;color:#64748b;'>الوقت: " . now()->toDateTimeString() . "</p>"
                . "</div>",
                function ($msg) use ($validated) {
                    $msg->to($validated['to_email'])->subject('Watheeq ERP — Live SMTP Test');
                }
            );

            return redirect()->route('erp.platform.approvals')->with(
                'success',
                t('تم إرسال رسالة الاختبار إلى :email بنجاح! (المحرك الحالي: :driver)', [
                    'email' => $validated['to_email'],
                    'driver' => config('mail.default'),
                ])
            );
        } catch (\Throwable $e) {
            Log::error('Watheeq SMTP Test Error: ' . \App\Support\ErrorSanitizer::message($e));
            return redirect()->route('erp.platform.approvals')->with(
                'error',
                t('فشل إرسال البريد الإلكتروني: :error', ['error' => \App\Support\ErrorSanitizer::message($e)])
            );
        }
    }

    private function assertPlatformAdmin(): void
    {
        $actorId = (int) session('active_user_id', 0);
        $actor = $actorId ? DB::table('users')->where('id', $actorId)->first() : null;
        if (!ModuleSubscriptionService::isPlatformAdmin($actor)) {
            abort(403, t('هذه الصفحة مخصصة لمدير المنصة الرئيسي فقط.'));
        }
    }

    private function buildCorporateEmail(string $title, string $bodyHtml, ?string $ctaUrl = null, ?string $ctaLabel = null): string
    {
        $ctaBlock = '';
        if ($ctaUrl && $ctaLabel) {
            $ctaBlock = "<div style='margin-top:22px;text-align:center;'>"
                . "<a href='" . e($ctaUrl) . "' style='display:inline-block;padding:12px 28px;background:#1F2E4A;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;font-size:14px;'>" . e($ctaLabel) . "</a>"
                . "</div>";
        }

        return "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;background:#f1f5f9;padding:28px 16px;margin:0;'>"
            . "<div style='max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;'>"
            . "<div style='background:#1F2E4A;padding:20px 24px;color:#ffffff;'>"
            . "<div style='font-size:18px;font-weight:bold;letter-spacing:0.3px;'>وثيق | Watheeq ERP</div>"
            . "<div style='font-size:12px;color:#cbd5e1;margin-top:4px;'>منظومة وثيق لإدارة الأعمال والمحاسبة السحابية</div>"
            . "</div>"
            . "<div style='padding:24px;font-size:14px;line-height:1.7;color:#1e293b;'>"
            . "<h2 style='margin:0 0 16px;font-size:16px;color:#1F2E4A;border-bottom:1px solid #e2e8f0;padding-bottom:10px;'>" . e($title) . "</h2>"
            . $bodyHtml
            . $ctaBlock
            . "</div>"
            . "<div style='background:#f8fafc;border-top:1px solid #e2e8f0;padding:14px 24px;font-size:12px;color:#64748b;text-align:center;'>"
            . "Watheeq ERP &middot; <a href='mailto:watheeq@dctechjo.com' style='color:#1F2E4A;text-decoration:none;'>watheeq@dctechjo.com</a>"
            . "</div>"
            . "</div>"
            . "</div>";
    }

    private function sendSafeHtmlMail(string $to, string $subject, string $html): bool
    {
        try {
            Mail::html($html, function ($message) use ($to, $subject) {
                $message->to($to)->subject($subject);
            });
            return true;
        } catch (\Throwable $e) {
            Log::warning('Watheeq Mail Warning', ['error' => \App\Support\ErrorSanitizer::message($e)]);
            return false;
        }
    }
}
