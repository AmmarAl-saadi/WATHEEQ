<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AuthController extends Controller
{
    /**
     * Helper to verify if system has at least one super admin account initialized.
     */
    public static function isInitialized(): bool
    {
        if (!Schema::hasTable('users')) {
            return false;
        }
        return DB::table('users')->where('role', 'admin')->exists();
    }

    /**
     * First-time initialization & admin account setup wizard.
     */
    public function showSetup()
    {
        if (self::isInitialized()) {
            return redirect()->route('login');
        }

        $tenant = Schema::hasTable('tenants') ? DB::table('tenants')->first() : null;
        return view('auth.setup', compact('tenant'));
    }

    /**
     * Process initial admin account creation and system activation.
     */
    public function saveSetup(Request $request)
    {
        if (self::isInitialized()) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'company_name' => 'required|string|max:150',
            'admin_name' => 'required|string|max:100',
            'admin_username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'admin_email' => 'required|email|max:100|unique:users,email',
            'admin_password' => 'required|string|min:12|confirmed',
            'currency' => 'nullable|string|max:10'
        ], [
            'company_name.required' => t('يرجى إدخال اسم المنشأة أو الشركة.'),
            'admin_name.required' => t('يرجى إدخال اسم مدير النظام الكامل.'),
            'admin_username.required' => t('يرجى تحديد اسم المستخدم للمدير.'),
            'admin_username.unique' => t('اسم المستخدم مستخدم مسبقاً، اختر اسماً آخر.'),
            'admin_username.alpha_dash' => t('اسم المستخدم يجب أن يحتوي على أحرف وأرقام وشرطات فقط بدون مسافات.'),
            'admin_email.required' => t('يرجى إدخال البريد الإلكتروني للمدير.'),
            'admin_email.unique' => t('البريد الإلكتروني مسجل مسبقاً.'),
            'admin_password.required' => t('يرجى تعيين كلمة المرور.'),
            'admin_password.min' => t('كلمة المرور يجب أن لا تقل عن 6 خانات.'),
            'admin_password.confirmed' => t('كلمتا المرور غير متطابقتين.')
        ]);

        // 1. Update or create Tenant Profile
        if (Schema::hasTable('tenants')) {
            DB::table('tenants')->updateOrInsert(
                ['id' => 1],
                [
                    'name' => $validated['company_name'],
                    'system_name' => 'وثيق',
                    'system_tagline' => 'منظومة وثيق لإدارة الأعمال | Watheeq ERP',
                    'currency' => $validated['currency'] ?: 'JOD',
                    'updated_at' => now(),
                    'created_at' => now()
                ]
            );

            // FIX-11: a brand-new company gets an open fiscal year for the current year, and requires one afterwards.
            if (Schema::hasTable('fiscal_years')
                && !DB::table('fiscal_years')->where('tenant_id', 1)->exists()) {
                $y = (int) date('Y');
                DB::table('fiscal_years')->insert([
                    'tenant_id' => 1, 'title' => t('السنة المالية :year', ['year' => $y]),
                    'start_date' => "{$y}-01-01", 'end_date' => "{$y}-12-31",
                    'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if (Schema::hasTable('system_preferences') && Schema::hasColumn('system_preferences', 'key')) {
                $prefData = ['value' => '1', 'updated_at' => now(), 'created_at' => now()];
                $match = ['key' => 'require_fiscal_year'];
                if (Schema::hasColumn('system_preferences', 'tenant_id')) {
                    $match['tenant_id'] = 1;
                }
                DB::table('system_preferences')->updateOrInsert($match, $prefData);
            }
        }
        $adminId = DB::table('users')->insertGetId([
            'name' => $validated['admin_name'],
            'username' => strtolower(trim($validated['admin_username'])),
            'email' => strtolower(trim($validated['admin_email'])),
            'password' => Hash::make($validated['admin_password']),
            'role' => 'admin',
            'role_name_ar' => 'مدير النظام (Super Admin)',
            'enabled_modules' => json_encode([
                'dashboard', 'definitions', 'invoicing', 'hr', 'hotels', 'pos', 'reports', 'jofotara', 'customizer'
            ]),
            'enabled_tools' => json_encode([
                'jofotara', 'sales_invoice', 'purchase_invoice', 'receipt_voucher',
                'payment_voucher', 'journal_voucher', 'price_adjustment', 'salary_editor',
                'hotel_guests', 'cheques', 'dispatches', 'phonebook', 'notepad', 'pos', 'reports'
            ]),
            'is_active' => true,
            'avatar_color' => '#1F2E4A',
            'tenant_id' => Schema::hasColumn('users', 'tenant_id') ? 1 : null,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // 3. Log in the newly created Admin into Session
        $this->establishSession((object) ['id' => $adminId, 'tenant_id' => 1]);

        return redirect()->route('erp.dashboard')->with('success', t('تم تفعيل وتهيئة المنظومة وإنشاء حساب المدير بنجاح! أهلاً بك.'));
    }

    /**
     * Show the Login screen.
     */
    public function showLogin()
    {
        if (!self::isInitialized()) {
            return redirect()->route('setup');
        }

        // If already logged in, redirect to ERP
        $activeUserId = session('active_user_id');
        if ($activeUserId) {
            $user = DB::table('users')->where('id', $activeUserId)->where('is_active', true)->first();
            if ($user) {
                return redirect()->route('erp.dashboard');
            }
        }

        $tenant = Schema::hasTable('tenants') ? DB::table('tenants')->first() : null;
        return view('auth.login', compact('tenant'));
    }

    /**
     * Process User Authentication.
     */
    public function login(Request $request)
    {
        if (!self::isInitialized()) {
            return redirect()->route('setup');
        }

        $validated = $request->validate([
            'login' => 'required|string',
            'password' => 'required|string'
        ], [
            'login.required' => t('يرجى إدخال اسم المستخدم أو البريد الإلكتروني.'),
            'password.required' => t('يرجى إدخال كلمة المرور.')
        ]);

        $loginInput = trim($validated['login']);

        // Look up by username or email
        $user = DB::table('users')
            ->where('username', $loginInput)
            ->orWhere('email', strtolower($loginInput))
            ->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return back()->withInput($request->only('login'))->with('error', t('اسم المستخدم أو كلمة المرور غير صحيحة. يرجى التأكد وإعادة المحاولة.'));
        }

        if (isset($user->approval_status) && $user->approval_status === 'pending' && empty($user->is_platform_admin)) {
            return back()->withInput($request->only('login'))->with('error', t('حسابك بانتظار موافقة مدير المنصة. سيصلك بريد إلكتروني فور تفعيله.'));
        }

        if (isset($user->approval_status) && $user->approval_status === 'rejected' && empty($user->is_platform_admin)) {
            return back()->withInput($request->only('login'))->with('error', t('تم رفض طلب تفعيل هذا الحساب من قبل الإدارة. يرجى التواصل مع الدعم الفني.'));
        }

        if (!$user->is_active) {
            return back()->withInput($request->only('login'))->with('error', t('هذا الحساب معطل حالياً من قبل الإدارة. يرجى مراجعة مدير النظام.'));
        }

        // Real RFC 6238 TOTP 2FA / MFA check when enabled for this user
        if (!empty($user->mfa_enabled) && !empty($user->mfa_secret)) {
            $request->session()->regenerate();
            session([
                'mfa_pending_user_id' => $user->id,
                'mfa_otp_expires_at' => now()->addMinutes(5)->timestamp,
                'mfa_otp_attempts' => 0,
            ]);
            return redirect()->route('login.mfa');
        }

        // Save session with session fixation defense
        $request->session()->regenerate();
        $this->establishSession($user);

        return redirect()->intended(route('erp.dashboard'))->with('success', t('مرحباً بك مجدداً، :name!', ['name' => $user->name]));
    }

    /**
     * Show MFA OTP verification screen.
     */
    public function showMfa()
    {
        if (!session('mfa_pending_user_id')) {
            return redirect()->route('login');
        }
        $tenant = Schema::hasTable('tenants') ? DB::table('tenants')->first() : null;
        return view('auth.mfa', compact('tenant'));
    }

    /**
     * Verify TOTP 6-digit code OR one-time emergency recovery code and complete login.
     */
    public function verifyMfa(Request $request)
    {
        $userId = (int) session('mfa_pending_user_id', 0);
        $expiresAt = (int) session('mfa_otp_expires_at', 0);

        if (!$userId || now()->timestamp > $expiresAt) {
            session()->forget(['mfa_pending_user_id', 'mfa_otp_expires_at', 'mfa_otp_attempts']);
            return redirect()->route('login')->with('error', t('انتهت صلاحية جلسة التحقق. يرجى تسجيل الدخول مجدداً.'));
        }

        $request->validate(['otp' => 'required|string|max:20'], [
            'otp.required' => t('يرجى إدخال رمز التحقق المكون من 6 أرقام أو رمز الطوارئ.'),
        ]);

        $user = DB::table('users')->where('id', $userId)->where('is_active', true)->first();
        if (!$user || empty($user->mfa_secret)) {
            session()->forget(['mfa_pending_user_id', 'mfa_otp_expires_at', 'mfa_otp_attempts']);
            return redirect()->route('login')->with('error', t('الحساب غير موجود أو معطل.'));
        }

        $input = trim((string) $request->input('otp'));
        $verified = false;
        $usedRecovery = false;

        try {
            $secret = \Illuminate\Support\Facades\Crypt::decryptString((string) $user->mfa_secret);
            if (\App\Services\Security\TotpService::verifyCode($secret, $input)) {
                $verified = true;
            }
        } catch (\Throwable $e) {
            $verified = false;
        }

        // Fallback: check one-time emergency recovery codes (XXXX-XXXX)
        if (!$verified && !empty($user->mfa_recovery_codes)) {
            $stored = json_decode((string) $user->mfa_recovery_codes, true);
            if (is_array($stored)) {
                $remaining = \App\Services\Security\TotpService::consumeRecoveryCode($stored, $input);
                if ($remaining !== null) {
                    $verified = true;
                    $usedRecovery = true;
                    DB::table('users')->where('id', $user->id)->update([
                        'mfa_recovery_codes' => json_encode($remaining),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        $tenantId = (int) ($user->tenant_id ?? 1);

        if (!$verified) {
            $attempts = (int) session('mfa_otp_attempts', 0) + 1;
            session(['mfa_otp_attempts' => $attempts]);
            \App\Services\Accounting\AuditService::log('auth.2fa_failed', 'user', $user->id, null, ['attempts' => $attempts], null, $tenantId);
            if ($attempts >= 5) {
                session()->forget(['mfa_pending_user_id', 'mfa_otp_expires_at', 'mfa_otp_attempts']);
                return redirect()->route('login')->with('error', t('تم تجاوز الحد الأقصى لمحاولات التحقق.'));
            }
            return back()->with('error', t('رمز التحقق غير صحيح.'));
        }

        session()->forget(['mfa_pending_user_id', 'mfa_otp_expires_at', 'mfa_otp_attempts']);
        $request->session()->regenerate();
        $this->establishSession($user);

        \App\Services\Accounting\AuditService::log('auth.2fa_verified', 'user', $user->id, null, ['via' => $usedRecovery ? 'recovery_code' : 'totp'], null, $tenantId);

        $msg = $usedRecovery
            ? t('تم تسجيل الدخول باستخدام رمز طوارئ. يُنصح بإعادة إعداد التحقق الثنائي إذا فقدت هاتفك.')
            : t('مرحباً بك مجدداً، :name!', ['name' => $user->name]);

        return redirect()->intended(route('erp.dashboard'))->with('success', $msg);
    }

    /**
     * Establish the authenticated session.
     *
     * The permission gate reads the tenant from the session and fails closed
     * when it is absent, so signing in must record the user's own tenant —
     * otherwise every gated screen answers 403 until someone switches company.
     */
    private function establishSession(object $user): void
    {
        session(['active_user_id' => $user->id]);

        $tenantId = (int) ($user->tenant_id ?? 0);
        if (!$tenantId && Schema::hasTable('tenants')) {
            $tenantId = (int) (DB::table('tenants')->orderBy('id')->value('id') ?? 0);
        }
        if ($tenantId) {
            session(['active_tenant_id' => $tenantId]);
        }
    }

    /**
     * Log out of the system.
     */
    public function logout(Request $request)
    {
        session()->forget('active_user_id');
        session()->flush();
        session()->regenerate();

        return redirect()->route('login')->with('success', t('تم تسجيل الخروج بنجاح.'));
    }
}

