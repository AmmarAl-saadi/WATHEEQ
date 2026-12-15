@extends('layouts.app')

@section('title', t('الأمان والتحقق الثنائي (2FA / MFA) | وثيق ERP'))

@section('content')
<div class="max-w-4xl mx-auto space-y-5" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A] text-white">{{ t('الأمان والحماية') }}</span>
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold {{ $isEnabled ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                    {{ $isEnabled ? t('مفعّل (محمي بـ 2FA)') : t('غير مفعّل') }}
                </span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1.5">{{ t('التحقق الثنائي (2FA / MFA) عبر تطبيق المصادقة') }}</h1>
            <p class="text-xs text-gray-500 mt-0.5">{{ t('حماية إضافية مجانية 100% باستخدام Google Authenticator أو Microsoft Authenticator — بدون رسائل SMS وبدون اشتراكات خارجية') }}</p>
        </div>
        <a href="{{ route('erp.dashboard') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-xl text-xs font-bold border">{{ t('العودة للرئيسية') }}</a>
    </div>

    @if(!empty($freshRecoveryCodes))
        <div class="bg-amber-50 border-2 border-amber-400 rounded-2xl p-5 space-y-3 shadow-sm">
            <div class="flex flex-wrap justify-between items-center gap-2">
                <div>
                    <h2 class="text-sm font-black text-amber-900">{{ t('🔑 رموز الطوارئ الاستردادية (تظهر مرة واحدة فقط!)') }}</h2>
                    <p class="text-xs text-amber-800 mt-0.5">{{ t('احفظ هذه الرموز في مكان آمن أو اطبعها. كل رمز يُستخدم لمرة واحدة فقط لتسجيل الدخول في حال فقدت هاتفك.') }}</p>
                </div>
                <button type="button" onclick="window.print()" class="px-3.5 py-1.5 bg-amber-700 hover:bg-amber-800 text-white rounded-lg text-xs font-bold no-print">{{ t('طباعة الرموز') }}</button>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-2" dir="ltr">
                @foreach($freshRecoveryCodes as $rc)
                    <div class="bg-white border border-amber-300 rounded-lg py-2 px-3 text-center font-mono font-black text-sm text-gray-900 tracking-widest">{{ $rc }}</div>
                @endforeach
            </div>
        </div>
    @endif

    @if(!$isEnabled)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 grid grid-cols-1 md:grid-cols-12 gap-6 items-center">
            <div class="md:col-span-5 flex flex-col items-center justify-center p-4 bg-gray-50 rounded-2xl border border-gray-200">
                <div class="p-3 bg-white rounded-xl border border-gray-300 shadow-sm">
                    {!! $qrSvg !!}
                </div>
                <div class="mt-3 text-center">
                    <div class="text-[11px] font-bold text-gray-500">{{ t('أو أدخل المفتاح يدوياً في التطبيق:') }}</div>
                    <div class="mt-1 px-3 py-1.5 bg-white border border-gray-300 rounded-lg font-mono text-xs font-black text-[#1F2E4A] select-all" dir="ltr">{{ $formattedSecret }}</div>
                </div>
            </div>

            <div class="md:col-span-7 space-y-4">
                <h2 class="text-base font-black text-[#1F2E4A]">{{ t('خطوات تفعيل التحقق الثنائي في 30 ثانية:') }}</h2>
                <ol class="space-y-2 text-xs text-gray-700 list-decimal list-inside leading-relaxed">
                    <li>{{ t('حمّل تطبيق Google Authenticator أو Microsoft Authenticator مجاناً على هاتفك.') }}</li>
                    <li>{{ t('افتح التطبيق واختر "مسح رمز QR" ثم امسح الرمز الظاهر بجانبك (يتم توليده محلياً على خادمك بأمان تام).') }}</li>
                    <li>{{ t('أدخل الرمز المكون من 6 أرقام الظاهر في التطبيق أدناه واضغط "تأكيد وتفعيل".') }}</li>
                </ol>

                <form method="POST" action="{{ route('erp.security.2fa.confirm') }}" class="pt-3 border-t border-gray-200 space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1">{{ t('أدخل رمز التحقق الحالي (6 أرقام):') }}</label>
                        <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="123456" dir="ltr" class="w-48 px-4 py-2.5 border-2 border-[#1F2E4A] rounded-xl text-center font-mono font-black text-lg tracking-widest bg-gray-50">
                    </div>
                    <button type="submit" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-black shadow-sm transition">
                        {{ t('✓ تأكيد وتفعيل التحقق الثنائي') }}
                    </button>
                </form>
            </div>
        </div>
    @else
        <div class="bg-white rounded-2xl border border-emerald-200 shadow-sm p-6 space-y-4">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-xl font-black shrink-0">✓</div>
                <div>
                    <h2 class="text-base font-black text-emerald-900">{{ t('حسابك محمي حالياً بالتحقق الثنائي (TOTP 2FA)') }}</h2>
                    <p class="text-xs text-gray-600 mt-0.5">
                        {{ t('رموز الطوارئ المتبقية:') }} <strong class="font-mono text-[#1F2E4A]">{{ $recoveryCount }}</strong>
                        @if(!empty($user->mfa_confirmed_at))
                            · {{ t('تاريخ التفعيل:') }} <span class="font-mono">{{ $user->mfa_confirmed_at }}</span>
                        @endif
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('erp.security.2fa.disable') }}" class="pt-4 border-t border-gray-200 flex flex-wrap items-end gap-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">{{ t('لإيقاف التحقق الثنائي، أدخل كلمة المرور الحالية:') }}</label>
                    <input type="password" name="password" required placeholder="••••••••" class="w-64 px-3 py-2 border border-gray-300 rounded-xl text-xs bg-gray-50">
                </div>
                <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow-sm transition">
                    {{ t('إيقاف التحقق الثنائي') }}
                </button>
            </form>
        </div>
    @endif
</div>
@endsection
