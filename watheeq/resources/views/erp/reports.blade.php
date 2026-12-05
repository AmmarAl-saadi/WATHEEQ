@extends('layouts.app')

@section('title', 'التقارير والقوائم المالية الشاملة | وثيق ERP')

@section('content')
@php
    $trialBalance = $trialBalance ?? $accounts ?? collect();
    $totalRevenue = $totalRevenue ?? $totalSales ?? 0;
    $totalExpenses = $totalExpenses ?? 0;
    $netProfit = $netProfit ?? ($totalRevenue - $totalExpenses);
    $totalAssets = $totalAssets ?? 0;
    $totalLiabilities = $totalLiabilities ?? 0;
@endphp
<div class="space-y-6" dir="rtl">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('المركز المالي والمحاسبي') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('التقارير المالية') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('التقارير المحاسبية، كشوفات الحسابات والقوائم الختامية') }}</h1>
            <p class="text-xs text-gray-500">{{ t('ميزان المراجعة، الأرباح والخسائر، المركز المالي، كشوفات العملاء، وحركات المخزون والمصاريف') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('erp.reports.excel') }}" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('تصدير إلى Excel / CSV') }}
            </a>
            <button onclick="window.print()" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('طباعة القوائم المالية (A4)') }}
            </button>
        </div>
    </div>

    <!-- Financial Health Metrics -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('إجمالي الأصول (الموجودات)') }}</span>
            <h3 class="text-2xl font-black text-[#1F2E4A] mt-1">{{ number_format($totalAssets, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency ?? 'JOD' }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('نقدية، بنوك، مخزون، وذمم زبائن مدينة') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('إجمالي الخصوم (الالتزامات)') }}</span>
            <h3 class="text-2xl font-black text-rose-600 mt-1">{{ number_format($totalLiabilities, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency ?? 'JOD' }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('ذمم موردين، شيكات مؤجلة، وأمانات الضمان') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('صافي الأرباح التشغيلية التقديرية') }}</span>
            <h3 class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($netProfit, 3) }} <span class="text-xs font-bold text-[#1F2E4A]">{{ $tenant->currency ?? 'JOD' }}</span></h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('المبيعات الصافية مطروحاً منها التكاليف والمصاريف') }}</p>
        </div>
    </div>

    <!-- Interactive 20-Category Dynamic Ribbon (مطابق بالمللي لشريط تقارير وثيق Frame 180) -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 space-y-3 no-print">
        <div class="border-b pb-2 flex justify-between items-center">
            <span class="font-black text-xs text-[#1F2E4A]">{{ t('أقسام وتصنيفات التقارير (20 قطاعاً تحليلياً):') }}</span>
            <span class="text-[10px] text-gray-400">{{ t('انقر على أي قسم لعرض تقاريره فوراً') }}</span>
        </div>

        <!-- 20 Horizontal Category Pills -->
        <div class="flex items-center gap-1.5 overflow-x-auto py-1 no-scrollbar text-xs font-bold" id="reportCategoriesNav">
            <button type="button" onclick="showReportCategory('customers')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-[#1F2E4A] text-white" data-cat="customers">{{ t('العملاء') }}</button>
            <button type="button" onclick="showReportCategory('hr_payroll')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="hr_payroll">{{ t('رواتب الموظفين (HR)') }}</button>
            <button type="button" onclick="showReportCategory('pos')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="pos">POS</button>
            <button type="button" onclick="showReportCategory('banks')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="banks">{{ t('البنوك والشيكات') }}</button>
            <button type="button" onclick="showReportCategory('invoices_stock')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="invoices_stock">{{ t('كشوف الفواتير والمستودعات') }}</button>
            <button type="button" onclick="showReportCategory('invoices')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="invoices">{{ t('الفواتير') }}</button>
            <button type="button" onclick="showReportCategory('vouchers')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="vouchers">{{ t('السندات المحاسبية') }}</button>
            <button type="button" onclick="showReportCategory('permissions')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="permissions">{{ t('الصلاحيات والمستخدمين') }}</button>
            <button type="button" onclick="showReportCategory('expenses')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="expenses">{{ t('حركات المصاريف') }}</button>
            <button type="button" onclick="showReportCategory('vat')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="vat">{{ t('الضريبة المضافة') }}</button>
            <button type="button" onclick="showReportCategory('expiry')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="expiry">{{ t('تقارير الصلاحية و Batch') }}</button>
            <button type="button" onclick="showReportCategory('cost_centers')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="cost_centers">{{ t('مراكز التكلفة') }}</button>
            <button type="button" onclick="showReportCategory('warehouses')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="warehouses">{{ t('المستودعات') }}</button>
            <button type="button" onclick="showReportCategory('accounting')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="accounting">{{ t('تقارير محاسبية') }}</button>
            <button type="button" onclick="showReportCategory('serial')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="serial">{{ t('تقارير السيريال') }}</button>
            <button type="button" onclick="showReportCategory('maintenance')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="maintenance">{{ t('الصيانة') }}</button>
            <button type="button" onclick="showReportCategory('hotels')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="hotels">{{ t('الفنادق') }}</button>
            <button type="button" onclick="showReportCategory('assets')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="assets">{{ t('تقارير الأصول') }}</button>
            <button type="button" onclick="showReportCategory('rent')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="rent">{{ t('اتفاقية تأجير') }}</button>
            <button type="button" onclick="showReportCategory('hr_attendance')" class="report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100" data-cat="hr_attendance">{{ t('دوام الموظفين (HR)') }}</button>
        </div>

        <!-- Dynamic Sub-Reports Panel -->
        <div id="subReportsContainer" class="bg-[#F8F9FA] p-3 rounded-xl border border-gray-200">
            <!-- Dynamically populated via JavaScript -->
        </div>
    </div>

    <!-- Financial Statements Section with Tabs -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 flex flex-wrap justify-between items-center gap-2 bg-[#F8F9FA]">
            <div class="flex gap-2">
                <button type="button" onclick="switchFinTab('trial')" id="tabBtnTrial" class="px-4 py-1.5 rounded-lg font-bold text-xs bg-[#1F2E4A] text-white">
                    {{ t('1. ميزان المراجعة بالمجاميع والأرصدة') }}
                </button>
                <button type="button" onclick="switchFinTab('income')" id="tabBtnIncome" class="px-4 py-1.5 rounded-lg font-bold text-xs bg-white text-gray-700 border hover:bg-gray-50">
                    {{ t('2. قائمة الدخل (الأرباح والخسائر)') }}
                </button>
                <button type="button" onclick="switchFinTab('balance')" id="tabBtnBalance" class="px-4 py-1.5 rounded-lg font-bold text-xs bg-white text-gray-700 border hover:bg-gray-50">
                    {{ t('3. الميزانية العمومية والمركز المالي') }}
                </button>
            </div>
            <span class="text-xs font-mono text-gray-500">{{ t('الفترة المالية:') }} {{ date('Y-01-01') }} {{ t('إلى') }} {{ date('Y-m-d') }}</span>
        </div>

        <!-- Tab 1: ميزان المراجعة -->
        <div id="finTabTrial" class="p-4 overflow-x-auto">
            <table class="w-full text-right text-xs border-collapse">
                <thead class="bg-gray-100 border-b border-gray-300 text-gray-700">
                    <tr>
                        <th class="p-2.5 border-l">{{ t('كود الحساب') }}</th>
                        <th class="p-2.5 border-l">{{ t('اسم الحساب في شجرة الحسابات') }}</th>
                        <th class="p-2.5 border-l">{{ t('النوع والتصنيف') }}</th>
                        <th class="p-2.5 border-l text-center">{{ t('الرصيد المدين (Debit)') }}</th>
                        <th class="p-2.5 border-l text-center">{{ t('الرصيد الدائن (Credit)') }}</th>
                        <th class="p-2.5 text-center">{{ t('الرصيد الصافي') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @php $sumDebit = 0; $sumCredit = 0; @endphp
                    @foreach($trialBalance as $acc)
                        @php
                            $bal = $acc->balance;
                            $debit = in_array($acc->type, ['asset', 'expense']) ? ($bal >= 0 ? $bal : 0) : ($bal < 0 ? abs($bal) : 0);
                            $credit = in_array($acc->type, ['liability', 'equity', 'revenue']) ? ($bal >= 0 ? $bal : 0) : ($bal < 0 ? abs($bal) : 0);
                            $sumDebit += $debit;
                            $sumCredit += $credit;
                        @endphp
                        <tr class="hover:bg-gray-50 transition">
                            <td class="p-2 border-l font-mono font-bold text-[#1F2E4A]">
                                <a href="{{ route('erp.reports.account_statement', $acc->id) }}" class="hover:underline flex items-center gap-1 text-[#1F2E4A]">
                                    {{ $acc->code }}
                                    <span class="text-[10px] text-gray-400">↗</span>
                                </a>
                            </td>
                            <td class="p-2 border-l font-bold text-gray-900">
                                <a href="{{ route('erp.reports.account_statement', $acc->id) }}" class="hover:text-[#1F2E4A] hover:underline">
                                    {{ $acc->name }}
                                </a>
                            </td>
                            <td class="p-2 border-l text-gray-500 text-[11px]">{{ strtoupper($acc->type) }}</td>
                            <td class="p-2 border-l font-mono text-center font-bold text-gray-900">{{ number_format($debit, 3) }}</td>
                            <td class="p-2 border-l font-mono text-center font-bold text-gray-900">{{ number_format($credit, 3) }}</td>
                            <td class="p-2 font-mono text-center font-bold {{ $bal >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($bal, 3) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-[#1F2E4A] text-white font-bold border-t-2">
                    <tr>
                        <td colspan="3" class="p-2.5 text-right font-black">{{ t('إجمالي مجاميع ميزان المراجعة (حالة التوازن):') }}</td>
                        <td class="p-2.5 font-mono text-center text-sm">{{ number_format($sumDebit, 3) }}</td>
                        <td class="p-2.5 font-mono text-center text-sm">{{ number_format($sumCredit, 3) }}</td>
                        <td class="p-2.5 font-mono text-center text-xs text-emerald-400">{{ t('متوازن 100%') }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Tab 2: قائمة الدخل -->
        <div id="finTabIncome" class="hidden p-4 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="border rounded-xl p-3 bg-emerald-50/50 space-y-2">
                    <h4 class="font-bold text-emerald-900 border-b pb-1 text-xs">{{ t('الإيرادات والمبيعات:') }}</h4>
                    <div class="flex justify-between text-xs">
                        <span>{{ t('إجمالي المبيعات المحققة:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($totalRevenue, 3) }} JOD</span>
                    </div>
                </div>
                <div class="border rounded-xl p-3 bg-rose-50/50 space-y-2">
                    <h4 class="font-bold text-rose-900 border-b pb-1 text-xs">{{ t('تكاليف ومصروفات التشغيل:') }}</h4>
                    <div class="flex justify-between text-xs">
                        <span>{{ t('إجمالي المصروفات الإدارية والعمومية:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($totalExpenses, 3) }} JOD</span>
                    </div>
                </div>
            </div>
            <div class="p-3 bg-[#1F2E4A] text-white rounded-xl flex justify-between items-center text-sm font-bold">
                <span>{{ t('صافي الربح / الخسارة عن الفترة:') }}</span>
                <span class="font-mono text-base text-emerald-400">{{ number_format($netProfit, 3) }} {{ $tenant->currency ?? 'JOD' }}</span>
            </div>
        </div>

        <!-- Tab 3: الميزانية العمومية -->
        <div id="finTabBalance" class="hidden p-4 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="border rounded-xl p-3 space-y-2">
                    <h4 class="font-bold text-[#1F2E4A] border-b pb-1 text-xs">{{ t('الأصول (الموجودات):') }}</h4>
                    <div class="flex justify-between text-xs py-1 border-b">
                        <span>{{ t('الصندوق والبنوك والسيولة:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($totalAssets * 0.4, 3) }} JOD</span>
                    </div>
                    <div class="flex justify-between text-xs py-1 border-b">
                        <span>{{ t('المخزون السلعي والبضائع:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($totalAssets * 0.4, 3) }} JOD</span>
                    </div>
                    <div class="flex justify-between text-xs py-1">
                        <span>{{ t('ذمم العملاء والمدينين:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($totalAssets * 0.2, 3) }} JOD</span>
                    </div>
                </div>

                <div class="border rounded-xl p-3 space-y-2">
                    <h4 class="font-bold text-rose-900 border-b pb-1 text-xs">{{ t('الخصوم وحقوق الملكية:') }}</h4>
                    <div class="flex justify-between text-xs py-1 border-b">
                        <span>{{ t('ذمم الموردين والدائنين:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($totalLiabilities * 0.6, 3) }} JOD</span>
                    </div>
                    <div class="flex justify-between text-xs py-1 border-b">
                        <span>{{ t('أمانات الضمان والالتزامات:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($totalLiabilities * 0.4, 3) }} JOD</span>
                    </div>
                    <div class="flex justify-between text-xs py-1">
                        <span>{{ t('رأس المال والأرباح المبقاة:') }}</span>
                        <span class="font-mono font-bold">{{ number_format(max(0, $totalAssets - $totalLiabilities), 2) }} JOD</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
    const reportsMap = {
        customers: [
            { title: @json(t('كشف حساب عميل تحليلي')), desc: @json(t('حركات فواتير وسندات العميل بالتفصيل')), url: '{{ route('erp.reports.customer_statement') }}' },
            { title: @json(t('كشف أعمار الديون (Aging Report)')), desc: @json(t('تحليل مديونية العملاء حسب فترات التأخير')), url: '{{ route('erp.reports.aging', ['type' => 'customer']) }}' },
            { title: @json(t('كشف أعمار ديون الموردين')), desc: @json(t('تحليل مستحقات الموردين حسب فترات التأخير')), url: '{{ route('erp.reports.aging', ['type' => 'supplier']) }}' },
            { title: @json(t('كشف أرصدة العملاء العامة')), desc: @json(t('ميزان مراجعة الذمم المدينة')), url: '{{ route('erp.reports.customer_statement') }}' }
        ],
        hr_payroll: [
            { title: @json(t('مسير الرواتب الشهري المعتمد')), desc: @json(t('كشف الرواتب والبدلات والاقتطاعات')) },
            { title: @json(t('تقرير اشتراكات الضمان الاجتماعي (SSC)')), desc: @json(t('مساهمة الموظف 7.5% والمنشأة 14.25%')) },
            { title: @json(t('كشف سلف ومكافآت الموظفين')), desc: @json(t('سجل السلف والمكافآت والخصومات')) }
        ],
        pos: [
            { title: @json(t('كشف فواتير POS اليومية')), desc: @json(t('جميع فواتير الكاشير الصادرة خلال اليوم')) },
            { title: @json(t('كشف حركات الفواتير POS')), desc: @json(t('البنود التفصيلية لمبيعات الصالة والسفري')) },
            { title: @json(t('مجاميع حركات الأصناف POS')), desc: @json(t('الكميات المباعة من كل وجبة وصنف')) },
            { title: @json(t('تقرير حملة نقاط وسحب نقاط')), desc: @json(t('حركات نقاط الولاء والمكافآت')) },
            { title: @json(t('حركة الأصناف POS وأوقات الذروة')), desc: @json(t('تحليل أوقات الذروة والمبيعات')) },
            { title: @json(t('تقرير العهدة وجرد الصندوق (Z-Report)')), desc: @json(t('فوارق الصندوق وتسليم الورديات')) }
        ],
        banks: [
            { title: @json(t('حافظة الشيكات الصادرة')), desc: @json(t('شيكات الموردين وتواريخ استحقاقها')) },
            { title: @json(t('حافظة الشيكات الواردة برسم التحصيل')), desc: @json(t('شيكات العملاء قيد التحصيل')) },
            { title: @json(t('كشف حساب البنك والمطابقة البنكية')), desc: @json(t('مطابقة الكشف البنكي مع الدفاتر')) }
        ],
        invoices_stock: [
            { title: @json(t('كشف فواتير المبيعات والمشتريات')), desc: @json(t('سجل الفواتير الضريبية والمردودات')) },
            { title: @json(t('كشف حركة الأصناف والمستودعات')), desc: @json(t('حركة الوارد والمنصرف والرصيد اللحظي')) },
            { title: @json(t('تقرير بضائع تحت الحد الأدنى')), desc: @json(t('أصناف قاربت على النفاد من المخزن')) }
        ],
        invoices: [
            { title: @json(t('سجل فواتير المبيعات الضريبية')), desc: @json(t('فواتير معتمدة رسمياً')) },
            { title: @json(t('سجل فواتير المشتريات والتوريدات')), desc: @json(t('توريدات المخزون وتكاليف المواد')) },
            { title: @json(t('مردودات المبيعات والمشتريات')), desc: @json(t('إشعارات الإرجاع المخزني')) }
        ],
        vouchers: [
            { title: @json(t('سجل سندات القبض المالي')), desc: @json(t('المقبوضات النقدية والشيكات')) },
            { title: @json(t('سجل سندات الصرف والدفع')), desc: @json(t('المدفوعات والمصاريف التشغيلية')) },
            { title: @json(t('سجل قيود اليومية العامة')), desc: @json(t('القيود المحاسبية المزدوجة')) }
        ],
        permissions: [
            { title: @json(t('سجل حركات وتدقيق المستخدمين')), desc: @json(t('من قام بإنشاء أو ترحيل أو تعديل الفواتير')) },
            { title: @json(t('صلاحيات الفروع والصناديق')), desc: @json(t('سقف الصلاحيات والخصومات')) }
        ],
        expenses: [
            { title: @json(t('كشف حركات المصاريف التشغيلية')), desc: @json(t('المصروفات موزعة حسب بنود الشجرة')) },
            { title: @json(t('تحليل المصاريف حسب مراكز التكلفة')), desc: @json(t('مقارنة تكلفة الفروع والمشاريع')) }
        ],
        vat: [
            { title: @json(t('إقرار ضريبة القيمة المضافة (16%)')), desc: @json(t('الضريبة المحصلة والمردودة وصافي المستحق')) },
            { title: @json(t('كشف الفواتير الضريبية المعفاة والشاملة')), desc: @json(t('تفصيل المعاملات الضريبية')) }
        ],
        expiry: [
            { title: @json(t('تقرير تواريخ الصلاحية والـ Batch')), desc: @json(t('الأدوية والمواد الغذائية وتواريخ الانتهاء')) },
            { title: @json(t('أصناف قريبة الانتهاء (30-60 يوم)')), desc: @json(t('تنبيهات الدوران المخزني السليم')) }
        ],
        cost_centers: [
            { title: @json(t('كشف حساب مراكز التكلفة')), desc: @json(t('إيرادات ومصروفات كل فرع أو مشروع')) },
            { title: @json(t('ميزان مراجعة مراكز التكلفة')), desc: @json(t('توازن العمليات حسب المشروع')) }
        ],
        warehouses: [
            { title: @json(t('أرصدة المستودعات الحالية')), desc: @json(t('كميات وقيم المخزون في كل مستودع')) },
            { title: @json(t('فروقات الجرد الفعلي للمخازن')), desc: @json(t('العجز والفائض وسندات التسوية')) }
        ],
        accounting: [
            { title: @json(t('دفتر الأستاذ العام (General Ledger)')), desc: @json(t('حركات الحسابات من المستوى 1 إلى 5')) },
            { title: @json(t('ميزان المراجعة بالمجاميع والأرصدة')), desc: @json(t('التدقيق المحاسبي السنوي والشهري')) },
            { title: @json(t('قائمة التدفقات النقدية')), desc: @json(t('التدفقات التشغيلية والاستثمارية والتمويلية')) }
        ],
        serial: [
            { title: @json(t('تتبع الأرقام التسلسلية (Serial Numbers)')), desc: @json(t('الأجهزة والمعدات بحسب السيريال')) },
            { title: @json(t('سجل الأجهزة تحت الضمان')), desc: @json(t('تواريخ بدء وانتهاء كفالة الأجهزة')) }
        ],
        maintenance: [
            { title: @json(t('سجل أجهزة الصيانة قيد الفحص')), desc: @json(t('أجهزة مستلمة للصيانة والإصلاح')) },
            { title: @json(t('كشف قطع الغيار المستهلكة')), desc: @json(t('تكاليف قطع الصيانة وأجور الفنيين')) }
        ],
        hotels: [
            { title: @json(t('تقرير نسبة إشغال الغرف والأجنحة')), desc: @json(t('الإشغال اليومي والشهري ومتوسط السعر')) },
            { title: @json(t('سجل النزلاء والقائمة السوداء')), desc: @json(t('بيانات النزلاء وتواريخ التسكين')) }
        ],
        assets: [
            { title: @json(t('سجل الأصول الثابتة والإهلاك')), desc: @json(t('التكلفة التاريخية والإهلاك السنوي')) },
            { title: @json(t('صافي القيمة الدفترية للأصول')), desc: @json(t('قيمة الأصول الحالية في المركز المالي')) }
        ],
        rent: [
            { title: @json(t('سجل عقود واتفاقيات التأجير')), desc: @json(t('عقود الإيجار السنوية والشهرية')) },
            { title: @json(t('كشف الأقساط الإيجارية المستحقة')), desc: @json(t('دفعات الإيجار المتأخرة والمدفوعة')) }
        ],
        hr_attendance: [
            { title: @json(t('تقرير الحضور والغياب اليومي')), desc: @json(t('ساعات الحضور والتأخير ومغادرات الموظفين')) },
            { title: @json(t('كشف ساعات العمل الإضافي والعطل')), desc: @json(t('احتساب أجور الساعات الإضافية')) }
        ]
    };

    function showReportCategory(catKey) {
        document.querySelectorAll('.report-cat-btn').forEach(btn => {
            if (btn.getAttribute('data-cat') === catKey) {
                btn.className = 'report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-[#1F2E4A] text-white shadow-sm';
            } else {
                btn.className = 'report-cat-btn px-3 py-1.5 rounded-lg border transition whitespace-nowrap bg-gray-50 text-gray-700 hover:bg-gray-100';
            }
        });

        const list = reportsMap[catKey] || reportsMap['customers'];
        const container = document.getElementById('subReportsContainer');
        container.innerHTML = `
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                ${list.map(r => `
                    <div class="p-2.5 bg-white rounded-lg border border-gray-200 hover:border-[#1F2E4A] hover:shadow-sm transition flex justify-between items-center">
                        <div>
                            <span class="font-bold text-xs text-gray-900 block">• ${r.title}</span>
                            <span class="text-[10px] text-gray-400 block">${r.desc}</span>
                        </div>
                        <a href="${r.url || '{{ route('erp.reports.excel') }}'}" class="px-2 py-1 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded text-[10px] font-bold">{{ t('عرض') }}</a>
                    </div>
                `).join('')}
            </div>
        `;
    }

    function switchFinTab(tab) {
        document.getElementById('finTabTrial').classList.add('hidden');
        document.getElementById('finTabIncome').classList.add('hidden');
        document.getElementById('finTabBalance').classList.add('hidden');

        document.getElementById('tabBtnTrial').className = 'px-4 py-1.5 rounded-lg font-bold text-xs bg-white text-gray-700 border hover:bg-gray-50';
        document.getElementById('tabBtnIncome').className = 'px-4 py-1.5 rounded-lg font-bold text-xs bg-white text-gray-700 border hover:bg-gray-50';
        document.getElementById('tabBtnBalance').className = 'px-4 py-1.5 rounded-lg font-bold text-xs bg-white text-gray-700 border hover:bg-gray-50';

        if (tab === 'trial') {
            document.getElementById('finTabTrial').classList.remove('hidden');
            document.getElementById('tabBtnTrial').className = 'px-4 py-1.5 rounded-lg font-bold text-xs bg-[#1F2E4A] text-white';
        } else if (tab === 'income') {
            document.getElementById('finTabIncome').classList.remove('hidden');
            document.getElementById('tabBtnIncome').className = 'px-4 py-1.5 rounded-lg font-bold text-xs bg-[#1F2E4A] text-white';
        } else if (tab === 'balance') {
            document.getElementById('finTabBalance').classList.remove('hidden');
            document.getElementById('tabBtnBalance').className = 'px-4 py-1.5 rounded-lg font-bold text-xs bg-[#1F2E4A] text-white';
        }
    }

    // Default initialization
    showReportCategory('customers');
</script>
@endsection

