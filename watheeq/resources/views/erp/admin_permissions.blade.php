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
        @php
            $activeUserId = (int) ($selectedUserId ?? ($users->first()->id ?? 0));
            $activeUser = ($users ?? collect())->firstWhere('id', $activeUserId) ?? ($users ?? collect())->first();
            $activeProfile = ($userPermissionProfiles ?? [])[(string) ($activeUser->id ?? 0)] ?? [];
            $activeMatrix = $activeProfile['matrix'] ?? [];
            $activeRole = $activeProfile['role'] ?? ($activeUser->role ?? 'accountant');
            $activeWarehouse = $activeProfile['default_warehouse'] ?? 'المستودع الرئيسي';
            $activeCashBox = $activeProfile['default_cash_box'] ?? 'صندوق الكاشير 1';
            $activePriceTier = $activeProfile['price_tier'] ?? 'retail';
            $activeMaxDiscount = $activeProfile['max_discount_pct'] ?? '5.0';
        @endphp
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('اختر المستخدم:') }}</label>
                        <select name="user_id" id="permUserSelect" onchange="syncPermUser()" class="w-full border rounded px-2 py-1 font-bold bg-yellow-50">
                            @forelse($users ?? [] as $u)
                                <option value="{{ $u->id }}" {{ (int) ($activeUser->id ?? 0) === (int) $u->id ? 'selected' : '' }} data-name="{{ $u->name }}" data-email="{{ $u->email }}" data-role="{{ $u->role ?? 'accountant' }}">#{{ $u->id }} — {{ $u->name }}</option>
                            @empty
                                <option value="">{{ t('لا يوجد مستخدمون') }}</option>
                            @endforelse
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('اسم المستخدم:') }}</label>
                        <input type="text" name="user_name" id="permUserName" value="{{ $activeUser->name ?? '' }}" readonly class="w-full bg-gray-50 border rounded px-2.5 py-1 font-bold">
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('بريد إلكتروني:') }}</label>
                        <input type="email" name="email" id="permUserEmail" value="{{ $activeUser->email ?? '' }}" readonly class="w-full bg-gray-50 border rounded px-2.5 py-1 font-mono">
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('نوع الحساب:') }}</label>
                        <select name="role" id="permUserRole" class="w-full border rounded px-2 py-1 font-bold">
                            <option value="admin" {{ $activeRole === 'admin' ? 'selected' : '' }}>{{ t('مدير نظام') }}</option>
                            <option value="accountant" {{ $activeRole === 'accountant' ? 'selected' : '' }}>{{ t('محاسب') }}</option>
                            <option value="finance_manager" {{ $activeRole === 'finance_manager' ? 'selected' : '' }}>{{ t('مدير مالي (Finance Manager)') }}</option>
                            <option value="cashier" {{ $activeRole === 'cashier' ? 'selected' : '' }}>{{ t('كاشير نقطة بيع POS') }}</option>
                            <option value="hr" {{ $activeRole === 'hr' ? 'selected' : '' }}>{{ t('الموارد البشرية (HR)') }}</option>
                            <option value="storekeeper" {{ $activeRole === 'storekeeper' ? 'selected' : '' }}>{{ t('أمين مستودع') }}</option>
                            <option value="warehouse" {{ $activeRole === 'warehouse' ? 'selected' : '' }}>{{ t('أمين مستودع ومشتريات (Warehouse)') }}</option>
                            <option value="sales" {{ $activeRole === 'sales' ? 'selected' : '' }}>{{ t('موظف مبيعات وعلاقات عملاء (Sales & CRM)') }}</option>
                            <option value="hotel" {{ $activeRole === 'hotel' ? 'selected' : '' }}>{{ t('موظف استقبال وضيافة') }}</option>
                            <option value="auditor" {{ $activeRole === 'auditor' ? 'selected' : '' }}>{{ t('مدقق مالي (Auditor - قراءة فقط)') }}</option>
                            <option value="custom" {{ $activeRole === 'custom' ? 'selected' : '' }}>{{ t('مستخدم مخصص') }}</option>
                        </select>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('المخزن الافتراضي:') }}</label>
                        <select name="default_warehouse" id="permDefaultWarehouse" class="w-full border rounded px-2 py-1">
                            <option value="المستودع الرئيسي" {{ $activeWarehouse === 'المستودع الرئيسي' ? 'selected' : '' }}>{{ t('المستودع الرئيسي') }}</option>
                            <option value="مستودع المعرض" {{ $activeWarehouse === 'مستودع المعرض' ? 'selected' : '' }}>{{ t('مستودع المعرض') }}</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('الصندوق الافتراضي:') }}</label>
                        <select name="default_cash_box" id="permDefaultCashBox" class="w-full border rounded px-2 py-1">
                            <option value="صندوق الكاشير 1" {{ $activeCashBox === 'صندوق الكاشير 1' ? 'selected' : '' }}>{{ t('صندوق الكاشير 1') }}</option>
                            <option value="الصندوق الرئيسي" {{ $activeCashBox === 'الصندوق الرئيسي' ? 'selected' : '' }}>{{ t('الصندوق الرئيسي') }}</option>
                        </select>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('سعر البيع (POS):') }}</label>
                        <select name="price_tier" id="permPriceTier" class="w-full border rounded px-2 py-1">
                            <option value="retail" {{ $activePriceTier === 'retail' ? 'selected' : '' }}>{{ t('مفرق') }}</option>
                            <option value="wholesale" {{ $activePriceTier === 'wholesale' ? 'selected' : '' }}>{{ t('جملة') }}</option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="w-24 text-gray-600 font-bold">{{ t('الحد الأقصى للخصم %:') }}</label>
                        <input type="number" step="0.1" min="0" max="100" name="max_discount_pct" id="permMaxDiscountPct" value="{{ $activeMaxDiscount }}" class="w-full border rounded px-2.5 py-1 text-center font-bold">
                    </div>
                </div>
            </div>
        </div>

        <!-- Permissions Matrix Grid (شبكة الصلاحيات الكاملة: حفظ، تعديل، ترحيل، طباعة، إلغاء، استعلام، المشاهدة، مرفقات) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
            <div class="p-3 bg-gray-50 border-b flex items-center justify-between">
                <span class="font-bold text-gray-800 text-xs">{{ t('مصفوفة أذونات الشاشات والعمليات') }}</span>
                <label class="flex items-center gap-1.5 cursor-pointer font-bold text-[#1F2E4A]">
                    <input type="checkbox" id="permSelectAll" onchange="toggleAllPerms(this)" class="w-4 h-4 rounded text-[#1F2E4A]">
                    <span>{{ t('تحديد جميع الصلاحيات') }}</span>
                </label>
            </div>

            <table class="w-full border-collapse border border-gray-200 text-center text-xs">
                <thead>
                    <tr class="bg-[#1F2E4A] text-white">
                        <th class="p-2 border border-gray-300 text-start ps-4">{{ t('الشاشة / السند') }}</th>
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
                        $screensList = $screens ?? [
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
                        $actionsList = $actions ?? ['save', 'edit', 'post', 'print', 'cancel', 'query', 'view', 'attachments'];
                    @endphp
                    @foreach($screensList as $idx => $scr)
                        @php $rowPerms = $activeMatrix[(string) $idx] ?? $activeMatrix[$idx] ?? []; @endphp
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="p-2 border border-gray-200 text-start font-bold text-gray-800 ps-4">
                                {{ t($scr) }}
                            </td>
                            @foreach($actionsList as $act)
                                <td class="p-2 border border-gray-200">
                                    <input type="checkbox"
                                           name="matrix[{{ $idx }}][{{ $act }}]"
                                           value="1"
                                           data-screen="{{ $idx }}"
                                           data-action="{{ $act }}"
                                           class="perm-cb w-4 h-4 text-[#1F2E4A] rounded"
                                           {{ !empty($rowPerms[$act]) ? 'checked' : '' }}>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </form>
</div>

<script>
const userPermissionProfiles = @json($userPermissionProfiles ?? []);

function refreshPermMasterCheckbox() {
    const master = document.getElementById('permSelectAll');
    if (!master) return;
    const cbs = Array.from(document.querySelectorAll('.perm-cb'));
    master.checked = cbs.length > 0 && cbs.every(cb => cb.checked);
}

function toggleAllPerms(master) {
    document.querySelectorAll('.perm-cb').forEach(cb => cb.checked = master.checked);
}

function syncPermUser() {
    const sel = document.getElementById('permUserSelect');
    if (!sel || sel.selectedIndex < 0) return;
    const opt = sel.options[sel.selectedIndex];
    const uid = String(sel.value || '');
    const profile = userPermissionProfiles[uid] || {};

    const nameEl = document.getElementById('permUserName');
    const emailEl = document.getElementById('permUserEmail');
    const roleEl = document.getElementById('permUserRole');
    const whEl = document.getElementById('permDefaultWarehouse');
    const cbEl = document.getElementById('permDefaultCashBox');
    const tierEl = document.getElementById('permPriceTier');
    const discEl = document.getElementById('permMaxDiscountPct');

    if (nameEl) nameEl.value = profile.name || opt.getAttribute('data-name') || '';
    if (emailEl) emailEl.value = profile.email || opt.getAttribute('data-email') || '';
    if (roleEl && (profile.role || opt.getAttribute('data-role'))) {
        roleEl.value = profile.role || opt.getAttribute('data-role');
    }
    if (whEl && profile.default_warehouse) whEl.value = profile.default_warehouse;
    if (cbEl && profile.default_cash_box) cbEl.value = profile.default_cash_box;
    if (tierEl && profile.price_tier) tierEl.value = profile.price_tier;
    if (discEl && profile.max_discount_pct !== undefined) discEl.value = profile.max_discount_pct;

    const matrix = profile.matrix || {};
    document.querySelectorAll('.perm-cb').forEach(cb => {
        const scr = cb.getAttribute('data-screen');
        const act = cb.getAttribute('data-action');
        cb.checked = !!(matrix[scr] && matrix[scr][act]);
    });

    refreshPermMasterCheckbox();
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.perm-cb').forEach(cb => {
        cb.addEventListener('change', refreshPermMasterCheckbox);
    });
    refreshPermMasterCheckbox();
});
</script>
@endsection
