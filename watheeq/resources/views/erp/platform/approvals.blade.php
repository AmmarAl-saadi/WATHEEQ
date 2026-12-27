@extends('layouts.app')

@section('title', t('إدارة المنصة والموافقات والمستخدمين | وثيق ERP'))

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A] text-white">{{ t('مدير المنصة الرئيسي (Platform Super Admin)') }}</span>
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-800">{{ $pendingCount }} {{ t('طلب بانتظار الموافقة') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1.5">{{ t('إدارة اشتراكات الشركات، الموافقات، وكافة مستخدمي النظام') }}</h1>
            <p class="text-xs text-gray-500 mt-0.5">{{ t('قبول أو رفض الشركات المسجلة، تحديد أنظمة ERP المفعّلة لكل شركة، والتحكم الكامل بجميع المستخدمين وإرسال الإشعارات البريدية') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('erp.admin.backup_download', ['scope' => 'full']) }}" data-no-instant class="px-4 py-2 bg-sky-700 hover:bg-sky-800 text-white rounded-xl text-xs font-bold shadow-sm transition">
                {{ t(' نسخة احتياطية كاملة للخادم (All Tenants)') }}
            </a>
            <a href="{{ route('erp.admin') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-xl text-xs font-bold border transition">
                {{ t('إدارة شركتي الحالية') }}
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-xl border border-amber-200 shadow-sm">
            <div class="text-xs text-gray-500 font-bold">{{ t('طلبات بانتظار الموافقة') }}</div>
            <div class="text-2xl font-black text-amber-600 mt-1 font-mono">{{ $pendingCount }}</div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-emerald-200 shadow-sm">
            <div class="text-xs text-gray-500 font-bold">{{ t('الشركات المفعّلة') }}</div>
            <div class="text-2xl font-black text-emerald-700 mt-1 font-mono">{{ $activeTenantsCount }}</div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-bold">{{ t('إجمالي مستخدمي المنصة') }}</div>
            <div class="text-2xl font-black text-[#1F2E4A] mt-1 font-mono">{{ $totalUsersCount }}</div>
        </div>
        <div class="bg-white p-4 rounded-xl border border-blue-200 shadow-sm">
            <div class="text-xs text-gray-500 font-bold">{{ t('حالة البريد الإلكتروني (SMTP)') }}</div>
            <div class="text-sm font-black mt-1.5 font-mono {{ $mailDriver === 'smtp' ? 'text-emerald-700' : 'text-amber-700' }}">
                {{ strtoupper($mailDriver) }} {{ $mailHost ? "({$mailHost})" : '' }}
            </div>
        </div>
    </div>

    <!-- SECTION 1: Companies / Tenants Approvals & Module Subscriptions -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 bg-[#F8F9FA] flex justify-between items-center">
            <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('1. الشركات المسجلة، طلبات الموافقة، وباقات الأنظمة (Tenants & Modules)') }}</h2>
            <span class="text-xs text-gray-500 font-mono">{{ $tenants->count() }} {{ $tenants->count() === 1 ? t('شركة مسجلة') : t('شركات مسجلة') }}</span>
        </div>
        <div class="divide-y divide-gray-100">
            @foreach($tenants as $tRow)
                @php
                    $tStatus = $tRow->approval_status ?? 'approved';
                    $tMods = \App\Services\Platform\ModuleSubscriptionService::forTenant($tRow);
                @endphp
                <div class="p-4 space-y-3 {{ $tStatus === 'pending' ? 'bg-amber-50/40' : '' }}">
                    <div class="flex flex-wrap justify-between items-start gap-3">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-mono text-xs font-bold text-gray-400">#{{ $tRow->id }}</span>
                                <span class="text-sm font-black text-gray-900">{{ $tRow->name }}</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $tStatus === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($tStatus === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                    {{ $tStatus === 'approved' ? t('مفعّلة') : ($tStatus === 'pending' ? t('قيد الانتظار') : t('مرفوضة')) }}
                                </span>
                                <span class="text-[11px] text-gray-500 font-mono">{{ $tRow->currency ?? 'JOD' }}</span>
                            </div>
                            <div class="text-[11px] text-gray-500 mt-0.5">
                                @if(!empty($tRow->owner_email))
                                    <span>{{ t('البريد:') }} <span dir="ltr" class="inline-block"><strong class="font-mono text-gray-700">{{ $tRow->owner_email }}</strong></span></span> ·
                                @endif
                                @if(!empty($tRow->owner_phone ?? $tRow->phone))
                                    <span>{{ t('الهاتف:') }} <span dir="ltr" class="inline-block"><strong class="font-mono text-gray-700">{{ $tRow->owner_phone ?? $tRow->phone }}</strong></span></span>
                                @endif
                            </div>
                        </div>

                        @if($tStatus === 'pending')
                            <div class="flex items-center gap-2 flex-wrap">
                                <form method="POST" action="{{ route('erp.platform.tenants.reject', $tRow->id) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <input type="text" name="reason" placeholder="{{ t('سبب الرفض (اختياري)...') }}" class="px-2.5 py-1.5 border border-rose-200 rounded-lg text-xs bg-white w-48">
                                    <button type="submit" class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-lg text-xs font-bold transition">{{ t('رفض الطلب') }}</button>
                                </form>
                            </div>
                        @endif
                    </div>

                    <!-- Editable Subscribed Modules Form (Approve OR Update Modules) -->
                    <form method="POST" action="{{ $tStatus === 'pending' ? route('erp.platform.tenants.approve', $tRow->id) : route('erp.platform.tenants.modules', $tRow->id) }}" class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-gray-100 text-xs">
                        @csrf
                        <div class="flex flex-wrap gap-2">
                            @foreach($catalog as $mKey => $mInfo)
                                <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border {{ in_array($mKey, $tMods, true) ? 'bg-blue-50 border-blue-300 text-[#1F2E4A]' : 'bg-gray-50 border-gray-200 text-gray-500' }} cursor-pointer font-bold text-[11px]">
                                    <input type="checkbox" name="modules[]" value="{{ $mKey }}" {{ in_array($mKey, $tMods, true) ? 'checked' : '' }} class="accent-[#1F2E4A]">
                                    <span class="inline-flex items-center gap-1"><i class="bi {{ $mInfo['icon'] }}"></i> {{ t($mInfo['name']) }}</span>
                                </label>
                            @endforeach
                        </div>
                        @if($tStatus === 'pending')
                            <button type="submit" class="px-4 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-black shadow-sm transition">
                                {{ t('✓ قبول وتفعيل الحساب + إرسال بريد') }}
                            </button>
                        @else
                            <div class="flex items-center gap-2">
                                <button type="submit" class="px-3.5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg font-bold transition">
                                    {{ t('تحديث الأنظمة المفعّلة') }}
                                </button>
                            </div>
                        @endif
                    </form>
                    @if((int) $tRow->id > 1)
                        @php
                            $tenantHasActiveUsers = $users->where('tenant_id', $tRow->id)->where('is_active', 1)->isNotEmpty();
                        @endphp
                        <div class="flex flex-wrap justify-end gap-2 pt-1">
                            <form method="POST" action="{{ route('erp.platform.tenants.toggle_active', $tRow->id) }}" class="m-0">
                                @csrf
                                <button type="submit" class="px-3 py-1 {{ $tenantHasActiveUsers ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-200' }} border rounded-lg font-bold text-[11px] transition">
                                    {{ $tenantHasActiveUsers ? t('تجميد الشركة') : t('تفعيل الشركة') }}
                                </button>
                            </form>
                            <button type="button" onclick="openPlatformResetPw({{ $tRow->id }}, @js($tRow->name), 'tenant')" class="px-3 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg font-bold text-[11px] transition">
                                {{ t('إعادة تعيين كلمة المرور') }}
                            </button>
                            <form method="POST" action="{{ route('erp.platform.tenants.delete', $tRow->id) }}" class="m-0" onsubmit="return confirm(@js(t('هل أنت متأكد من حذف هذه الشركة وجميع مستخدميها وبياناتها نهائياً؟')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-3 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-bold text-[11px] transition">
                                    {{ t('حذف الشركة') }}
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <!-- SECTION 2: ALL System Users Directory (Deactivate, Reset Password, Delete) -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 bg-[#F8F9FA] flex justify-between items-center">
            <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('2. جميع مستخدمي النظام (تفعيل، إلغاء التفعيل، إعادة تعيين كلمة المرور، وحذف الحساب)') }}</h2>
            <span class="text-xs text-gray-500 font-mono">{{ $users->count() }} {{ $users->count() === 1 ? t('مستخدم مسجل') : t('مستخدمين مسجلين') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-gray-50 border-b text-gray-600">
                    <tr>
                        <th class="p-3 text-start">#</th>
                        <th class="p-3 text-start">{{ t('المستخدم') }}</th>
                        <th class="p-3 text-start">{{ t('الشركة (Tenant)') }}</th>
                        <th class="p-3 text-start">{{ t('الدور') }}</th>
                        <th class="p-3 text-center">{{ t('الحالة') }}</th>
                        <th class="p-3 text-center">{{ t('الإجراءات والتحكم') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($users as $u)
                        @php $isMe = (int) session('active_user_id') === (int) $u->id; @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="p-3 font-mono text-gray-400 font-bold">{{ $u->id }}</td>
                            <td class="p-3">
                                <div class="font-bold text-gray-900">
                                    {{ $u->name }}
                                    @if(!empty($u->is_platform_admin))
                                        <span class="ms-1 px-1.5 py-0.5 rounded text-[9px] bg-[#1F2E4A] text-white font-bold"> Platform Admin</span>
                                    @endif
                                    @if(!empty($u->mfa_enabled))
                                        <span class="ms-1 px-1.5 py-0.5 rounded text-[9px] bg-emerald-100 text-emerald-800 font-bold"> 2FA</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-gray-500 font-mono">@if($u->username)<span dir="ltr" class="inline-block">{{ $u->username }}</span> · @endif<span dir="ltr" class="inline-block">{{ $u->email }}</span>@if(!empty($u->phone)) · <span dir="ltr" class="inline-block">{{ $u->phone }}</span>@endif</div>
                            </td>
                            <td class="p-3 font-bold text-[#1F2E4A]">{{ $u->tenant_name ?? ('#' . ($u->tenant_id ?? 1)) }}</td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 font-bold text-[10px]">{{ t($u->role_name_ar ?? $u->role) }}</span></td>
                            <td class="p-3 text-center">
                                @if(($u->approval_status ?? 'approved') === 'pending')
                                    <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold text-[10px]">{{ t('بانتظار الموافقة') }}</span>
                                @elseif(($u->approval_status ?? 'approved') === 'rejected')
                                    <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-bold text-[10px]">{{ t('مرفوض') }}</span>
                                @elseif($u->is_active)
                                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">{{ t('نشط ومفعّل') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-700 font-bold text-[10px]">{{ t('موقوف / معطّل') }}</span>
                                @endif
                            </td>
                            <td class="p-3 text-center">
                                <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                    @if(!$isMe)
                                        <form method="POST" action="{{ route('erp.platform.users.toggle_active', $u->id) }}">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1 rounded-lg font-bold text-[11px] border transition {{ $u->is_active ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-200' }}">
                                                {{ $u->is_active ? t('إلغاء التفعيل') : t('تفعيل الحساب') }}
                                            </button>
                                        </form>
                                    @endif

                                    <button type="button" onclick="openPlatformResetPw({{ $u->id }}, @js($u->name))" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 rounded-lg font-bold text-[11px] transition">
                                        {{ t('إعادة تعيين كلمة المرور') }}
                                    </button>

                                    @if(!$isMe)
                                        <form method="POST" action="{{ route('erp.platform.users.delete', $u->id) }}" onsubmit="return confirm(@js(t('هل أنت متأكد من حذف هذا الحساب نهائياً؟')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-bold text-[11px] transition">
                                                {{ t('حذف الحساب') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- SECTION 3: Live SMTP Email Test -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-3">
        <div class="flex flex-wrap justify-between items-center gap-2 border-b pb-2.5">
            <div>
                <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('3. اختبار إرسال البريد الإلكتروني الرسمي (Live SMTP Email Tester)') }}</h2>
                <p class="text-[11px] text-gray-500">{{ t('تحقق من أن رسائل التفعيل والرفض تصل فعلياً إلى بريد العملاء عبر خادم البريد الإلكتروني الرسمي (SMTP)') }}</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg font-mono text-[11px] font-bold {{ $mailDriver === 'smtp' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                MAIL_MAILER={{ $mailDriver }}
            </span>
        </div>
        <form method="POST" action="{{ route('erp.platform.test_email') }}" class="flex flex-wrap items-center gap-2 text-xs">
            @csrf
            <input type="email" name="to_email" required placeholder="your-email@gmail.com" dir="ltr" class="px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-mono w-72">
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-xl shadow-sm transition">
                {{ t(' إرسال رسالة اختبار SMTP') }}
            </button>
        </form>
    </div>

</div>

<!-- Reset Password Modal -->
<div id="platformResetPwModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl space-y-4">
        <div class="flex justify-between items-center border-b pb-2">
            <h3 class="font-black text-sm text-[#1F2E4A]">{{ t('إعادة تعيين كلمة المرور:') }} <span id="resetPwUserName"></span></h3>
            <button type="button" onclick="document.getElementById('platformResetPwModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 font-bold text-lg">✕</button>
        </div>
        <form id="platformResetPwForm" method="POST" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('كلمة المرور الجديدة (8 خانات على الأقل):') }}</label>
                <input type="password" name="password" minlength="8" required placeholder="••••••••" class="w-full px-3 py-2 border border-gray-300 rounded-xl bg-gray-50 font-mono">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t">
                <button type="button" onclick="document.getElementById('platformResetPwModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold text-gray-600">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-xl">{{ t('حفظ كلمة المرور الجديدة') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
function openPlatformResetPw(targetId, targetName, scope) {
    document.getElementById('resetPwUserName').textContent = targetName;
    document.getElementById('platformResetPwForm').action = scope === 'tenant'
        ? ('/platform/tenants/' + targetId + '/reset-password')
        : ('/platform/users/' + targetId + '/reset-password');
    document.getElementById('platformResetPwModal').classList.remove('hidden');
}
</script>
@endsection
