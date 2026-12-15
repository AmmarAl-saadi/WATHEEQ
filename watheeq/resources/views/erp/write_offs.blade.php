@extends('layouts.app')

@section('title', t('إعدام الديون المعدومة | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('إعدام الديون المعدومة (Write-offs)') }}</h2>
        <p class="text-xs text-gray-500">{{ t('فصل المهام: من ينشئ المسودة لا يعتمدها، والاعتماد يرحّل القيد المحاسبي') }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('سجل الإعدام') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3">{{ t('الرقم') }}</th>
                            <th class="py-2 px-3">{{ t('العميل') }}</th>
                            <th class="py-2 px-3">{{ t('السبب') }}</th>
                            <th class="py-2 px-3">{{ t('المبلغ') }}</th>
                            <th class="py-2 px-3">{{ t('الحالة') }}</th>
                            <th class="py-2 px-3">{{ t('إجراء') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($writeOffs as $wo)
                        <tr>
                            <td class="py-2 px-3 font-mono">#{{ $wo->id }}</td>
                            <td class="py-2 px-3 font-bold">{{ $wo->customer_id }}</td>
                            <td class="py-2 px-3">{{ $wo->reason_code }}</td>
                            <td class="py-2 px-3 font-mono">{{ number_format($wo->total, 3) }}</td>
                            <td class="py-2 px-3">{{ $wo->status }}</td>
                            <td class="py-2 px-3">
                                @if($wo->status === 'draft')
                                <form action="{{ route('erp.write_offs.approve', $wo->id) }}" method="POST" class="flex gap-1 items-center">
                                    @csrf
                                    <select name="bad_debt_account_id" required class="p-1 border rounded text-[10px]">
                                        @foreach($accounts as $acc)
                                            <option value="{{ $acc->id }}">[{{ $acc->code }}] {{ $acc->name }}</option>
                                        @endforeach
                                    </select>
                                    <select name="receivable_account_id" required class="p-1 border rounded text-[10px]">
                                        @foreach($accounts as $acc)
                                            <option value="{{ $acc->id }}">[{{ $acc->code }}] {{ $acc->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="px-2 py-1 bg-emerald-700 text-white rounded text-[10px] font-bold">{{ t('اعتماد') }}</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-400">{{ t('لا توجد عمليات إعدام') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('مسودة إعدام جديدة') }}</h3>
            <form action="{{ route('erp.write_offs.store') }}" method="POST" class="space-y-2">
                @csrf
                <select name="customer_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </select>
                <select name="invoice_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($invoices as $inv)
                        <option value="{{ $inv->id }}">{{ $inv->invoice_no ?? $inv->id }} — {{ number_format($inv->grand_total ?? 0, 3) }}</option>
                    @endforeach
                </select>
                <input type="number" step="0.001" name="amount" required placeholder="{{ t('المبلغ') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <input type="text" name="reason_code" required placeholder="{{ t('رمز السبب') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <textarea name="note" rows="2" placeholder="{{ t('ملاحظات') }}" class="w-full p-2 border rounded-lg bg-gray-50"></textarea>
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ المسودة') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
