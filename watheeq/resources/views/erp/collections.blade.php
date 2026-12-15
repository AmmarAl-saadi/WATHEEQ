@extends('layouts.app')

@section('title', t('التحصيل والتنبيهات | وثيق ERP'))

@section('content')
@php
    $caseLabels = ['open' => t('مفتوح'), 'promised' => t('موعود'), 'broken' => t('منقضٍ'), 'resolved' => t('مغلق')];
    $issueLabels = ['issued' => t('صادر')];
@endphp
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('التحصيل والتنبيهات (Collections)') }}</h2>
            <p class="text-xs text-gray-500">{{ t('مطالبات بملاك ووعود سداد، ومستويات تنبيه شهرية') }}</p>
        </div>
        <form action="{{ route('erp.collections.refresh') }}" method="POST">
            @csrf
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('تحديث المطالبات') }}</button>
        </form>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('أداء المحصّلين') }}</div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('المحصّل') }}</th>
                        <th class="py-2 px-3">{{ t('الملفات') }}</th>
                        <th class="py-2 px-3">{{ t('المتأخر') }}</th>
                        <th class="py-2 px-3">{{ t('وعود قائمة') }}</th>
                        <th class="py-2 px-3">{{ t('وعود منقضية') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($summary as $row)
                    <tr>
                        <td class="py-2 px-3 font-bold">{{ $row->owner_name ?? t('غير مسند') }}</td>
                        <td class="py-2 px-3 font-mono">{{ $row->cases }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row->overdue, 3) }}</td>
                        <td class="py-2 px-3 font-mono">{{ $row->promised }}</td>
                        <td class="py-2 px-3 font-mono {{ $row->broken > 0 ? 'text-rose-700 font-bold' : '' }}">{{ $row->broken }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد ملفات تحصيل') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('ملفات التحصيل') }}</div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('العميل') }}</th>
                        <th class="py-2 px-3">{{ t('المتأخر') }}</th>
                        <th class="py-2 px-3">{{ t('أقدم استحقاق') }}</th>
                        <th class="py-2 px-3">{{ t('الحالة') }}</th>
                        <th class="py-2 px-3">{{ t('الوعد') }}</th>
                        <th class="py-2 px-3">{{ t('المسؤول') }}</th>
                        <th class="py-2 px-3">{{ t('إسناد') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($cases as $case)
                    <tr>
                        <td class="py-2 px-3 font-bold">{{ $case->customer_name }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($case->total_overdue, 3) }}</td>
                        <td class="py-2 px-3 font-mono">{{ $case->oldest_due_date }}</td>
                        <td class="py-2 px-3">
                            <span class="px-2 py-0.5 rounded text-[11px] font-bold
                                {{ $case->status === 'broken' ? 'bg-rose-100 text-rose-800' : ($case->status === 'promised' ? 'bg-amber-100 text-amber-800' : ($case->status === 'resolved' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-700')) }}">
                                {{ $caseLabels[$case->status] ?? $case->status }}
                            </span>
                        </td>
                        <td class="py-2 px-3 font-mono">{{ $case->promise_date ? $case->promise_date . ' · ' . number_format((float) $case->promise_amount, 3) : '—' }}</td>
                        <td class="py-2 px-3">{{ $case->owner_name ?? '—' }}</td>
                        <td class="py-2 px-3">
                            <form action="{{ route('erp.collections.assign') }}" method="POST" class="flex gap-1">
                                @csrf
                                <input type="hidden" name="customer_id" value="{{ $case->customer_id }}">
                                <select name="owner_id" class="p-1 border rounded text-[11px] bg-gray-50">
                                    <option value="">{{ t('بدون') }}</option>
                                    @foreach($users as $user)
                                        <option value="{{ $user->id }}" @selected($case->owner_id == $user->id)>{{ $user->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="px-2 py-1 bg-gray-800 text-white text-[11px] font-bold rounded">{{ t('حفظ') }}</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="py-6 text-center text-gray-400">{{ t('لا توجد ملفات تحصيل') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <h3 class="font-bold text-sm text-[#1F2E4A] mb-3">{{ t('تسجيل إجراء أو وعد سداد') }}</h3>
            <form action="{{ route('erp.collections.actions.store') }}" method="POST" class="space-y-2 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold mb-1">{{ t('ملف التحصيل') }}</label>
                    <select name="case_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                        @foreach($cases as $case)
                            <option value="{{ $case->id }}">{{ $case->customer_name }} · {{ number_format($case->total_overdue, 3) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-semibold mb-1">{{ t('نوع الإجراء') }}</label>
                        <select name="kind" class="w-full p-2 border rounded-lg bg-gray-50">
                            <option value="call">{{ t('اتصال') }}</option>
                            <option value="email">{{ t('بريد') }}</option>
                            <option value="visit">{{ t('زيارة') }}</option>
                            <option value="note">{{ t('ملاحظة') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">{{ t('النتيجة') }}</label>
                        <input type="text" name="outcome" maxlength="40" class="w-full p-2 border rounded-lg bg-gray-50">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-semibold mb-1">{{ t('تاريخ الوعد') }}</label>
                        <input type="date" name="promise_date" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">{{ t('مبلغ الوعد') }}</label>
                        <input type="number" step="0.001" name="promise_amount" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    </div>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('ملاحظة') }}</label>
                    <textarea name="note" rows="2" maxlength="1000" class="w-full p-2 border rounded-lg bg-gray-50"></textarea>
                </div>
                <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('تسجيل الإجراء') }}</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <h3 class="font-bold text-sm text-[#1F2E4A] mb-3">{{ t('مستويات التنبيه') }}</h3>
            <table class="w-full text-right text-xs mb-3">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="py-1.5 px-2">{{ t('المستوى') }}</th>
                        <th class="py-1.5 px-2">{{ t('أيام التأخر') }}</th>
                        <th class="py-1.5 px-2">{{ t('النص') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($levels as $level)
                    <tr>
                        <td class="py-1.5 px-2 font-mono">{{ $level->level }}</td>
                        <td class="py-1.5 px-2 font-mono">{{ $level->days_overdue }}</td>
                        <td class="py-1.5 px-2 text-gray-600">{{ app()->getLocale() === 'ar' ? $level->template_ar : $level->template_en }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            <form action="{{ route('erp.dunning.levels.store') }}" method="POST" class="flex flex-col sm:flex-row gap-2 items-end text-xs">
                @csrf
                <input type="number" name="level" min="1" max="20" required placeholder="{{ t('المستوى') }}" class="p-2 border rounded-lg bg-gray-50 w-20 font-mono">
                <input type="number" name="days_overdue" min="1" max="365" required placeholder="{{ t('أيام التأخر') }}" class="p-2 border rounded-lg bg-gray-50 w-28 font-mono">
                <input type="text" name="template_ar" required placeholder="{{ t('النص العربي') }}" class="flex-1 p-2 border rounded-lg bg-gray-50">
                <input type="text" name="template_en" required placeholder="{{ t('النص الإنجليزي') }}" class="flex-1 p-2 border rounded-lg bg-gray-50">
                <button type="submit" class="px-3 py-2 bg-gray-800 text-white font-bold rounded-lg">{{ t('حفظ') }}</button>
            </form>
            <form action="{{ route('erp.dunning.run') }}" method="POST" class="mt-3">
                @csrf
                <button type="submit" class="px-4 py-2 bg-emerald-700 text-white text-xs font-bold rounded-lg">{{ t('إصدار تنبيهات الشهر') }}</button>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('التنبيهات الصادرة') }}</div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('العميل') }}</th>
                        <th class="py-2 px-3">{{ t('المستوى') }}</th>
                        <th class="py-2 px-3">{{ t('الشهر') }}</th>
                        <th class="py-2 px-3">{{ t('المبلغ') }}</th>
                        <th class="py-2 px-3">{{ t('الحالة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($issues as $issue)
                    <tr>
                        <td class="py-2 px-3 font-bold">{{ $issue->customer_name }}</td>
                        <td class="py-2 px-3 font-mono">{{ $issue->level }} ({{ $issue->days_overdue }} {{ t('يوم') }})</td>
                        <td class="py-2 px-3 font-mono">{{ $issue->period_key }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($issue->amount, 3) }}</td>
                        <td class="py-2 px-3">{{ $issueLabels[$issue->status] ?? $issue->status }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد تنبيهات صادرة') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
