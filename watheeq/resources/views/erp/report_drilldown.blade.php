@extends('layouts.app')

@section('title', t('تفصيل الانحراف | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('تفصيل الانحراف') }}</h2>
            <p class="text-xs text-gray-500">
                {{ t('الحساب') }}: {{ $account ? '[' . $account->code . '] ' . $account->name : '—' }}
                · {{ $from ?? '—' }} → {{ $to ?? '—' }}
            </p>
        </div>
        <a href="{{ route('erp.reports.budget_drilldown', ['account_id' => $account->id ?? 0, 'from' => $from, 'to' => $to, 'export' => 'csv']) }}"
           class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('تصدير CSV') }}</a>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('القيد') }}</th>
                        <th class="py-2 px-3">{{ t('التاريخ') }}</th>
                        <th class="py-2 px-3">{{ t('مدين') }}</th>
                        <th class="py-2 px-3">{{ t('دائن') }}</th>
                        <th class="py-2 px-3">{{ t('البيان') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $row)
                    <tr>
                        <td class="py-2 px-3 font-mono">{{ $row->entry_no }}</td>
                        <td class="py-2 px-3 font-mono">{{ $row->date }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row->debit, 3) }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row->credit, 3) }}</td>
                        <td class="py-2 px-3 text-gray-600">{{ $row->narration }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد قيود في هذه الفترة') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
