@extends('layouts.app')

@section('title', 'مذكرة التسوية والمطابقة البنكية | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.reports') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('التقارير والمطابقات') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('المطابقة والتسوية البنكية') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">
                {{ t('مذكرة التسوية البنكية (Bank Reconciliation)') }}
            </h1>
            <p class="text-xs text-gray-500">{{ t('مطابقة رصيد الدفاتر المحاسبية مع كشف الحساب البنكي الفعلي وحصر الشيكات والإيداعات المعلقة') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap items-center">
            <button onclick="window.print()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('طباعة مذكرة التسوية (A4)') }}
            </button>
        </div>
    </div>

    <!-- Bank Account Selector & Overview -->
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-4 no-print">
        <form method="GET" action="{{ route('erp.banking.reconciliation') }}" class="flex items-center gap-2">
            <label class="text-xs font-bold text-gray-700">{{ t('اختر الحساب البنكي:') }}</label>
            <select name="account_id" onchange="this.form.submit()" class="p-2 border rounded-lg text-xs font-bold focus:ring-2 focus:ring-[#1F2E4A]">
                @foreach($bankAccounts as $bAcc)
                    <option value="{{ $bAcc->id }}" {{ ($selectedAccount->id ?? null) == $bAcc->id ? 'selected' : '' }}>
                        [{{ $bAcc->code }}] {{ $bAcc->name }}
                    </option>
                @endforeach
            </select>
        </form>

        <div class="flex items-center gap-4 text-xs">
            <div>
                <span class="text-gray-500 font-bold">{{ t('الرصيد الدفتري الحالي:') }}</span>
                <span class="font-mono font-black text-[#1F2E4A] text-sm">{{ number_format($selectedAccount->balance ?? 0, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
            </div>
            <a href="{{ route('erp.reports.account_statement', $selectedAccount->id ?? 1) }}" class="text-[#1F2E4A] underline font-bold">
                {{ t('عرض كشف الحساب التفصيلي ↗') }}
            </a>
        </div>
    </div>

    <!-- Reconciliation Workbench Form -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
        <h2 class="font-black text-sm text-[#1F2E4A] border-b pb-2">{{ t('تسجيل مطابقة جديدة وإقفال الشهر') }}</h2>
        
        <form method="POST" action="{{ route('erp.banking.reconciliation.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4 text-xs font-bold">
            @csrf
            <input type="hidden" name="account_id" value="{{ $selectedAccount->id ?? 1 }}">

            <div>
                <label class="block text-gray-700 mb-1">{{ t('تاريخ كشف البنك:') }}</label>
                <input type="date" name="statement_date" value="{{ date('Y-m-d') }}" required class="w-full p-2.5 border rounded-lg focus:ring-2 focus:ring-[#1F2E4A]">
            </div>

            <div>
                <label class="block text-gray-700 mb-1">{{ t('الرصيد الفعلي بحسب كشف البنك:') }}</label>
                <input type="number" step="0.001" name="bank_statement_balance" id="bankStatementBalance" value="{{ number_format((float) ($selectedAccount->balance ?? 0), 3, '.', '') }}" required class="w-full p-2.5 border rounded-lg font-mono focus:ring-2 focus:ring-[#1F2E4A]" oninput="calcDifference()">
            </div>

            <div>
                <label class="block text-gray-700 mb-1">{{ t('الرصيد الدفتري بالبرنامج:') }}</label>
                <input type="text" readonly value="{{ number_format($selectedAccount->balance ?? 0, 3) }}" class="w-full p-2.5 bg-gray-50 border rounded-lg font-mono text-gray-600">
            </div>

            <div>
                <label class="block text-gray-700 mb-1">{{ t('الفارق (الفرق بين الكشف والدفاتر):') }}</label>
                <div id="diffDisplay" class="p-2.5 bg-emerald-50 border border-emerald-300 rounded-lg font-mono font-black text-emerald-700 text-center">
                    0.000 {{ $tenant->currency ?? 'JOD' }} {{ t('(متطابق)') }}
                </div>
            </div>

            <div class="md:col-span-3">
                <label class="block text-gray-700 mb-1">{{ t('ملاحظات التسوية وأسباب الفروقات (إن وجدت):') }}</label>
                <input type="text" name="notes" placeholder="{{ t('مثال: تم إيداع شيك العميل في 30 الشهر وظهر بكشف البنك في 1 من الشهر التالي...') }}" class="w-full p-2.5 border rounded-lg">
            </div>

            <div class="flex items-end">
                <button type="submit" class="w-full py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg transition font-bold shadow-sm">
                    {{ t('اعتماد وحفظ مذكرة التسوية') }}
                </button>
            </div>
        </form>
    </div>

    <!-- Uncleared Cheques & Outstanding Items -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 flex justify-between items-center bg-[#F8F9FA]">
            <div>
                <h3 class="font-black text-sm text-[#1F2E4A]">{{ t('الشيكات والإيداعات المعلقة (في الطريق / برسم التحصيل)') }}</h3>
                <p class="text-[11px] text-gray-500">{{ t('حركات لم تقيد بعد في كشف البنك الفعلي') }}</p>
            </div>
            <a href="{{ route('erp.cheques') }}" class="text-xs text-[#1F2E4A] underline font-bold">{{ t('إدارة محفظة الشيكات ↗') }}</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#CED4DA]/30 text-gray-700 border-b font-bold">
                    <tr>
                        <th class="p-3">{{ t('رقم الشيك') }}</th>
                        <th class="p-3">{{ t('النوع') }}</th>
                        <th class="p-3">{{ t('الساحب / المستفيد') }}</th>
                        <th class="p-3">{{ t('تاريخ الاستحقاق') }}</th>
                        <th class="p-3 text-left">{{ t('المبلغ') }}</th>
                        <th class="p-3 text-center">{{ t('الحالة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($unclearedCheques as $chq)
                        <tr class="hover:bg-gray-50">
                            <td class="p-3 font-mono font-bold text-[#1F2E4A]">{{ $chq->cheque_no ?? $chq->cheque_number ?? $chq->id }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ ($chq->type ?? '') === 'received' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800' }}">
                                    {{ ($chq->type ?? '') === 'received' ? t('وارد (قبض)') : t('صادر (دفع)') }}
                                </span>
                            </td>
                            <td class="p-3 font-bold text-gray-900">{{ $chq->drawer_name ?? $chq->beneficiary ?? '-' }}</td>
                            <td class="p-3 font-mono text-gray-600">{{ $chq->due_date }}</td>
                            <td class="p-3 font-mono font-bold text-left text-gray-900">{{ number_format($chq->amount, 3) }}</td>
                            <td class="p-3 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">
                                    {{ $chq->status === 'under_collection' ? t('برسم التحصيل') : t('معلق') }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-gray-400 font-bold">
                                {{ t('لا توجد شيكات معلقة أو قيد التحصيل حالياً.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Historical Reconciliations Log -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 bg-[#F8F9FA]">
            <h3 class="font-black text-sm text-[#1F2E4A]">{{ t('سجل التسويات البنكية المعتمدة مسبقاً') }}</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-[#CED4DA]/30 text-gray-700 border-b font-bold">
                    <tr>
                        <th class="p-3">{{ t('تاريخ المطابقة') }}</th>
                        <th class="p-3 text-left">{{ t('رصيد كشف البنك') }}</th>
                        <th class="p-3 text-left">{{ t('رصيد الدفاتر') }}</th>
                        <th class="p-3 text-left">{{ t('الفارق') }}</th>
                        <th class="p-3 text-center">{{ t('الحالة') }}</th>
                        <th class="p-3">{{ t('الملاحظات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($reconciliations as $rec)
                        <tr class="hover:bg-gray-50">
                            <td class="p-3 font-mono font-bold text-gray-900">{{ $rec->statement_date }}</td>
                            <td class="p-3 font-mono text-left font-bold text-emerald-700">{{ number_format($rec->bank_statement_balance, 3) }}</td>
                            <td class="p-3 font-mono text-left font-bold text-[#1F2E4A]">{{ number_format($rec->book_balance, 3) }}</td>
                            <td class="p-3 font-mono text-left font-bold {{ abs($rec->difference) > 0.001 ? 'text-rose-600' : 'text-gray-400' }}">
                                {{ number_format($rec->difference, 3) }}
                            </td>
                            <td class="p-3 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $rec->status === 'balanced' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $rec->status === 'balanced' ? t('مطابق ومقفل') : t('معلق بفارق') }}
                                </span>
                            </td>
                            <td class="p-3 text-gray-600">{{ $rec->notes ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-gray-400 font-bold">
                                {{ t('لم يتم تسجيل تسويات بنكية سابقة لهذا الحساب.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function calcDifference() {
    const bookBalance = {{ (float) ($selectedAccount->balance ?? 0) }};
    const statementVal = parseFloat(document.getElementById('bankStatementBalance').value) || 0;
    const diff = statementVal - bookBalance;
    const diffEl = document.getElementById('diffDisplay');
    
    if (Math.abs(diff) < 0.001) {
        diffEl.className = 'p-2.5 bg-emerald-50 border border-emerald-300 rounded-lg font-mono font-black text-emerald-700 text-center';
        diffEl.textContent = @json(t('0.000 :currency (متطابق 100%)', ['currency' => $tenant->currency ?? 'JOD']));
    } else {
        diffEl.className = 'p-2.5 bg-rose-50 border border-rose-300 rounded-lg font-mono font-black text-rose-700 text-center';
        diffEl.textContent = (diff > 0 ? '+' : '') + diff.toFixed(3) + ' {{ $tenant->currency ?? "JOD" }}' + @json(t(' (فارق غير مطابق)'));
    }
}
</script>
@endsection
