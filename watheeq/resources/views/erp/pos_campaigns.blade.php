@extends('layouts.app')

@section('title', t('حملات نقاط البيع والخصومات | وثيق POS'))

@section('content')
<div class="space-y-6 min-w-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('نقاط البيع') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('إدارة الحملات والعروض') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('الحملات الترويجية، برامج النقاط والخصومات') }}</h1>
            <p class="text-xs text-gray-500">{{ t('إدارة عروض الشراء، مضاعفة نقاط ولاء العملاء، وخصومات البطاقات الائتمانية') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button onclick="document.getElementById('newCampaignModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ إطلاق حملة ترويجية جديدة') }}
            </button>
            <a href="{{ route('erp.pos.hub') }}" class="px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold transition">
                {{ t('لوحة تحكم POS') }}
            </a>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('الحملات النشطة حالياً') }}</div>
            <div class="text-2xl font-black text-emerald-700">{{ $activeCount }} <span class="text-xs font-normal text-gray-600">{{ t('حملة مفعلة') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('تطبق آلياً في شاشات الكاشير') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('إجمالي الحملات المسجلة') }}</div>
            <div class="text-2xl font-black text-[#1F2E4A]">{{ count($campaigns) }} <span class="text-xs font-normal text-gray-600">{{ t('حملة') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('أرشيف العروض الموسمية والتسويقية') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('حالة التطبيق على الفواتير') }}</div>
            <div class="text-lg font-bold text-[#1F2E4A] mt-1">{{ t('تزامن فوري مع الكاشير') }}</div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('احتساب الخصم تلقائياً عند مسح الباركود') }}</div>
        </div>
    </div>

    <!-- Campaigns Table / Printable A4 Area -->
    <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 bg-gray-50/70 flex justify-between items-center">
            <h2 class="text-sm font-black text-gray-800">{{ t('قائمة الحملات الترويجية والخصومات المعتمدة') }}</h2>
            <span class="text-xs text-gray-500 font-mono">{{ t('العدد:') }} {{ count($campaigns) }}</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead>
                    <tr class="bg-gray-100/80 text-gray-600 border-b border-gray-200 font-bold">
                        <th class="py-3 px-4">{{ t('اسم الحملة / العرض') }}</th>
                        <th class="py-3 px-4">{{ t('نوع الحملة') }}</th>
                        <th class="py-3 px-4">{{ t('نسبة الخصم %') }}</th>
                        <th class="py-3 px-4">{{ t('مضاعف النقاط') }}</th>
                        <th class="py-3 px-4 font-mono">{{ t('تاريخ البدء') }}</th>
                        <th class="py-3 px-4 font-mono">{{ t('تاريخ الانتهاء') }}</th>
                        <th class="py-3 px-4">{{ t('شروط وملاحظات') }}</th>
                        <th class="py-3 px-4 text-center">{{ t('الحالة') }}</th>
                        <th class="py-3 px-4 text-center no-print">{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($campaigns as $camp)
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="py-3 px-4 font-bold text-gray-900">{{ $camp->title }}</td>
                            <td class="py-3 px-4">
                                @if($camp->type === 'general')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('الحملة الشاملة') }}</span>
                                @elseif($camp->type === 'points')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-800">{{ t('حملة نقاط ولاء') }}</span>
                                @elseif($camp->type === 'cards_prices')
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-blue-100 text-blue-800">{{ t('بطاقات وأسعار') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-purple-100 text-purple-800">{{ t('خصم زمني') }}</span>
                                @endif
                            </td>
                            @php
                                $fmtDisc = rtrim(rtrim(number_format((float) ($camp->discount_rate ?? 0), 2, '.', ''), '0'), '.');
                                $todayStr = date('Y-m-d');
                                $campStatus = (string) ($camp->status ?? '');
                                $isCampExpired = $campStatus === 'expired' || (!empty($camp->end_date) && (string) $camp->end_date < $todayStr);
                                $isCampScheduled = !$isCampExpired && (
                                    $campStatus === 'scheduled'
                                    || ($campStatus === 'active' && !empty($camp->start_date) && (string) $camp->start_date > $todayStr)
                                );
                                $isCampActive = !$isCampExpired && !$isCampScheduled && $campStatus === 'active';
                            @endphp
                            <td class="py-3 px-4 font-mono font-bold text-rose-600">{{ (float) ($camp->discount_rate ?? 0) > 0 ? $fmtDisc . '%' : '-' }}</td>
                            <td class="py-3 px-4 font-mono font-bold text-gray-800">{{ $camp->points_multiplier > 1 ? $camp->points_multiplier . 'X' : '1X' }}</td>
                            <td class="py-3 px-4 font-mono text-gray-600">{{ $camp->start_date }}</td>
                            <td class="py-3 px-4 font-mono text-gray-600">{{ $camp->end_date }}</td>
                            <td class="py-3 px-4 text-gray-500 text-[11px]">{{ $camp->notes ?? '-' }}</td>
                            <td class="py-3 px-4 text-center">
                                @if($isCampActive)
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-800">{{ t('سارية ونشطة') }}</span>
                                @elseif($isCampScheduled)
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-blue-100 text-blue-800">{{ t('مجدولة / قادمة') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-gray-100 text-gray-800">{{ t('منتهية') }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center no-print">
                                <div class="inline-flex items-center gap-1.5">
                                    <form method="POST" action="{{ route('erp.pos.campaigns.toggle', $camp->id) }}" class="inline m-0">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 rounded text-[10px] font-bold transition {{ $isCampActive ? 'bg-amber-100 hover:bg-amber-200 text-amber-900' : 'bg-emerald-100 hover:bg-emerald-200 text-emerald-900' }}">
                                            {{ $isCampActive ? t('إيقاف') : t('تفعيل') }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('erp.pos.campaigns.delete', $camp->id) }}" class="inline m-0" onsubmit="return confirm(@js(t('هل أنت متأكد من حذف هذه الحملة الترويجية؟')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 text-[10px] font-bold transition">
                                            {{ t('حذف') }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-gray-400">{{ t('لا توجد حملات ترويجية مسجلة حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Modal: New Campaign -->
<div id="newCampaignModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-3 mb-4">
            <h3 class="text-base font-black text-gray-800">{{ t('إطلاق حملة ترويجية جديدة لنقاط البيع') }}</h3>
            <button onclick="document.getElementById('newCampaignModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-sm">{{ t('إغلاق [x]') }}</button>
        </div>

        <form method="POST" action="{{ route('erp.pos.campaigns.store') }}" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('عنوان الحملة أو العرض الترويجي') }}</label>
                <input type="text" name="title" required placeholder="{{ t('مثال: خصم الأعياد الوطني 15%') }}" class="w-full border rounded-lg p-2">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('نوع الحملة') }}</label>
                    <select name="type" class="w-full border rounded-lg p-2 font-bold">
                        <option value="general">{{ t('الحملة الشاملة (كافة الأصناف)') }}</option>
                        <option value="points">{{ t('حملة نقاط الولاء والمكافآت') }}</option>
                        <option value="cards_prices">{{ t('حملة بطاقات وأسعار البنوك') }}</option>
                        <option value="period_discount">{{ t('خصم مؤقت خلال فترة محددة') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('نسبة الخصم المئوية %') }}</label>
                    <input type="number" step="0.5" name="discount_rate" value="10.00" required class="w-full border rounded-lg p-2 font-mono font-bold">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('مضاعف النقاط') }}</label>
                    <input type="number" name="points_multiplier" value="1" min="1" required class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ البدء') }}</label>
                    <input type="date" name="start_date" value="{{ date('Y-m-d') }}" required class="w-full border rounded-lg p-2 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ الانتهاء') }}</label>
                    <input type="date" name="end_date" value="{{ date('Y-m-d', strtotime('+30 days')) }}" required class="w-full border rounded-lg p-2 font-mono">
                </div>
            </div>

            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('شروط التطبيق وملاحظات الكاشير') }}</label>
                <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full border rounded-lg p-2"></textarea>
            </div>

            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('newCampaignModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold">{{ t('تفعيل الحملة فوراً') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

