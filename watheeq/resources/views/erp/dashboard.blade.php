@extends('layouts.app')

@section('title', 'لوحة المدير التنفيذية | وثيق ERP')

@section('content')
<div class="space-y-6">

    {{-- Executive header --}}
    <div class="bg-white p-4 rounded-xl border border-[#CED4DA] shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3">
        <div>
            <h1 class="text-lg font-black text-[#1F2E4A]">لوحة المدير التنفيذية</h1>
            <p class="text-[11px] text-gray-500 mt-0.5">Executive dashboard · {{ $tenant->name ?? '' }} · {{ now()->translatedFormat('d F Y') }}</p>
        </div>
        <div class="flex items-center gap-2 text-[11px] font-bold">
            <span class="px-2.5 py-1 rounded bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ $currency }} · 3 decimals</span>
            <span class="px-2.5 py-1 rounded bg-[#F8F9FA] text-gray-600 border border-[#CED4DA]">آخر تحديث: {{ now()->format('H:i') }}</span>
        </div>
    </div>

    {{-- Six KPI cards: Sales, Gross profit, Net profit, Receivables, Cash, Inventory --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
        <a href="{{ route('erp.invoices') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">المبيعات · Sales</span>
            <h3 class="text-xl font-black text-[#1F2E4A] mt-1 font-mono">{{ number_format($totalSales, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-[#1F2E4A]"></div>
        </a>

        <div class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden">
            <span class="text-[11px] font-semibold text-gray-500 block">الربح الإجمالي · Gross profit</span>
            <h3 class="text-xl font-black text-blue-700 mt-1 font-mono">{{ number_format($grossProfit, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-blue-600"></div>
        </div>

        <div class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden">
            <span class="text-[11px] font-semibold text-gray-500 block">صافي الربح · Net profit</span>
            <h3 class="text-xl font-black {{ $netProfit >= 0 ? 'text-emerald-700' : 'text-rose-700' }} mt-1 font-mono">{{ number_format($netProfit, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 {{ $netProfit >= 0 ? 'bg-emerald-600' : 'bg-rose-600' }}"></div>
        </div>

        <a href="{{ route('erp.reports.aging') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">الذمم المدينة · Receivables</span>
            <h3 class="text-xl font-black text-gray-800 mt-1 font-mono">{{ number_format($totalReceivables, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-sky-600"></div>
        </a>

        <a href="{{ route('erp.accounts') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">النقدية · Cash</span>
            <h3 class="text-xl font-black text-[#1F2E4A] mt-1 font-mono">{{ number_format($totalCashBank, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-amber-500"></div>
        </a>

        <a href="{{ route('erp.products') }}" class="bg-white rounded-xl p-4 border border-[#CED4DA] shadow-sm relative overflow-hidden hover:shadow transition">
            <span class="text-[11px] font-semibold text-gray-500 block">المخزون · Inventory</span>
            <h3 class="text-xl font-black text-purple-700 mt-1 font-mono">{{ number_format($inventoryValue, 3) }}</h3>
            <span class="text-[10px] text-gray-400">{{ $currency }}</span>
            <div class="absolute bottom-0 left-0 right-0 h-1 bg-purple-600"></div>
        </a>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

        {{-- Monthly sales chart --}}
        <div class="xl:col-span-2 bg-white rounded-xl border border-[#CED4DA] shadow-sm p-5 space-y-4">
            <div class="flex justify-between items-start border-b border-[#CED4DA] pb-3">
                <div>
                    <h2 class="text-sm font-black text-[#1F2E4A]">المبيعات الشهرية · Monthly sales</h2>
                    <p class="text-[11px] text-gray-500">آخر ستة أشهر من فواتير المبيعات المرحّلة</p>
                </div>
                <span class="text-[11px] font-mono font-bold text-[#1F2E4A]">{{ number_format(array_sum(array_column($monthlySales, 'value')), 3) }} {{ $currency }}</span>
            </div>

            <div class="flex items-end justify-between gap-2 sm:gap-4 h-56 pt-2" dir="ltr">
                @foreach($monthlySales as $month)
                    @php($pct = $monthlyPeak > 0 ? max(2, round($month['value'] / $monthlyPeak * 100, 1)) : 2)
                    <div class="flex-1 flex flex-col items-center justify-end h-full gap-1">
                        <span class="text-[9px] font-mono font-bold text-[#1F2E4A]">{{ number_format($month['value'], 0) }}</span>
                        <div class="w-full max-w-[46px] bg-[#1F2E4A] rounded-t transition-all" style="height: {{ $pct }}%" title="{{ $month['label'] }} — {{ number_format($month['value'], 3) }} {{ $currency }}"></div>
                        <span class="text-[10px] font-bold text-gray-600">{{ $month['short'] }}</span>
                        <span class="text-[9px] text-gray-400 hidden sm:block">{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Action centre --}}
        <div class="bg-white rounded-xl border border-[#CED4DA] shadow-sm p-5 space-y-3">
            <div class="border-b border-[#CED4DA] pb-3">
                <h2 class="text-sm font-black text-[#1F2E4A]">مركز التنبيهات · Action center</h2>
                <p class="text-[11px] text-gray-500">شيكات مستحقة · مخزون منخفض · فواتير مرفوضة</p>
            </div>

            {{-- Upcoming cheques --}}
            <div class="space-y-1.5">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-gray-700">شيكات قادمة الاستحقاق</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-100 text-sky-800">{{ $upcomingCheques->count() }}</span>
                </div>
                @forelse($upcomingCheques as $chq)
                    <a href="{{ route('erp.cheques') }}" class="flex items-center justify-between text-[11px] p-1.5 rounded hover:bg-gray-50">
                        <span class="font-mono text-gray-700">{{ $chq->cheque_no }} · {{ $chq->drawer_name }}</span>
                        <span class="font-mono font-bold text-[#1F2E4A]">{{ number_format($chq->amount, 3) }}</span>
                        <span class="font-mono text-gray-400">{{ $chq->due_date }}</span>
                    </a>
                @empty
                    <p class="text-[11px] text-gray-400">لا توجد شيكات مستحقة قريباً.</p>
                @endforelse
            </div>

            <div class="border-t border-[#CED4DA] pt-2 space-y-1.5">
                <a href="{{ route('erp.products') }}" class="flex items-center justify-between text-[11px] p-1.5 rounded hover:bg-amber-50">
                    <span class="font-bold text-gray-700">أصناف وصلت حد الطلب</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ $lowStockCount }}</span>
                </a>
                <a href="{{ route('erp.jofotara.hub') }}" class="flex items-center justify-between text-[11px] p-1.5 rounded hover:bg-rose-50">
                    <span class="font-bold text-gray-700">فواتير مرفوضة من الفوترة الوطنية</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $rejectedInvoiceCount > 0 ? 'bg-rose-100 text-rose-800' : 'bg-gray-100 text-gray-600' }}">{{ $rejectedInvoiceCount }}</span>
                </a>
                <a href="{{ route('erp.reports') }}" class="flex items-center justify-between text-[11px] p-1.5 rounded hover:bg-gray-50">
                    <span class="font-bold text-gray-700">ذمم الموردين المستحقة</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700 font-mono">{{ number_format($totalPayables, 3) }}</span>
                </a>
            </div>
        </div>
    </div>

    {{-- Project profitability --}}
    <div class="bg-white rounded-xl border border-[#CED4DA] shadow-sm p-5 space-y-4">
        <div class="flex justify-between items-start border-b border-[#CED4DA] pb-3">
            <div>
                <h2 class="text-sm font-black text-[#1F2E4A]">ربحية المشروع · Project profitability</h2>
                <p class="text-[11px] text-gray-500">قيمة العقد والتكلفة المتوقعة والأداء الفعلي</p>
            </div>
            <a href="{{ route('erp.projects') }}" class="text-[11px] font-bold text-[#1F2E4A] underline">كل المشاريع</a>
        </div>

        @if($project)
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">قيمة العقد · Contract</span>
                    <span class="text-base font-black font-mono text-[#1F2E4A]">{{ number_format($project['contract_value'], 3) }}</span>
                    <span class="text-[10px] text-gray-400">{{ $currency }}</span>
                </div>
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">التكلفة المتوقعة · Expected cost</span>
                    <span class="text-base font-black font-mono text-gray-800">{{ number_format($project['expected_cost'], 3) }}</span>
                    <span class="text-[10px] text-gray-400">{{ $currency }}</span>
                </div>
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">الربح الإجمالي · Gross profit</span>
                    <span class="text-base font-black font-mono text-emerald-700">{{ number_format($project['gross_profit'], 3) }}</span>
                    <span class="text-[10px] text-gray-400">{{ $currency }}</span>
                </div>
                <div class="p-3 rounded-lg bg-[#F8F9FA] border border-[#CED4DA]">
                    <span class="text-[10px] font-semibold text-gray-500 block">هامش الربح · Margin</span>
                    <span class="text-base font-black font-mono text-[#1F2E4A]">{{ $project['margin'] }}%</span>
                    <span class="text-[10px] text-gray-400">{{ $project['code'] ?? '' }}</span>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-1">
                <div>
                    <div class="flex justify-between text-[11px] font-bold mb-1">
                        <span class="text-gray-700">نسبة الإنجاز · Completion</span>
                        <span class="font-mono">{{ $project['completion'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-[#1F2E4A] h-2.5 rounded-full" style="width: {{ $project['completion'] }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between text-[11px] font-bold mb-1">
                        <span class="text-gray-700">المستهلك من الموازنة · Budget consumed</span>
                        <span class="font-mono">{{ $project['budget_consumed'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-amber-500 h-2.5 rounded-full" style="width: {{ $project['budget_consumed'] }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between text-[11px] font-bold mb-1">
                        <span class="text-gray-700">النقد المحصل · Cash collected</span>
                        <span class="font-mono">{{ $project['cash_collected'] }}%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-emerald-600 h-2.5 rounded-full" style="width: {{ $project['cash_collected'] }}%"></div>
                    </div>
                </div>
            </div>
            <p class="text-[10px] text-gray-400">{{ $project['name'] }}</p>
        @else
            <p class="text-[11px] text-gray-500 py-3">لا توجد مشاريع مسجّلة لهذه المنشأة بعد. أضف مشروعاً من شاشة المشاريع لتظهر هنا قيمة العقد والتكلفة والهامش.</p>
        @endif
    </div>

    {{-- Quick action tiles --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
        <a href="{{ route('erp.invoices.editor', ['type' => 'sale']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">فاتورة مبيعات</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">إصدار ضريبي</span>
        </a>
        <a href="{{ route('erp.invoices.editor', ['type' => 'purchase']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">فاتورة مشتريات</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">توريد مخزون</span>
        </a>
        <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">سند قبض</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">مقبوضات واردة</span>
        </a>
        <a href="{{ route('erp.vouchers.editor', ['type' => 'payment']) }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">سند دفع</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">دفعات موردين</span>
        </a>
        <a href="{{ route('erp.vouchers.payment_editor') }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">سند صرف</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">مصاريف عامة</span>
        </a>
        <a href="{{ route('erp.phonebook') }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">دليل الهاتف</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">العملاء والموردين</span>
        </a>
        <a href="{{ route('erp.notepad') }}" class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm hover:border-[#1F2E4A] hover:shadow transition flex flex-col items-center text-center">
            <span class="text-xs font-bold text-gray-800">المفكرة</span>
            <span class="text-[11px] text-gray-500 font-medium mt-1">ملاحظات ومواعيد</span>
        </a>
    </div>

    {{-- Financial comparison --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 space-y-4">
        <div class="flex justify-between items-center border-b pb-3">
            <div>
                <h3 class="text-sm font-bold text-[#1F2E4A]">المؤشر المالي العام (المبيعات مقابل المصروفات والمشتريات)</h3>
                <p class="text-xs text-gray-400">رسم بياني تحليلي لمقارنة الحركات المالية المعتمدة في النظام</p>
            </div>
            <div class="flex items-center gap-4 text-xs font-bold">
                <span class="flex items-center gap-1.5 text-blue-600"><span class="w-3 h-3 rounded-sm bg-blue-500 inline-block"></span> إجمالي المبيعات</span>
                <span class="flex items-center gap-1.5 text-amber-600"><span class="w-3 h-3 rounded-sm bg-amber-400 inline-block"></span> مجموع المصروفات</span>
                <span class="flex items-center gap-1.5 text-purple-600"><span class="w-3 h-3 rounded-sm bg-purple-600 inline-block"></span> إجمالي المشتريات</span>
            </div>
        </div>

        @php
            $maxMetric = max(1, (float) $totalSales, (float) ($totalExpenses ?? 0), (float) $totalPayables);
            $salesPct = round(((float) $totalSales / $maxMetric) * 100, 1);
            $expensesPct = round(((float) ($totalExpenses ?? 0) / $maxMetric) * 100, 1);
            $payablesPct = round(((float) $totalPayables / $maxMetric) * 100, 1);
        @endphp
        <div class="space-y-4 pt-2">
            <div>
                <div class="flex justify-between text-xs font-bold mb-1">
                    <span class="text-blue-700">إجمالي المبيعات المكتملة</span>
                    <span class="font-mono">{{ number_format($totalSales, 3) }} {{ $tenant->currency }}</span>
                </div>
                <div class="w-full bg-gray-100 rounded-full h-3.5 overflow-hidden">
                    <div class="bg-blue-500 h-3.5 rounded-full" style="width: {{ $salesPct }}%"></div>
                </div>
            </div>

            <div>
                <div class="flex justify-between text-xs font-bold mb-1">
                    <span class="text-amber-700">مجموع المصروفات العمومية والتشغيلية</span>
                    <span class="font-mono">{{ number_format($totalExpenses ?? 0, 3) }} {{ $tenant->currency }}</span>
                </div>
                <div class="w-full bg-gray-100 rounded-full h-3.5 overflow-hidden">
                    <div class="bg-amber-400 h-3.5 rounded-full" style="width: {{ $expensesPct }}%"></div>
                </div>
            </div>

            <div>
                <div class="flex justify-between text-xs font-bold mb-1">
                    <span class="text-purple-700">إجمالي المشتريات وتوريدات المخزون</span>
                    <span class="font-mono">{{ number_format($totalPayables, 3) }} {{ $tenant->currency }}</span>
                </div>
                <div class="w-full bg-gray-100 rounded-full h-3.5 overflow-hidden">
                    <div class="bg-purple-600 h-3.5 rounded-full" style="width: {{ $payablesPct }}%"></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
