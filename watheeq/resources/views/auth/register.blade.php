<!DOCTYPE html>
@php $loc = app()->getLocale() === 'en' ? 'en' : 'ar'; @endphp
<html lang="{{ $loc }}" dir="{{ $loc === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ t('تسجيل شركة جديدة | منظومة وثيق ERP') }}</title>
    <link rel="stylesheet" href="/css/fonts.css">
    <link rel="stylesheet" href="/vendor/bootstrap/bootstrap-icons.min.css">
    <script src="/js/tailwind.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'Cairo', '-apple-system', 'BlinkMacSystemFont', '"Segoe UI"', 'sans-serif'],
                        mono: ['ui-monospace', 'SFMono-Regular', 'Menlo', 'monospace']
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', 'Cairo', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: radial-gradient(circle at 50% 0%, #FFFFFF 0%, #F8F9FA 55%, #E2E8F0 100%); min-height: 100vh; }
    </style>
</head>
<body class="flex items-center justify-center p-4 py-8">
    <div class="w-full max-w-3xl bg-white border border-gray-200 rounded-3xl p-6 sm:p-8 shadow-xl space-y-6">
        <div class="flex flex-wrap justify-between items-center gap-3 pb-4 border-b border-gray-100">
            <div>
                <span class="inline-block px-3 py-1 bg-[#1F2E4A]/10 border border-[#1F2E4A]/20 rounded-full text-[11px] font-bold text-[#1F2E4A]">{{ t('بوابة الاشتراك وتأسيس الشركات') }}</span>
                <h1 class="text-2xl font-black text-[#1F2E4A] mt-1">{{ t('إنشاء حساب شركة جديد في وثيق ERP') }}</h1>
                <p class="text-xs text-gray-500">{{ t('اختر أنظمة ERP التي تحتاجها شركتك، وسيتم تفعيل حسابك من قِبل الإدارة وإرسال تأكيد بالبريد الإلكتروني') }}</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('locale.public', $loc === 'en' ? 'ar' : 'en') }}" class="inline-flex items-center gap-1.5 px-3 py-2 bg-gray-50 hover:bg-gray-100 text-gray-700 rounded-xl text-xs font-bold border transition" rel="nofollow">
                    <i class="bi bi-globe"></i>
                    <span>{{ $loc === 'en' ? 'العربية' : 'English' }}</span>
                </a>
                <a href="{{ route('login') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-xl text-xs font-bold border transition">{{ t('تسجيل الدخول') }}</a>
            </div>
        </div>

        @if($errors->any())
            <div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-xl text-xs font-bold space-y-1">
                @foreach($errors->all() as $err)
                    <div> {{ $err }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('register.submit') }}" class="space-y-6 text-xs">
            @csrf

            <!-- Company Details -->
            <div class="space-y-3">
                <h2 class="text-sm font-black text-[#1F2E4A] border-b pb-1.5">{{ t('1. بيانات المنشأة / الشركة') }}</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="md:col-span-1">
                        <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الشركة / المنشأة *') }}</label>
                        <input type="text" name="company_name" value="{{ old('company_name') }}" required placeholder="{{ t('مثال: شركة الأفق للتجارة') }}" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الرقم الضريبي (اختياري)') }}</label>
                        <input type="text" name="tax_number" value="{{ old('tax_number') }}" placeholder="1000000000" dir="ltr" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('العملة الأساسية') }}</label>
                        <select name="currency" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-bold">
                            <option value="JOD" {{ old('currency', 'JOD') === 'JOD' ? 'selected' : '' }}>JOD — {{ t('دينار أردني') }}</option>
                            <option value="USD" {{ old('currency') === 'USD' ? 'selected' : '' }}>USD — {{ t('دولار أمريكي') }}</option>
                            <option value="SAR" {{ old('currency') === 'SAR' ? 'selected' : '' }}>SAR — {{ t('ريال سعودي') }}</option>
                            <option value="AED" {{ old('currency') === 'AED' ? 'selected' : '' }}>AED — {{ t('درهم إماراتي') }}</option>
                            <option value="EUR" {{ old('currency') === 'EUR' ? 'selected' : '' }}>EUR — {{ t('يورو أوروبي') }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Owner Credentials -->
            <div class="space-y-3">
                <h2 class="text-sm font-black text-[#1F2E4A] border-b pb-1.5">{{ t('2. بيانات مدير الحساب') }}</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الاسم الكامل *') }}</label>
                        <input type="text" name="name" value="{{ old('name') }}" required placeholder="{{ t('الاسم الكامل') }}" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الدخول (Username) *') }}</label>
                        <input type="text" name="username" value="{{ old('username') }}" required placeholder="company_admin" dir="ltr" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-mono font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('البريد الإلكتروني *') }}</label>
                        <input type="email" name="email" value="{{ old('email') }}" required placeholder="owner@company.com" dir="ltr" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('رقم الهاتف / واتساب *') }}</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" required placeholder="0790000000" dir="ltr" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('كلمة المرور (8 خانات على الأقل) *') }}</label>
                        <input type="password" name="password" required placeholder="••••••••" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('تأكيد كلمة المرور *') }}</label>
                        <input type="password" name="password_confirmation" required placeholder="••••••••" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50">
                    </div>
                </div>
            </div>

            <!-- Modular ERP Selection -->
            <div class="space-y-3">
                <div class="flex justify-between items-center border-b pb-1.5">
                    <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('3. اختر الأنظمة المطلوبة لشركتك (Module Selection) *') }}</h2>
                    <span class="text-[11px] text-gray-500">{{ t('يمكنك اختيار نظام واحد أو أكثر') }}</span>
                </div>
                @php $oldMods = old('modules', ['accounting']); @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach($modules as $mKey => $mod)
                        <label class="flex items-start gap-3 p-3.5 rounded-2xl border-2 border-gray-200 hover:border-[#1F2E4A] bg-gray-50/70 cursor-pointer transition">
                            <input type="checkbox" name="modules[]" value="{{ $mKey }}" {{ in_array($mKey, (array) $oldMods, true) ? 'checked' : '' }} class="mt-1 w-4 h-4 accent-[#1F2E4A] rounded">
                            <div>
                                <div class="font-black text-[#1F2E4A] text-xs inline-flex items-center gap-1.5"><i class="bi {{ $mod['icon'] }}"></i><span>{{ t($mod['name']) }}</span></div>
                                <div class="text-[11px] text-gray-500 mt-0.5 leading-relaxed">{{ t($mod['desc']) }}</div>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="p-3.5 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-[11px] font-bold flex items-start gap-2">
                <i class="bi bi-info-circle shrink-0 mt-0.5"></i>
                <span>{{ t('ملاحظة: بعد إرسال الطلب سيقوم مدير المنصة بمراجعة الباقة وتفعيل حسابك مع قاعدة بيانات مستقلة تماماً لشركتك، وسيصلك إشعار عبر البريد الإلكتروني فور التفعيل.') }}</span>
            </div>

            <button type="submit" class="w-full py-3 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-black text-sm rounded-xl shadow-md transition">
                {{ t('إرسال طلب التسجيل وتفعيل الشركة') }}
            </button>
        </form>
    </div>
</body>
</html>
