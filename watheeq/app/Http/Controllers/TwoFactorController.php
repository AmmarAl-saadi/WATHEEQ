<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AuditService;
use App\Services\Platform\ModuleSubscriptionService;
use App\Services\Security\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TwoFactorController extends Controller
{
    use ResolvesTenant;

    public function index()
    {
        $tenant = $this->getTenant();
        $userId = (int) session('active_user_id', 0);
        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return redirect()->route('login');
        }

        $isEnabled = !empty($user->mfa_enabled) && !empty($user->mfa_secret);
        $recoveryCount = 0;
        if ($isEnabled && !empty($user->mfa_recovery_codes)) {
            $codes = json_decode((string) $user->mfa_recovery_codes, true);
            $recoveryCount = is_array($codes) ? count($codes) : 0;
        }

        $pendingSecret = null;
        $formattedSecret = null;
        $qrSvg = null;

        if (!$isEnabled) {
            $pendingSecret = (string) session('mfa_setup_secret', '');
            if ($pendingSecret === '') {
                $pendingSecret = TotpService::generateSecret();
                session(['mfa_setup_secret' => $pendingSecret]);
            }
            $formattedSecret = TotpService::formatSecret($pendingSecret);
            $issuer = 'Watheeq ERP';
            $account = $user->email ?: ($user->username ?: ('user-' . $user->id));
            $uri = TotpService::otpauthUri($issuer, $account, $pendingSecret);
            $qrSvg = TotpService::renderQrSvg($uri, 210);
        }

        $freshRecoveryCodes = session()->pull('mfa_fresh_recovery_codes', []);

        return view('erp.security.two_factor', compact(
            'tenant', 'user', 'isEnabled', 'recoveryCount', 'pendingSecret', 'formattedSecret', 'qrSvg', 'freshRecoveryCodes'
        ));
    }

    public function confirm(Request $request)
    {
        $request->validate([
            'code' => 'required|string|max:12',
        ]);

        $userId = (int) session('active_user_id', 0);
        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return redirect()->route('login');
        }

        $secret = (string) session('mfa_setup_secret', '');
        if ($secret === '') {
            return redirect()->route('erp.security.2fa')->with('error', t('انتهت جلسة إعداد التحقق الثنائي. يرجى المحاولة مجدداً.'));
        }

        if (!TotpService::verifyCode($secret, (string) $request->input('code'))) {
            return back()->with('error', t('الرمز المدخل غير صحيح. تأكد من وقت جهازك وأدخل الرمز الحالي المكون من 6 أرقام.'));
        }

        $recovery = TotpService::generateRecoveryCodes(8);

        DB::table('users')->where('id', $userId)->update([
            'mfa_enabled' => true,
            'mfa_secret' => Crypt::encryptString($secret),
            'mfa_recovery_codes' => json_encode($recovery['hashed']),
            'mfa_confirmed_at' => now(),
            'updated_at' => now(),
        ]);

        session()->forget('mfa_setup_secret');
        session(['mfa_fresh_recovery_codes' => $recovery['plain']]);

        AuditService::log('auth.2fa_enabled', 'user', $userId, null, ['user' => $user->username ?? $user->email], null, (int) ($this->getTenant()->id ?? 1));

        return redirect()->route('erp.security.2fa')->with('success', t('تم تفعيل التحقق الثنائي (2FA) لحسابك بنجاح! احفظ رموز الطوارئ أدناه في مكان آمن.'));
    }

    public function disable(Request $request)
    {
        $request->validate([
            'password' => 'required|string',
        ]);

        $userId = (int) session('active_user_id', 0);
        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user || !Hash::check((string) $request->input('password'), (string) $user->password)) {
            return back()->with('error', t('كلمة المرور غير صحيحة. لم يتم إيقاف التحقق الثنائي.'));
        }

        DB::table('users')->where('id', $userId)->update([
            'mfa_enabled' => false,
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
            'mfa_confirmed_at' => null,
            'updated_at' => now(),
        ]);

        AuditService::log('auth.2fa_disabled', 'user', $userId, null, ['user' => $user->username ?? $user->email], null, (int) ($this->getTenant()->id ?? 1));

        return redirect()->route('erp.security.2fa')->with('success', t('تم إيقاف التحقق الثنائي (2FA) لحسابك بنجاح.'));
    }

    public function adminReset(int $userId)
    {
        $tenant = $this->getTenant();
        if (! $tenant || empty($tenant->id)) {
            abort(403, t('تعذر تحديد المنشأة النشطة.'));
        }

        $actorId = (int) session('active_user_id', 0);
        $actor = $actorId > 0 ? DB::table('users')->where('id', $actorId)->first() : null;
        $isPlatformAdmin = ModuleSubscriptionService::isPlatformAdmin($actor);

        $target = DB::table('users')->where('id', $userId)->first();
        if (!$target) {
            return back()->with('error', t('المستخدم غير موجود.'));
        }

        if (!$isPlatformAdmin) {
            if ((int) ($target->tenant_id ?? 0) !== (int) $tenant->id) {
                abort(403, t('ليس لديك صلاحية إعادة تعيين التحقق الثنائي لمستخدم يتبع لمنشأة أخرى.'));
            }
            if (ModuleSubscriptionService::isPlatformAdmin($target) || (int) $target->id === 1) {
                abort(403, t('لا يمكن إعادة تعيين التحقق الثنائي لحساب مدير المنصة الرئيسي.'));
            }
        }

        DB::table('users')
            ->where('id', $userId)
            ->when(! $isPlatformAdmin, fn ($q) => $q->where('tenant_id', (int) $tenant->id))
            ->update([
                'mfa_enabled' => false,
                'mfa_secret' => null,
                'mfa_recovery_codes' => null,
                'mfa_confirmed_at' => null,
                'updated_at' => now(),
            ]);

        AuditService::log(
            'auth.2fa_admin_reset',
            'user',
            $userId,
            null,
            ['target' => $target->username ?? $target->email],
            'Admin reset 2FA',
            (int) ($target->tenant_id ?? $tenant->id)
        );

        return redirect()->route('erp.admin')->with('success', t('تمت إعادة تعيين التحقق الثنائي (2FA) للمستخدم :name بنجاح.', ['name' => $target->name]));
    }
}
