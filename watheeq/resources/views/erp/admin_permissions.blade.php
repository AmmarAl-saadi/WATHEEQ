@extends('layouts.app')

@section('title', t('صلاحيات المستخدمين المتقدمة | وثيق ERP'))

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.admin.permissions.store') }}">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ الصلاحيات') }}
                </button>
                <a href="{{ route('erp.admin') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('رجوع للإدارة') }}
                </a>
                <a href="{{ route('erp.attachments') }}" target="_blank" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('مرفقات') }}
                </a>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-sm font-black text-gray-800">{{ t('الصلاحيات والمستخدمين (جدول الصلاحيات التفصيلي)') }}</span>
                <span class="bg-[#1F2E4A] text-white text-[11px] px-2.5 py-0.5 rounded font-black">{{ t('وثيق لإدارة الصلاحيات') }}</span>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg text-xs font-bold">
                {{ session('success') }}
            </div>
        @endif

        <!-- User Master Card Header (Backed by Real Tenant Users) -->
        @php $firstUser = ($users ?? collect())->first(); @endphp
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('اختر المستخدم:') }}</label>
                        <select name="user_id" id="permUserSelect" onchange="syncPermUser()" class="w-full border rounded px-2 py-1 font-bold bg-yellow-50">
                            @forelse($users ?? [] as $u)
                                <option value="{{ $u->id }}" data-name="{{ $u->name }}" data-email="{{ $u->email }}" data-role="{{ $u->role ?? 'accountant' }}">#{{ $u->id }} — {{ $u->name }}</option>
                            @empty
                                <option value="">{{ t('لا يوجد مستخدمون') }}</option>
                            @endforelse
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('اسم المستخدم:') }}</label>
                        <input type="text" name="user_name" id="permUserName" value="{{ $firstUser->name ?? '' }}" readonly class="w-full bg-gray-50 border rounded px-2.5 py-1 font-bold">
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('بريد إلكتروني:') }}</label>
                        <input type="email" name="email" id="permUserEmail" value="{{ $firstUser->email ?? '' }}" readonly class="w-full bg-gray-50 border rounded px-2.5 py-1 font-mono">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('نوع الحساب:') }}</label>
                        <select name="role" id="permUserRole" class="w-full border rounded px-2 py-1 font-bold">
                            <option value="admin" {{ ($firstUser->role ?? '') === 'admin' ? 'selected' : '' }}>{{ t('مدير نظام') }}</option>
                            <option value="accountant" {{ ($firstUser->role ?? '') === 'accountant' ? 'selected' : '' }}>{{ t('محاسب') }}</option>
                            <option value="cashier" {{ ($firstUser->role ?? '') === 'cashier' ? 'selected' : '' }}>{{ t('كاشير نقطة بيع POS') }}</option>
                            <option value="hr" {{ ($firstUser->role ?? '') === 'hr' ? 'selected' : '' }}>{{ t('الموارد البشرية (HR)') }}</option>
                            <option value="storekeeper" {{ ($firstUser->role ?? '') === 'storekeeper' ? 'selected' : '' }}>{{ t('أمين مستودع') }}</option>
                        </select>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('المخزن الافتراضي:') }}</label>
                        <select name="default_warehouse" class="w-full border rounded px-2 py-1">
                            <option value="المستودع الرئيسي">{{ t('المستودع الرئيسي') }}</option>
                            <option value="مستودع المعرض">{{ t('مستودع المعرض') }}</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('الصندوق الافتراضي:') }}</label>
                        <select name="default_cash_box" class="w-full border rounded px-2 py-1">
                            <option value="صندوق الكاشير 1">{{ t('صندوق الكاشير 1') }}</option>
                            <option value="الصندوق الرئيسي">{{ t('الصندوق الرئيسي') }}</option>
                        </select>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('سعر البيع (POS):') }}</label>
                        <select name="price_tier" class="w-full border rounded px-2 py-1">
                            <option value="retail">{{ t('مفرق') }}</option>
                            <option value="wholesale">{{ t('جملة') }}</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('الحد الأقصى للخصم %:') }}</label>
                        <input type="number" step="0.1" name="max_discount_pct" value="5.0" class="w-full border rounded px-2.5 py-1 text-center font-bold">
                    </div>
                </div>
            </div>
        </div>

        <!-- Hesabate Permissions Matrix Grid (شبكة الصلاحيات الكاملة: حفظ، تعديل، ترحيل، طباعة، إلغاء، استعلام، المشاهدة، مرفقات) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
            <div class="p-3 bg-gray-50 border-b flex items-center justify-between">
                <span class="font-bold text-gray-800 text-xs">{{ t('مصفوفة أذونات الشاشات والعمليات') }}</span>
                <label class="flex items-center gap-1.5 cursor-pointer font-bold text-[#1F2E4A]">
                    <input type="checkbox" onchange="toggleAllPerms(this)" class="w-4 h-4 rounded text-[#1F2E4A]">
                    <span>{{ t('تحديد جميع الصلاحيات') }}</span>
                </label>
            </div>

            <table class="w-full border-collapse border border-gray-200 text-center text-xs">
                <thead>
                    <tr class="bg-[#1F2E4A] text-white">
                        <th class="p-2 border border-gray-300 text-right pr-4">{{ t('الشاشة / السند') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('حفظ') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('تعديل') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('ترحيل') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('طباعة') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('إلغاء') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('استعلام') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('المشاهدة') }}</th>
                        <th class="p-2 border border-gray-300 w-16">{{ t('مرفقات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @php
                        $screens = [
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
                            'التقارير المالية والضريبية'
                        ];
                    @endphp
                    @foreach($screens as $idx => $scr)
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="p-2 border border-gray-200 text-right font-bold text-gray-800 pr-4">
                                {{ t($scr) }}
                            </td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded" checked></td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded" checked></td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded" checked></td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded" checked></td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded"></td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded" checked></td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded" checked></td>
                            <td class="p-2 border border-gray-200"><input type="checkbox" class="perm-cb w-4 h-4 text-[#1F2E4A] rounded" checked></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </form>
</div>

<script>
function toggleAllPerms(master) {
    document.querySelectorAll('.perm-cb').forEach(cb => cb.checked = master.checked);
}
function syncPermUser() {
    const sel = document.getElementById('permUserSelect');
    if (!sel || sel.selectedIndex < 0) return;
    const opt = sel.options[sel.selectedIndex];
    const nameEl = document.getElementById('permUserName');
    const emailEl = document.getElementById('permUserEmail');
    const roleEl = document.getElementById('permUserRole');
    if (nameEl) nameEl.value = opt.getAttribute('data-name') || '';
    if (emailEl) emailEl.value = opt.getAttribute('data-email') || '';
    if (roleEl && opt.getAttribute('data-role')) roleEl.value = opt.getAttribute('data-role');
}
</script>
@endsection
