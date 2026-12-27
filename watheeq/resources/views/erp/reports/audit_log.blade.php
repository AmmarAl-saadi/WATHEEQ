@extends('layouts.app')

@section('title', t('سجل التدقيق وأرشيف الحركات | وثيق ERP'))

@section('content')
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('سجل التدقيق المحاسبي وأرشيف الحركات'),
    ])
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير المالية') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">SHA-256 Chain</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('سجل التدقيق المحاسبي وأرشيف الحركات (Immutable Audit Trail)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('تتبع كامل وموثّق لكل عملية إنشاء أو ترحيل أو عكس قيد مع اسم المستخدم والوقت وعنوان IP') }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2 flex-wrap">
            <input type="text" name="q" value="{{ $q }}" placeholder="{{ t('بحث بالمستخدم أو الرقم أو السبب...') }}" class="p-2 border rounded-lg text-xs w-52">
            <select name="action" class="p-2 border rounded-lg text-xs font-bold">
                <option value="">{{ t('جميع العمليات') }}</option>
                @foreach($actions as $act)
                    <option value="{{ $act }}" {{ $action === $act ? 'selected' : '' }}>{{ $act }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('تصفية') }}</button>
            <button type="button" onclick="window.print()" class="px-4 py-2 bg-emerald-600 text-white font-bold rounded-lg">{{ t('طباعة') }}</button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-start text-xs border-collapse">
            <thead class="bg-[#1F2E4A] text-white font-bold">
                <tr>
                    <th class="p-2.5">#</th>
                    <th class="p-2.5">{{ t('التاريخ والوقت') }}</th>
                    <th class="p-2.5">{{ t('المستخدم') }}</th>
                    <th class="p-2.5">{{ t('العملية') }}</th>
                    <th class="p-2.5">{{ t('السجل / المستند') }}</th>
                    <th class="p-2.5">{{ t('التفاصيل / السبب') }}</th>
                    <th class="p-2.5 text-center">IP</th>
                    <th class="p-2.5 text-center">SHA-256</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($logs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="p-2 font-mono text-gray-400">{{ $log->id }}</td>
                        <td class="p-2 font-mono text-slate-600 whitespace-nowrap"><span class="bidi-ltr">{{ $log->created_at }}</span></td>
                        <td class="p-2 font-bold text-gray-900">{{ $log->user_name ?? 'System' }}</td>
                        <td class="p-2"><span class="px-2 py-0.5 rounded bg-blue-50 text-[#1F2E4A] font-mono font-bold text-[10px]">{{ $log->action }}</span></td>
                        <td class="p-2 font-mono text-gray-700">{{ $log->auditable_type }} #{{ $log->auditable_id }}</td>
                        @php
                            $rawDetail = (string) ($log->reason ?: $log->after_json);
                            $cleanDetail = preg_replace_callback('/\b(\d+\.\d{4,})\b/', static function ($m) {
                                return number_format((float) $m[1], 3, '.', '');
                            }, $rawDetail);
                        @endphp
                        <td class="p-2 text-gray-600 max-w-xs truncate" title="{{ $cleanDetail }}">{{ $cleanDetail }}</td>
                        <td class="p-2 font-mono text-center text-slate-600"><span class="bidi-ltr">{{ $log->ip ?? '—' }}</span></td>
                        <td class="p-2 font-mono text-center text-[10px] text-emerald-700" title="{{ $log->row_hash ?? '' }}">{{ $log->row_hash ? substr($log->row_hash, 0, 10) . '…' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-6 text-center text-gray-400">{{ t('لا توجد سجلات تدقيق مطابقة للبحث.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
