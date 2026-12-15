@extends('layouts.app')

@section('title', t('الموازنات التقديرية | وثيق ERP'))

@section('content')
<div class="space-y-6">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('الموازنات التقديرية (Budgets)') }}</h2>
            <p class="text-xs text-gray-500">{{ t('الموازنة مقابل الفعلي مقابل الالتزامات، مع حجب صارم عند تجاوز الحد') }}</p>
        </div>
        <form action="{{ route('erp.budgets.store') }}" method="POST" class="flex items-end gap-2">
            @csrf
            <input type="text" name="name" required placeholder="{{ t('اسم الموازنة') }}" class="p-2 border rounded-lg bg-gray-50 text-xs">
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">{{ t('إنشاء') }}</button>
        </form>
    </div>

    <div class="flex gap-2 flex-wrap">
        @foreach($budgets as $b)
            <a href="{{ route('erp.budgets', ['budget' => $b->id]) }}"
               class="px-3 py-1.5 rounded-lg text-xs font-bold border {{ $b->id == $selectedId ? 'bg-[#1F2E4A] text-white border-[#1F2E4A]' : 'bg-white text-gray-700 border-gray-200' }}">
                {{ $b->name }} · v{{ $b->version }} · {{ $b->status }}
            </a>
        @endforeach
    </div>

    @if($selectedId)
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b bg-gray-50 flex justify-between items-center">
            <span class="font-bold text-sm text-[#1F2E4A]">{{ t('الموازنة مقابل الفعلي والالتزامات') }}</span>
            <div class="flex gap-2">
                <form action="{{ route('erp.budgets.approve', $selectedId) }}" method="POST">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 bg-emerald-700 text-white text-[11px] font-bold rounded">{{ t('اعتماد') }}</button>
                </form>
                <form action="{{ route('erp.budgets.lock', $selectedId) }}" method="POST">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 bg-gray-800 text-white text-[11px] font-bold rounded">{{ t('قفل') }}</button>
                </form>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="py-2 px-3">{{ t('الحساب') }}</th>
                        <th class="py-2 px-3">{{ t('الموازنة') }}</th>
                        <th class="py-2 px-3">{{ t('الفعلي') }}</th>
                        <th class="py-2 px-3">{{ t('الالتزامات') }}</th>
                        <th class="py-2 px-3">{{ t('المتاح') }}</th>
                        <th class="py-2 px-3">{{ t('الانحراف') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($variance as $row)
                    <tr>
                        <td class="py-2 px-3 font-bold">{{ $accountNames[$row['account_id']] ?? ('#' . $row['account_id']) }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row['budgeted'], 3) }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row['actual'], 3) }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row['committed'], 3) }}</td>
                        <td class="py-2 px-3 font-mono {{ $row['available'] < 0 ? 'text-rose-700 font-bold' : 'text-emerald-700' }}">{{ number_format($row['available'], 3) }}</td>
                        <td class="py-2 px-3 font-mono">{{ number_format($row['variance'], 3) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="py-6 text-center text-gray-400">{{ t('لا توجد بنود في هذه الموازنة') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <h3 class="font-bold text-sm text-[#1F2E4A] mb-3">{{ t('إضافة بند سنوي وتوزيعه على الأشهر') }}</h3>
        <form action="{{ route('erp.budgets.lines', $selectedId) }}" method="POST" class="flex flex-col sm:flex-row gap-2 items-end text-xs">
            @csrf
            <div class="flex-1">
                <label class="block font-semibold mb-1">{{ t('الحساب') }}</label>
                <select name="account_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($accounts as $acc)
                        <option value="{{ $acc->id }}">[{{ $acc->code }}] {{ $acc->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">{{ t('السنة') }}</label>
                <input type="number" name="year" required value="{{ date('Y') }}" class="p-2 border rounded-lg bg-gray-50 font-mono w-28">
            </div>
            <div>
                <label class="block font-semibold mb-1">{{ t('المبلغ السنوي') }}</label>
                <input type="number" step="0.001" name="annual_amount" required class="p-2 border rounded-lg bg-gray-50 font-mono w-40">
            </div>
            <button type="submit" class="px-4 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('إضافة البند') }}</button>
        </form>
    </div>
    @endif
</div>
@endsection
