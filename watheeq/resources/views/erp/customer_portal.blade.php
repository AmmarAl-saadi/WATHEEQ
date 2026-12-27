@extends('layouts.app')

@section('title', t('بوابة العميل والمراسلات | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $customerMap = $customers->keyBy('id');
    $deliveryStatuses = [
        'logged' => t('مسجل محلياً (لم يُرسل)'),
        'queued' => t('في الانتظار'),
        'sent' => t('تم الإرسال'),
        'failed' => t('فشل الإرسال'),
    ];
    $docTypeLabels = [
        'invoice' => t('فاتورة'),
        'statement' => t('كشف حساب'),
        'quotation' => t('عرض سعر'),
        'receipt' => t('سند قبض'),
    ];
@endphp
<div class="space-y-6" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('بوابة العميل والمراسلات') }}</h2>
        <p class="text-xs text-gray-500">{{ t('روابط موقّعة صالحة لمرة واحدة، وسجل توثيق إرسال المستندات إلى العملاء') }}</p>
    </div>

    @if(session('portal_link'))
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 text-xs space-y-2">
            <div class="font-bold text-emerald-800">{{ t('رابط البوابة (للمشاركة مع العميل فقط — صالح لمرة واحدة):') }}</div>
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" readonly id="portalLinkInput" value="{{ session('portal_link') }}" class="flex-1 min-w-0 p-2 border border-emerald-300 rounded-lg bg-white font-mono text-emerald-900 bidi-ltr" onclick="this.select();">
                <button type="button" onclick="copyPortalLink()" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg whitespace-nowrap" id="copyPortalLinkBtn">
                    {{ t('نسخ الرابط') }}
                </button>
            </div>
            <div class="text-[11px] text-emerald-700">{{ t('تنبيه: فتح الرابط يستهلكه بعد تأكيد العرض؛ انسخه وأرسله للعميل مباشرة.') }}</div>
        </div>
        <script>
            function copyPortalLink() {
                var input = document.getElementById('portalLinkInput');
                var btn = document.getElementById('copyPortalLinkBtn');
                if (!input) return;
                input.select();
                input.setSelectionRange(0, 99999);
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(input.value).then(function () {
                        if (btn) btn.textContent = @json(t('تم النسخ'));
                    });
                } else {
                    document.execCommand('copy');
                    if (btn) btn.textContent = @json(t('تم النسخ'));
                }
            }
        </script>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('روابط البوابة') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3 text-start">{{ t('العميل') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('ينتهي') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($tokens as $token)
                        <tr>
                            <td class="py-2 px-3 font-bold">{{ $customerMap[$token->customer_id]->name ?? ('#' . $token->customer_id) }}</td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ $token->expires_at }}</span></td>
                            <td class="py-2 px-3">
                                @if($token->used_at)
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-700">{{ t('مستخدم') }}</span>
                                @elseif(\Carbon\Carbon::parse($token->expires_at)->isPast())
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700">{{ t('منتهي الصلاحية') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700">{{ t('فعّال') }}</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="py-6 text-center text-gray-400">{{ t('لا توجد روابط مصدرة') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('إصدار رابط للعميل') }}</h3>
            <form action="{{ route('erp.customer_portal.tokens.store') }}" method="POST" class="space-y-2">
                @csrf
                <label class="block font-bold text-gray-700">{{ t('العميل') }}</label>
                <select name="customer_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" {{ (string) old('customer_id') === (string) $customer->id ? 'selected' : '' }}>{{ $customer->name }}</option>
                    @endforeach
                </select>
                <label class="block font-bold text-gray-700">{{ t('مدة الصلاحية (ساعة)') }}</label>
                <input type="number" name="ttl_hours" value="{{ old('ttl_hours', 48) }}" min="1" max="720" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إصدار الرابط') }}</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold text-sm text-[#1F2E4A]">{{ t('سجل توثيق الإرسال (يدوي)') }}</span>
                <span class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded font-semibold">{{ t('توثيق فقط — لا يرسل بريد أو واتساب تلقائياً') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3 text-start">{{ t('القناة') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('إلى') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('المستند') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($deliveries as $delivery)
                        <tr>
                            <td class="py-2 px-3">{{ $delivery->channel === 'email' ? t('بريد إلكتروني') : ($delivery->channel === 'whatsapp' ? t('واتساب') : $delivery->channel) }}</td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ $delivery->to_address }}</span></td>
                            <td class="py-2 px-3">{{ $docTypeLabels[$delivery->document_type] ?? $delivery->document_type }} <span class="font-mono">#{{ $delivery->document_id }}</span></td>
                            <td class="py-2 px-3">{{ $deliveryStatuses[$delivery->status] ?? $delivery->status }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-400">{{ t('لا توجد عمليات توثيق إرسال') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('توثيق إرسال مستند') }}</h3>
            <form action="{{ route('erp.customer_portal.deliveries.store') }}" method="POST" class="space-y-2">
                @csrf
                <label class="block font-bold text-gray-700">{{ t('القناة') }}</label>
                <select name="channel" class="w-full p-2 border rounded-lg bg-gray-50">
                    <option value="email" {{ old('channel') === 'email' ? 'selected' : '' }}>{{ t('بريد إلكتروني') }}</option>
                    <option value="whatsapp" {{ old('channel') === 'whatsapp' ? 'selected' : '' }}>{{ t('واتساب') }}</option>
                </select>
                <label class="block font-bold text-gray-700">{{ t('العنوان / رقم الهاتف') }}</label>
                <input type="text" name="to_address" value="{{ old('to_address') }}" required placeholder="{{ t('العنوان') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <label class="block font-bold text-gray-700">{{ t('نوع المستند') }}</label>
                <select name="document_type" class="w-full p-2 border rounded-lg bg-gray-50">
                    <option value="invoice" {{ old('document_type', 'invoice') === 'invoice' ? 'selected' : '' }}>{{ t('فاتورة') }}</option>
                    <option value="statement" {{ old('document_type') === 'statement' ? 'selected' : '' }}>{{ t('كشف حساب') }}</option>
                    <option value="quotation" {{ old('document_type') === 'quotation' ? 'selected' : '' }}>{{ t('عرض سعر') }}</option>
                    <option value="receipt" {{ old('document_type') === 'receipt' ? 'selected' : '' }}>{{ t('سند قبض') }}</option>
                </select>
                <label class="block font-bold text-gray-700">{{ t('رقم المستند') }}</label>
                <input type="number" name="document_id" value="{{ old('document_id') }}" required placeholder="{{ t('رقم المستند') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ التوثيق') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
