@extends('layouts.app')

@section('title', 'إدارة الضرائب والإقرار الضريبي الدوري | وثيق ERP')

@section('content')
@php
    $fmtTaxRate = rtrim(rtrim(number_format((float) ($taxRate ?? $tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.');
    $taxCurrency = $tenant->currency ?? 'JOD';
    $tb = $taxBands ?? [
        'b1_base' => $totalSalesTaxable, 'b1_tax' => $outputTax,
        'b2_base' => 0.0, 'b2_tax' => 0.0,
        'b3_base' => 0.0, 'b3_tax' => 0.0,
        'b4_base' => $totalSalesExempt, 'b4_tax' => 0.0,
        'b5_base' => $totalPurchasesTaxable, 'b5_tax' => $inputTax,
        'b6_base' => 0.0, 'b6_tax' => 0.0,
        'b7_base' => $totalPurchasesExempt, 'b7_tax' => 0.0,
        'reduced_rates_label' => '—',
    ];
@endphp
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Top Command Ribbon & Header -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('الامتثال الضريبي والحكومي') }}</span>
                <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('دائرة ضريبة الدخل والمبيعات (ISTD)') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1.5">{{ t('إدارة الضرائب والإقرار الدوري وضريبة المبيعات') }} ({{ $fmtTaxRate }}%)</h1>
            <p class="text-xs text-gray-500 font-medium">{{ t('متابعة ضريبة المخرجات والمدخلات، احتساب صافي المستحق للدائرة، وتوليد كشف الإقرار الضريبي الرسمي') }}</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <!-- Tax Period Filter -->
            <form method="GET" action="{{ route('erp.taxes') }}" class="flex items-center gap-1.5">
                <select name="period" onchange="this.form.submit()" class="bg-gray-50 border border-gray-300 rounded-xl px-3 py-2 text-xs font-bold text-gray-700 focus:outline-none focus:ring-1 focus:ring-[#1F2E4A]">
                    <option value="all" {{ $period === 'all' ? 'selected' : '' }}>{{ t('كامل السجلات الضريبية') }}</option>
                    <option value="{{ date('Y-m') }}" {{ $period === date('Y-m') ? 'selected' : '' }}>{{ t('الشهر الحالي (') }}{{ date('Y-m') }})</option>
                    <option value="{{ date('Y') }}" {{ $period === date('Y') ? 'selected' : '' }}>{{ t('السنة المالية الحالية (') }}{{ date('Y') }})</option>
                </select>
            </form>

            <button type="button" onclick="printOfficialTaxReturn()" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('طباعة نموذج الإقرار الضريبي الرسمي (A4)') }}
            </button>
        </div>
    </div>

    <!-- Live Tax Financial Metric Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 no-print">
        <!-- Card 1: Taxable Sales Base -->
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm space-y-1">
            <span class="text-xs font-bold text-gray-500 block">{{ t('إجمالي المبيعات الخاضعة للضريبة') }}</span>
            <div class="text-2xl font-black text-[#1F2E4A] font-mono">
                <span dir="ltr" class="bidi-ltr inline-block">{{ number_format($totalSalesTaxable, 3) }}</span> <span class="text-xs font-bold text-gray-500">{{ $taxCurrency }}</span>
            </div>
            <div class="text-[11px] text-gray-500 font-medium">{{ t('صافي المبيعات الخاضعة بعد المردودات') }} ({{ $fmtTaxRate }}%)</div>
        </div>

        <!-- Card 2: Output VAT Collected -->
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm space-y-1">
            <span class="text-xs font-bold text-gray-500 block">{{ t('ضريبة المخرجات المحصلة') }} ({{ $fmtTaxRate }}%)</span>
            <div class="text-2xl font-black text-blue-700 font-mono">
                <span dir="ltr" class="bidi-ltr inline-block">{{ number_format($outputTax, 3) }}</span> <span class="text-xs font-bold text-gray-500">{{ $taxCurrency }}</span>
            </div>
            <div class="text-[11px] text-gray-500 font-medium">{{ t('صافي الضريبة المقيدة على المبيعات بعد الإشعارات الدائنة') }}</div>
        </div>

        <!-- Card 3: Input VAT Deductible -->
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm space-y-1">
            <span class="text-xs font-bold text-gray-500 block">{{ t('ضريبة المدخلات القابلة للخصم') }}</span>
            <div class="text-2xl font-black text-emerald-700 font-mono">
                <span dir="ltr" class="bidi-ltr inline-block">{{ number_format($inputTax, 3) }}</span> <span class="text-xs font-bold text-gray-500">{{ $taxCurrency }}</span>
            </div>
            <div class="text-[11px] text-gray-500 font-medium">{{ t('صافي الضريبة المدفوعة للموردين بعد مردودات المشتريات') }}</div>
        </div>

        <!-- Card 4: Net VAT Payable / Refundable -->
        @php
            $isPayable = $netTaxPayable >= 0;
        @endphp
        <div class="bg-white p-4 rounded-2xl border {{ $isPayable ? 'border-[#1F2E4A]/30 bg-[#1F2E4A]/5' : 'border-emerald-200 bg-emerald-50/50' }} shadow-sm space-y-1">
            <span class="text-xs font-bold text-gray-700 block">
                {{ $isPayable ? t('صافي الضريبة المستحقة للدائرة') : t('رصيد دائن مدور للفترة القادمة') }}
            </span>
            <div class="text-2xl font-black {{ $isPayable ? 'text-[#1F2E4A]' : 'text-emerald-700' }} font-mono">
                <span dir="ltr" class="bidi-ltr inline-block">{{ number_format(abs($netTaxPayable), 3) }}</span> <span class="text-xs font-bold">{{ $taxCurrency }}</span>
            </div>
            <div class="text-[11px] font-bold {{ $isPayable ? 'text-rose-700' : 'text-emerald-700' }}">
                {{ $isPayable ? t('واجبة التوريد لضريبة الدخل والمبيعات') : t('فائض ضريبي مدور للاسترداد أو الخصم') }}
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="flex border-b border-gray-200 gap-2 no-print overflow-x-auto text-xs font-bold">
        <button type="button" onclick="switchTaxTab('declarationTab')" id="taxTabBtn_declarationTab" class="tax-tab-btn py-2.5 px-4 rounded-t-xl bg-[#1F2E4A] text-white transition">
            {{ t('نموذج الإقرار الضريبي الرسمي (ISTD Return)') }}
        </button>
        <button type="button" onclick="switchTaxTab('ledgerTab')" id="taxTabBtn_ledgerTab" class="tax-tab-btn py-2.5 px-4 rounded-t-xl bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
            {{ t('سجل الفواتير الضريبية (Tax Ledger)') }}
        </button>
        <button type="button" onclick="switchTaxTab('withholdingTab')" id="taxTabBtn_withholdingTab" class="tax-tab-btn py-2.5 px-4 rounded-t-xl bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
            {{ t('استقطاعات الرواتب والخدمات (WHT)') }}
        </button>
        <button type="button" onclick="switchTaxTab('settingsTab')" id="taxTabBtn_settingsTab" class="tax-tab-btn py-2.5 px-4 rounded-t-xl bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
            {{ t('إعدادات الملف الضريبي للمنشأة') }}
        </button>
    </div>

    <!-- ── TAB 1: Official ISTD Tax Return Form (نموذج الإقرار الضريبي الرسمي) ── -->
    <div id="declarationTab" class="tax-pane space-y-4">
        <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-6">
            
            <!-- Declaration Official Letterhead -->
            <div class="border-b-2 border-gray-900 pb-5 flex justify-between items-start">
                <div class="space-y-1">
                    <div class="text-xs font-bold text-gray-500">{{ t('المملكة الأردنية الهاشمية') }}</div>
                    <div class="text-sm font-black text-gray-900">{{ t('دائرة ضريبة الدخل والمبيعات (ISTD)') }}</div>
                    <div class="text-base font-black text-[#1F2E4A] mt-1">{{ t('كشف الإقرار الضريبي الدوري للضريبة العامة على المبيعات') }}</div>
                    <div class="text-xs text-gray-500 font-bold">{{ t('بموجب أحكام قانون الضريبة العامة على المبيعات وتعديلاته') }}</div>
                </div>

                <div class="text-end space-y-1 bg-gray-50 p-3 rounded-xl border border-gray-200 text-xs">
                    <div>{{ t('الرقم الضريبي للمكلف (TIN):') }} <strong class="font-mono text-sm text-[#1F2E4A] bidi-ltr inline-block" dir="ltr">{{ $tenant->tax_number ?? '—' }}</strong></div>
                    <div>{{ t('اسم المكلف / المنشأة:') }} <strong class="text-gray-900">{{ (app()->getLocale() === 'en' && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال')) }}</strong></div>
                    <div>{{ t('السجل التجاري:') }} <strong class="font-mono text-gray-800 bidi-ltr inline-block" dir="ltr">{{ $tenant->commercial_register ?? $tenant->commercial_record ?? '—' }}</strong></div>
                    <div>{{ t('الفترة الضريبية:') }} <strong class="text-[#1F2E4A] bidi-ltr inline-block" dir="ltr">{{ $period === 'all' ? t('كامل الحركات حتى تاريخه') : $period }}</strong></div>
                    <div>{{ t('تاريخ تحرير الإقرار:') }} <strong class="font-mono text-gray-600 bidi-ltr inline-block" dir="ltr">{{ date('Y-m-d') }}</strong></div>
                </div>
            </div>

            <!-- Tax Declaration Lines Table (مطابق لنموذج ضريبة المبيعات الأردني) -->
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs border-collapse">
                    <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                        <tr>
                            <th class="py-2.5 px-3 border border-gray-400 w-16 text-center">{{ t('رقم البند') }}</th>
                            <th class="py-2.5 px-3 border border-gray-400">{{ t('بيان البند الضريبي (مبيعات / مشتريات)') }}</th>
                            <th class="py-2.5 px-3 border border-gray-400 w-40 text-end font-mono">{{ t('قيمة المبيعات / المشتريات') }}</th>
                            <th class="py-2.5 px-3 border border-gray-400 w-24 text-center">{{ t('النسبة %') }}</th>
                            <th class="py-2.5 px-3 border border-gray-400 w-40 text-end font-mono">{{ t('قيمة الضريبة المستحقة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-300 font-medium text-gray-800">
                        
                        <!-- Header Group 1: المبيعات وضريبة المخرجات (QA-043 Dynamic Bands 1-4 net of returns) -->
                        <tr class="bg-gray-100 font-black text-gray-900 text-[11px]">
                            <td colspan="5" class="py-2 px-3 border border-gray-300 bg-gray-100">
                                {{ t('أولاً: المبيعات المحلية والسلع والخدمات المصدرة (ضريبة المخرجات — صافي بعد المردودات)') }}
                            </td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 text-center font-mono font-bold border border-gray-200">1</td>
                            <td class="py-2.5 px-3 border border-gray-200 font-bold">{{ t('المبيعات المحلية للسلع والخدمات الخاضعة للنسبة العامة') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono font-bold border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b1_base'], 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-200">{{ $fmtTaxRate }}%</td>
                            <td class="py-2.5 px-3 text-end font-mono font-black text-blue-700 border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b1_tax'], 3) }}</span></td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 text-center font-mono font-bold border border-gray-200">2</td>
                            <td class="py-2.5 px-3 border border-gray-200">{{ t('المبيعات الخاضعة لنسب خاصة أو مخفضة (4% / 8% / 10%)') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b2_base'], 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-200">{{ $tb['reduced_rates_label'] ?? '—' }}</td>
                            <td class="py-2.5 px-3 text-end font-mono font-bold text-blue-700 border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b2_tax'], 3) }}</span></td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 text-center font-mono font-bold border border-gray-200">3</td>
                            <td class="py-2.5 px-3 border border-gray-200">{{ t('الصادرات من السلع والخدمات والمبيعات بنسبة الصفر (0%)') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b3_base'], 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-200">0%</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">0.000</span></td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 text-center font-mono font-bold border border-gray-200">4</td>
                            <td class="py-2.5 px-3 border border-gray-200">{{ t('المبيعات المعفاة من الضريبة العامة على المبيعات') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b4_base'], 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-200">{{ t('معفاة') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">0.000</span></td>
                        </tr>
                        <tr class="bg-blue-50/70 font-black text-gray-900">
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-300">A</td>
                            <td class="py-2.5 px-3 border border-gray-300">{{ t('مجموع المبيعات وضريبة المخرجات المستحقة (البنود 1 + 2 + 3 + 4)') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono font-black border border-gray-300"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($totalSalesTaxable + $totalSalesExempt, 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-300">—</td>
                            <td class="py-2.5 px-3 text-end font-mono font-black text-blue-800 border border-gray-300"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($outputTax, 3) }}</span> {{ $taxCurrency }}</td>
                        </tr>

                        <!-- Header Group 2: المشتريات وضريبة المدخلات (QA-043 Dynamic Bands 5-7 net of returns) -->
                        <tr class="bg-gray-100 font-black text-gray-900 text-[11px]">
                            <td colspan="5" class="py-2 px-3 border border-gray-300 bg-gray-100">
                                {{ t('ثانياً: المشتريات والمستوردات المؤهلة للخصم (ضريبة المدخلات — صافي بعد المردودات)') }}
                            </td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 text-center font-mono font-bold border border-gray-200">5</td>
                            <td class="py-2.5 px-3 border border-gray-200 font-bold">{{ t('المشتريات المحلية والمستوردات الخاضعة للضريبة') }} ({{ $fmtTaxRate }}%)</td>
                            <td class="py-2.5 px-3 text-end font-mono font-bold border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b5_base'], 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-200">{{ $fmtTaxRate }}%</td>
                            <td class="py-2.5 px-3 text-end font-mono font-black text-emerald-700 border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b5_tax'], 3) }}</span></td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 text-center font-mono font-bold border border-gray-200">6</td>
                            <td class="py-2.5 px-3 border border-gray-200">{{ t('مشتريات الأصول الثابتة والرأسمالية الخاضعة للخصم') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b6_base'], 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-200">{{ $fmtTaxRate }}%</td>
                            <td class="py-2.5 px-3 text-end font-mono font-bold text-emerald-700 border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b6_tax'], 3) }}</span></td>
                        </tr>
                        <tr>
                            <td class="py-2.5 px-3 text-center font-mono font-bold border border-gray-200">7</td>
                            <td class="py-2.5 px-3 border border-gray-200">{{ t('المشتريات غير الخاضعة للضريبة أو المعفاة') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($tb['b7_base'], 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-200">{{ t('معفاة') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono border border-gray-200"><span dir="ltr" class="bidi-ltr inline-block">0.000</span></td>
                        </tr>
                        <tr class="bg-emerald-50/70 font-black text-gray-900">
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-300">B</td>
                            <td class="py-2.5 px-3 border border-gray-300">{{ t('مجموع المشتريات وضريبة المدخلات القابلة للخصم (البنود 5 + 6 + 7)') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono font-black border border-gray-300"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($totalPurchasesTaxable + $totalPurchasesExempt, 3) }}</span></td>
                            <td class="py-2.5 px-3 text-center font-mono border border-gray-300">—</td>
                            <td class="py-2.5 px-3 text-end font-mono font-black text-emerald-800 border border-gray-300"><span dir="ltr" class="bidi-ltr inline-block">{{ number_format($inputTax, 3) }}</span> {{ $taxCurrency }}</td>
                        </tr>

                        <!-- Final Calculation Summary -->
                        <tr class="bg-[#1F2E4A]/10 font-black text-gray-900 text-sm">
                            <td class="py-3 px-3 text-center font-mono border border-gray-400">C</td>
                            <td class="py-3 px-3 border border-gray-400">
                                {{ t('صافي الضريبة الواجبة التوريد للدائرة عن الفترة (المخرجات A - المدخلات B)') }}
                            </td>
                            <td class="py-3 px-3 border border-gray-400 text-end font-mono text-xs text-gray-500">—</td>
                            <td class="py-3 px-3 border border-gray-400 text-center font-mono text-xs text-gray-500">—</td>
                            <td class="py-3 px-3 border border-gray-400 text-end font-mono font-black text-base {{ $isPayable ? 'text-[#1F2E4A]' : 'text-emerald-700' }}">
                                <span dir="ltr" class="bidi-ltr inline-block">{{ number_format($netTaxPayable, 3) }}</span> {{ $taxCurrency }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Legal Declaration & Signature Box -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-4 border-t-2 border-gray-300 text-xs">
                <div class="space-y-2">
                    <span class="font-bold text-gray-700 block">{{ t('إقرار وتعهد المفوض بالتوقيع:') }}</span>
                    <p class="text-[11px] text-gray-600 leading-relaxed">
                        {{ t('أقر أنا الموقع أدناه بأن جميع البيانات الواردة في هذا الإقرار صحيحة ومطابقة للدفاتر والسجلات المحاسبية والفواتير الضريبية المعتمدة لدى دائرة ضريبة الدخل والمبيعات والمنظومة الوطنية للفوترة (JoFotara).') }}
                    </p>
                </div>
                <div class="space-y-4 text-end sm:border-s sm:ps-6 border-gray-200">
                    <div>{{ t('اسم المفوض بالتوقيع:') }} <strong class="text-gray-900">{{ $tenant->signatory_name ?? t('المدير العام') }}</strong></div>
                    <div>{{ t('التوقيع والخاتم الرسمي: ___________________________') }}</div>
                    <div>{{ t('التاريخ:') }} <strong class="font-mono text-gray-700 bidi-ltr inline-block" dir="ltr">{{ date('Y-m-d') }}</strong></div>
                </div>
            </div>

        </div>
    </div>

    <!-- ── TAB 2: Tax Invoices Register (سجل الفواتير الضريبية) ── -->
    <div id="ledgerTab" class="tax-pane hidden space-y-4 no-print">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="p-4 border-b bg-gray-50 flex justify-between items-center">
                <div>
                    <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('سجل فواتير المبيعات الضريبية الصادرة') }}</h3>
                    <p class="text-[11px] text-gray-500">{{ t('الفواتير المحملة بضريبة المبيعات') }} ({{ $fmtTaxRate }}%) {{ t('الصادرة للعملاء خلال الفترة') }}</p>
                </div>
                <span class="font-mono font-bold text-xs bg-[#1F2E4A]/10 text-[#1F2E4A] px-2.5 py-1 rounded-lg">
                    {{ t('العدد:') }} {{ count($salesInvoices) }} {{ t('فاتورة') }}
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white font-bold text-[11px]">
                        <tr>
                            <th class="py-2.5 px-3">{{ t('رقم الفاتورة') }}</th>
                            <th class="py-2.5 px-3">{{ t('تاريخ الإصدار') }}</th>
                            <th class="py-2.5 px-3">{{ t('المستفيد / العميل') }}</th>
                            <th class="py-2.5 px-3 text-end font-mono">{{ t('المبلغ الصافي (قبل الضريبة)') }}</th>
                            <th class="py-2.5 px-3 text-end font-mono">{{ t('الضريبة') }} ({{ $fmtTaxRate }}%)</th>
                            <th class="py-2.5 px-3 text-end font-mono">{{ t('الإجمالي النهائي') }}</th>
                            <th class="py-2.5 px-3 text-center">{{ t('الفوترة الوطنية (JoFotara)') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 font-medium">
                        @forelse($salesInvoices as $inv)
                            @php
                                $jfStatus = strtoupper((string) ($inv->jofotara_status ?? 'PENDING'));
                                $custName = $inv->resolved_contact_name ?? ($inv->contact_name ?? '');
                            @endphp
                            <tr class="hover:bg-gray-50 transition">
                                <td class="py-2.5 px-3 font-mono font-bold text-[#1F2E4A]">{{ $inv->invoice_no ?: ('#' . $inv->id) }}</td>
                                <td class="py-2.5 px-3 font-mono text-gray-600">{{ $inv->date ?? substr((string) $inv->created_at, 0, 10) }}</td>
                                <td class="py-2.5 px-3 font-bold text-gray-900">{{ $custName !== '' ? $custName : t('عميل نقدي') }}</td>
                                <td class="py-2.5 px-3 text-end font-mono font-bold text-gray-800">{{ number_format((float) $inv->subtotal, 3) }}</td>
                                <td class="py-2.5 px-3 text-end font-mono font-bold text-blue-700">+{{ number_format((float) $inv->tax_total, 3) }}</td>
                                <td class="py-2.5 px-3 text-end font-mono font-black text-gray-900">{{ number_format((float) $inv->grand_total, 3) }} {{ $tenant->currency ?? 'JOD' }}</td>
                                <td class="py-2.5 px-3 text-center">
                                    @if(in_array($jfStatus, ['SUBMITTED', 'ACCEPTED'], true))
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            {{ t('معتمدة رسمياً (ISTD)') }}
                                        </span>
                                    @elseif($jfStatus === 'SIMULATED')
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-800 border border-sky-200">
                                            {{ t('محاكاة تجريبية') }}
                                        </span>
                                    @elseif($jfStatus === 'REJECTED')
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                            {{ t('مرفوضة من الضريبة') }}
                                        </span>
                                    @elseif($jfStatus === 'CONNECTION_FAILED')
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                            {{ t('تعذر الإرسال') }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                            {{ t('بانتظار الإرسال (PENDING)') }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-6 text-center text-gray-400">{{ t('لا توجد فواتير مسجلة في هذه الفترة الضريبية') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ── TAB 3: Withholding Tax (استقطاعات ضريبة الدخل) ── -->
    <div id="withholdingTab" class="tax-pane hidden space-y-4 no-print">
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div>
                <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('استقطاعات ضريبة الدخل والخدمات المهنية (Withholding Tax - WHT)') }}</h3>
                <p class="text-xs text-gray-500">{{ t('الضريبة المقتطعة من المنبع لحساب دائرة ضريبة الدخل والمبيعات') }}</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="p-4 rounded-xl border border-gray-200 bg-gray-50 space-y-2">
                    <span class="text-xs font-bold text-gray-600 block">{{ t('1. ضريبة الدخل المستقطعة من الرواتب المرحّلة:') }}</span>
                    <div class="text-xl font-black text-[#1F2E4A] font-mono">{{ number_format($salaryTaxWithholding, 3) }} {{ $tenant->currency ?? 'JOD' }}</div>
                    <p class="text-[11px] text-gray-500">{{ t('مجموع ضريبة الدخل المحتسبة في مسيرات الرواتب المعتمدة داخل الفترة (وليس رقماً تقديرياً).') }}</p>
                </div>

                <div class="p-4 rounded-xl border border-gray-200 bg-gray-50 space-y-2">
                    <span class="text-xs font-bold text-gray-600 block">{{ t('2. صافي ضريبة المبيعات المستحقة للدائرة:') }}</span>
                    <div class="text-xl font-black {{ $declaration['net_vat'] < 0 ? 'text-emerald-700' : 'text-[#1F2E4A]' }} font-mono">{{ number_format($declaration['net_vat'], 3) }} {{ $tenant->currency ?? 'JOD' }}</div>
                    <p class="text-[11px] text-gray-500">{{ t('المخرجات') }} {{ number_format($declaration['output_tax'], 3) }} {{ t('− المدخلات') }} {{ number_format($declaration['input_tax'], 3) }}{{ $declaration['refundable'] > 0 ? t(' (رصيد قابل للاسترداد)') : '' }}.</p>
                </div>

                <div class="p-4 rounded-xl border border-gray-200 bg-gray-50 space-y-2">
                    <span class="text-xs font-bold text-gray-600 block">{{ t('3. إجمالي المستحق التوريد للدائرة عن الفترة:') }}</span>
                    <div class="text-xl font-black text-[#1F2E4A] font-mono">{{ number_format($declaration['total_due'], 3) }} {{ $tenant->currency ?? 'JOD' }}</div>
                    <p class="text-[11px] text-gray-500">{{ t('صافي ضريبة المبيعات + ضريبة الدخل المستقطعة.') }}</p>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 overflow-hidden">
                <div class="px-4 py-2 bg-gray-100 flex flex-wrap justify-between gap-2 text-[11px] font-bold text-gray-600">
                    <span>{{ t('مصدر أرقام الإقرار:') }} {{ $declaration['sales']['source'] === 'snapshots' ? t('لقطات ضريبية مجمّدة عند الترحيل') : t('سجلات الفواتير (لم تُجمّد لقطات لهذه الفترة)') }}</span>
                    <span>{{ t('فترة الإقرار:') }} {{ $declaration['from'] }} ← {{ $declaration['to'] }}</span>
                    <span>{{ t('فواتير البيع:') }} {{ $declaration['sales']['documents'] }} {{ t('· فواتير الشراء:') }} {{ $declaration['purchases']['documents'] }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-start">
                        <thead class="bg-gray-50 font-bold text-gray-600">
                            <tr><th class="p-2">{{ t('الشريحة') }}</th><th>{{ t('المبيعات الخاضعة') }}</th><th>{{ t('ضريبة المخرجات') }}</th><th>{{ t('المشتريات الخاضعة') }}</th><th>{{ t('ضريبة المدخلات') }}</th></tr>
                        </thead>
                        <tbody class="divide-y font-mono">
                            <tr>
                                <td class="p-2">{{ t('النسبة العامة (خاضعة)') }}</td>
                                <td>{{ number_format($declaration['sales']['taxable_base'], 3) }}</td>
                                <td>{{ number_format($declaration['output_tax'], 3) }}</td>
                                <td>{{ number_format($declaration['purchases']['taxable_base'], 3) }}</td>
                                <td>{{ number_format($declaration['input_tax'], 3) }}</td>
                            </tr>
                            <tr>
                                <td class="p-2">{{ t('معفاة / نسبة صفر') }}</td>
                                <td>{{ number_format($declaration['sales']['exempt_base'], 3) }}</td>
                                <td>0.000</td>
                                <td>{{ number_format($declaration['purchases']['exempt_base'], 3) }}</td>
                                <td>0.000</td>
                            </tr>
                            @foreach($declaration['sales']['by_rate'] as $rate => $bucket)
                                @if((float) $rate > 0)
                                    <tr class="text-gray-600">
                                        <td class="p-2">{{ t('شريحة') }} {{ $rate }}{{ t('% (من اللقطات) — وعاء') }} {{ number_format($bucket['base'], 3) }} {{ t('/ ضريبة') }} {{ number_format($bucket['tax'], 3) }}</td>
                                        <td colspan="4" class="text-[11px]">{{ t('تفصيل مساعد لإعداد إقرار ISTD حسب كل نسبة سارية.') }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ── TAB 4: Tax Profile Settings (إعدادات الملف الضريبي) ── -->
    <div id="settingsTab" class="tax-pane hidden space-y-4 no-print">
        <form method="POST" action="{{ route('erp.taxes.settings') }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-5">
            @csrf
            <div class="border-b pb-3">
                <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('بيانات وإعدادات الملف الضريبي للمنشأة') }}</h3>
                <p class="text-xs text-gray-500">{{ t('المعلومات المعتمدة في ترويسة الفواتير والإقرارات الضريبية الرسمية') }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                <div class="space-y-1">
                    <label class="block font-bold text-gray-700">{{ t('الرقم الضريبي المعتمد للمكلف (TIN):') }}</label>
                    <input type="text" name="tax_number" value="{{ old('tax_number', $tenant->tax_number ?? '') }}" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2 font-mono font-bold text-[#1F2E4A]">
                </div>

                <div class="space-y-1">
                    <label class="block font-bold text-gray-700">{{ t('نسبة الضريبة العامة الافتراضية (%):') }}</label>
                    <input type="number" step="0.1" name="tax_rate" value="{{ old('tax_rate', rtrim(rtrim(number_format((float) ($tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.')) }}" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2 font-mono font-bold text-gray-900">
                </div>

                <div class="space-y-1">
                    <label class="block font-bold text-gray-700">{{ t('رقم السجل التجاري (Commercial Register):') }}</label>
                    <input type="text" name="commercial_register" value="{{ old('commercial_register', $tenant->commercial_register ?? $tenant->commercial_record ?? '') }}" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2 font-mono font-bold text-gray-800">
                </div>

                <div class="space-y-1">
                    <label class="block font-bold text-gray-700">{{ t('دورية تقديم الإقرار الضريبي:') }}</label>
                    @php $savedTaxPeriod = old('tax_period', $tenant->tax_period ?? 'شهري (Monthly)'); @endphp
                    <select name="tax_period" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2 font-bold text-gray-800">
                        <option value="شهري (Monthly)" @selected($savedTaxPeriod === 'شهري (Monthly)')>{{ t('شهرياً (Monthly - نهاية كل شهر ميلادي)') }}</option>
                        <option value="كل شهرين (Bi-Monthly)" @selected($savedTaxPeriod === 'كل شهرين (Bi-Monthly)')>{{ t('كل شهرين (Bi-Monthly - معتمد لبعض القطاعات)') }}</option>
                        <option value="ربع سنوي (Quarterly)" @selected($savedTaxPeriod === 'ربع سنوي (Quarterly)')>{{ t('ربع سنوي (Quarterly)') }}</option>
                    </select>
                </div>
            </div>

            <div class="flex justify-end pt-3 border-t">
                <button type="submit" class="px-6 py-2.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                    {{ t('حفظ وتحديث الملف الضريبي') }}
                </button>
            </div>
        </form>
    </div>

</div>

<script>
    function switchTaxTab(tabId) {
        document.querySelectorAll('.tax-pane').forEach(el => el.classList.add('hidden'));
        document.querySelectorAll('.tax-tab-btn').forEach(el => {
            el.classList.remove('bg-[#1F2E4A]', 'text-white');
            el.classList.add('bg-gray-100', 'text-gray-700');
        });

        document.getElementById(tabId).classList.remove('hidden');
        const activeBtn = document.getElementById('taxTabBtn_' + tabId);
        if (activeBtn) {
            activeBtn.classList.remove('bg-gray-100', 'text-gray-700');
            activeBtn.classList.add('bg-[#1F2E4A]', 'text-white');
        }
    }

    function printOfficialTaxReturn() {
        switchTaxTab('declarationTab');
        watheeqPrint('printableA4Area', 'a4');
    }
</script>
@endsection

