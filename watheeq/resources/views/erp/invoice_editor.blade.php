@extends('layouts.app')

@section('title', ($type === 'purchase' ? 'فاتورة مشتريات' : ($type === 'return_sale' ? 'مردودات مبيعات' : ($type === 'return_purchase' ? 'مردودات مشتريات' : 'فاتورة مبيعات'))) . ' | وثيق ERP')

@section('content')
<div class="space-y-3 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <form method="POST" action="{{ route('erp.invoices.store') }}" id="watheeqInvoiceForm">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="settlement_type" id="hiddenSettlementType" value="credit">
        <input type="hidden" name="settlement_data" id="hiddenSettlementData" value="">

        <!-- Top Tool Command Ribbon -->
        <div class="bg-white p-2 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
            <div class="flex items-center gap-1.5 flex-wrap">
                <!-- Navigation controls (الأول، السابق، استعلام، التالي، الأخير) -->
                <button type="button" onclick="navigateInvoice('first')" title="{{ t('السند الأول') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">
                    |&lt;&lt;
                </button>
                <button type="button" onclick="navigateInvoice('prev')" title="{{ t('السند السابق') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">
                    &lt;&lt;
                </button>
                <button type="button" onclick="openInvoiceQueryModal()" class="px-3 py-1.5 bg-sky-50 hover:bg-sky-100 text-sky-800 rounded font-bold border border-sky-200 transition">
                    {{ t('استعلام') }}
                </button>
                <button type="button" onclick="navigateInvoice('next')" title="{{ t('السند التالي') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">
                    &gt;&gt;
                </button>
                <button type="button" onclick="navigateInvoice('last')" title="{{ t('السند الأخير') }}" class="px-2.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition font-mono">
                    &gt;&gt;|
                </button>

                <div class="h-6 w-px bg-gray-300 mx-1"></div>

                <button type="submit" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold shadow-sm transition">
                    {{ t('حفظ') }}
                </button>
                <button type="button" onclick="window.print()" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('طباعة') }}
                </button>
                <button type="button" onclick="confirmPostInvoice()" class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 rounded font-bold border border-emerald-300 transition">
                    {{ t('ترحيل') }}
                </button>
                <button type="button" onclick="cloneLoadedInvoice()" title="{{ t('إنشاء فاتورة جديدة بنفس البنود') }}" class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-800 rounded font-bold border border-amber-300 transition">
                    {{ t('جديد مشابه') }}
                </button>
                <button type="button" id="btnViewInvoiceJe" onclick="viewLoadedInvoiceJournal()" class="hidden px-3 py-1.5 bg-teal-50 hover:bg-teal-100 text-teal-800 rounded font-bold border border-teal-300 transition">
                    {{ t('عرض القيد') }}
                </button>
                <a href="{{ route('erp.invoices.editor', ['type' => $type]) }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('جديد') }}
                </a>
                <button type="button" onclick="resetForm()" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded font-bold border border-rose-200 transition">
                    {{ t('إلغاء') }}
                </button>
                <button type="button" onclick="openAttachmentsModal()" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                    {{ t('مرفقات') }}
                </button>
                <button type="button" onclick="exportToExcel()" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded font-bold transition">
                    {{ t('إكسل') }}
                </button>
                <button type="button" onclick="openPrintSpecialModal()" class="px-3 py-1.5 bg-purple-50 hover:bg-purple-100 text-purple-800 rounded font-bold border border-purple-200 transition">
                    {{ t('طباعة بيانات خاصة') }}
                </button>
            </div>

            <div class="flex items-center gap-3">
                <span id="invoiceEditorStatusBadge" class="px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]">
                    {{ t('جديد') }}
                </span>
                <span class="font-bold text-gray-800 text-sm">
                    {{ $type === 'purchase' ? t('فاتورة مشتريات') : ($type === 'return_sale' ? t('مردودات مبيعات') : ($type === 'return_purchase' ? t('مردودات مشتريات') : t('فاتورة مبيعات ضريبية'))) }}
                </span>
            </div>
        </div>

        <!-- Master Document Header Meta Box -->
        <div class="bg-[#F8F9FA] p-3.5 rounded-xl border border-gray-200 shadow-sm space-y-2.5">
            <!-- Row 1: رقم الفاتورة، التاريخ، العميل/المورد -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-24 font-bold text-gray-600 text-left">{{ t('رقم الفاتورة:') }}</span>
                    <input type="text" name="invoice_no" id="invoiceNoInput" value="INV-{{ date('Ymd') }}-{{ sprintf('%03d', $nextInvoiceNo) }}" readonly class="flex-1 bg-white border border-gray-300 rounded px-2.5 py-1 font-mono font-bold text-gray-800">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-16 font-bold text-gray-600 text-left">{{ t('تاريخها:') }}</span>
                    <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-mono text-gray-800">
                </div>

                <div class="md:col-span-6 flex items-center gap-1.5 min-w-0">
                    <span class="w-16 shrink-0 font-bold text-gray-600">{{ $type === 'purchase' ? t('المورد:') : t('العميل:') }}</span>
                    <select name="contact_id" id="contactSelect" onchange="updateContactBalance()" required class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                        @foreach($contacts as $c)
                            <option value="{{ $c->id }}" data-balance="{{ $c->balance }}">{{ $c->name }} {{ t('(رصيد:') }} {{ number_format($c->balance, 3) }} {{ $tenant->currency ?? 'JOD' }})</option>
                        @endforeach
                    </select>
                    <button type="button" onclick="openQuickContactModal('invoice')" title="{{ t('إضافة طرف جديد بسرعة') }}" class="px-2 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-black text-xs shrink-0">+</button>
                    <button type="button" onclick="openSelectedContactStatement()" title="{{ t('كشف حساب العميل') }}" class="px-2 py-1 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded font-bold text-xs shrink-0">📄</button>
                    <input type="text" id="contactBalanceField" placeholder="{{ t('الرصيد القائم...') }}" readonly class="w-28 shrink-0 bg-gray-100 border border-gray-300 rounded px-2 py-1 font-mono text-[11px] text-gray-700 font-bold text-center">
                </div>
            </div>

            <!-- Row 2: دفتر السندات، العملة، سعر الصرف، سند يدوي، المستودع -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="w-24 font-bold text-gray-600 text-left">{{ t('دفتر السندات:') }}</span>
                    <select class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option>{{ t('الدفتر الرئيسي المعتمد') }}</option>
                        <option>{{ t('دفتر المبيعات الخارجية') }}</option>
                    </select>
                </div>

                <div class="md:col-span-2 flex items-center gap-1.5">
                    <span class="font-bold text-gray-600">{{ t('العملة:') }}</span>
                    <select name="currency_code" id="currencySelect" onchange="updateExchangeRate()" class="flex-1 bg-white border border-gray-300 rounded px-1.5 py-1 font-bold font-mono">
                        <option value="JOD" data-rate="1.000">JOD</option>
                        <option value="USD" data-rate="0.709">USD</option>
                        <option value="EUR" data-rate="0.770">EUR</option>
                        <option value="SAR" data-rate="0.189">SAR</option>
                        <option value="AED" data-rate="0.193">AED</option>
                    </select>
                </div>

                <div class="md:col-span-2 flex items-center gap-1.5">
                    <span class="font-bold text-gray-600">{{ t('سعر الصرف:') }}</span>
                    <input type="number" step="0.0001" name="exchange_rate" id="exchangeRateInput" value="1.0000" class="w-24 bg-white border border-gray-300 rounded px-1.5 py-1 font-mono font-bold text-center">
                </div>

                <div class="md:col-span-2 flex items-center gap-2">
                    <span class="font-bold text-gray-600">{{ t('سند يدوي:') }}</span>
                    <input type="text" placeholder="{{ t('رقم دفتري') }}" class="w-24 bg-white border border-gray-300 rounded px-2 py-1 font-mono">
                </div>

                <div class="md:col-span-3 flex items-center gap-2">
                    <span class="font-bold text-gray-600">{{ t('المستودع الرئيسي:') }}</span>
                    <select name="warehouse_id" class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                        <option value="1">{{ t('المستودع الرئيسي - عمان') }}</option>
                        <option value="2">{{ t('مستودع المعرض / صالة العرض') }}</option>
                        <option value="3">{{ t('مستودع فرع إربد') }}</option>
                    </select>
                </div>
            </div>

            <!-- Row 3: مركز التكلفة، المندوب، والتصنيف الضريبي -->
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
                <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                    <span class="shrink-0 font-bold text-gray-600">{{ t('مركز التكلفة:') }}</span>
                    <select name="cost_center_id" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                        <option value="">{{ t('بدون مركز تكلفة محدد') }}</option>
                        @foreach($costCenters as $cc)
                            <option value="{{ $cc->id }}">{{ $cc->name }} ({{ $cc->code }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-4 flex items-center gap-2 min-w-0">
                    <span class="shrink-0 font-bold text-gray-600">{{ t('المندوب:') }}</span>
                    <input type="text" placeholder="{{ t('اسم المندوب أو البائع') }}" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                </div>

                <div class="md:col-span-4 flex items-center justify-between gap-3 bg-white p-1.5 rounded-lg border">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-gray-600">{{ t('التصنيف:') }}</span>
                        <select class="bg-gray-50 border border-gray-300 rounded px-2 py-0.5 font-bold text-[11px]">
                            <option>{{ t('خاضع للضريبة العامة 16%') }}</option>
                            <option>{{ t('معفى ضريبياً') }}</option>
                            <option>{{ t('نسبة الصفر 0%') }}</option>
                        </select>
                    </div>

                    <!-- Hesabate Tax Inclusive Checkbox -->
                    <label class="flex items-center gap-1.5 text-emerald-800 font-black cursor-pointer bg-emerald-50 px-2 py-0.5 rounded border border-emerald-300 text-[11px]">
                        <input type="checkbox" name="is_tax_inclusive" id="isTaxInclusive" onchange="calculateTotals()" class="w-3.5 h-3.5 text-emerald-600 rounded">
                        <span>{{ t('شامل الضريبة') }}</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Hardware Barcode & QR Scanner Bar -->
        <div class="bg-blue-50/70 p-2.5 rounded-xl border border-blue-200/80 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2.5 no-print">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                <span class="text-xs font-bold text-[#1F2E4A]">{{ t('مسح رمز QR أو الباركود لإضافة المادة فورياً:') }}</span>
            </div>
            <div class="flex items-center gap-2 w-full sm:w-auto flex-1 sm:max-w-md">
                <input 
                    type="text" 
                    id="invoiceBarcodeInput" 
                    placeholder="{{ t('امسح الباركود / QR بجهاز القارئ (Scanner) أو اكتب واضغط Enter...') }}"
                    class="flex-1 px-3 py-1 text-xs bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#1F2E4A] font-mono font-bold"
                >
                <button type="button" onclick="openInvoiceCameraModal()" class="px-2.5 py-1 bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 text-[11px] font-bold rounded-lg whitespace-nowrap transition">
                    {{ t('كاميرا') }}
                </button>
            </div>
        </div>

        <!-- Master Line Items Table -->
        @php $fmtEditorTax = rtrim(rtrim(number_format((float) ($tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.'); @endphp
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs" id="itemsTable">
                    <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                        <tr>
                            <th class="py-2 px-2 text-center w-8">#</th>
                            <th class="py-2 px-2 w-28">{{ t('رقم المادة') }}</th>
                            <th class="py-2 px-3 min-w-[200px]">{{ t('اسم المادة / الصنف') }}</th>
                            <th class="py-2 px-2 w-32">{{ t('المخزن') }}</th>
                            <th class="py-2 px-2 w-24">{{ t('الوحدة') }}</th>
                            <th class="py-2 px-2 w-20 text-center">{{ t('الكمية') }}</th>
                            <th class="py-2 px-2 w-24 text-center font-mono">{{ t('التاريخ') }}</th>
                            <th class="py-2 px-2 w-20 text-center font-mono">Batch</th>
                            <th class="py-2 px-2 w-24 text-left font-mono">{{ t('السعر') }}</th>
                            <th class="py-2 px-2 w-20 text-left font-mono">{{ t('الخصم') }}</th>
                            <th class="py-2 px-2 w-28 min-w-[110px] text-left font-mono">{{ t('الضريبة %') }}</th>
                            <th class="py-2 px-3 w-28 text-left font-mono">{{ t('المجموع') }}</th>
                            <th class="py-2 px-2 text-center w-10">{{ t('حذف') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 font-medium" id="invoiceRows">
                        <!-- Dynamic Item Row 0 -->
                        <tr class="hover:bg-gray-50/80 transition" id="row_0">
                            <td class="py-1.5 px-2 text-center font-mono text-gray-400">1</td>
                            <td class="py-1.5 px-2">
                                <div class="relative flex items-center">
                                    <input type="text" name="items[0][code]" id="code_0" placeholder="{{ t('رقم المادة') }}" onchange="fillFromCode(this)" class="w-full bg-white border border-gray-300 rounded px-1.5 pe-7 py-1 font-mono text-[11px]">
                                    <button type="button" onclick="openProductSelector(0)" class="absolute end-1.5 text-gray-400 hover:text-gray-700" title="{{ t('بحث عن صنف') }}">🔍</button>
                                </div>
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="text" name="items[0][name]" id="name_0" placeholder="{{ t('اسم المادة') }}" required class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
                            </td>
                            <td class="py-1.5 px-2">
                                <select name="items[0][warehouse_id]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                                    <option value="1">{{ t('الرئيسي') }}</option>
                                    <option value="2">{{ t('المعرض') }}</option>
                                </select>
                            </td>
                            <td class="py-1.5 px-2">
                                <select name="items[0][unit]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                                    <option value="قطعة">{{ t('قطعة') }}</option>
                                    <option value="صندوق">{{ t('صندوق') }}</option>
                                    <option value="كيلو">{{ t('كيلو') }}</option>
                                    <option value="متر">{{ t('متر') }}</option>
                                </select>
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="number" step="1" name="items[0][qty]" id="qty_0" value="1" min="1" oninput="calculateTotals()" required class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-center font-mono font-bold">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="date" name="items[0][expiry_date]" value="" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[10px]">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="text" name="items[0][batch_no]" placeholder="B-101" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="number" step="0.001" name="items[0][price]" id="price_0" value="0.000" min="0" oninput="calculateTotals()" required class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-left font-mono font-bold">
                            </td>
                            <td class="py-1.5 px-2">
                                <input type="number" step="0.5" id="disc_0" value="0.0" min="0" max="100" oninput="calculateTotals()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-left font-mono">
                            </td>
                            <td class="py-1.5 px-2">
                                <select name="items[0][tax_rate]" oninput="calculateTotals()" onchange="calculateTotals()" class="w-full min-w-[105px] bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px] font-mono">
                                    <option value="">{{ t('افتراضي') }} ({{ $fmtEditorTax }}%)</option>
                                    <option value="16">16%</option><option value="8">8%</option><option value="4">4%</option><option value="0">{{ t('0% (معفى/صفري)') }}</option>
                                </select>
                            </td>
                            <td class="py-1.5 px-3 text-end font-mono font-black text-[#1F2E4A] bg-[#1F2E4A]/5" id="total_0">
                                0.000
                            </td>
                            <td class="py-1.5 px-2 text-center">
                                <button type="button" onclick="removeRow(0)" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">×</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="p-2 border-t border-gray-200 bg-gray-50 flex justify-between items-center no-print">
                <button type="button" onclick="addNewRow()" class="px-3 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-xs font-bold transition">
                    {{ t('+ إضافة سطر مادة جديد') }}
                </button>
                <span class="text-xs text-gray-500 font-mono">{{ t('عدد المواد:') }} <span id="itemsCount" class="font-bold text-gray-800">1</span></span>
            </div>
        </div>

        <!-- Master Footer Totals Box -->
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">

                <!-- Left Column: ملاحظات الفاتورة وحساب المبيعات -->
                <div class="md:col-span-5 space-y-2">
                    <div class="flex items-center gap-2">
                        <span class="w-24 font-bold text-gray-600 text-left">{{ $type === 'purchase' ? t('حساب المشتريات:') : t('حساب المبيعات:') }}</span>
                        <select class="flex-1 bg-white border border-gray-300 rounded px-2 py-1 text-xs">
                            @if($type === 'purchase')
                                <option>{{ t('501 - المشتريات وتكلفة البضاعة') }}</option>
                            @else
                                <option>{{ t('401 - إيرادات المبيعات') }}</option>
                            @endif
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('ملاحظات الفاتورة:') }}</label>
                        <textarea name="notes" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}" class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2 text-xs"></textarea>
                    </div>
                </div>

                <!-- Middle Column: طرق التسديد (Hesabate Style Prominent Blue Button) -->
                <div class="md:col-span-3 flex flex-col justify-center items-center h-full p-3 bg-gray-50 rounded-xl border border-gray-200 space-y-2">
                    <span class="text-xs font-bold text-gray-600">{{ t('طريقة الدفع والتسوية:') }}</span>
                    <select name="payment_method" id="paymentMethodSelect" onchange="syncPaymentMethodFromSelect()" class="w-full bg-white border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs font-bold text-gray-800">
                        <option value="credit" selected>{{ t('آجل على الحساب') }}</option>
                        <option value="cash">{{ t('نقداً (الصندوق)') }}</option>
                        <option value="card">{{ t('بطاقة / فيزا') }}</option>
                        <option value="cheque">{{ t('شيك بنكي') }}</option>
                        <option value="bank_transfer">{{ t('تحويل بنكي') }}</option>
                    </select>
                    <button type="button" onclick="openSettlementModal()" class="w-full py-2 px-4 bg-gradient-to-r from-sky-500 to-blue-600 hover:from-sky-600 hover:to-blue-700 text-white font-black text-sm rounded-xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2">
                        <span>💳</span>
                        <span>{{ t('طرق التسديد') }}</span>
                    </button>
                    <div id="settlementStatusBadge" class="text-[11px] font-bold text-gray-500">
                        {{ t('الحالة:') }} <span class="text-amber-600">{{ t('ذمم آجل (غير مسددة)') }}</span>
                    </div>
                </div>

                <!-- Right Column: مجاميع الفاتورة والضريبة الأردنية 16% -->
                <div class="md:col-span-4 space-y-1.5 bg-[#F8F9FA] p-3 rounded-xl border border-gray-200">
                    <div class="flex justify-between items-center text-xs">
                        <span class="font-bold text-gray-600">{{ t('المجموع قبل الخصم:') }}</span>
                        <span class="font-mono font-bold text-gray-800" id="dispSubtotalBeforeDisc">0.000</span>
                    </div>

                    <div class="flex justify-between items-center text-xs">
                        <span class="font-bold text-gray-600">{{ t('الخصم الممنوح:') }}</span>
                        <input type="hidden" name="discount_total" id="inputDiscountTotal" value="0.000">
                        <span class="font-mono font-bold text-rose-600" id="dispDiscountTotal">0.000</span>
                    </div>

                    <div class="flex justify-between items-center text-xs">
                        <span class="font-bold text-gray-600">{{ t('المجموع بعد الخصم:') }}</span>
                        <input type="hidden" name="subtotal" id="inputSubtotal" value="0.000">
                        <span class="font-mono font-bold text-gray-900" id="dispSubtotal">0.000</span>
                    </div>

                    <div class="flex justify-between items-center text-xs">
                        <span class="font-bold text-gray-600">{{ t('قيمة الضريبة (16% ISTD):') }}</span>
                        <input type="hidden" name="tax_total" id="inputTax" value="0.000">
                        <span class="font-mono font-bold text-[#1F2E4A]" id="dispTax">0.000</span>
                    </div>

                    <div class="border-t border-gray-300 pt-1.5 flex justify-between items-center text-sm">
                        <span class="font-black text-gray-900">{{ t('المجموع بعد الضريبة:') }}</span>
                        <input type="hidden" name="grand_total" id="inputGrandTotal" value="0.000">
                        <span class="font-mono font-black text-lg text-[#1F2E4A] bg-[#1F2E4A]/10 px-3 py-0.5 rounded-lg" id="dispGrandTotal">
                            0.000 {{ $tenant->currency ?? 'JOD' }}
                        </span>
                    </div>
                </div>

            </div>
        </div>

    </form>

</div>

<!-- Modal: طرق التسديد (Settlement Modal - Cash, Credit, Cheques) -->
<div id="settlementModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-xl w-full p-5 space-y-4 shadow-2xl" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-3">
            <div class="flex items-center gap-2">
                <span class="text-xl">💳</span>
                <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('طرق تسديد الفاتورة') }}</h4>
            </div>
            <button type="button" onclick="closeSettlementModal()" class="text-gray-400 hover:text-gray-700 font-bold text-sm">✕</button>
        </div>

        <div class="p-3 bg-blue-50/70 border border-blue-200 rounded-xl flex justify-between items-center">
            <span class="font-bold text-xs text-blue-900">{{ t('مجموع الفاتورة المستحق:') }}</span>
            <span class="font-mono font-black text-base text-[#1F2E4A]" id="modalDueAmount">0.000 {{ $tenant->currency ?? 'JOD' }}</span>
        </div>

        <!-- Settlement Options Tabs -->
        <div class="space-y-3">
            <div class="flex border-b text-xs font-bold">
                <button type="button" onclick="switchSettlementTab('credit')" id="tabCredit" class="flex-1 py-2 text-center border-b-2 border-[#1F2E4A] text-[#1F2E4A]">
                    {{ t('ذمم آجل (على الحساب)') }}
                </button>
                <button type="button" onclick="switchSettlementTab('cash')" id="tabCash" class="flex-1 py-2 text-center border-b-2 border-transparent text-gray-500 hover:text-gray-800">
                    {{ t('نقدي (الصندوق)') }}
                </button>
                <button type="button" onclick="switchSettlementTab('cheque')" id="tabCheque" class="flex-1 py-2 text-center border-b-2 border-transparent text-gray-500 hover:text-gray-800">
                    {{ t('شيك بنكي') }}
                </button>
            </div>

            <!-- Content Credit -->
            <div id="contentCredit" class="p-3 space-y-2 text-xs">
                <p class="text-gray-600">{{ t('سيتم ترحيل الفاتورة كـ') }} <span class="font-bold text-gray-800">{{ t('ذمم مدينة على حساب العميل') }}</span> {{ t('دون تحصيل نقدي فوري.') }}</p>
                <div class="flex items-center gap-2">
                    <span class="font-bold text-gray-600">{{ t('تاريخ الاستحقاق المتفق عليه:') }}</span>
                    <input type="date" id="creditDueDate" value="{{ date('Y-m-d', strtotime('+30 days')) }}" class="bg-white border rounded px-2 py-1 font-mono">
                </div>
            </div>

            <!-- Content Cash -->
            <div id="contentCash" class="hidden p-3 space-y-2 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-gray-600">{{ t('الصندوق المستلم:') }}</span>
                    <select id="cashRegisterSelect" class="flex-1 bg-white border rounded px-2 py-1 font-bold">
                        <option>{{ t('الصندوق الرئيسي (كاش)') }}</option>
                        <option>{{ t('صندوق المعرض والفرع') }}</option>
                    </select>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-gray-600">{{ t('المبلغ المقبوض:') }}</span>
                    <input type="number" step="0.001" id="cashReceivedInput" class="w-36 bg-white border rounded px-2 py-1 font-mono font-bold text-left">
                </div>
            </div>

            <!-- Content Cheque -->
            <div id="contentCheque" class="hidden p-3 space-y-2 text-xs">
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-bold text-gray-600 mb-1">{{ t('رقم الشيك:') }}</label>
                        <input type="text" id="chequeNoInput" placeholder="CHQ-00129" class="w-full bg-white border rounded px-2 py-1 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-600 mb-1">{{ t('اسم البنك المسحوب عليه:') }}</label>
                        <input type="text" id="chequeBankInput" placeholder="{{ t('البنك العربي / بنك الإسكان') }}" class="w-full bg-white border rounded px-2 py-1">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-600 mb-1">{{ t('تاريخ استحقاق الشيك:') }}</label>
                        <input type="date" id="chequeDueDateInput" value="{{ date('Y-m-d') }}" class="w-full bg-white border rounded px-2 py-1 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-600 mb-1">{{ t('قيمة الشيك:') }}</label>
                        <input type="number" step="0.001" id="chequeAmountInput" class="w-full bg-white border rounded px-2 py-1 font-mono font-bold text-left">
                    </div>
                </div>
            </div>
        </div>

        <div class="border-t pt-3 flex justify-end gap-2">
            <button type="button" onclick="closeSettlementModal()" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-lg text-xs">{{ t('إلغاء') }}</button>
            <button type="button" onclick="applySettlement()" class="px-5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg text-xs shadow-sm">{{ t('تثبيت طريقة التسديد') }}</button>
        </div>
    </div>
</div>

<!-- Product Catalog Selector Modal -->
<div id="productSelectorModal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full p-5 space-y-3 border border-gray-200">
        <div class="flex justify-between items-center border-b pb-2.5">
            <h3 class="font-black text-base text-[#1F2E4A]">{{ t('اختيار صنف من دليل المواد') }}</h3>
            <button type="button" onclick="closeProductSelector()" class="text-gray-400 hover:text-gray-700 text-xl font-bold">&times;</button>
        </div>
        <input type="text" id="productSearchInput" oninput="renderProductSelectorList()" placeholder="{{ t('ابحث برمز الصنف أو الاسم...') }}" class="w-full bg-gray-50 border border-gray-300 rounded-lg px-3 py-2 text-xs">
        <div class="max-h-72 overflow-y-auto border rounded-lg">
            <table class="w-full text-xs">
                <thead class="bg-gray-100 text-gray-700 font-bold">
                    <tr>
                        <th class="p-2">{{ t('الرمز') }}</th>
                        <th class="p-2">{{ t('اسم الصنف') }}</th>
                        <th class="p-2 text-center">{{ t('سعر البيع') }}</th>
                        <th class="p-2 text-center">{{ t('التكلفة') }}</th>
                        <th class="p-2"></th>
                    </tr>
                </thead>
                <tbody id="productSelectorBody" class="divide-y"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Inline Quick-Add Customer / Supplier Modal (Hesabate + shortcut parity) -->
<div id="quickContactModal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-5 space-y-3 border border-gray-200">
        <div class="flex justify-between items-center border-b pb-2.5">
            <h3 class="font-black text-sm text-[#1F2E4A]">{{ $type === 'purchase' ? t('إضافة مورد جديد سريع') : t('إضافة عميل جديد سريع') }}</h3>
            <button type="button" onclick="document.getElementById('quickContactModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 text-xl font-bold">&times;</button>
        </div>
        <div class="space-y-2.5 text-xs">
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('الاسم الكامل / اسم الشركة') }}</label>
                <input type="text" id="qcName" class="w-full bg-gray-50 border rounded-lg px-3 py-2 font-bold" placeholder="{{ t('مثال: شركة الأفق للتجارة') }}">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('رقم الهاتف') }}</label>
                    <input type="text" id="qcPhone" class="w-full bg-gray-50 border rounded-lg px-3 py-2 font-mono" placeholder="0790000000">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الرقم الضريبي') }}</label>
                    <input type="text" id="qcTaxId" class="w-full bg-gray-50 border rounded-lg px-3 py-2 font-mono" placeholder="100123456">
                </div>
            </div>
            <div id="qcError" class="hidden text-rose-700 font-bold text-[11px]"></div>
        </div>
        <div class="flex justify-end gap-2 pt-2 border-t">
            <button type="button" onclick="document.getElementById('quickContactModal').classList.add('hidden')" class="px-4 py-1.5 bg-gray-100 rounded-lg font-bold text-gray-700">{{ t('إلغاء') }}</button>
            <button type="button" onclick="submitQuickContact()" class="px-5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg font-bold">{{ t('حفظ وإدراج فوراً') }}</button>
        </div>
    </div>
</div>

<script>
    let rowIndex = 1;
    let currentSettlementTab = 'credit';

    document.addEventListener('DOMContentLoaded', function () {
        updateContactBalance();
        calculateTotals();
    });

    function updateContactBalance() {
        const select = document.getElementById('contactSelect');
        const selected = select.options[select.selectedIndex];
        const balance = selected ? selected.getAttribute('data-balance') : 0;
        document.getElementById('contactBalanceField').value = Number(balance).toLocaleString('en-US', {minimumFractionDigits: 3, maximumFractionDigits: 3}) + ' JOD';
    }

    function updateExchangeRate() {
        const sel = document.getElementById('currencySelect');
        const rate = sel.options[sel.selectedIndex].getAttribute('data-rate');
        document.getElementById('exchangeRateInput').value = rate || 1.0000;
        calculateTotals();
    }

    function calculateTotals() {
        let subtotalBeforeDisc = 0;
        let totalDiscount = 0;
        const isInclusive = document.getElementById('isTaxInclusive').checked;

        const rows = document.querySelectorAll('#invoiceRows tr');
        rows.forEach(function (row) {
            const qty = parseFloat(row.querySelector('input[id^="qty_"]').value) || 0;
            const price = parseFloat(row.querySelector('input[id^="price_"]').value) || 0;
            const discPercent = parseFloat(row.querySelector('input[id^="disc_"]').value) || 0;

            const rowGross = qty * price;
            const rowDisc = rowGross * (discPercent / 100);
            const rowNet = rowGross - rowDisc;

            subtotalBeforeDisc += rowGross;
            totalDiscount += rowDisc;

            const totalCell = row.querySelector('td[id^="total_"]');
            if (totalCell) {
                totalCell.innerText = rowNet.toFixed(3);
            }
        });

        const netAfterDisc = subtotalBeforeDisc - totalDiscount;
        const TENANT_RATE = {{ (float) ($tenant->tax_rate ?? 16) }};
        let taxAmount = 0;
        let grandTotal = 0;
        // Per-line rates (preview only; the server recomputes everything authoritatively)
        document.querySelectorAll('#invoiceRows tr').forEach(function (row) {
            const sel = row.querySelector('select[name$="[tax_rate]"]');
            const rate = sel && sel.value !== '' ? parseFloat(sel.value) : TENANT_RATE;
            const q = parseFloat(row.querySelector('input[id^="qty_"]').value) || 0;
            const p = parseFloat(row.querySelector('input[id^="price_"]').value) || 0;
            const d = parseFloat(row.querySelector('input[id^="disc_"]').value) || 0;
            const net = q * p * (1 - d / 100);
            taxAmount += isInclusive ? net - net / (1 + rate / 100) : net * rate / 100;
        });
        grandTotal = isInclusive ? netAfterDisc : netAfterDisc + taxAmount;

        const curr = document.getElementById('currencySelect').value;

        document.getElementById('dispSubtotalBeforeDisc').innerText = subtotalBeforeDisc.toFixed(3) + ' ' + curr;
        document.getElementById('dispDiscountTotal').innerText = totalDiscount.toFixed(3) + ' ' + curr;
        document.getElementById('inputDiscountTotal').value = totalDiscount.toFixed(3);

        document.getElementById('dispSubtotal').innerText = netAfterDisc.toFixed(3) + ' ' + curr;
        document.getElementById('inputSubtotal').value = netAfterDisc.toFixed(3);

        document.getElementById('dispTax').innerText = taxAmount.toFixed(3) + ' ' + curr;
        document.getElementById('inputTax').value = taxAmount.toFixed(3);

        document.getElementById('dispGrandTotal').innerText = grandTotal.toFixed(3) + ' ' + curr;
        document.getElementById('inputGrandTotal').value = grandTotal.toFixed(3);

        document.getElementById('modalDueAmount').innerText = grandTotal.toFixed(3) + ' ' + curr;
    }

    // The item code is the accountant's fastest input: typing a known code fills
    // the description and the right price (cost for purchases, sale for sales).
    const PRODUCT_CATALOG = @json($productCatalog);
    const IS_PURCHASE_DOC = {{ ($type ?? 'purchase') === 'purchase' ? 'true' : 'false' }};

    function escEditorHtml(v) {
        return String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    let activeProductRowIdx = 0;

    function openProductSelector(idx) {
        activeProductRowIdx = idx;
        const modal = document.getElementById('productSelectorModal');
        const inp = document.getElementById('productSearchInput');
        if (inp) inp.value = '';
        renderProductSelectorList();
        if (modal) modal.classList.remove('hidden');
        if (inp) inp.focus();
    }

    function closeProductSelector() {
        const modal = document.getElementById('productSelectorModal');
        if (modal) modal.classList.add('hidden');
    }

    function renderProductSelectorList() {
        const q = (document.getElementById('productSearchInput')?.value || '').trim().toLowerCase();
        const body = document.getElementById('productSelectorBody');
        if (!body) return;
        const entries = Object.entries(PRODUCT_CATALOG).filter(([code, p]) =>
            !q || code.includes(q) || (p.name || '').toLowerCase().includes(q)
        );
        if (!entries.length) {
            body.innerHTML = '<tr><td colspan="5" class="p-4 text-center text-gray-400">' + escEditorHtml(@json(t('لا توجد أصناف مطابقة'))) + '</td></tr>';
            return;
        }
        body.innerHTML = entries.map(([code, p]) => `
            <tr class="hover:bg-blue-50/60 cursor-pointer" data-code="${escEditorHtml(code)}" onclick="selectCatalogProduct(this.dataset.code)">
                <td class="p-2 font-mono font-bold text-[#1F2E4A]">${escEditorHtml((p.code || code).toUpperCase())}</td>
                <td class="p-2 font-bold text-gray-800">${escEditorHtml(p.name || '')}</td>
                <td class="p-2 text-center font-mono">${Number(p.sale || 0).toFixed(3)}</td>
                <td class="p-2 text-center font-mono">${Number(p.cost || 0).toFixed(3)}</td>
                <td class="p-2 text-center"><span class="px-2 py-0.5 bg-[#1F2E4A] text-white rounded text-[10px] font-bold">${escEditorHtml(@json(t('اختيار')))}</span></td>
            </tr>
        `).join('');
    }

    function selectCatalogProduct(codeKey) {
        const p = PRODUCT_CATALOG[codeKey];
        if (!p) return;
        const codeField = document.getElementById('code_' + activeProductRowIdx);
        const nameField = document.getElementById('name_' + activeProductRowIdx);
        const priceField = document.getElementById('price_' + activeProductRowIdx);
        if (codeField) codeField.value = (p.code || codeKey).toUpperCase();
        if (nameField) nameField.value = p.name || '';
        if (priceField) priceField.value = Number(IS_PURCHASE_DOC ? (p.cost || 0) : (p.sale || 0)).toFixed(3);
        calculateTotals();
        closeProductSelector();
    }

    function fillFromCode(input) {
        const key = (input.value || '').trim().toLowerCase();
        const product = PRODUCT_CATALOG[key];
        if (!product) { return; }
        const row = input.closest('tr');
        if (!row) { return; }
        const nameField = row.querySelector('input[name$="[name]"]');
        const priceField = row.querySelector('input[name$="[price]"]');
        if (nameField && !nameField.value.trim()) { nameField.value = product.name; }
        const price = IS_PURCHASE_DOC ? product.cost : product.sale;
        if (priceField && (!priceField.value || parseFloat(priceField.value) === 0)) {
            priceField.value = Number(price).toFixed(3);
            calculateTotals();
        }
    }

    function addNewRow() {
        const tbody = document.getElementById('invoiceRows');
        const count = tbody.querySelectorAll('tr').length;
        const newRow = document.createElement('tr');
        newRow.className = "hover:bg-gray-50/80 transition";
        newRow.id = "row_" + count;
        newRow.innerHTML = `
            <td class="py-1.5 px-2 text-center font-mono text-gray-400">${count + 1}</td>
            <td class="py-1.5 px-2">
                <div class="relative flex items-center">
                    <input type="text" name="items[${count}][code]" id="code_${count}" placeholder="{{ t('رقم المادة') }}" onchange="fillFromCode(this)" class="w-full bg-white border border-gray-300 rounded px-1.5 pe-7 py-1 font-mono text-[11px]">
                    <button type="button" onclick="openProductSelector(${count})" class="absolute end-1.5 text-gray-400 hover:text-gray-700" title="{{ t('بحث عن صنف') }}">🔍</button>
                </div>
            </td>
            <td class="py-1.5 px-2">
                <input type="text" name="items[${count}][name]" id="name_${count}" placeholder="{{ t('اسم المادة') }}" required class="w-full bg-white border border-gray-300 rounded px-2 py-1 font-bold text-gray-800">
            </td>
            <td class="py-1.5 px-2">
                <select name="items[${count}][warehouse_id]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                    <option value="1">{{ t('الرئيسي') }}</option>
                    <option value="2">{{ t('المعرض') }}</option>
                </select>
            </td>
            <td class="py-1.5 px-2">
                <select name="items[${count}][unit]" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-[11px]">
                    <option value="${@json(t('قطعة'))}">{{ t('قطعة') }}</option>
                    <option value="${@json(t('صندوق'))}">{{ t('صندوق') }}</option>
                    <option value="${@json(t('كيلو'))}">{{ t('كيلو') }}</option>
                    <option value="${@json(t('متر'))}">{{ t('متر') }}</option>
                </select>
            </td>
            <td class="py-1.5 px-2">
                <input type="number" step="1" name="items[${count}][qty]" id="qty_${count}" value="1" min="1" oninput="calculateTotals()" required class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-center font-mono font-bold">
            </td>
            <td class="py-1.5 px-2">
                <input type="date" name="items[${count}][expiry_date]" value="" class="w-full bg-white border border-gray-300 rounded px-1 py-1 font-mono text-[10px]">
            </td>
            <td class="py-1.5 px-2">
                <input type="text" name="items[${count}][batch_no]" placeholder="B-101" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 font-mono text-[11px]">
            </td>
            <td class="py-1.5 px-2">
                <input type="number" step="0.001" name="items[${count}][price]" id="price_${count}" value="0.000" min="0" oninput="calculateTotals()" required class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-left font-mono font-bold">
            </td>
            <td class="py-1.5 px-2">
                <input type="number" step="0.5" id="disc_${count}" value="0.0" min="0" max="100" oninput="calculateTotals()" class="w-full bg-white border border-gray-300 rounded px-1.5 py-1 text-left font-mono">
            </td>
            <td class="py-1.5 px-2">
                <select name="items[${count}][tax_rate]" onchange="calculateTotals()" class="w-full bg-white border border-gray-300 rounded px-1 py-1 text-[11px] font-mono">
                    <option value="">${@json(t('افتراضي'))}</option>
                    <option value="16">16%</option><option value="8">8%</option><option value="4">4%</option><option value="0">{{ t('0% (معفى/صفري)') }}</option>
                </select>
            </td>
            <td class="py-1.5 px-3 text-end font-mono font-black text-[#1F2E4A] bg-[#1F2E4A]/5" id="total_${count}">
                0.000
            </td>
            <td class="py-1.5 px-2 text-center">
                <button type="button" onclick="removeRow(${count})" class="text-rose-600 hover:text-rose-800 font-bold px-1.5 py-0.5 rounded text-sm">×</button>
            </td>
        `;
        tbody.appendChild(newRow);
        document.getElementById('itemsCount').innerText = tbody.querySelectorAll('tr').length;
    }

    function removeRow(idx) {
        const rows = document.querySelectorAll('#invoiceRows tr');
        if (rows.length > 1) {
            document.getElementById('row_' + idx).remove();
            calculateTotals();
            document.getElementById('itemsCount').innerText = document.querySelectorAll('#invoiceRows tr').length;
        } else {
            alert(@json(t('يجب الإبقاء على سطر مادة واحد على الأقل في الفاتورة.')));
        }
    }

    // Fast Settlement Modal
    function openSettlementModal() {
        calculateTotals();
        document.getElementById('settlementModal').classList.remove('hidden');
        document.getElementById('cashReceivedInput').value = document.getElementById('inputGrandTotal').value;
        document.getElementById('chequeAmountInput').value = document.getElementById('inputGrandTotal').value;
    }

    function closeSettlementModal() {
        document.getElementById('settlementModal').classList.add('hidden');
    }

    function syncPaymentMethodFromSelect() {
        const sel = document.getElementById('paymentMethodSelect');
        if (!sel) return;
        const val = sel.value || 'credit';
        document.getElementById('hiddenSettlementType').value = val;
        if (['credit', 'cash', 'cheque'].includes(val)) {
            currentSettlementTab = val;
        }
        updateSettlementBadge(val);
    }

    function updateSettlementBadge(method) {
        const badge = document.getElementById('settlementStatusBadge');
        if (!badge) return;
        if (method === 'credit') {
            badge.innerHTML = `${@json(t('الحالة:'))} <span class="text-amber-600 font-bold">${@json(t('ذمم آجل (على الحساب)'))}</span>`;
        } else if (method === 'cash') {
            badge.innerHTML = `${@json(t('الحالة:'))} <span class="text-emerald-700 font-bold">${@json(t('مسددة نقداً'))} (${@json(t('الصندوق'))})</span>`;
        } else if (method === 'card') {
            badge.innerHTML = `${@json(t('الحالة:'))} <span class="text-emerald-700 font-bold">${@json(t('بطاقة / فيزا'))}</span>`;
        } else if (method === 'bank_transfer') {
            badge.innerHTML = `${@json(t('الحالة:'))} <span class="text-blue-700 font-bold">${@json(t('تحويل بنكي'))}</span>`;
        } else if (method === 'cheque') {
            const chq = document.getElementById('chequeNoInput')?.value || @json(t('شيك بنكي'));
            badge.innerHTML = `${@json(t('الحالة:'))} <span class="text-blue-700 font-bold">${@json(t('مسددة بشيك'))} (${chq})</span>`;
        }
    }

    function switchSettlementTab(tab) {
        currentSettlementTab = tab;
        document.getElementById('hiddenSettlementType').value = tab;
        const sel = document.getElementById('paymentMethodSelect');
        if (sel) sel.value = tab;
        updateSettlementBadge(tab);
        ['credit', 'cash', 'cheque'].forEach(t => {
            const btn = document.getElementById('tab' + t.charAt(0).toUpperCase() + t.slice(1));
            const content = document.getElementById('content' + t.charAt(0).toUpperCase() + t.slice(1));
            if (t === tab) {
                btn.className = "flex-1 py-2 text-center border-b-2 border-[#1F2E4A] text-[#1F2E4A] font-bold";
                content.classList.remove('hidden');
            } else {
                btn.className = "flex-1 py-2 text-center border-b-2 border-transparent text-gray-500 hover:text-gray-800";
                content.classList.add('hidden');
            }
        });
    }

    function applySettlement() {
        document.getElementById('hiddenSettlementType').value = currentSettlementTab;
        const sel = document.getElementById('paymentMethodSelect');
        if (sel) sel.value = currentSettlementTab;
        updateSettlementBadge(currentSettlementTab);
        closeSettlementModal();
    }

    // Real Record Navigation (|<< << Query >> >>|), Clone & 1-Click GL Viewer (Hesabate Parity)
    let loadedInvoiceId = 0;
    let loadedInvoiceNo = '';
    const originalNewInvoiceNo = document.getElementById('invoiceNoInput')?.value || '';

    const DOC_TYPE = @json($type ?? 'sale');
    async function navigateInvoice(direction, queryText = '') {
        const params = new URLSearchParams({
            dir: direction,
            type: DOC_TYPE,
            current_id: String(loadedInvoiceId || 0),
        });
        if (queryText) params.set('q', queryText);
        try {
            const res = await fetch('/invoices/lookup?' + params.toString(), { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (!data.found || !data.invoice) {
                alert(data.message || @json(t('لم يتم العثور على فاتورة مطابقة.')));
                return;
            }
            hydrateInvoiceIntoEditor(data.invoice);
        } catch (err) {
            alert(@json(t('تعذر تحميل السند المطلوب.')));
        }
    }

    function hydrateInvoiceIntoEditor(inv) {
        loadedInvoiceId = inv.id;
        loadedInvoiceNo = inv.invoice_no;
        const noEl = document.getElementById('invoiceNoInput');
        if (noEl) noEl.value = inv.invoice_no;
        const dateEl = document.querySelector('#watheeqInvoiceForm input[name="date"]');
        if (dateEl && inv.date) dateEl.value = inv.date;
        const contactSel = document.getElementById('contactSelect');
        if (contactSel && inv.contact_id) {
            contactSel.value = String(inv.contact_id);
            updateContactBalance();
        }
        const notesEl = document.querySelector('#watheeqInvoiceForm textarea[name="notes"]');
        if (notesEl) notesEl.value = inv.notes || '';
        const tbody = document.getElementById('invoiceRows');
        if (tbody && Array.isArray(inv.items) && inv.items.length) {
            tbody.innerHTML = '';
            inv.items.forEach((it, idx) => {
                addNewRow();
                const rCode = document.getElementById('code_' + idx);
                const rName = document.getElementById('name_' + idx);
                const rQty = document.getElementById('qty_' + idx);
                const rPrice = document.getElementById('price_' + idx);
                const rDisc = document.getElementById('disc_' + idx);
                if (rCode) rCode.value = it.code || '';
                if (rName) rName.value = it.name || it.item_name || '';
                if (rQty) rQty.value = it.qty || it.quantity || 1;
                if (rPrice) rPrice.value = Number(it.price || it.unit_price || 0).toFixed(3);
                if (rDisc) rDisc.value = Number(it.discount || 0).toFixed(3);
            });
            calculateTotals();
        }
        const jeBtn = document.getElementById('btnViewInvoiceJe');
        if (jeBtn) jeBtn.classList.remove('hidden');
        const statusBadge = document.getElementById('invoiceEditorStatusBadge');
        if (statusBadge) {
            statusBadge.textContent = inv.invoice_no;
            statusBadge.className = 'px-2.5 py-1 bg-[#1F2E4A] text-white font-mono font-bold rounded text-[11px]';
        }
    }

    function cloneLoadedInvoice() {
        loadedInvoiceId = 0;
        loadedInvoiceNo = '';
        const noEl = document.getElementById('invoiceNoInput');
        if (noEl && originalNewInvoiceNo) noEl.value = originalNewInvoiceNo;
        const dateEl = document.querySelector('#watheeqInvoiceForm input[name="date"]');
        if (dateEl) dateEl.value = new Date().toISOString().slice(0, 10);
        const jeBtn = document.getElementById('btnViewInvoiceJe');
        if (jeBtn) jeBtn.classList.add('hidden');
        const statusBadge = document.getElementById('invoiceEditorStatusBadge');
        if (statusBadge) {
            statusBadge.textContent = @json(t('جديد'));
            statusBadge.className = 'px-2.5 py-1 bg-emerald-500 text-white font-bold rounded text-[11px]';
        }
    }

    function viewLoadedInvoiceJournal() {
        if (loadedInvoiceId > 0 && typeof window.openJournalEntryModal === 'function') {
            window.openJournalEntryModal('invoice', loadedInvoiceId, loadedInvoiceNo);
        }
    }

    function openInvoiceQueryModal() {
        const queryNo = prompt(@json(t('أدخل رقم الفاتورة أو اسم العميل للاستعلام:')));
        if (queryNo && queryNo.trim()) {
            navigateInvoice('query', queryNo.trim());
        }
    }

    function openQuickContactModal() {
        document.getElementById('qcName').value = '';
        document.getElementById('qcPhone').value = '';
        document.getElementById('qcTaxId').value = '';
        document.getElementById('qcError').classList.add('hidden');
        document.getElementById('quickContactModal').classList.remove('hidden');
        document.getElementById('qcName').focus();
    }

    async function submitQuickContact() {
        const name = (document.getElementById('qcName').value || '').trim();
        const errEl = document.getElementById('qcError');
        if (!name) {
            errEl.textContent = @json(t('يرجى إدخال اسم العميل أو المورد.'));
            errEl.classList.remove('hidden');
            return;
        }
        const csrf = document.querySelector('#watheeqInvoiceForm input[name="_token"]')?.value || '';
        const res = await fetch('/contacts/quick-store', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                name: name,
                type: IS_PURCHASE_DOC ? 'supplier' : 'customer',
                phone: document.getElementById('qcPhone').value || '',
                tax_id: document.getElementById('qcTaxId').value || ''
            })
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            errEl.textContent = data.message || @json(t('تعذر حفظ الطرف الجديد.'));
            errEl.classList.remove('hidden');
            return;
        }
        const sel = document.getElementById('contactSelect');
        const opt = document.createElement('option');
        opt.value = data.contact.id;
        opt.setAttribute('data-balance', '0');
        opt.textContent = data.contact.name + ' (0.000 JOD)';
        sel.appendChild(opt);
        sel.value = String(data.contact.id);
        updateContactBalance();
        document.getElementById('quickContactModal').classList.add('hidden');
    }

    function openSelectedContactStatement() {
        const sel = document.getElementById('contactSelect');
        const id = sel ? sel.value : '';
        window.open('/reports/customer-statement' + (id ? ('?contact_id=' + encodeURIComponent(id)) : ''), '_blank');
    }

    function confirmPostInvoice() {
        if (confirm(@json(t('هل أنت متأكد من ترحيل هذه الفاتورة محاسبياً؟ الترحيل يثبت القيود في دفتر اليومية العامة.')))) {
            document.getElementById('watheeqInvoiceForm').submit();
        }
    }

    function resetForm() {
        if (confirm(@json(t('هل ترغب بإلغاء التعديلات والبدء بسند جديد؟')))) {
            window.location.reload();
        }
    }

    function openAttachmentsModal() {
        const base = @json(route('erp.attachments'));
        const targetUrl = loadedInvoiceId > 0
            ? (base + '?document_type=invoice&document_id=' + encodeURIComponent(loadedInvoiceId))
            : base;
        window.open(targetUrl, '_blank');
    }

    function exportToExcel() {
        calculateTotals();
        const invNo = (document.getElementById('invoiceNoInput')?.value || 'invoice').trim();
        const invDate = document.querySelector('#watheeqInvoiceForm input[name="date"]')?.value || '';
        const contactSel = document.getElementById('contactSelect');
        const contactLabel = contactSel && contactSel.selectedIndex >= 0 ? contactSel.options[contactSel.selectedIndex].text : '';
        const csvCell = (v) => '"' + String(v ?? '').replace(/"/g, '""') + '"';
        const lines = [
            [invNo, invDate, contactLabel].map(csvCell).join(','),
            ['#', 'Code', 'Item Name', 'Qty', 'Unit Price', 'Discount %', 'Tax %', 'Line Total'].map(csvCell).join(',')
        ];
        document.querySelectorAll('#invoiceRows tr').forEach((tr, i) => {
            const code = tr.querySelector('input[name$="[code]"]')?.value || '';
            const name = tr.querySelector('input[name$="[name]"]')?.value || '';
            const qty = tr.querySelector('input[name$="[qty]"]')?.value || '0';
            const price = tr.querySelector('input[name$="[price]"]')?.value || '0.000';
            const disc = tr.querySelector('input[id^="disc_"]')?.value || '0';
            const tax = tr.querySelector('select[name$="[tax_rate]"]')?.value || @json($fmtEditorTax);
            const total = tr.querySelector('td[id^="total_"]')?.innerText?.trim() || '0.000';
            lines.push([i + 1, code, name, qty, price, disc, tax + '%', total].map(csvCell).join(','));
        });
        lines.push(['', '', 'Subtotal', '', '', '', '', document.getElementById('inputSubtotal')?.value || '0.000'].map(csvCell).join(','));
        lines.push(['', '', 'Tax', '', '', '', '', document.getElementById('inputTax')?.value || '0.000'].map(csvCell).join(','));
        lines.push(['', '', 'Grand Total', '', '', '', '', document.getElementById('inputGrandTotal')?.value || '0.000'].map(csvCell).join(','));
        const blob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = invNo + '.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    function openPrintSpecialModal() {
        if (loadedInvoiceId > 0) {
            window.open('/invoices/' + encodeURIComponent(loadedInvoiceId) + '/print', '_blank');
        } else {
            window.open(@json(route('erp.settings.print_options', ['type' => $type === 'purchase' ? 'purchase_invoice' : 'sales_invoice'])), '_blank');
        }
    }
</script>
@endsection
