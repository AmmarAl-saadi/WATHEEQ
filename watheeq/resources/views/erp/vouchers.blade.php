@extends('layouts.app')

@section('title', 'القبض والصرف وإدارة محفظة الشيكات | وثيق ERP')

@section('content')
@php
    $vCurrency = $tenant->currency ?? 'JOD';
    $vRawLogo = $tenant->logo ?? ($tenant->logo_url ?? ($tenant->logo_path ?? null));
    $vLogoSrc = null;
    if (!empty($vRawLogo)) {
        $vRawLogoStr = trim((string) $vRawLogo);
        $vLogoSrc = preg_match('/^(https?:\/\/|\/|data:image\/)/i', $vRawLogoStr)
            ? $vRawLogoStr
            : '/storage/' . ltrim($vRawLogoStr, '/');
    }
    $vCompanyName = (app()->getLocale() === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
@endphp
<div class="space-y-6">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('يومية سندات القبض والصرف'),
    ])

    <!-- Top Action Bar -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 rounded-xl border border-gray-200 shadow-sm no-print">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('سندات القبض والصرف وإدارة محفظة الشيكات') }}</h2>
            <p class="text-xs text-slate-600">{{ t('توثيق المقبوضات النقدية والبنكية والشيكات برسم التحصيل والمدفوعات') }}</p>
        </div>
        <div class="flex items-center gap-2 w-full sm:w-auto flex-wrap">
            <button onclick="document.getElementById('newVoucherModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                <i class="bi bi-plus-lg"></i> {{ t('تحرير سند مالي جديد') }}
            </button>
            <button onclick="document.getElementById('treasuryTransferModal').classList.remove('hidden')" class="px-3.5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold rounded-lg shadow transition whitespace-nowrap inline-flex items-center gap-1.5 cursor-pointer">
                <i class="bi bi-arrow-left-right"></i> {{ t('تحويل بين الصناديق / البنوك') }}
            </button>
            <button onclick="window.print()" class="px-3 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5 cursor-pointer">
                <i class="bi bi-printer"></i> {{ t('طباعة اليومية') }}
            </button>
        </div>
    </div>

    <!-- Summary Metrics -->
    @php
        $totalReceipts = $voucherTotals['receipts'];
        $totalPayments = $voucherTotals['payments'];
        $chequesCount = $voucherTotals['cheques'];
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 no-print">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('إجمالي المقبوضات الواردة (Receipts)') }}</span>
            <h3 class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($totalReceipts, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('أموال مستلمة نقدية وبنكية وشيكات') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('إجمالي المدفوعات الصادرة (Payments)') }}</span>
            <h3 class="text-2xl font-black text-red-600 mt-1">{{ number_format($totalPayments, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('دفعات موردين ومصاريف تشغيلية') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-semibold text-gray-500">{{ t('محفظة الشيكات النشطة') }}</span>
            <h3 class="text-2xl font-black text-[#1F2E4A] mt-1">{{ $chequesCount }} <span class="text-xs font-bold text-gray-400">{{ t('شيك بنكي') }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('برسم التحصيل في البنوك') }}</p>
        </div>
    </div>

    <!-- Vouchers Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-100 flex flex-col sm:flex-row justify-between items-center gap-3 no-print">
            <input 
                type="text" 
                id="searchVoucherTable" 
                placeholder="{{ t('بحث برقم السند، الطرف المستلم، أو البيان...') }}" 
                oninput="filterVoucherTable()" 
                class="w-full sm:w-80 text-xs p-2.5 border rounded-lg bg-gray-50 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]"
            >
            <div class="flex gap-2">
                <button type="button" onclick="filterVoucherType('all')" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-[#1F2E4A] text-white">{{ t('الكل') }}</button>
                <button type="button" onclick="filterVoucherType('receipt')" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">{{ t('سندات قبض') }}</button>
                <button type="button" onclick="filterVoucherType('payment')" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">{{ t('سندات صرف') }}</button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs" id="voucherTable">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-3 px-4">{{ t('رقم السند') }}</th>
                        <th class="py-3 px-4">{{ t('النوع') }}</th>
                        <th class="py-3 px-4">{{ t('وصلنا من / صُرف إلى') }}</th>
                        <th class="py-3 px-4">{{ t('التاريخ') }}</th>
                        <th class="py-3 px-4">{{ t('وسيلة الدفع') }}</th>
                        <th class="py-3 px-4">{{ t('القيمة المالية') }}</th>
                        <th class="py-3 px-4">{{ t('البيان والشرح') }}</th>
                        <th class="py-3 px-4 text-center no-print">{{ t('الإجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @foreach($vouchers as $v)
                    @php
                        $vReversed = !empty($v->reversed_at) || ($v->document_status ?? '') === 'reversed';
                        $vPayload = (array) $v;
                        $vPayload['amount_in_words'] = \App\Services\Platform\PrintTemplateService::amountInWords(
                            (float) ($v->amount ?? 0),
                            (string) ($v->currency ?? $vCurrency),
                            app()->getLocale()
                        );
                    @endphp
                    <tr class="hover:bg-gray-50 transition voucher-row {{ $vReversed ? 'opacity-75 bg-rose-50/30' : '' }}" data-type="{{ $v->type }}">
                        <td class="py-3.5 px-4 font-mono font-bold text-[#1F2E4A]">
                            <div class="bidi-ltr">{{ $v->voucher_no }}</div>
                            <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[9px] font-sans font-bold {{ $vReversed ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                {{ $vReversed ? t('معكوس') : t('مرحّل') }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $v->type === 'receipt' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' }}">
                                {{ $v->type === 'receipt' ? t('سند قبض') : t('سند صرف') }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4 font-bold text-gray-800">{{ $v->contact_name }}</td>
                        <td class="py-3.5 px-4 text-slate-600"><span class="font-mono bidi-ltr">{{ $v->date }}</span></td>
                        <td class="py-3.5 px-4">
                            @if($v->payment_type === 'cash')
                                <span class="px-2 py-0.5 bg-gray-100 rounded text-gray-700 font-semibold">{{ t('نقداً (كاش)') }}</span>
                            @elseif($v->payment_type === 'cheque')
                                <span class="px-2 py-0.5 bg-blue-100 text-blue-800 rounded font-bold">{{ t('شيك #') }}<span class="font-mono bidi-ltr">{{ $v->cheque_no }}</span> ({{ $v->bank_name ?? t('البنك العربي') }})</span>
                            @else
                                <span class="px-2 py-0.5 bg-purple-100 text-purple-800 rounded font-bold">{{ t('حوالة بنكية') }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 font-mono font-black text-sm text-gray-900">
                            <span class="bidi-ltr">{{ number_format((float) $v->amount, 3) }} {{ $v->currency }}</span>
                        </td>
                        <td class="py-3.5 px-4 text-slate-600 max-w-xs truncate">{{ $v->statement }}</td>
                        <td class="py-3.5 px-4 text-center no-print">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" onclick='openVoucherPrint(@json($vPayload))' class="px-2.5 py-1 bg-gray-100 hover:bg-[#1F2E4A] hover:text-white rounded text-[11px] font-bold transition inline-flex items-center gap-1 cursor-pointer">
                                    <i class="bi bi-printer"></i> {{ t('طباعة') }}
                                </button>
                                <button type="button" onclick='openJournalEntryModal("voucher", {{ (int) $v->id }}, @json($v->voucher_no))' class="px-2.5 py-1 bg-emerald-50 text-emerald-800 hover:bg-emerald-700 hover:text-white border border-emerald-200 rounded text-[11px] font-bold transition inline-flex items-center gap-1 cursor-pointer">
                                    <i class="bi bi-journal-text"></i> {{ t('عرض القيد') }}
                                </button>
                                @if(!$vReversed)
                                    <button type="button" onclick='openReverseVoucherModal({{ (int) $v->id }}, @json($v->voucher_no))' class="px-2.5 py-1 bg-rose-50 text-rose-700 hover:bg-rose-700 hover:text-white border border-rose-200 rounded text-[11px] font-bold transition cursor-pointer">
                                        {{ t('عكس') }}
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100 no-print">{{ $vouchers->links() }}</div>
    </div>
</div>

<!-- Modal: Cashbox-to-Cashbox / Treasury Transfer (Hesabate 2_7i parity) -->
@php
    $treasuryAccounts = \Illuminate\Support\Facades\DB::table('accounts')
        ->where('tenant_id', $tenant->id ?? 1)
        ->where('type', 'asset')
        ->orderBy('code')
        ->get();
@endphp
<div id="treasuryTransferModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4 my-8" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('سند تحويل بين الصناديق والبنوك') }}</h3>
            <button type="button" onclick="document.getElementById('treasuryTransferModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>
        <form action="{{ route('erp.treasury.transfer') }}" method="POST" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-semibold mb-1">{{ t('التاريخ') }}</label>
                <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
            </div>
            <div>
                <label class="block font-semibold mb-1">{{ t('من صندوق / حساب (المصدر)') }}</label>
                <select name="from_account_id" required class="w-full p-2 border rounded-lg bg-gray-50 font-bold">
                    @foreach($treasuryAccounts as $ta)
                        <option value="{{ $ta->id }}">{{ $ta->code }} — {{ $ta->name }} ({{ number_format($ta->balance, 3) }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">{{ t('إلى صندوق / حساب (الوجهة)') }}</label>
                <select name="to_account_id" required class="w-full p-2 border rounded-lg bg-gray-50 font-bold">
                    @foreach($treasuryAccounts as $idx => $ta)
                        <option value="{{ $ta->id }}" {{ $idx === 1 ? 'selected' : '' }}>{{ $ta->code }} — {{ $ta->name }} ({{ number_format($ta->balance, 3) }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">{{ t('المبلغ') }} ({{ $vCurrency }})</label>
                <input type="number" step="0.001" min="0.001" name="amount" required placeholder="0.000" class="w-full p-2 border rounded-lg bg-gray-50 font-mono font-bold">
            </div>
            <div>
                <label class="block font-semibold mb-1">{{ t('البيان / الملاحظات') }}</label>
                <input type="text" name="narration" placeholder="{{ t('تغذية الصندوق أو إيداع بنكي...') }}" class="w-full p-2 border rounded-lg bg-gray-50">
            </div>
            <div class="pt-2 flex justify-end gap-2 border-t">
                <button type="button" onclick="document.getElementById('treasuryTransferModal').classList.add('hidden')" class="px-4 py-2 bg-gray-100 text-gray-700 font-bold rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg shadow">{{ t('ترحيل التحويل') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: New Voucher Form -->
<div id="newVoucherModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('تحرير سند قبض أو صرف جديد') }}</h3>
            <button onclick="document.getElementById('newVoucherModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>

        <form action="{{ route('erp.vouchers.store') }}" method="POST" class="space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('نوع السند') }}</label>
                    <select name="type" class="w-full p-2.5 border rounded-lg bg-gray-50">
                        <option value="receipt">{{ t('سند قبض (استلام أموال / شيك)') }}</option>
                        <option value="payment">{{ t('سند صرف (دفع أموال / مصاريف)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('وصلنا من / صُرف إلى') }}</label>
                    <input type="text" name="contact_name" required placeholder="{{ t('اسم العميل أو المستفيد') }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('المبلغ المالي') }}</label>
                    <input type="number" step="0.001" name="amount" required placeholder="0.000" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono font-bold text-[#1F2E4A]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('طريقة القبض / الصرف') }}</label>
                    <select name="payment_type" id="vPaymentType" onchange="toggleChequeFields(this.value)" class="w-full p-2.5 border rounded-lg bg-gray-50">
                        <option value="cash">{{ t('نقداً (الصندوق العام)') }}</option>
                        <option value="cheque">{{ t('شيك بنكي مؤجل / حال') }}</option>
                        <option value="bank_transfer">{{ t('حوالة بنكية مباشرة') }}</option>
                    </select>
                </div>
            </div>

            <!-- Conditional Cheque Fields -->
            <div id="chequeFieldsSection" class="hidden p-3 bg-blue-50 border border-blue-200 rounded-xl space-y-2 text-xs">
                <span class="font-bold text-blue-900 block">{{ t('بيانات الشيك البنكي:') }}</span>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-[11px] mb-1">{{ t('اسم البنك') }}</label>
                        <input type="text" name="bank_name" value="البنك العربي" class="w-full p-2 border rounded bg-white">
                    </div>
                    <div>
                        <label class="block text-[11px] mb-1">{{ t('رقم الشيك') }}</label>
                        <input type="text" name="cheque_no" placeholder="8849201" class="w-full p-2 border rounded bg-white font-mono">
                    </div>
                    <div>
                        <label class="block text-[11px] mb-1">{{ t('تاريخ الاستحقاق') }}</label>
                        <input type="date" name="cheque_due_date" value="{{ date('Y-m-d') }}" class="w-full p-2 border rounded bg-white font-mono">
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold mb-1">{{ t('وذلك لقاء / البيان والشرح') }}</label>
                <textarea name="statement" required rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full text-xs p-2.5 border rounded-lg bg-gray-50"></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t">
                <button type="button" onclick="document.getElementById('newVoucherModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('ترحيل السند المالي') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Printable Voucher Preview (QA-012 VOID + QA-029 Tafqeet & Cheque Bank/Due Date + QA-085 BiDi) -->
<div id="voucherPrintModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl space-y-4 my-8">
        <div id="printableVoucherArea" class="relative space-y-4 p-2 overflow-hidden" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
            <div id="vpVoidWatermark" class="hidden pointer-events-none select-none absolute inset-0 flex items-center justify-center z-10">
                <span class="text-5xl font-black tracking-widest text-rose-600/15 border-8 border-rose-600/20 px-6 py-2 rounded-2xl uppercase -rotate-12">VOID / REVERSED</span>
            </div>
            <div id="vpVoidBanner" class="hidden relative z-20 p-2.5 rounded-xl border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-xs print-avoid-break">
                <div>{{ t('سند مالي ملغى / معكوس (VOID / REVERSED)') }}</div>
                <div id="vpVoidReason" class="text-[11px] font-bold mt-0.5"></div>
            </div>

            <div class="flex justify-between items-start pb-3 border-b-2 border-[#1F2E4A] gap-3 print-avoid-break">
                <div class="flex items-start gap-2.5">
                    @if($vLogoSrc)
                        <img src="{{ $vLogoSrc }}" alt="{{ $vCompanyName }}" class="h-12 w-auto max-w-[100px] object-contain shrink-0">
                    @endif
                    <div>
                        <h3 class="text-base font-black text-[#1F2E4A]">{{ $vCompanyName }}</h3>
                        @if(!empty($tenant->tax_number))
                            <p class="text-[10px] text-slate-600">{{ t('الرقم الضريبي:') }} <span class="font-mono font-bold bidi-ltr">{{ $tenant->tax_number }}</span></p>
                        @endif
                        @if(!empty($tenant->address))
                            <p class="text-[10px] text-slate-600">{{ $tenant->address }}</p>
                        @endif
                        <span id="vpTypeBadge" class="inline-block px-2 py-0.5 rounded text-[10px] font-bold mt-1"></span>
                    </div>
                </div>
                <div class="text-end font-mono shrink-0">
                    <p id="vpNo" class="text-sm font-black text-gray-800 bidi-ltr"></p>
                    <p id="vpDate" class="text-xs text-slate-600 bidi-ltr"></p>
                </div>
            </div>

            <div class="space-y-2 text-xs">
                <div class="p-2.5 bg-gray-50 rounded border border-gray-200 flex justify-between gap-2">
                    <span class="text-slate-600 font-semibold" id="vpLabelContact"></span>
                    <strong id="vpContact" class="text-gray-900"></strong>
                </div>
                <div class="p-2.5 bg-gray-50 rounded border border-gray-200 space-y-1 print-totals print-avoid-break">
                    <div class="flex justify-between gap-2">
                        <span class="text-slate-600 font-semibold">{{ t('المبلغ المالي:') }}</span>
                        <span id="vpAmount" class="font-mono font-black text-sm text-[#1F2E4A] bidi-ltr"></span>
                    </div>
                    <div id="vpAmountWords" class="text-[11px] font-bold text-slate-700 border-t border-gray-200 pt-1"></div>
                </div>
                <div class="p-2.5 bg-gray-50 rounded border border-gray-200 flex justify-between gap-2">
                    <span class="text-slate-600 font-semibold">{{ t('طريقة القبض / الصرف:') }}</span>
                    <span id="vpMethod" class="font-bold"></span>
                </div>
                <div id="vpChequeDetails" class="hidden p-2.5 bg-blue-50/70 rounded border border-blue-200 grid grid-cols-3 gap-2 text-[11px] print-avoid-break">
                    <div>
                        <span class="text-slate-600 block text-[10px]">{{ t('اسم البنك') }}</span>
                        <strong id="vpChequeBank" class="text-gray-900"></strong>
                    </div>
                    <div>
                        <span class="text-slate-600 block text-[10px]">{{ t('رقم الشيك') }}</span>
                        <strong id="vpChequeNo" class="font-mono text-gray-900 bidi-ltr"></strong>
                    </div>
                    <div>
                        <span class="text-slate-600 block text-[10px]">{{ t('تاريخ الاستحقاق') }}</span>
                        <strong id="vpChequeDueDate" class="font-mono text-gray-900 bidi-ltr"></strong>
                    </div>
                </div>
                <div class="p-2.5 bg-gray-50 rounded border border-gray-200">
                    <span class="text-slate-600 font-semibold block mb-1">{{ t('وذلك لقاء / البيان:') }}</span>
                    <p id="vpStatement" class="text-gray-800 leading-relaxed"></p>
                </div>
            </div>

            <div class="flex justify-between items-center pt-6 border-t text-xs text-center text-slate-600 font-semibold print-signatures print-avoid-break">
                <div>
                    <p class="mb-4">{{ t('توقيع أمين الصندوق / المحاسب') }}</p>
                    <p class="border-t border-dashed border-gray-400 w-36 mx-auto"></p>
                </div>
                <div>
                    <p class="mb-4">{{ t('توقيع المستلم / العميل') }}</p>
                    <p class="border-t border-dashed border-gray-400 w-36 mx-auto"></p>
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t no-print">
            <button type="button" onclick="document.getElementById('voucherPrintModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-slate-600 bg-gray-100 rounded-lg cursor-pointer">{{ t('إغلاق') }}</button>
            <button type="button" onclick="watheeqPrint('printableVoucherArea', 'a4')" class="px-5 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow inline-flex items-center gap-1.5 cursor-pointer">
                <i class="bi bi-printer"></i> {{ t('طباعة السند') }}
            </button>
        </div>
    </div>
</div>

<!-- Modal: Reverse Voucher -->
<div id="reverseVoucherModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-rose-700">{{ t('عكس السند المالي') }} <span id="revVoucherNo" class="font-mono"></span></h3>
            <button type="button" onclick="document.getElementById('reverseVoucherModal').classList.add('hidden')" class="text-gray-400 text-xl font-bold">&times;</button>
        </div>
        <form id="reverseVoucherForm" method="POST" action="" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('سبب العكس (إلزامي، 5 أحرف على الأقل):') }}</label>
                <input type="text" name="reason" id="revVoucherReason" required minlength="5" maxlength="500" placeholder="{{ t('سبب عكس السند...') }}" class="w-full p-2.5 border rounded-lg bg-gray-50">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t">
                <button type="button" onclick="document.getElementById('reverseVoucherModal').classList.add('hidden')" class="px-4 py-2 font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 font-bold text-white bg-rose-700 hover:bg-rose-800 rounded-lg shadow">{{ t('تأكيد عكس السند') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleChequeFields(val) {
        const sec = document.getElementById('chequeFieldsSection');
        if (val === 'cheque') {
            sec.classList.remove('hidden');
        } else {
            sec.classList.add('hidden');
        }
    }

    function filterVoucherTable() {
        const query = document.getElementById('searchVoucherTable').value.toLowerCase();
        const rows = document.querySelectorAll('.voucher-row');
        rows.forEach(r => {
            const text = r.innerText.toLowerCase();
            r.style.display = text.includes(query) ? '' : 'none';
        });
    }

    function filterVoucherType(type) {
        const rows = document.querySelectorAll('.voucher-row');
        rows.forEach(r => {
            if (type === 'all' || r.dataset.type === type) {
                r.style.display = '';
            } else {
                r.style.display = 'none';
            }
        });
    }

    function openReverseVoucherModal(vId, vNo) {
        document.getElementById('revVoucherNo').innerText = vNo || '';
        document.getElementById('revVoucherReason').value = '';
        document.getElementById('reverseVoucherForm').action = '/vouchers/' + encodeURIComponent(vId) + '/reverse';
        document.getElementById('reverseVoucherModal').classList.remove('hidden');
    }

    function openVoucherPrint(v) {
        const isRev = Boolean(v.reversed_at || v.document_status === 'reversed');
        document.getElementById('vpVoidWatermark')?.classList.toggle('hidden', !isRev);
        document.getElementById('vpVoidBanner')?.classList.toggle('hidden', !isRev);
        const reasonEl = document.getElementById('vpVoidReason');
        if (reasonEl) reasonEl.textContent = v.reversal_reason ? (@json(t('السبب: ')) + v.reversal_reason) : '';

        document.getElementById('vpNo').innerText = v.voucher_no || '';
        document.getElementById('vpDate').innerText = v.date || '';
        document.getElementById('vpContact').innerText = v.contact_name || '';
        document.getElementById('vpLabelContact').innerText = v.type === 'receipt' ? @json(t('وصلنا من السيد / الشركة:')) : @json(t('صُرف إلى السيد / الشركة:'));
        document.getElementById('vpAmount').innerText = parseFloat(v.amount || 0).toFixed(3) + ' ' + (v.currency || @json($vCurrency));

        const wordsEl = document.getElementById('vpAmountWords');
        if (wordsEl) {
            wordsEl.textContent = v.amount_in_words || '';
            wordsEl.style.display = v.amount_in_words ? 'block' : 'none';
        }

        document.getElementById('vpMethod').innerText = v.payment_type === 'cash'
            ? @json(t('نقداً (كاش)'))
            : (v.payment_type === 'cheque' ? (@json(t('شيك رقم ')) + (v.cheque_no || '—')) : @json(t('حوالة بنكية')));

        const chequeBox = document.getElementById('vpChequeDetails');
        if (chequeBox) {
            if (v.payment_type === 'cheque') {
                chequeBox.classList.remove('hidden');
                document.getElementById('vpChequeBank').textContent = v.bank_name || '—';
                document.getElementById('vpChequeNo').textContent = v.cheque_no || '—';
                document.getElementById('vpChequeDueDate').textContent = v.cheque_due_date || '—';
            } else {
                chequeBox.classList.add('hidden');
            }
        }

        document.getElementById('vpStatement').innerText = v.statement || '';

        const badge = document.getElementById('vpTypeBadge');
        if (isRev) {
            badge.innerText = @json(t('ملغى / معكوس (VOID)'));
            badge.className = 'inline-block px-2 py-0.5 rounded text-[10px] font-bold mt-1 bg-rose-100 text-rose-800 border border-rose-300';
        } else if (v.type === 'receipt') {
            badge.innerText = @json(t('سند قبض مالي معتمد'));
            badge.className = 'inline-block px-2 py-0.5 rounded text-[10px] font-bold mt-1 bg-emerald-100 text-emerald-800';
        } else {
            badge.innerText = @json(t('سند صرف مالي معتمد'));
            badge.className = 'inline-block px-2 py-0.5 rounded text-[10px] font-bold mt-1 bg-red-100 text-red-800';
        }

        document.getElementById('voucherPrintModal').classList.remove('hidden');
    }
</script>
@endsection


