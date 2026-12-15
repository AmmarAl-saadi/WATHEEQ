@extends('layouts.app')

@section('title', ($type === 'receipt' ? 'سند قبض مالي' : 'سند دفع وصرف') . ' | وثيق ERP')

@section('content')
<div class="space-y-3 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.vouchers.store') }}" id="watheeqVoucherForm">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">

        <!-- Top Tool Command Ribbon (مطابق لحساباتي Frame 2_1i) -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="button" onclick="navigateVoucher('first')" title="{{ t('السند الأول') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">|&lt;&lt;</button>
                <button type="button" onclick="navigateVoucher('prev')" title="{{ t('السند السابق') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">&lt;&lt;</button>
                <button type="button" onclick="openVoucherQueryModal()" class="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded font-bold border border-sky-200 transition">{{ t('استعلام') }}</button>
                <button type="button" onclick="navigateVoucher('next')" title="{{ t('السند التالي') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">&gt;&gt;</button>
                <button type="button" onclick="navigateVoucher('last')" title="{{ t('السند الأخير') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">&gt;&gt;|</button>

                <div class="h-6 w-px bg-gray-300 mx-1"></div>

                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ وترحيل') }}
                </button>
                <button type="button" onclick="window.print()" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('طباعة') }}
                </button>
                <button type="button" onclick="cloneLoadedVoucher()" class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 rounded font-bold border border-amber-300 transition">
                    {{ t('جديد مشابه') }}
                </button>
                <button type="button" id="btnViewVoucherJe" onclick="viewLoadedVoucherJournal()" class="hidden px-3 py-1.5 bg-teal-50 hover:bg-teal-100 text-teal-800 rounded font-bold border border-teal-300 transition">
                    {{ t('عرض القيد') }}
                </button>
                <a href="{{ route('erp.vouchers.editor', ['type' => $type]) }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <button type="button" onclick="window.location.reload()" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded font-bold border border-rose-200 transition">
                    {{ t('إلغاء') }}
                </button>
                <a href="{{ route('erp.vouchers') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('سجل السندات') }}
                </a>
            </div>

            <div class="flex items-center gap-3">
                <span class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px] animate-pulse">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ $type === 'receipt' ? t('سند قبض مالي (وارد)') : t('سند دفع وصرف (صادر)') }}
                </span>
            </div>
        </div>

        <!-- Master Document Header Meta Box -->
        <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-2.5">
            <!-- Row 1: رقم السند، التاريخ، الحساب/العميل -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-24 font-bold text-gray-600 text-left">{{ t('رقم السند:') }}</span>
                    <input type="text" name="voucher_no" value="VCH-{{ date('Ymd') }}-{{ sprintf('%03d', $nextVoucherNo) }}" readonly class="flex-1 bg-white border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-gray-800">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-16 font-bold text-gray-600 text-left">{{ t('تاريخه:') }}</span>
                    <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-gray-800">
                </div>

                <div class="md:col-span-6 flex items-center gap-1.5 min-w-0">
                    <span class="w-20 shrink-0 font-bold text-gray-600">{{ $type === 'receipt' ? t('وصلنا من:') : t('ادفعوا إلى:') }}</span>
                    <select name="contact_name" id="voucherContactSelect" onchange="updateContactBalance()" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                        @foreach($contacts as $c)
                            <option value="{{ $c->name }}" data-id="{{ $c->id }}" data-balance="{{ $c->balance }}">{{ $c->name }} {{ t('(رصيد:') }} {{ number_format($c->balance, 3) }} {{ $tenant->currency ?? 'JOD' }})</option>
                        @endforeach
                    </select>
                    <button type="button" onclick="openVoucherQuickContact()" title="{{ t('إضافة طرف جديد بسرعة') }}" class="px-2 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-black text-xs shrink-0">+</button>
                    <button type="button" onclick="openVoucherContactStatement()" title="{{ t('كشف حساب العميل') }}" class="px-2 py-1 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded font-bold text-xs shrink-0">📄</button>
                    <input type="text" id="voucherContactBalance" placeholder="{{ t('الرصيد...') }}" readonly class="w-28 shrink-0 bg-gray-100 border border-gray-300 rounded px-2 py-1 font-mono text-[11px] text-gray-700 font-bold text-center">
                </div>
            </div>

            <!-- Row 2: دفتر السندات، العملة، سعر الصرف، مركز التكلفة -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-24 font-bold text-gray-600 text-left">{{ t('دفتر السندات:') }}</span>
                    <select class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option>{{ t('الدفتر المعتمد الرئيسي') }}</option>
                        <option>{{ t('دفتر مقبوضات الشيكات') }}</option>
                    </select>
                </div>

                <div class="md:col-span-2 flex items-center gap-1.5">
                    <span class="font-bold text-gray-600">{{ t('العملة:') }}</span>
                    <select name="currency" id="voucherCurrencySelect" onchange="updateVoucherExchangeRate()" class="flex-1 bg-white border border-gray-300 rounded px-1.5 py-1 font-bold font-mono">
                        <option value="JOD" data-rate="1.000">JOD</option>
                        <option value="USD" data-rate="0.709">USD</option>
                        <option value="EUR" data-rate="0.770">EUR</option>
                    </select>
                </div>

                <div class="md:col-span-2 flex items-center gap-1.5">
                    <span class="font-bold text-gray-600">{{ t('سعر الصرف:') }}</span>
                    <input type="number" step="0.0001" id="voucherRateInput" value="1.0000" class="w-24 bg-white border border-gray-300 rounded px-1.5 py-1 font-mono font-bold text-center">
                </div>

                <div class="md:col-span-5 flex items-center gap-2">
                    <span class="w-24 font-bold text-gray-600 text-left">{{ t('مركز التكلفة:') }}</span>
                    <select name="cost_center_id" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1">
                        <option value="">{{ t('بدون مركز تكلفة محدد') }}</option>
                        @foreach($costCenters as $cc)
                            <option value="{{ $cc->id }}">{{ $cc->name }} ({{ $cc->code }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- Section 1: الدفع والقبض النقدي (Cash) -->
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-2">
            <div class="flex items-center justify-between border-b pb-2">
                <span class="font-black text-xs text-[#1F2E4A] flex items-center gap-1.5">
                    <span>💵</span> {{ t('الدفع / القبض النقدي:') }}
                </span>
                <span class="text-[11px] text-gray-500">{{ t('حساب الصندوق المباشر') }}</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                <div class="md:col-span-4 flex items-center gap-2">
                    <span class="font-bold text-gray-600">{{ t('المبلغ المقبوض/المدفوع كاش:') }}</span>
                    <input type="number" step="0.001" name="amount" id="cashAmountInput" value="0.000" oninput="calculateVoucherTotal()" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-mono font-bold text-left text-sm text-[#1F2E4A]">
                </div>
                <div class="md:col-span-4 flex items-center gap-2">
                    <span class="font-bold text-gray-600">{{ t('الصندوق المعني:') }}</span>
                    <select name="payment_type" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="cash">{{ t('الصندوق الرئيسي - عمان') }}</option>
                        <option value="bank_transfer">{{ t('حساب البنك الجاري') }}</option>
                    </select>
                </div>
                <div class="md:col-span-4 flex items-center gap-2">
                    <span class="font-bold text-gray-600">{{ t('المعادل بالعملة الرئيسية:') }}</span>
                    <input type="text" id="cashBaseAmount" value="0.000 JOD" readonly class="w-32 bg-gray-100 border rounded px-2 py-1 font-mono font-bold text-center">
                </div>
            </div>
        </div>

        <!-- Section 2: الدفع والقبض بالشيكات (Hesabate Cheque Multi-grid) -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden space-y-2 p-3">
            <div class="flex items-center justify-between border-b pb-2">
                <span class="font-black text-xs text-[#1F2E4A] flex items-center gap-1.5">
                    <span>📑</span> {{ t('الدفع / القبض بالشيكات (جدول الشيكات المتعددة):') }}
                </span>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="openInstallmentsModal()" class="px-2.5 py-1 bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 rounded font-bold text-[11px] transition">
                        {{ t('الأقساط') }}
                    </button>
                        {{ t('معدل تحصيل الشيكات') }}
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs" id="chequesTable">
                    <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                        <tr>
                            <th class="py-2 px-2 text-center w-8">#</th>
                            <th class="py-2 px-2 w-32">{{ t('رقم الشيك') }}</th>
                            <th class="py-2 px-3 w-44">{{ t('البنك المسحوب عليه') }}</th>
                            <th class="py-2 px-2 w-28">{{ t('رقم الحساب') }}</th>
                            <th class="py-2 px-2 w-28 font-mono text-center">{{ t('تاريخ الاستحقاق') }}</th>
                            <th class="py-2 px-2 w-20 font-mono text-center">{{ t('العملة') }}</th>
                            <th class="py-2 px-2 w-24 font-mono text-left">{{ t('قيمة الشيك') }}</th>
                            <th class="py-2 px-3 min-w-[150px]">{{ t('البيان / ملاحظة الشيك') }}</th>
                            <th class="py-2 px-2 text-center w-10">{{ t('حذف') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 font-medium" id="chequeRows">
                        <tr class="hover:bg-gray-50/80 transition" id="chq_row_0">
                            <td class="py-1.5 px-2 text-center font-mono text-gray-400">1</td>
                            <td class="py-1.5 px-2">
                                <input type="text" name="cheques[0][no]" placeholder="{{ t('رقم الشيك') }}" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="text" name="cheques[0][bank]" placeholder="{{ t('البنك العربي / بنك الإسكان') }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="text" name="cheques[0][account]" placeholder="{{ t('رقم حساب الساحب') }}" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="date" name="cheques[0][due_date]" value="{{ date('Y-m-d', strtotime('+30 days')) }}" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[10px]">
                            </td>
                            <td class="py-1.5 px-2">
                                <select name="cheques[0][currency]" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[11px]">
                                    <option value="JOD">JOD</option>
                                    <option value="USD">USD</option>
                                </select>
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="number" step="0.001" name="cheques[0][amount]" value="0.000" oninput="calculateVoucherTotal()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-left font-mono font-bold">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="text" name="cheques[0][statement]" placeholder="{{ t('بيان الشيك...') }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 text-[11px]">
                            </td>
                            <td class="py-1.5 px-2 text-center">
                                <button type="button" onclick="removeChequeRow(0)" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">×</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="p-2 border-t border-gray-200 bg-gray-50 flex justify-between items-center no-print">
                <button type="button" onclick="addNewChequeRow()" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-xs font-bold transition">
                    {{ t('+ إضافة شيك جديد') }}
                </button>
                <span class="text-xs text-gray-500 font-mono">{{ t('مجموع مبالغ الشيكات:') }} <span id="dispChequesTotal" class="font-bold text-[#1F2E4A]">0.000 JOD</span></span>
            </div>
        </div>

        <!-- Master Totals Summary Box -->
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-center">
                <div class="md:col-span-6 space-y-1">
                    <label class="block font-bold text-gray-700">{{ t('البيان العام للسند:') }}</label>
                    <textarea name="statement" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2 text-xs"></textarea>
                </div>

                <div class="md:col-span-6 bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 space-y-2">
                    <div class="flex justify-between items-center text-xs">
                        <span class="font-bold text-gray-600">{{ t('مجموع المقبوض نقداً (Cash):') }}</span>
                        <span class="font-mono font-bold text-emerald-700" id="dispSummaryCash">0.000 JOD</span>
                    </div>
                    <div class="flex justify-between items-center text-xs">
                        <span class="font-bold text-gray-600">{{ t('مجموع الشيكات المرفقة (Cheques):') }}</span>
                        <span class="font-mono font-bold text-blue-700" id="dispSummaryCheques">0.000 JOD</span>
                    </div>
                    <div class="border-t border-gray-300 pt-1.5 flex justify-between items-center text-sm">
                        <span class="font-black text-gray-900">{{ t('المجموع الكلي للسند:') }}</span>
                        <span class="font-mono font-black text-lg text-[#1F2E4A] bg-[#1F2E4A]/10 px-3 py-0.5 rounded-lg" id="dispVoucherGrandTotal">
                            0.000 JOD
                        </span>
                    </div>
                </div>
            </div>
        </div>

    </form>

</div>

<script>
    let chqIndex = 1;

    document.addEventListener('DOMContentLoaded', function () {
        updateContactBalance();
        calculateVoucherTotal();
    });

    function updateContactBalance() {
        const select = document.getElementById('voucherContactSelect');
        const selected = select.options[select.selectedIndex];
        const balance = selected ? selected.getAttribute('data-balance') : 0;
        document.getElementById('voucherContactBalance').value = Number(balance).toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3}) + ' JOD';
    }

    function updateVoucherExchangeRate() {
        const sel = document.getElementById('voucherCurrencySelect');
        const rate = sel.options[sel.selectedIndex].getAttribute('data-rate');
        document.getElementById('voucherRateInput').value = rate || 1.0000;
        calculateVoucherTotal();
    }

    function calculateVoucherTotal() {
        const cash = parseFloat(document.getElementById('cashAmountInput').value) || 0;
        const rate = parseFloat(document.getElementById('voucherRateInput').value) || 1;
        const cashBase = cash * rate;
        document.getElementById('cashBaseAmount').value = cashBase.toFixed(3) + ' JOD';

        let chequesTotal = 0;
        const rows = document.querySelectorAll('#chequeRows tr');
        rows.forEach(function (row) {
            const amountInput = row.querySelector('input[name*="[amount]"]');
            if (amountInput) {
                chequesTotal += parseFloat(amountInput.value) || 0;
            }
        });

        const grand = cash + chequesTotal;
        document.getElementById('dispChequesTotal').innerText = chequesTotal.toFixed(3) + ' JOD';
        document.getElementById('dispSummaryCash').innerText = cash.toFixed(3) + ' JOD';
        document.getElementById('dispSummaryCheques').innerText = chequesTotal.toFixed(3) + ' JOD';
        document.getElementById('dispVoucherGrandTotal').innerText = grand.toFixed(3) + ' JOD';
    }

    function addNewChequeRow() {
        const tbody = document.getElementById('chequeRows');
        const count = tbody.querySelectorAll('tr').length;
        const newRow = document.createElement('tr');
        newRow.className = "hover:bg-gray-50/80 transition";
        newRow.id = "chq_row_" + count;
        newRow.innerHTML = `
            <td class="py-1.5 px-2 text-center font-mono text-gray-400">${count + 1}</td>
            <td class="py-1.5 px-2">
                <input type="text" name="cheques[${count}][no]" placeholder="{{ t('رقم الشيك') }}" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
            </td>
            <td class="py-1.5 px-2">
                <input type="text" name="cheques[${count}][bank]" placeholder="{{ t('اسم البنك') }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1">
            </td>
            <td class="py-1.5 px-2">
                <input type="text" name="cheques[${count}][account]" placeholder="{{ t('رقم الحساب') }}" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
            </td>
            <td class="py-1.5 px-2">
                <input type="date" name="cheques[${count}][due_date]" value="{{ date('Y-m-d') }}" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[10px]">
            </td>
            <td class="py-1.5 px-2">
                <select name="cheques[${count}][currency]" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[11px]">
                    <option value="JOD">JOD</option>
                    <option value="USD">USD</option>
                </select>
            </td>
            <td class="py-1.5 px-2">
                <input type="number" step="0.001" name="cheques[${count}][amount]" value="0.000" oninput="calculateVoucherTotal()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-left font-mono font-bold">
            </td>
            <td class="py-1.5 px-2">
                <input type="text" name="cheques[${count}][statement]" placeholder="{{ t('بيان الشيك...') }}" class="w-full bg-white border border-gray-300 rounded px-2 py-1 text-[11px]">
            </td>
            <td class="py-1.5 px-2 text-center">
                <button type="button" onclick="removeChequeRow(${count})" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">×</button>
            </td>
        `;
        tbody.appendChild(newRow);
    }

    function removeChequeRow(idx) {
        const rows = document.querySelectorAll('#chequeRows tr');
        if (rows.length > 1) {
            document.getElementById('chq_row_' + idx).remove();
            calculateVoucherTotal();
        } else {
            alert(@json(t('يمكنك تصفير مبلغ الشيك إذا كان السند نقدي بالكامل.')));
        }
    }

    function openInstallmentsModal() {
        const count = parseInt(prompt(@json(t('أدخل عدد الأقساط الشهرية المراد توليدها تلقائياً: (مثال: 6 أو 12)')), '6'), 10);
        if (!count || count <= 0 || count > 60) return;
        const tbody = document.getElementById('chequeRows');
        const baseDate = new Date();
        tbody.innerHTML = '';
        for (let i = 0; i < count; i++) {
            addNewChequeRow();
            const d = new Date(baseDate.getFullYear(), baseDate.getMonth() + i + 1, baseDate.getDate());
            const iso = d.toISOString().slice(0, 10);
            const row = document.getElementById('chq_row_' + i);
            if (row) {
                const dateInp = row.querySelector('input[type="date"]');
                if (dateInp) dateInp.value = iso;
            }
        }
        calculateVoucherTotal();
    }

    // Real Voucher Navigation (|<< << Query >> >>|), Clone, 1-Click GL Viewer & Quick-Add Contact
    let loadedVoucherId = 0;
    let loadedVoucherNo = '';
    const originalNewVoucherNo = document.querySelector('#watheeqVoucherForm input[name="voucher_no"]')?.value || '';
    const VOUCHER_TYPE = @json($type);

    async function navigateVoucher(direction, queryText = '') {
        const params = new URLSearchParams({
            dir: direction,
            type: VOUCHER_TYPE,
            current_id: String(loadedVoucherId || 0),
        });
        if (queryText) params.set('q', queryText);
        try {
            const res = await fetch('/vouchers/lookup?' + params.toString(), { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!data.found || !data.voucher) {
                alert(data.message || @json(t('لم يتم العثور على سند مطابق.')));
                return;
            }
            const v = data.voucher;
            loadedVoucherId = v.id;
            loadedVoucherNo = v.voucher_no;
            const noEl = document.querySelector('#watheeqVoucherForm input[name="voucher_no"]');
            if (noEl) noEl.value = v.voucher_no;
            const dateEl = document.querySelector('#watheeqVoucherForm input[name="date"]');
            if (dateEl && v.date) dateEl.value = v.date;
            const sel = document.getElementById('voucherContactSelect');
            if (sel && v.contact_name) {
                sel.value = v.contact_name;
                updateContactBalance();
            }
            const cashEl = document.getElementById('cashAmountInput');
            if (cashEl) cashEl.value = v.amount;
            const stmtEl = document.querySelector('#watheeqVoucherForm textarea[name="statement"]');
            if (stmtEl) stmtEl.value = v.statement || '';
            calculateVoucherTotal();
            const jeBtn = document.getElementById('btnViewVoucherJe');
            if (jeBtn) jeBtn.classList.remove('hidden');
        } catch (err) {
            alert(@json(t('تعذر تحميل السند المطلوب.')));
        }
    }

    function openVoucherQueryModal() {
        const q = prompt(@json(t('أدخل رقم السند أو اسم العميل للاستعلام:')));
        if (q && q.trim()) navigateVoucher('query', q.trim());
    }

    function cloneLoadedVoucher() {
        loadedVoucherId = 0;
        loadedVoucherNo = '';
        const noEl = document.querySelector('#watheeqVoucherForm input[name="voucher_no"]');
        if (noEl && originalNewVoucherNo) noEl.value = originalNewVoucherNo;
        const dateEl = document.querySelector('#watheeqVoucherForm input[name="date"]');
        if (dateEl) dateEl.value = new Date().toISOString().slice(0, 10);
        const jeBtn = document.getElementById('btnViewVoucherJe');
        if (jeBtn) jeBtn.classList.add('hidden');
    }

    function viewLoadedVoucherJournal() {
        if (loadedVoucherId > 0 && typeof window.openJournalEntryModal === 'function') {
            window.openJournalEntryModal('voucher', loadedVoucherId, loadedVoucherNo);
        }
    }

    async function openVoucherQuickContact() {
        const name = prompt(@json(t('أدخل اسم العميل أو المورد الجديد لإدراجه فوراً:')));
        if (!name || !name.trim()) return;
        const csrf = document.querySelector('#watheeqVoucherForm input[name="_token"]')?.value || '';
        const res = await fetch('/contacts/quick-store', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ name: name.trim(), type: VOUCHER_TYPE === 'payment' ? 'supplier' : 'customer' })
        });
        const data = await res.json();
        if (res.ok && data.ok) {
            const sel = document.getElementById('voucherContactSelect');
            const opt = document.createElement('option');
            opt.value = data.contact.name;
            opt.setAttribute('data-id', String(data.contact.id));
            opt.setAttribute('data-balance', '0');
            opt.textContent = data.contact.name + ' (0.000 JOD)';
            sel.appendChild(opt);
            sel.value = data.contact.name;
            updateContactBalance();
        }
    }

    function openVoucherContactStatement() {
        const sel = document.getElementById('voucherContactSelect');
        const cid = sel?.options[sel.selectedIndex]?.getAttribute('data-id') || '';
        window.open('/reports/customer-statement' + (cid ? ('?contact_id=' + encodeURIComponent(cid)) : ''), '_blank');
    }
</script>
@endsection
