@extends('layouts.app')

@section('title', t('سند صرف ودفع') . ' | وثيق ERP')

@section('content')
<style>
@media print {
    #paymentVoucherForm input,
    #paymentVoucherForm select,
    #paymentVoucherForm textarea {
        border: none !important;
        background: transparent !important;
        box-shadow: none !important;
        appearance: none !important;
        -webkit-appearance: none !important;
        padding: 1px 2px !important;
    }
}
</style>
<div class="space-y-3 font-sans text-xs min-w-0 max-w-full" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Print Letterhead (QA-031) -->
    <div class="hidden print:block border-b-2 border-[#1F2E4A] pb-3 mb-3">
        <div class="flex justify-between items-start">
            <div>
                <div class="text-base font-black text-[#1F2E4A]">{{ (app()->getLocale() === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? '') }}</div>
                <div class="text-[11px] text-gray-600">{{ t('الرقم الضريبي:') }} <span dir="ltr" class="inline-block font-mono">{{ $tenant->tax_number ?? '—' }}</span></div>
            </div>
            <div class="text-end">
                <div class="text-sm font-black text-[#1F2E4A]">{{ t('سند صرف ودفع مالي') }}</div>
                <div class="text-[11px] text-gray-500 font-mono" dir="ltr">{{ date('Y-m-d H:i') }}</div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('erp.vouchers.payment_editor.store') }}" id="paymentVoucherForm">
        @csrf

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ وترحيل') }}
                </button>
                <a href="{{ route('erp.vouchers') }}" class="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded font-bold border border-sky-200 transition">
                    {{ t('استعلام') }}
                </a>
                <button type="button" onclick="window.print()" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('طباعة') }}
                </button>
                <button type="reset" onclick="setTimeout(calculateTotals, 10)" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded font-bold border border-rose-200 transition">
                    {{ t('إلغاء') }}
                </button>
                <a href="{{ route('erp.vouchers.payment_editor') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <a href="{{ route('erp.attachments') }}" target="_blank" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('مرفقات') }}
                </a>
            </div>

            <div class="flex items-center gap-3">
                <span class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ t('سند صرف (+)') }}
                </span>
            </div>
        </div>

        <!-- Master Document Header Meta Box -->
        <div class="bg-[#F8F9FA] p-3 rounded-xl border border-gray-200 shadow-sm space-y-2">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                    <span class="w-20 shrink-0 font-bold text-gray-600 text-end">{{ t('رقم السند:') }}</span>
                    <input type="text" name="voucher_no" value="{{ old('voucher_no', $nextVoucherNoPreview ?? ('PV-' . date('Y') . '-' . sprintf('%06d', $nextVoucherNo))) }}" readonly class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                    <span class="w-16 shrink-0 font-bold text-gray-600 text-end">{{ t('تاريخه:') }}</span>
                    <input type="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-gray-800 text-center">
                </div>

                <div class="md:col-span-6 flex flex-wrap sm:flex-nowrap items-center gap-2 min-w-0">
                    <span class="w-20 shrink-0 font-bold text-gray-600 text-end">{{ t('حساب الصرف:') }}</span>
                    <div class="flex-1 min-w-0 flex gap-1 w-full">
                        @php
                            $baseCurr = $tenant->currency ?? 'JOD';
                            $payAccounts = ($accounts ?? collect())->filter(fn ($a) => in_array($a->type ?? '', ['expense', 'liability'], true) && ($a->code ?? '') !== '501')->sortBy('code');
                            if ($payAccounts->isEmpty()) {
                                $payAccounts = ($accounts ?? collect())->sortBy('code');
                            }
                            $firstPayAcc = $payAccounts->first();
                            $defaultAccLabel = $firstPayAcc ? ('[' . $firstPayAcc->code . '] ' . $firstPayAcc->name) : t('مصروفات عمومية وإدارية');
                        @endphp
                        {{-- QA-016: Submit real debit_account_id so PostingService debits the selected GL account instead of 201 AP --}}
                        <select name="debit_account_id" id="debitAccountSelect" onchange="syncDebitAccountLabel()" required class="flex-1 min-w-0 w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                            @foreach($payAccounts as $pa)
                                <option value="{{ $pa->id }}" data-label="[{{ $pa->code }}] {{ $pa->name }}" @selected((string) old('debit_account_id') === (string) $pa->id)>[{{ $pa->code }}] {{ $pa->name }}</option>
                            @endforeach
                        </select>
                        <input type="hidden" name="expense_account" id="expenseAccountLabel" value="{{ old('expense_account', $defaultAccLabel) }}">
                        <a href="{{ route('erp.accounts') }}" target="_blank" class="px-2.5 py-1 bg-gray-100 hover:bg-gray-200 border rounded font-bold text-gray-700 shrink-0 no-print">{{ t('الدليل') }}</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 1: نقدي (Cash) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#1F2E4A] text-white px-3 py-1.5 font-bold flex justify-between items-center text-xs">
                <span>{{ t('1. نقدي (Cash Payment)') }}</span>
                <span class="text-[10px] text-gray-300">{{ t('الصندوق الرئيسي') }}</span>
            </div>
            <div class="p-3 grid grid-cols-1 md:grid-cols-4 gap-3 items-center">
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('العملة:') }}</label>
                    <select name="currency" id="payCurrencySelect" onchange="syncPayCurrency()" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="JOD" data-rate="1.0000" {{ $baseCurr === 'JOD' ? 'selected' : '' }}>{{ t('JOD - دينار أردني') }}</option>
                        <option value="USD" data-rate="0.7090" {{ $baseCurr === 'USD' ? 'selected' : '' }}>{{ t('USD - دولار أمريكي') }}</option>
                        <option value="EUR" data-rate="0.7700" {{ $baseCurr === 'EUR' ? 'selected' : '' }}>EUR - {{ t('يورو أوروبي') }}</option>
                        <option value="SAR" data-rate="0.1890" {{ $baseCurr === 'SAR' ? 'selected' : '' }}>SAR - {{ t('ريال سعودي') }}</option>
                        <option value="AED" data-rate="0.1930" {{ $baseCurr === 'AED' ? 'selected' : '' }}>AED - {{ t('درهم إماراتي') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('المبلغ:') }}</label>
                    <input type="number" step="0.001" name="cash_amount" id="cashAmountInput" value="0.000" oninput="calculateTotals()" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('سعر الصرف:') }}</label>
                    <input type="number" step="0.0001" name="exchange_rate" id="exchangeRateInput" value="1.0000" oninput="calculateTotals()" class="w-full bg-gray-50 border border-gray-300 rounded px-2 py-1 font-mono text-gray-700 text-center">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('بالعملة الرئيسية:') }}</label>
                    <input type="text" id="baseCashAmount" value="0.000" readonly class="w-full bg-gray-100 border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>
            </div>
        </div>

        <!-- Section 2: بطاقات الائتمان (Credit Cards - QA-041 wired end-to-end) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-gray-700 text-white px-3 py-1.5 font-bold flex justify-between items-center text-xs">
                <span>{{ t('2. بطاقات الائتمان (Credit Cards)') }}</span>
                <span class="text-[10px] text-gray-300">Visa / MasterCard</span>
            </div>
            <div class="p-3 grid grid-cols-1 md:grid-cols-5 gap-3">
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('نوع البطاقة:') }}</label>
                    <input type="text" name="card_type" value="{{ old('card_type') }}" placeholder="Visa / MasterCard" class="w-full bg-white border border-gray-300 rounded px-2 py-1">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('رقم العملية / المرجع:') }}</label>
                    <input type="text" name="card_ref" value="{{ old('card_ref') }}" placeholder="Ref-00000" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('الحساب البنكي:') }}</label>
                    <select name="card_bank_account_id" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="">{{ t('البنك الافتراضي (102)') }}</option>
                        @foreach(($bankAccounts ?? collect()) as $ba)
                            <option value="{{ $ba->id }}" @selected((string) old('card_bank_account_id') === (string) $ba->id)>[{{ $ba->code }}] {{ $ba->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('المبلغ:') }}</label>
                    <input type="number" step="0.001" min="0" name="card_amount" id="cardAmountInput" value="{{ old('card_amount', '0.000') }}" oninput="calculateTotals()" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-center">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('تاريخ العملية:') }}</label>
                    <input type="date" name="card_date" value="{{ old('card_date', date('Y-m-d')) }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>
            </div>
        </div>

        <!-- Section 3: الدفع بالشيكات (Cheques Payment) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#1F2E4A] text-white px-3 py-1.5 font-bold flex justify-between items-center text-xs">
                <span>{{ t('3. الدفع بالشيكات الصادرة (Cheques)') }}</span>
                <button type="button" onclick="addChequeRow()" class="px-2 py-0.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold">
                    {{ t('+ إضافة شيك') }}
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-start border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-300 text-[11px]">
                        <tr>
                            <th class="p-2 border-l w-8 text-center">#</th>
                            <th class="p-2 border-l">{{ t('رقم الشيك') }}</th>
                            <th class="p-2 border-l">{{ t('البنك المسحوب عليه') }}</th>
                            <th class="p-2 border-l">{{ t('رقم الحساب') }}</th>
                            <th class="p-2 border-l">{{ t('المبلغ') }}</th>
                            <th class="p-2 border-l">{{ t('العملة') }}</th>
                            <th class="p-2 border-l">{{ t('تاريخ الاستحقاق') }}</th>
                            <th class="p-2 border-l">{{ t('البيان') }}</th>
                            <th class="p-2 text-center w-12">{{ t('حذف') }}</th>
                        </tr>
                    </thead>
                    <tbody id="chequesTableBody">
                        <tr class="border-b hover:bg-gray-50">
                            <td class="p-1.5 border-l text-center font-bold">1</td>
                            <td class="p-1.5 border-l"><input type="text" name="cheques[0][no]" placeholder="{{ t('رقم الشيك') }}" class="w-full border rounded px-1.5 py-0.5 font-mono"></td>
                            <td class="p-1.5 border-l"><input type="text" name="cheques[0][bank]" placeholder="{{ t('اسم البنك') }}" class="w-full border rounded px-1.5 py-0.5"></td>
                            <td class="p-1.5 border-l"><input type="text" name="cheques[0][acc]" placeholder="{{ t('رقم الحساب') }}" class="w-full border rounded px-1.5 py-0.5 font-mono"></td>
                            <td class="p-1.5 border-l"><input type="number" step="0.001" name="cheques[0][amount]" value="0.000" oninput="calculateTotals()" class="w-full border rounded px-1.5 py-0.5 font-mono text-center cheque-amount"></td>
                            <td class="p-1.5 border-l"><span class="font-bold text-gray-600 cheque-curr-label">{{ $baseCurr }}</span></td>
                            <td class="p-1.5 border-l"><input type="date" name="cheques[0][due]" value="{{ date('Y-m-d', strtotime('+30 days')) }}" class="w-full border rounded px-1.5 py-0.5 font-mono text-center"></td>
                            <td class="p-1.5 border-l"><input type="text" name="cheques[0][notes]" placeholder="{{ t('شرح الدفعة') }}" class="w-full border rounded px-1.5 py-0.5"></td>
                            <td class="p-1.5 text-center"><button type="button" onclick="this.closest('tr').remove(); calculateTotals();" class="text-red-500 hover:text-red-700 font-bold">✕</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Section 4: تجيير الشيكات (Endorsed Cheques - QA-041 wired end-to-end) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-gray-700 text-white px-3 py-1.5 font-bold flex justify-between items-center text-xs">
                <span>{{ t('4. تجيير الشيكات الواردة (Endorsed Cheques Portfolio)') }}</span>
                <span class="text-[10px] text-gray-300">{{ t('تحويل شيك عميل لمورد') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-start border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-300 text-[11px]">
                        <tr>
                            <th class="p-2 border-l w-10 text-center">{{ t('تجيير') }}</th>
                            <th class="p-2 border-l">{{ t('رقم الشيك') }}</th>
                            <th class="p-2 border-l">{{ t('الساحب') }}</th>
                            <th class="p-2 border-l">{{ t('البنك') }}</th>
                            <th class="p-2 border-l text-center">{{ t('المبلغ') }} ({{ $baseCurr }})</th>
                            <th class="p-2 text-center">{{ t('تاريخ الاستحقاق') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $oldEndorsed = array_map('intval', (array) old('endorsed_cheque_ids', [])); @endphp
                        @forelse(($cheques ?? collect()) as $ec)
                            <tr class="border-b hover:bg-gray-50">
                                <td class="p-1.5 border-l text-center">
                                    <input type="checkbox" name="endorsed_cheque_ids[]" value="{{ $ec->id }}" data-amount="{{ (float) $ec->amount }}" onchange="calculateTotals()" @checked(in_array((int) $ec->id, $oldEndorsed, true)) class="endorsed-cheque-chk w-4 h-4 rounded text-[#1F2E4A]">
                                </td>
                                <td class="p-1.5 border-l font-mono font-bold text-[#1F2E4A]">{{ $ec->cheque_no }}</td>
                                <td class="p-1.5 border-l text-gray-700">{{ $ec->drawer_name ?? '—' }}</td>
                                <td class="p-1.5 border-l text-gray-700">{{ $ec->bank_name ?? '—' }}</td>
                                <td class="p-1.5 border-l font-mono font-bold text-center" dir="ltr">{{ number_format((float) $ec->amount, 3) }}</td>
                                <td class="p-1.5 font-mono text-center" dir="ltr">{{ $ec->due_date }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-3 text-center text-gray-400">{{ t('لا توجد شيكات واردة متاحة للتجيير في المحفظة حالياً.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Master Footer Totals Box -->
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="md:col-span-8 flex flex-col gap-1.5">
                <label class="font-bold text-gray-700">{{ t('ملاحظات السند:') }}</label>
                <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full border border-gray-300 rounded p-2 text-xs"></textarea>
            </div>
            <div class="md:col-span-4 bg-[#F8F9FA] p-3 rounded-xl border border-gray-200 space-y-2">
                <div class="flex justify-between items-center text-xs">
                    <span class="font-bold text-gray-600">{{ t('إجمالي السند بعملة الإدخال:') }}</span>
                    <span id="grandTotalCurr" class="font-mono font-black text-sm text-[#1F2E4A]" dir="ltr">0.000 {{ $baseCurr }}</span>
                </div>
                <div class="flex justify-between items-center text-xs border-t pt-1.5">
                    <span class="font-bold text-gray-800">{{ t('بالعملة الرئيسية') }} ({{ $baseCurr }}):</span>
                    <span id="grandTotalBase" class="font-mono font-black text-base text-emerald-600" dir="ltr">0.000 {{ $baseCurr }}</span>
                </div>
            </div>
        </div>

    </form>

</div>

<script>
    const BASE_PAY_CURRENCY = @json($baseCurr);

    document.addEventListener('DOMContentLoaded', function () {
        syncDebitAccountLabel();
        calculateTotals();
    });

    function syncDebitAccountLabel() {
        const sel = document.getElementById('debitAccountSelect');
        const hidden = document.getElementById('expenseAccountLabel');
        if (sel && hidden && sel.selectedIndex >= 0) {
            hidden.value = sel.options[sel.selectedIndex].getAttribute('data-label') || sel.options[sel.selectedIndex].textContent;
        }
    }

    function syncPayCurrency() {
        const sel = document.getElementById('payCurrencySelect');
        const opt = sel?.options[sel.selectedIndex];
        const curr = sel?.value || BASE_PAY_CURRENCY;
        const rate = curr === BASE_PAY_CURRENCY ? 1.0 : parseFloat(opt?.getAttribute('data-rate') || '1.0');
        const rateEl = document.getElementById('exchangeRateInput');
        if (rateEl) rateEl.value = rate.toFixed(4);
        document.querySelectorAll('.cheque-curr-label').forEach(el => { el.textContent = curr; });
        calculateTotals();
    }

    function calculateTotals() {
        const curr = document.getElementById('payCurrencySelect')?.value || BASE_PAY_CURRENCY;
        const cash = parseFloat(document.getElementById('cashAmountInput')?.value || '0') || 0;
        const card = parseFloat(document.getElementById('cardAmountInput')?.value || '0') || 0;
        const rate = parseFloat(document.getElementById('exchangeRateInput')?.value || '1') || 1;
        const baseCash = cash * rate;
        document.getElementById('baseCashAmount').value = baseCash.toFixed(3);

        let chequeSum = 0;
        document.querySelectorAll('.cheque-amount').forEach(el => {
            chequeSum += parseFloat(el.value) || 0;
        });

        let endorsedBase = 0;
        document.querySelectorAll('.endorsed-cheque-chk:checked').forEach(chk => {
            endorsedBase += parseFloat(chk.getAttribute('data-amount') || '0') || 0;
        });

        const totalCurr = cash + card + chequeSum;
        const totalBase = (totalCurr * rate) + endorsedBase;

        document.getElementById('grandTotalCurr').innerText = totalCurr.toFixed(3) + ' ' + curr;
        document.getElementById('grandTotalBase').innerText = totalBase.toFixed(3) + ' ' + BASE_PAY_CURRENCY;
    }

    let chequeRowIdx = 1;
    function addChequeRow() {
        const curr = document.getElementById('payCurrencySelect')?.value || BASE_PAY_CURRENCY;
        const tbody = document.getElementById('chequesTableBody');
        const tr = document.createElement('tr');
        tr.className = 'border-b hover:bg-gray-50';
        tr.innerHTML = `
            <td class="p-1.5 border-l text-center font-bold">${tbody.children.length + 1}</td>
            <td class="p-1.5 border-l"><input type="text" name="cheques[${chequeRowIdx}][no]" placeholder="{{ t('رقم الشيك') }}" class="w-full border rounded px-1.5 py-0.5 font-mono"></td>
            <td class="p-1.5 border-l"><input type="text" name="cheques[${chequeRowIdx}][bank]" placeholder="{{ t('اسم البنك') }}" class="w-full border rounded px-1.5 py-0.5"></td>
            <td class="p-1.5 border-l"><input type="text" name="cheques[${chequeRowIdx}][acc]" placeholder="{{ t('رقم الحساب') }}" class="w-full border rounded px-1.5 py-0.5 font-mono"></td>
            <td class="p-1.5 border-l"><input type="number" step="0.001" name="cheques[${chequeRowIdx}][amount]" value="0.000" oninput="calculateTotals()" class="w-full border rounded px-1.5 py-0.5 font-mono text-center cheque-amount"></td>
            <td class="p-1.5 border-l"><span class="font-bold text-gray-600 cheque-curr-label">${curr}</span></td>
            <td class="p-1.5 border-l"><input type="date" name="cheques[${chequeRowIdx}][due]" value="{{ date('Y-m-d', strtotime('+30 days')) }}" class="w-full border rounded px-1.5 py-0.5 font-mono text-center"></td>
            <td class="p-1.5 border-l"><input type="text" name="cheques[${chequeRowIdx}][notes]" placeholder="{{ t('شرح الدفعة') }}" class="w-full border rounded px-1.5 py-0.5"></td>
            <td class="p-1.5 text-center"><button type="button" onclick="this.closest('tr').remove(); calculateTotals();" class="text-red-500 hover:text-red-700 font-bold">✕</button></td>
        `;
        tbody.appendChild(tr);
        chequeRowIdx++;
    }
</script>
@endsection



