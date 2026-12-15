@extends('layouts.app')

@section('title', t('الاستحقاقات والمصروفات المقدمة | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('جداول الاستحقاق والمصروفات المقدمة') }}</h2>
            <p class="text-xs text-gray-500">{{ t('توزيع المبلغ على الفترات بدقة ثلاثة أرقام عشرية، مع عكس الاستحقاقات تلقائياً') }}</p>
        </div>
        <form action="{{ route('erp.amortisation.post') }}" method="POST" class="flex items-end gap-2">
            @csrf
            <div>
                <label class="block text-[11px] font-semibold mb-1">{{ t('تاريخ الترحيل') }}</label>
                <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="p-2 border rounded-lg bg-gray-50 text-xs font-mono">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('ترحيل المستحق') }}</button>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('الجداول') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('الاسم') }}</th>
                            <th class="py-2 px-3">{{ t('الإجمالي') }}</th>
                            <th class="py-2 px-3">{{ t('الفترات') }}</th>
                            <th class="py-2 px-3">{{ t('من - إلى') }}</th>
                            <th class="py-2 px-3">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($schedules as $s)
                        <tr class="{{ $s->id == $selectedId ? 'bg-blue-50/60' : '' }}">
                            <td class="py-2 px-3 font-bold">
                                <a href="{{ route('erp.amortisation', ['schedule' => $s->id]) }}" class="hover:underline">{{ $s->name }}</a>
                            </td>
                            <td class="py-2 px-3 font-mono">{{ number_format($s->total_amount, 3) }}</td>
                            <td class="py-2 px-3">{{ $s->periods }}</td>
                            <td class="py-2 px-3 font-mono">{{ $s->start_date }} → {{ $s->end_date }}</td>
                            <td class="py-2 px-3">{{ $s->status }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد جداول استحقاق') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-3">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('جدول جديد') }}</h3>
            <form action="{{ route('erp.amortisation.store') }}" method="POST" class="space-y-2 text-xs">
                @csrf
                <input type="text" name="name" required placeholder="{{ t('اسم الجدول') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <div class="grid grid-cols-2 gap-2">
                    <select name="account_id" required class="p-2 border rounded-lg bg-gray-50">
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">[{{ $acc->code }}] {{ $acc->name }}</option>
                        @endforeach
                    </select>
                    <select name="offset_account_id" required class="p-2 border rounded-lg bg-gray-50">
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">[{{ $acc->code }}] {{ $acc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="number" step="0.001" name="total_amount" required placeholder="{{ t('المبلغ الإجمالي') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <div class="grid grid-cols-2 gap-2">
                    <input type="date" name="start_date" required value="{{ date('Y-m-01') }}" class="p-2 border rounded-lg bg-gray-50 font-mono">
                    <input type="date" name="end_date" required value="{{ date('Y-12-31') }}" class="p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="number" name="periods" required min="1" max="120" value="12" class="p-2 border rounded-lg bg-gray-50 font-mono">
                    <select name="method" class="p-2 border rounded-lg bg-gray-50">
                        <option value="straight_line">{{ t('قسط ثابت') }}</option>
                        <option value="daily_prorated">{{ t('تناسب أيام') }}</option>
                    </select>
                </div>
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إنشاء الجدول') }}</button>
            </form>
        </div>
    </div>

    @if($selectedId)
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 flex justify-between items-center">
            <span class="font-bold text-sm text-[#1F2E4A]">{{ t('أقساط الجدول المحدد') }}</span>
            <form action="{{ route('erp.amortisation.terminate', $selectedId) }}" method="POST" class="flex items-end gap-2">
                @csrf
                <input type="date" name="date" required value="{{ date('Y-m-d') }}" class="p-1.5 border rounded text-[11px] font-mono">
                <input type="text" name="reason" required placeholder="{{ t('سبب الإنهاء') }}" class="p-1.5 border rounded text-[11px]">
                <button type="submit" class="px-3 py-1.5 bg-rose-600 text-white text-[11px] font-bold rounded">{{ t('إنهاء مبكر') }}</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('الفترة') }}</th>
                        <th class="py-2 px-3">{{ t('تاريخ الترحيل') }}</th>
                        <th class="py-2 px-3">{{ t('المبلغ') }}</th>
                        <th class="py-2 px-3">{{ t('الحالة') }}</th>
                        <th class="py-2 px-3">{{ t('القيد') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($rows as $row)
                    <tr>
                        <td class="py-2 px-3 font-mono">{{ $row->period_key }}</td>
                        <td class="py-2 px-3 font-mono">{{ $row->post_date }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row->amount, 3) }}</td>
                        <td class="py-2 px-3">{{ $row->status }}</td>
                        <td class="py-2 px-3 font-mono">{{ $row->journal_entry_id ?? '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection
