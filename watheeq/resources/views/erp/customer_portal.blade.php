@extends('layouts.app')

@section('title', t('بوابة العميل والمراسلات | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $customerMap = $customers->keyBy('id');
@endphp
<div class="space-y-6" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('بوابة العميل والمراسلات') }}</h2>
        <p class="text-xs text-gray-500">{{ t('روابط موقّعة صالحة لمرة واحدة، وسجل إرسال المستندات إلى العملاء') }}</p>
    </div>

    @if(session('portal_link'))
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 text-xs break-all">
            <span class="font-bold text-emerald-800">{{ t('رابط البوابة:') }}</span>
            <a href="{{ session('portal_link') }}" class="font-mono text-emerald-900 underline">{{ session('portal_link') }}</a>
        </div>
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
                            <th class="py-2 px-3 text-start">{{ t('مستخدم') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($tokens as $token)
                        <tr>
                            <td class="py-2 px-3 font-bold">{{ $customerMap[$token->customer_id]->name ?? ('#' . $token->customer_id) }}</td>
                            <td class="py-2 px-3 font-mono">{{ $token->expires_at }}</td>
                            <td class="py-2 px-3">{{ $token->used_at ? t('نعم') : t('لا') }}</td>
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
                <select name="customer_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}">{{ $customer->name }}</option>
                    @endforeach
                </select>
                <input type="number" name="ttl_hours" value="48" min="1" max="720" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إصدار الرابط') }}</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('سجل إرسال المستندات') }}</div>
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
                            <td class="py-2 px-3 font-mono">{{ $delivery->to_address }}</td>
                            <td class="py-2 px-3">{{ $delivery->document_type }}#{{ $delivery->document_id }}</td>
                            <td class="py-2 px-3">{{ $delivery->status }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-400">{{ t('لا توجد عمليات إرسال') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('تسجيل إرسال مستند') }}</h3>
            <form action="{{ route('erp.customer_portal.deliveries.store') }}" method="POST" class="space-y-2">
                @csrf
                <select name="channel" class="w-full p-2 border rounded-lg bg-gray-50">
                    <option value="email">{{ t('بريد إلكتروني') }}</option>
                    <option value="whatsapp">{{ t('واتساب') }}</option>
                </select>
                <input type="text" name="to_address" required placeholder="{{ t('العنوان') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <input type="text" name="document_type" required value="invoice" class="w-full p-2 border rounded-lg bg-gray-50">
                <input type="number" name="document_id" required placeholder="{{ t('رقم المستند') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('تسجيل الإرسال') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
