@extends('layouts.app')

@section('title', t('سجل النزلاء والفنادق | وثيق ERP'))

@section('content')
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Top Action & Search Bar (مطابق بالمللي لشاشة النزلاء hotel/h0_8ii.php) -->
    <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-center gap-3 no-print">
        <div class="flex items-center gap-2 w-full md:w-auto">
            <button type="button" onclick="document.getElementById('addGuestModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold transition shadow-sm">
                {{ t('+ جديد (إضافة نزيل)') }}
            </button>
            <a href="{{ route('erp.hotels') }}" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('لوحة الغرف (Room Rack)') }}
            </a>
        </div>

        <!-- Search Bar with Live Filter -->
        <div class="flex items-center gap-2 w-full md:w-1/2">
            <span class="font-bold text-gray-700 whitespace-nowrap">{{ t('استعلام:') }}</span>
            <input type="text" id="guestSearchInput" onkeyup="filterGuests()" placeholder="{{ t('ابحث بالاسم، الرقم الوطني، أو الهاتف...') }}" class="flex-1 bg-yellow-50 border border-gray-300 rounded px-3 py-1.5 font-bold text-gray-800 focus:bg-white transition">
            <button type="button" onclick="filterGuests()" class="px-3 py-1.5 bg-[#1F2E4A] text-white rounded font-bold">{{ t('بحث') }}</button>
        </div>

        <div class="flex items-center gap-2">
            <span class="font-black text-gray-800 text-sm">{{ t('النزلاء') }} ({{ $guests->count() }})</span>
        </div>
    </div>

    <!-- Master Guests DataGrid (مطابق لشاشة وثيق الأصلية) -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-start border-collapse" id="guestsTable">
                <thead class="bg-[#1F2E4A] text-white text-[11px]">
                    <tr>
                        <th class="p-2.5 border-e border-white/20 text-center w-10">#</th>
                        <th class="p-2.5 border-e border-white/20">{{ t('الاسم') }}</th>
                        <th class="p-2.5 border-e border-white/20">{{ t('الرقم / كود النزيل') }}</th>
                        <th class="p-2.5 border-e border-white/20">{{ t('الرقم الوطني') }}</th>
                        <th class="p-2.5 border-e border-white/20">{{ t('رقم الهاتف') }}</th>
                        <th class="p-2.5 border-e border-white/20">{{ t('تاريخ الميلاد') }}</th>
                        <th class="p-2.5 border-e border-white/20">{{ t('العنوان') }}</th>
                        <th class="p-2.5 border-e border-white/20">{{ t('ملاحظات') }}</th>
                        <th class="p-2.5 border-e border-white/20 text-center">{{ t('قائمة سوداء') }}</th>
                        <th class="p-2.5 border-e border-white/20 text-center w-20">{{ t('حالة الحظر') }}</th>
                        <th class="p-2.5 border-e border-white/20 text-center w-14">{{ t('حذف') }}</th>
                        <th class="p-2.5 text-center w-20">{{ t('تسكين سريع') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($guests as $index => $guest)
                        <tr
                            class="hover:bg-gray-50 transition guest-row"
                            data-name="{{ mb_strtolower((string) $guest->name) }}"
                            data-code="{{ mb_strtolower((string) $guest->guest_no) }}"
                            data-phone="{{ mb_strtolower((string) ($guest->phone ?? '')) }}"
                            data-nid="{{ mb_strtolower((string) ($guest->national_id ?? '')) }}"
                        >
                            <td class="p-2 border-e text-center font-bold text-gray-500">{{ $index + 1 }}</td>
                            <td class="p-2 border-e font-bold text-gray-900 guest-name">{{ $guest->name }}</td>
                            <td class="p-2 border-e font-mono text-gray-700 guest-no">{{ $guest->guest_no }}</td>
                            <td class="p-2 border-e font-mono text-gray-700 guest-nid"><span dir="ltr" class="inline-block">{{ $guest->national_id ?: '-' }}</span></td>
                            <td class="p-2 border-e font-mono text-gray-700 guest-phone"><span dir="ltr" class="inline-block">{{ $guest->phone ?: '-' }}</span></td>
                            <td class="p-2 border-e font-mono text-gray-600"><span dir="ltr" class="inline-block">{{ $guest->birth_date ?? '-' }}</span></td>
                            <td class="p-2 border-e text-gray-700">{{ $guest->address ?? '-' }}</td>
                            <td class="p-2 border-e text-gray-500">{{ $guest->notes ?? '-' }}</td>
                            <td class="p-2 border-e text-center">
                                @if($guest->is_blacklisted)
                                    <span class="px-2 py-0.5 bg-red-100 text-red-700 font-bold rounded text-[10px] border border-red-200">{{ t('محظور (Blacklisted)') }}</span>
                                @else
                                    <span class="px-2 py-0.5 bg-emerald-100 text-emerald-700 font-bold rounded text-[10px]">{{ t('نشط (سليم)') }}</span>
                                @endif
                            </td>
                            <td class="p-2 border-e text-center">
                                <form method="POST" action="{{ route('erp.hotels.guests.blacklist', $guest->id) }}">
                                    @csrf
                                    <button type="submit" class="text-amber-700 hover:text-amber-900 font-bold">{{ $guest->is_blacklisted ? t('إلغاء الحظر') : t('حظر') }}</button>
                                </form>
                            </td>
                            <td class="p-2 border-e text-center">
                                <form method="POST" action="{{ route('erp.hotels.guests.delete', $guest->id) }}" onsubmit="return confirm('{{ t('هل أنت متأكد من حذف هذا النزيل؟') }}')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-500 hover:text-red-700 font-bold">{{ t('حذف') }}</button>
                                </form>
                            </td>
                            <td class="p-2 text-center">
                                @if($guest->is_blacklisted)
                                    <span class="px-2 py-0.5 bg-gray-200 text-gray-500 rounded text-[10px] font-bold cursor-not-allowed">{{ t('محظور') }}</span>
                                @else
                                    <a href="{{ route('erp.hotels', ['guest_id' => $guest->id]) }}" class="px-2 py-0.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold">{{ t('تسكين') }}</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="p-6 text-center text-gray-400 font-bold">{{ t('لا يوجد نزلاء مسجلون بعد — أضف أول نزيل من الزر أعلاه.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal for Adding Guest -->
    <div id="addGuestModal" class="{{ $errors->any() ? '' : 'hidden' }} fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-2xl max-w-lg w-full p-5 space-y-4 shadow-2xl border border-gray-200 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b pb-2">
                <h3 class="font-black text-[#1F2E4A] text-base">{{ t('إضافة نزيل جديد إلى السجل') }}</h3>
                <button type="button" onclick="document.getElementById('addGuestModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-lg">✕</button>
            </div>
            <form method="POST" action="{{ route('erp.hotels.guests.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('كود / رقم النزيل:') }}</label>
                        <input type="text" name="guest_no" value="{{ old('guest_no', 'GST-' . sprintf('%05d', $nextNo)) }}" required class="w-full border rounded px-2.5 py-1.5 font-mono font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('اسم النزيل الرباعي:') }}</label>
                        <input type="text" name="name" value="{{ old('name') }}" required placeholder="{{ t('الاسم الكامل') }}" class="w-full border rounded px-2.5 py-1.5 font-bold">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الرقم الوطني / جواز السفر:') }}</label>
                        <input type="text" name="national_id" value="{{ old('national_id') }}" placeholder="{{ t('الرقم الوطني') }}" class="w-full border rounded px-2.5 py-1.5 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ الميلاد:') }}</label>
                        <input type="date" name="birth_date" value="{{ old('birth_date') }}" class="w-full border rounded px-2.5 py-1.5 font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('رقم الهاتف:') }}</label>
                        <input type="text" name="phone" value="{{ old('phone') }}" placeholder="079..." class="w-full border rounded px-2.5 py-1.5 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('العنوان / المدينة:') }}</label>
                        <input type="text" name="address" value="{{ old('address') }}" placeholder="{{ t('عمان، إربد...') }}" class="w-full border rounded px-2.5 py-1.5">
                    </div>
                </div>

                <div class="flex items-center gap-2 p-2 bg-red-50 rounded-lg border border-red-200">
                    <input type="checkbox" name="is_blacklisted" id="blacklistCheck" {{ old('is_blacklisted') ? 'checked' : '' }} class="w-4 h-4 text-red-600 rounded">
                    <label for="blacklistCheck" class="font-bold text-red-700 text-xs">{{ t('إدراج في القائمة السوداء (Blacklist - تحذير منع التسكين)') }}</label>
                </div>

                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('ملاحظات خاصة:') }}</label>
                    <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full border rounded p-2 text-xs">{{ old('notes') }}</textarea>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t">
                    <button type="button" onclick="document.getElementById('addGuestModal').classList.add('hidden')" class="px-4 py-2 border rounded font-bold text-gray-600">{{ t('إلغاء') }}</button>
                    <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold">{{ t('حفظ النزيل') }}</button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
    function filterGuests() {
        const query = (document.getElementById('guestSearchInput')?.value || '').trim().toLowerCase();
        const rows = document.querySelectorAll('.guest-row');
        rows.forEach(r => {
            const name = (r.dataset.name || r.querySelector('.guest-name')?.innerText || '').toLowerCase();
            const code = (r.dataset.code || r.querySelector('.guest-no')?.innerText || '').toLowerCase();
            const phone = (r.dataset.phone || r.querySelector('.guest-phone')?.innerText || '').toLowerCase();
            const nid = (r.dataset.nid || r.querySelector('.guest-nid')?.innerText || '').toLowerCase();
            if (!query || name.includes(query) || code.includes(query) || phone.includes(query) || nid.includes(query)) {
                r.style.display = '';
            } else {
                r.style.display = 'none';
            }
        });
    }
</script>
@endsection



