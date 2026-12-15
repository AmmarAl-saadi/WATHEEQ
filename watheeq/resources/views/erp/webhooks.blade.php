@extends('layouts.app')

@section('title', 'الويبهوك الموقّع (Webhooks) | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
        <div class="flex items-center gap-2">
            <a href="{{ route('erp.settings.preferences') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('خصائص البرنامج') }}</a>
            <span class="text-xs text-gray-400">/</span>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('التكاملات الصادرة') }}</span>
        </div>
        <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('الويبهوك الموقّع (Signed Webhooks)') }}</h1>
        <p class="text-xs text-gray-500">
            {{ t('كل إرسال يحمل الترويسة') }} <code class="font-mono bg-gray-100 px-1 rounded">X-Watheeq-Signature: t=&lt;unix&gt;,v1=&lt;hmac&gt;</code>
            {{ t('حيث HMAC-SHA256 على') }} <code class="font-mono bg-gray-100 px-1 rounded">&lt;t&gt;.&lt;body&gt;</code> {{ t('بمفتاح السر. نافذة القبول ±') }}{{ 300 }} {{ t('ثانية.') }}
        </p>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold p-3 rounded-xl">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold p-3 rounded-xl">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold p-3 rounded-xl">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 space-y-3">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="bg-[#1F2E4A] text-white px-4 py-3 font-black text-sm">{{ t('نقاط الاستقبال') }}</div>
                <table class="w-full text-right text-xs">
                    <thead class="bg-gray-50 text-gray-500">
                        <tr>
                            <th class="py-2 px-3">{{ t('الاسم') }}</th>
                            <th class="py-2 px-3">{{ t('الرابط') }}</th>
                            <th class="py-2 px-3">{{ t('الأحداث') }}</th>
                            <th class="py-2 px-3">{{ t('الحالة') }}</th>
                            <th class="py-2 px-3">{{ t('إجراء') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($endpoints as $endpoint)
                        <tr>
                            <td class="py-2.5 px-3 font-bold">{{ $endpoint->name }}</td>
                            <td class="py-2.5 px-3 font-mono text-[10px] text-gray-600 break-all max-w-[220px]">{{ $endpoint->url }}</td>
                            <td class="py-2.5 px-3 text-[10px] text-gray-600">
                                @php $evts = json_decode((string) $endpoint->events, true) ?: []; @endphp
                                {{ $evts === [] ? t('كل الأحداث') : count($evts) . t(' حدث') }}
                            </td>
                            <td class="py-2.5 px-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $endpoint->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-500' }}">
                                    {{ $endpoint->is_active ? t('نشط') : t('موقوف') }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3">
                                <div class="flex gap-1">
                                    <form method="POST" action="{{ route('erp.webhooks.test', $endpoint->id) }}">
                                        @csrf
                                        <button class="px-2 py-1 rounded bg-[#1F2E4A] text-white text-[10px] font-bold">{{ t('اختبار') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('erp.webhooks.toggle', $endpoint->id) }}">
                                        @csrf
                                        <button class="px-2 py-1 rounded bg-gray-200 text-gray-700 text-[10px] font-bold">{{ $endpoint->is_active ? t('إيقاف') : t('تنشيط') }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد نقاط ويبهوك مسجلة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="bg-[#343A40] text-white px-4 py-3 font-black text-sm">{{ t('آخر عمليات التسليم') }}</div>
                <table class="w-full text-right text-xs">
                    <thead class="bg-gray-50 text-gray-500">
                        <tr>
                            <th class="py-2 px-3">{{ t('الحدث') }}</th>
                            <th class="py-2 px-3">{{ t('النقطة') }}</th>
                            <th class="py-2 px-3">{{ t('المحاولات') }}</th>
                            <th class="py-2 px-3">{{ t('الاستجابة') }}</th>
                            <th class="py-2 px-3">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($deliveries as $delivery)
                        <tr>
                            <td class="py-2.5 px-3 font-mono text-[10px]">{{ $delivery->event }}</td>
                            <td class="py-2.5 px-3">{{ $delivery->endpoint_name ?? '—' }}</td>
                            <td class="py-2.5 px-3">{{ $delivery->attempts }}</td>
                            <td class="py-2.5 px-3 font-mono">{{ $delivery->response_code ?? '—' }}</td>
                            <td class="py-2.5 px-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold
                                    {{ $delivery->status === 'delivered' ? 'bg-emerald-100 text-emerald-800' : ($delivery->status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                    {{ $delivery->status === 'delivered' ? t('تم التسليم') : ($delivery->status === 'failed' ? t('فشل') : t('بالانتظار')) }}
                                </span>
                                @if($delivery->error)
                                    <div class="text-[10px] text-gray-400 mt-0.5 max-w-[240px] truncate" title="{{ $delivery->error }}">{{ $delivery->error }}</div>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد عمليات تسليم بعد.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm h-fit">
            <h2 class="text-sm font-black text-[#1F2E4A] mb-3">{{ t('إضافة نقطة ويبهوك') }}</h2>
            <form method="POST" action="{{ route('erp.webhooks.store') }}" class="space-y-2">
                @csrf
                <input name="name" required placeholder="{{ t('اسم النقطة (مثال: نظام المحاسبة)') }}" class="w-full text-xs p-2 border rounded-lg">
                <input name="url" required type="url" placeholder="https://example.com/hooks/watheeq" class="w-full text-xs p-2 border rounded-lg" dir="ltr">
                <input name="secret" required minlength="24" placeholder="{{ t('سر التوقيع (24 حرفاً على الأقل)') }}" class="w-full text-xs p-2 border rounded-lg" dir="ltr">
                <div class="border rounded-lg p-2 max-h-40 overflow-y-auto space-y-1">
                    <div class="text-[10px] font-bold text-gray-500 mb-1">{{ t('الأحداث المشتركة (اتركها فارغة للكل)') }}</div>
                    @foreach($events as $key => $label)
                        <label class="flex items-center gap-2 text-[11px] text-gray-700">
                            <input type="checkbox" name="events[]" value="{{ $key }}" class="rounded">
                            <span>{{ t($label) }} <code class="text-[9px] text-gray-400 font-mono">{{ $key }}</code></span>
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('حفظ النقطة') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
