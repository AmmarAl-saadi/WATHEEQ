@extends('layouts.app')

@section('title', 'التقارير والقوائم المالية الشاملة | وثيق ERP')

@section('content')
@php
    $income = $income ?? ['revenue' => [], 'expenses' => [], 'totals' => ['revenue' => 0, 'expenses' => 0, 'net' => 0]];
    $balanceSheet = $balanceSheet ?? ['assets' => [], 'liabilities' => [], 'equity' => [], 'totals' => ['assets' => 0, 'liabilities' => 0, 'equity' => 0, 'liabilities_and_equity' => 0, 'difference' => 0], 'balanced' => true];
    $netProfit = $netProfit ?? 0;
    $totalAssets = $totalAssets ?? 0;
    $totalLiabilities = $totalLiabilities ?? 0;
    $sumDebit = $sumDebit ?? 0;
    $sumCredit = $sumCredit ?? 0;
    $balanced = $balanced ?? true;
    $cacheDrift = $cacheDrift ?? 0;
    $periodFrom = $periodFrom ?? date('Y-01-01');
    $periodTo = $periodTo ?? date('Y-m-d');
    $currency = $tenant->currency ?? 'JOD';
@endphp
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    @include('erp.partials.print_report_header', [
        'reportTitle' => t('التقارير والقوائم المالية الشاملة'),
        'dateFrom' => $periodFrom,
        'dateTo' => $periodTo,
    ])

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
            <a href="{{ route('erp.reports.excel') }}?start_date={{ $periodFrom }}&end_date={{ $periodTo }}" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('تصدير إلى Excel / CSV') }}
            </a>
            <button onclick="window.print()" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('طباعة القوائم المالية (A4)') }}
            </button>
        </div>
    </div>

    {{-- A stored balance that disagrees with the ledger is a data problem, not a display problem: say it. --}}
    @if(abs($cacheDrift) >= 0.001)
        <div class="bg-amber-50 border border-amber-300 text-amber-900 rounded-xl p-4 text-xs no-print">
            <p class="font-black">{{ t('تحذير مطابقة الأرصدة المخزنة') }}</p>
            <p class="mt-1">{{ t('القيود المرحّلة لا تطابق الأرصدة المخزنة في شجرة الحسابات. الفرق:') }} <span class="font-mono font-bold">{{ number_format($cacheDrift, 3) }} {{ $currency }}</span></p>
            <p class="mt-1 text-[11px]">{{ t('القوائم أدناه محسوبة من القيود المرحّلة. صحّح قيود الافتتاح أو أعد ترحيل المستندات قبل اعتماد الأرقام.') }}</p>
        </div>
    @endif

    <!-- Financial Health Metrics (from posted entries) -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('إجمالي الأصول (الموجودات)') }}</span>
            <h3 class="text-xl font-black text-[#1F2E4A] mt-1 font-mono">{{ number_format($totalAssets, 3) }}</h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('نقدية، بنوك، مخزون، وذمم زبائن مدينة') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('إجمالي الخصوم (الالتزامات)') }}</span>
            <h3 class="text-xl font-black text-rose-600 mt-1 font-mono">{{ number_format($totalLiabilities, 3) }}</h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('ذمم موردين، شيكات مؤجلة، وأمانات الضمان') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('صافي الربح / الخسارة عن الفترة:') }}</span>
            <h3 class="text-xl font-black {{ $netProfit < 0 ? 'text-rose-600' : 'text-emerald-700' }} mt-1 font-mono">{{ number_format($netProfit, 3) }}</h3>
            <p class="text-[10px] text-gray-400 mt-1">{{ t('من القيود المرحّلة خلال الفترة') }}</p>
        </div>
        <div class="bg-white p-4 rounded-xl border {{ $balanced ? 'border-emerald-200' : 'border-rose-300' }} shadow-sm">
            <span class="text-xs font-bold text-gray-500">{{ t('حالة ميزان المراجعة') }}</span>
            <h3 class="text-base font-black {{ $balanced ? 'text-emerald-700' : 'text-rose-700' }} mt-1">
                {{ $balanced ? t('متوازن (مدين = دائن)') : t('غير متوازن') }}
            </h3>
            <p class="text-[10px] text-gray-400 mt-1 font-mono">
                {{ t('مدين') }}: {{ number_format($sumDebit, 3) }} · {{ t('دائن') }}: {{ number_format($sumCredit, 3) }}
            </p>
        </div>
    </div>

    <!-- Ready report shortcuts: only pages that exist in this build -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 space-y-3 no-print">
        <div class="border-b pb-2 flex justify-between items-center">
            <span class="font-black text-xs text-[#1F2E4A]">{{ t('التقارير الجاهزة في هذه النسخة') }}</span>
            <span class="text-[10px] text-gray-400">{{ t('الفترة المالية:') }} {{ $periodFrom }} — {{ $periodTo }}</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5 text-xs">
            @foreach($shortcuts as $shortcut)
                <a href="{{ $shortcut['url'] }}" class="p-2.5 bg-white rounded-lg border border-gray-200 hover:border-[#1F2E4A] hover:shadow-sm transition flex justify-between items-center">
                    <span>
                        <span class="font-bold text-xs text-gray-900 block">{{ $shortcut['title'] }}</span>
                        <span class="text-[10px] text-gray-400 block">{{ $shortcut['desc'] }}</span>
                    </span>
                    <span class="px-2 py-1 bg-gray-100 rounded text-[10px] font-bold">{{ t('عرض') }}</span>
                </a>
            @endforeach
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
            <span class="text-xs font-mono text-gray-500">{{ t('الفترة المالية:') }} {{ $periodFrom }} {{ t('إلى') }} {{ $periodTo }}</span>
        </div>

        <!-- Tab 1: ميزان المراجعة -->
        <div id="finTabTrial" class="p-4 overflow-x-auto">
            <table class="w-full text-start text-xs border-collapse">
                <thead class="bg-gray-100 border-b border-gray-300 text-gray-700">
                    <tr>
                        <th class="p-2.5 border-e">{{ t('كود الحساب') }}</th>
                        <th class="p-2.5 border-e">{{ t('اسم الحساب في شجرة الحسابات') }}</th>
                        <th class="p-2.5 border-e">{{ t('النوع والتصنيف') }}</th>
                        <th class="p-2.5 border-e text-center">{{ t('الرصيد المدين (Debit)') }}</th>
                        <th class="p-2.5 border-e text-center">{{ t('الرصيد الدائن (Credit)') }}</th>
                        <th class="p-2.5 text-center">{{ t('الرصيد الصافي') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($trialBalance as $acc)
                        <tr class="hover:bg-gray-50 transition">
                            <td class="p-2 border-e font-mono font-bold text-[#1F2E4A]">
                                <a href="{{ route('erp.reports.account_statement', $acc->id) }}" class="hover:underline flex items-center gap-1 text-[#1F2E4A]">
                                    <span class="bidi-ltr">{{ $acc->code }}</span>
                                    <span class="text-[10px] text-slate-500 no-print">↗</span>
                                </a>
                            </td>
                            <td class="p-2 border-e font-bold text-gray-900">
                                <a href="{{ route('erp.reports.account_statement', $acc->id) }}" class="hover:text-[#1F2E4A] hover:underline">
                                    {{ $acc->name }}
                                </a>
                            </td>
                            <td class="p-2 border-e text-slate-600 text-[11px]">{{ strtoupper($acc->type) }}</td>
                            <td class="p-2 border-e font-mono text-center font-bold text-gray-900"><span class="bidi-ltr">{{ number_format($acc->debit, 3) }}</span></td>
                            <td class="p-2 border-e font-mono text-center font-bold text-gray-900"><span class="bidi-ltr">{{ number_format($acc->credit, 3) }}</span></td>
                            <td class="p-2 font-mono text-center font-bold {{ $acc->net >= 0 ? 'text-emerald-700' : 'text-rose-700' }}"><span class="bidi-ltr">{{ number_format($acc->net, 3) }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-slate-500">{{ t('لا توجد حركة مرحّلة في هذه الفترة.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-[#1F2E4A] text-white font-bold border-t-2 print-avoid-break">
                    <tr>
                        <td colspan="3" class="p-2.5 text-start font-black">{{ t('إجمالي مجاميع ميزان المراجعة (حالة التوازن):') }}</td>
                        <td class="p-2.5 font-mono text-center text-sm"><span class="bidi-ltr">{{ number_format($sumDebit, 3) }}</span></td>
                        <td class="p-2.5 font-mono text-center text-sm"><span class="bidi-ltr">{{ number_format($sumCredit, 3) }}</span></td>
                        <td class="p-2.5 font-mono text-center text-xs {{ $balanced ? 'text-emerald-400' : 'text-rose-300' }}">
                            {{ $balanced ? t('متوازن (مدين = دائن)') : t('غير متوازن') . ' — ' . number_format($sumDebit - $sumCredit, 3) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
            <p class="mt-3 text-[11px] text-gray-500">{{ t('كل رقم في هذا الميزان مستخرج من سطور القيود المرحّلة، وليس من رصيد مخزّن.') }}</p>
        </div>

        <!-- Tab 2: قائمة الدخل -->
        <div id="finTabIncome" class="hidden p-4 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="border rounded-xl p-3 bg-emerald-50/50 space-y-1.5">
                    <h4 class="font-bold text-emerald-900 border-b pb-1 text-xs">{{ t('الإيرادات والمبيعات:') }}</h4>
                    @forelse($income['revenue'] as $line)
                        <div class="flex justify-between text-xs">
                            <span>{{ $line['code'] }} — {{ $line['name'] }}</span>
                            <span class="font-mono font-bold">{{ number_format($line['amount'], 3) }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-gray-500">{{ t('لا توجد إيرادات في الفترة.') }}</p>
                    @endforelse
                    <div class="flex justify-between text-xs font-black border-t pt-1.5 mt-1">
                        <span>{{ t('إجمالي المبيعات المحققة:') }}</span>
                        <span class="font-mono">{{ number_format($income['totals']['revenue'], 3) }} {{ $currency }}</span>
                    </div>
                </div>
                <div class="border rounded-xl p-3 bg-rose-50/50 space-y-1.5">
                    <h4 class="font-bold text-rose-900 border-b pb-1 text-xs">{{ t('تكاليف ومصروفات التشغيل:') }}</h4>
                    @forelse($income['expenses'] as $line)
                        <div class="flex justify-between text-xs">
                            <span>{{ $line['code'] }} — {{ $line['name'] }}</span>
                            <span class="font-mono font-bold">{{ number_format($line['amount'], 3) }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-gray-500">{{ t('لا توجد مصروفات في الفترة.') }}</p>
                    @endforelse
                    <div class="flex justify-between text-xs font-black border-t pt-1.5 mt-1">
                        <span>{{ t('إجمالي المصروفات الإدارية والعمومية:') }}</span>
                        <span class="font-mono">{{ number_format($income['totals']['expenses'], 3) }} {{ $currency }}</span>
                    </div>
                </div>
            </div>
            <div class="p-3 bg-[#1F2E4A] text-white rounded-xl flex justify-between items-center text-sm font-bold">
                <span>{{ t('صافي الربح / الخسارة عن الفترة:') }}</span>
                <span class="font-mono text-base {{ $netProfit < 0 ? 'text-rose-300' : 'text-emerald-400' }}">{{ number_format($netProfit, 3) }} {{ $currency }}</span>
            </div>
        </div>

        <!-- Tab 3: الميزانية العمومية -->
        <div id="finTabBalance" class="hidden p-4 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="border rounded-xl p-3 space-y-1.5">
                    <h4 class="font-bold text-[#1F2E4A] border-b pb-1 text-xs">{{ t('الأصول (الموجودات):') }}</h4>
                    @forelse($balanceSheet['assets'] as $line)
                        <div class="flex justify-between text-xs py-1 border-b">
                            <span>{{ $line['code'] }} — {{ $line['name'] }}</span>
                            <span class="font-mono font-bold">{{ number_format($line['amount'], 3) }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-gray-500">{{ t('لا توجد حركة مرحّلة في هذه الفترة.') }}</p>
                    @endforelse
                    <div class="flex justify-between text-xs font-black pt-1">
                        <span>{{ t('إجمالي الأصول (الموجودات)') }}</span>
                        <span class="font-mono">{{ number_format($balanceSheet['totals']['assets'], 3) }} {{ $currency }}</span>
                    </div>
                </div>

                <div class="border rounded-xl p-3 space-y-1.5">
                    <h4 class="font-bold text-rose-900 border-b pb-1 text-xs">{{ t('الخصوم وحقوق الملكية:') }}</h4>
                    @foreach($balanceSheet['liabilities'] as $line)
                        <div class="flex justify-between text-xs py-1 border-b">
                            <span>{{ $line['code'] }} — {{ $line['name'] }}</span>
                            <span class="font-mono font-bold">{{ number_format($line['amount'], 3) }}</span>
                        </div>
                    @endforeach
                    @foreach($balanceSheet['equity'] as $line)
                        <div class="flex justify-between text-xs py-1 border-b">
                            <span>{{ $line['code'] }} — {{ $line['name'] }}</span>
                            <span class="font-mono font-bold">{{ number_format($line['amount'], 3) }}</span>
                        </div>
                    @endforeach
                    <div class="flex justify-between text-xs font-black pt-1">
                        <span>{{ t('إجمالي الالتزامات وحقوق الملكية:') }}</span>
                        <span class="font-mono {{ $balanceSheet['balanced'] ? '' : 'text-rose-700' }}">{{ number_format($balanceSheet['totals']['liabilities_and_equity'], 3) }} {{ $currency }}</span>
                    </div>
                </div>
            </div>
            <div class="p-3 bg-[#F8F9FA] border rounded-xl flex justify-between items-center text-xs font-bold">
                <span>{{ t('فرق الميزانية:') }}</span>
                <span class="font-mono {{ $balanceSheet['balanced'] ? 'text-emerald-700' : 'text-rose-700' }}">
                    {{ number_format($balanceSheet['totals']['difference'], 3) }} {{ $currency }}
                </span>
            </div>
        </div>
    </div>

</div>

<script>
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
</script>
@endsection
