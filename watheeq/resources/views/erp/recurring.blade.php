@extends('layouts.app')

@section('title', t('القيود الدورية | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('القيود الدورية (Recurring Journals)') }}</h2>
            <p class="text-xs text-gray-500">{{ t('قوالب تُنشئ قيوداً مرة واحدة لكل فترة، مع تأجيل آمن عند إغلاق الفترة') }}</p>
        </div>
        <form action="{{ route('erp.recurring.run') }}" method="POST" class="flex items-end gap-2">
            @csrf
            <div>
                <label class="block text-[11px] font-semibold mb-1">{{ t('تاريخ التشغيل') }}</label>
                <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="p-2 border rounded-lg bg-gray-50 text-xs font-mono">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('تشغيل المستحق') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('القوالب') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('الاسم') }}</th>
                            <th class="py-2 px-3">{{ t('التكرار') }}</th>
                            <th class="py-2 px-3">{{ t('البداية') }}</th>
                            <th class="py-2 px-3">{{ t('الحالة') }}</th>
                            <th class="py-2 px-3">{{ t('إجراء') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($templates as $tpl)
                        <tr>
                            <td class="py-2 px-3 font-bold text-gray-800">{{ $tpl->name }}</td>
                            <td class="py-2 px-3">{{ $tpl->frequency }} × {{ $tpl->interval }}</td>
                            <td class="py-2 px-3 font-mono">{{ $tpl->start_date }}</td>
                            <td class="py-2 px-3">
                                @if($tpl->paused_at)
                                    <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">{{ t('موقوف') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">{{ t('نشط') }}</span>
                                @endif
                            </td>
                            <td class="py-2 px-3">
                                <form action="{{ route('erp.recurring.toggle', $tpl->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-2 py-1 rounded bg-gray-100 hover:bg-[#1F2E4A] hover:text-white text-[11px] font-bold">
                                        {{ $tpl->paused_at ? t('استئناف') : t('إيقاف') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد قوالب بعد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('قالب جديد') }}</h3>
            <form action="{{ route('erp.recurring.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-2 text-xs">
                    <div class="col-span-2">
                        <label class="block font-semibold mb-1">{{ t('اسم القالب') }}</label>
                        <input type="text" name="name" required class="w-full p-2 border rounded-lg bg-gray-50">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">{{ t('التكرار') }}</label>
                        <select name="frequency" class="w-full p-2 border rounded-lg bg-gray-50">
                            <option value="monthly">{{ t('شهري') }}</option>
                            <option value="quarterly">{{ t('ربع سنوي') }}</option>
                            <option value="annual">{{ t('سنوي') }}</option>
                            <option value="weekly">{{ t('أسبوعي') }}</option>
                            <option value="daily">{{ t('يومي') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">{{ t('كل كم فترة') }}</label>
                        <input type="number" name="interval" value="1" min="1" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">{{ t('تاريخ البداية') }}</label>
                        <input type="date" name="start_date" required value="{{ date('Y-m-01') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">{{ t('تاريخ النهاية') }}</label>
                        <input type="date" name="end_date" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    </div>
                    <div class="col-span-2">
                        <label class="block font-semibold mb-1">{{ t('قاعدة اليوم') }}</label>
                        <select name="day_rule" class="w-full p-2 border rounded-lg bg-gray-50">
                            <option value="day_of_month">{{ t('يوم الشهر') }}</option>
                            <option value="last_day">{{ t('آخر يوم في الشهر') }}</option>
                            <option value="last_working_day">{{ t('آخر يوم عمل') }}</option>
                        </select>
                    </div>
                </div>

                <div class="border rounded-lg p-2 space-y-2 bg-gray-50/60">
                    <div class="text-[11px] font-bold text-[#1F2E4A]">{{ t('أطراف القيد') }}</div>
                    @foreach([0, 1] as $i)
                    <div class="grid grid-cols-12 gap-1 items-center">
                        <select name="lines[{{ $i }}][account_id]" required class="col-span-6 p-1.5 border rounded text-[11px]">
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">[{{ $acc->code }}] {{ $acc->name }}</option>
                            @endforeach
                        </select>
                        <select name="lines[{{ $i }}][side]" class="col-span-3 p-1.5 border rounded text-[11px]">
                            <option value="debit">{{ t('مدين') }}</option>
                            <option value="credit" {{ $i === 1 ? 'selected' : '' }}>{{ t('دائن') }}</option>
                        </select>
                        <input type="number" step="0.001" name="lines[{{ $i }}][amount]" required value="0.000" class="col-span-3 p-1.5 border rounded text-[11px] font-mono text-center">
                    </div>
                    @endforeach
                </div>

                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('حفظ القالب') }}</button>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('آخر عمليات التشغيل') }}</div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('القالب') }}</th>
                        <th class="py-2 px-3">{{ t('الفترة') }}</th>
                        <th class="py-2 px-3">{{ t('الحالة') }}</th>
                        <th class="py-2 px-3">{{ t('القيد') }}</th>
                        <th class="py-2 px-3">{{ t('ملاحظة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($runs as $run)
                    <tr>
                        <td class="py-2 px-3 font-bold">{{ $run->template_name }}</td>
                        <td class="py-2 px-3 font-mono">{{ $run->period_key }}</td>
                        <td class="py-2 px-3">{{ $run->status }}</td>
                        <td class="py-2 px-3 font-mono">{{ $run->journal_entry_id ?? '—' }}</td>
                        <td class="py-2 px-3 text-gray-500">{{ $run->note }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لم يتم تشغيل أي قالب بعد') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
