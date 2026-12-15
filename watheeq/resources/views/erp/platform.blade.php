@extends('layouts.app')

@section('title', t('منصة التكامل والأدلة | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('منصة التكامل والأدلة (Platform)') }}</h2>
        <p class="text-xs text-gray-500">{{ t('رموز الواجهة البرمجية، تمارين الاستعادة، قياس الأداء، وسجل الوثائق والبوابات') }}</p>
    </div>

    @if(session('plain_token'))
    <div class="bg-amber-50 border border-amber-300 rounded-xl p-4">
        <p class="text-xs font-bold text-amber-900 mb-1">{{ t('رمز الواجهة البرمجية (يظهر مرة واحدة فقط)') }}</p>
        <code class="block bg-white border border-amber-200 rounded p-2 text-xs font-mono break-all">{{ session('plain_token') }}</code>
    </div>
    @endif

    @if(session('drill_output'))
    <div class="bg-gray-900 text-gray-100 rounded-xl p-4 text-xs font-mono whitespace-pre-line">{{ session('drill_output') }}</div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-[11px] text-gray-500">{{ t('النقاط البرمجية') }}</p>
            <p class="text-2xl font-bold text-[#1F2E4A] font-mono">{{ number_format($score['code_points'], 3) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-[11px] text-gray-500">{{ t('نقاط البوابات') }}</p>
            <p class="text-2xl font-bold text-[#1F2E4A] font-mono">{{ number_format($score['gate_points'], 3) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-[11px] text-gray-500">{{ t('الوثائق الموجودة') }}</p>
            <p class="text-2xl font-bold text-[#1F2E4A] font-mono">{{ $score['documents'] }} / 13</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <p class="text-[11px] text-gray-500">{{ t('البوابات الموقّعة') }}</p>
            <p class="text-2xl font-bold text-rose-700 font-mono">{{ $score['signed_gates'] }} / 10</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <h3 class="font-bold text-sm text-[#1F2E4A] mb-3">{{ t('رموز الواجهة البرمجية') }}</h3>
            <table class="w-full text-right text-xs mb-3">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="py-1.5 px-2">{{ t('الاسم') }}</th>
                        <th class="py-1.5 px-2">{{ t('آخر استخدام') }}</th>
                        <th class="py-1.5 px-2">{{ t('الحالة') }}</th>
                        <th class="py-1.5 px-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($tokens as $token)
                    <tr>
                        <td class="py-1.5 px-2 font-bold">{{ $token->name }}</td>
                        <td class="py-1.5 px-2 font-mono">{{ $token->last_used_at ?? '—' }}</td>
                        <td class="py-1.5 px-2">{{ $token->revoked_at ? t('ملغى') : t('نشط') }}</td>
                        <td class="py-1.5 px-2">
                            @unless($token->revoked_at)
                            <form action="{{ route('erp.platform.tokens.revoke', $token->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="px-2 py-1 bg-rose-700 text-white text-[11px] font-bold rounded">{{ t('إلغاء') }}</button>
                            </form>
                            @endunless
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد رموز') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <form action="{{ route('erp.platform.tokens.store') }}" method="POST" class="space-y-2 text-xs">
                @csrf
                <input type="text" name="name" required placeholder="{{ t('اسم الرمز') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <div class="flex gap-4">
                    <label class="flex items-center gap-1"><input type="checkbox" name="abilities[]" value="read" checked> {{ t('قراءة') }}</label>
                    <label class="flex items-center gap-1"><input type="checkbox" name="abilities[]" value="write" checked> {{ t('كتابة') }}</label>
                </div>
                <input type="number" name="ttl_days" min="1" max="365" placeholder="{{ t('صلاحية بالأيام (اختياري)') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إصدار رمز') }}</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <div class="flex justify-between items-center mb-3">
                <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('تمارين النسخ والاستعادة') }}</h3>
                <form action="{{ route('erp.platform.drill') }}" method="POST">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 bg-emerald-700 text-white text-[11px] font-bold rounded">{{ t('تنفيذ تمرين') }}</button>
                </form>
            </div>
            <table class="w-full text-right text-xs">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="py-1.5 px-2">{{ t('التاريخ') }}</th>
                        <th class="py-1.5 px-2">{{ t('الجداول') }}</th>
                        <th class="py-1.5 px-2">{{ t('الصفوف') }}</th>
                        <th class="py-1.5 px-2">{{ t('زمن الاستعادة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($drills as $drill)
                    <tr>
                        <td class="py-1.5 px-2 font-mono">{{ $drill->performed_at }}</td>
                        <td class="py-1.5 px-2 font-mono">{{ $drill->tables_checked }}</td>
                        <td class="py-1.5 px-2 font-mono">{{ $drill->rows_checked }}</td>
                        <td class="py-1.5 px-2 font-mono">{{ number_format($drill->rto_seconds, 3) }}s</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لم يُنفّذ تمرين بعد') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <div class="flex justify-between items-center mb-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('قياس الأداء') }}</h3>
            <form action="{{ route('erp.platform.performance') }}" method="POST">
                @csrf
                <button type="submit" class="px-3 py-1.5 bg-[#1F2E4A] text-white text-[11px] font-bold rounded">{{ t('تشغيل القياس') }}</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('المسار') }}</th>
                        <th class="py-2 px-3">{{ t('الزمن (مللي ثانية)') }}</th>
                        <th class="py-2 px-3">{{ t('عدد الاستعلامات') }}</th>
                        <th class="py-2 px-3">{{ t('داخل الميزانية') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($samples as $sample)
                    <tr>
                        <td class="py-2 px-3 font-mono">{{ $sample->probe }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($sample->ms, 3) }}</td>
                        <td class="py-2 px-3 font-mono">{{ $sample->query_count }}</td>
                        <td class="py-2 px-3 font-bold {{ $sample->within_budget ? 'text-emerald-700' : 'text-rose-700' }}">{{ $sample->within_budget ? t('نعم') : t('لا') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-4 text-center text-gray-400">{{ t('لا توجد قياسات بعد') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('وثائق النظام') }}</div>
            <table class="w-full text-right text-xs">
                <tbody class="divide-y divide-gray-100">
                    @foreach($documents as $key => $doc)
                    <tr>
                        <td class="py-2 px-3">{{ $doc['title'] }}</td>
                        <td class="py-2 px-3 font-mono text-gray-500">{{ $doc['file'] }}</td>
                        <td class="py-2 px-3 font-bold {{ in_array($key, $missing, true) ? 'text-rose-700' : 'text-emerald-700' }}">
                            {{ in_array($key, $missing, true) ? t('مفقود') : t('موجود') }}
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('اعتمادات التشغيل') }}</div>
            <table class="w-full text-right text-xs">
                <tbody class="divide-y divide-gray-100">
                    @foreach($gates as $gate => $signed)
                    <tr>
                        <td class="py-2 px-3 font-mono">{{ $gate }}</td>
                        <td class="py-2 px-3 font-bold {{ $signed ? 'text-emerald-700' : 'text-rose-700' }}">{{ $signed ? t('موقّع') : t('غير موقّع') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
