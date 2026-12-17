@extends('layouts.app')

@section('title', 'سند صرف ودفع | وثيق ERP')

@section('content')
<div class="space-y-3 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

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
                    <input type="text" name="voucher_no" value="VCH-PAY-{{ sprintf('%04d', $nextVoucherNo) }}" readonly class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-gray-800 text-center">
                </div>

                <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                    <span class="w-16 shrink-0 font-bold text-gray-600 text-end">{{ t('تاريخه:') }}</span>
                    <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-gray-800 text-center">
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
                        @endphp
                        <select name="expense_account" class="flex-1 min-w-0 w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                            @forelse($payAccounts as $pa)
                                <option value="[{{ $pa->code }}] {{ $pa->name }}">[{{ $pa->code }}] {{ $pa->name }}</option>
                            @empty
                                <option value="مصروفات عمومية وإدارية">{{ t('مصروفات عمومية وإدارية') }}</option>
                            @endforelse
                        </select>
                        <a href="{{ route('erp.accounts') }}" target="_blank" class="px-2.5 py-1 bg-gray-100 hover:bg-gray-200 border rounded font-bold text-gray-700 shrink-0">{{ t('الدليل') }}</a>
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

        <!-- Section 2: بطاقات الائتمان (Credit Cards) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-gray-700 text-white px-3 py-1.5 font-bold flex justify-between items-center text-xs">
                <span>{{ t('2. بطاقات الائتمان (Credit Cards)') }}</span>
                <span class="text-[10px] text-gray-300">Visa / MasterCard</span>
            </div>
            <div class="p-3 grid grid-cols-1 md:grid-cols-4 gap-3">
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('نوع البطاقة:') }}</label>
                    <input type="text" placeholder="Visa / MasterCard" class="w-full bg-white border border-gray-300 rounded px-2 py-1">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('رقم العملية / المرجع:') }}</label>
                    <input type="text" placeholder="Ref-00000" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('المبلغ:') }}</label>
                    <input type="number" step="0.001" value="0.000" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
                </div>
                <div>
                    <label class="block font-bold text-gray-600 mb-1">{{ t('تاريخ العملية:') }}</label>
                    <input type="date" value="{{ date('Y-m-d') }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-mono text-center">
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

        <!-- Section 4: تجيير الشيكات (Endorsed Cheques) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-gray-700 text-white px-3 py-1.5 font-bold flex justify-between items-center text-xs">
                <span>{{ t('4. تجيير الشيكات الواردة (Endorsed Cheques Portfolio)') }}</span>
                <span class="text-[10px] text-gray-300">{{ t('تحويل شيك عميل لمورد') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-start border-collapse">
                    <thead class="bg-gray-100 text-gray-700 border-b border-gray-300 text-[11px]">
                        <tr>
                            <th class="p-2 border-l w-8 text-center">#</th>
                            <th class="p-2 border-l">{{ t('رقم الشيك') }}</th>
                            <th class="p-2 border-l">{{ t('البنك') }}</th>
                            <th class="p-2 border-l">{{ t('المبلغ') }}</th>
                            <th class="p-2 border-l">{{ t('تاريخ الاستحقاق') }}</th>
                            <th class="p-2 text-center w-16">{{ t('إفراغ الحقول') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="p-1.5 border-l text-center font-bold">1</td>
                            <td class="p-1.5 border-l"><input type="text" placeholder="{{ t('اختر من الشيكات الواردة...') }}" class="w-full border rounded px-1.5 py-0.5 font-mono"></td>
                            <td class="p-1.5 border-l"><input type="text" readonly class="w-full bg-gray-50 border rounded px-1.5 py-0.5"></td>
                            <td class="p-1.5 border-l"><input type="text" readonly value="0.000" class="w-full bg-gray-50 border rounded px-1.5 py-0.5 font-mono text-center"></td>
                            <td class="p-1.5 border-l"><input type="text" readonly class="w-full bg-gray-50 border rounded px-1.5 py-0.5 font-mono text-center"></td>
                            <td class="p-1.5 text-center"><button type="button" class="text-xs text-gray-500 hover:text-red-600">{{ t('مسح') }}</button></td>
                        </tr>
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
        const cash = parseFloat(document.getElementById('cashAmountInput').value) || 0;
        const rate = parseFloat(document.getElementById('exchangeRateInput').value) || 1;
        const baseCash = cash * rate;
        document.getElementById('baseCashAmount').value = baseCash.toFixed(3);

        let chequeSum = 0;
        document.querySelectorAll('.cheque-amount').forEach(el => {
            chequeSum += parseFloat(el.value) || 0;
        });

        const totalCurr = cash + chequeSum;
        const totalBase = totalCurr * rate;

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



