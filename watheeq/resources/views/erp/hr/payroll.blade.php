@extends('layouts.app')

@section('title', 'مسير الرواتب | وثيق ERP')

@section('content')
<div class="space-y-5" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-3">
        <div>
            <h1 class="text-lg font-black text-gray-900">{{ t('مسير الرواتب الشهري') }}</h1>
            <p class="text-xs text-gray-500">{{ t('معاينة بدون ترحيل ← اعتماد (يسجل المسير والقيد المحاسبي دفعة واحدة) ← سجل المسيرات') }}</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border {{ ($sscIncludeAllowances ?? false) ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-700 border-slate-200' }}">
                {{ t('وعاء الضمان المعتمد:') }} {{ ($sscIncludeAllowances ?? false) ? t('الأساسي + البدلات') : t('الراتب الأساسي فقط') }}
            </span>
            <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 rounded-lg text-xs font-bold">{{ t('رجوع للموارد البشرية') }}</a>
        </div>
    </div>

    @php
        $sscIsConfigured = $sscConfiguredForMonth ?? \App\Services\Accounting\PayrollRules::configuredFor((int) ($tenant->id ?? 1), $month);
        $eff = $effectiveSettings ?? $settings;
        $voucherTypeLabels = [
            'payment' => t('سند المدفوعات للموظف'),
            'discount' => t('سند خصم للموظف'),
            'bonus' => t('سند مكافأة للموظف'),
            'transport' => t('سند مواصلات'),
            'overtime' => t('سند عمل إضافي'),
            'advance' => t('سند سلفة'),
            'housing' => t('سند بدل سكن'),
            'dues_settlement' => t('سند تسديد مستحقات'),
        ];
        $currency = $tenant->currency ?? 'JOD';
    @endphp
    {{-- 1. Rates (entered by the accountant; never hardcoded) --}}
    <form method="POST" action="{{ route('erp.hr.payroll.rates') }}" class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm text-xs space-y-3 no-print">
        @csrf
        <input type="hidden" name="ssc_include_allowances_present" value="1">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('النسب المعتمدة (من المحاسب القانوني)') }}</h2>
            <a href="{{ route('erp.hr.tax_exempt') }}" class="text-[11px] font-bold text-blue-700 hover:underline">{{ t('إدارة الإعفاءات الضريبية للموظفين') }}</a>
        </div>
        @unless($sscIsConfigured)
            <div class="p-2 bg-amber-50 border border-amber-200 text-amber-800 rounded-lg font-bold">{{ t('لن يعمل المسير قبل إدخال نسبة الضمان للموظف والمنشأة.') }}</div>
        @endunless
        @if(!($taxConfigSaved ?? true))
            <div class="p-3 bg-amber-50 border border-amber-300 text-amber-900 rounded-xl font-bold">
                {{ t('تنبيه: شرائح ضريبة الدخل المعروضة أدناه قيم افتراضية للمعاينة فقط ولم تُحفظ في قاعدة البيانات بعد؛ سيُحتسب خصم ضريبة الدخل بقيمة 0.000 حتى تضغط "حفظ النسب".') }}
            </div>
        @endif
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3 items-end">
            <label>{{ t('نسبة الضمان – الموظف %') }}<input type="number" step="0.001" name="ssc_employee_rate" required value="{{ old('ssc_employee_rate', $settings['ssc_employee_rate'] ?? $eff['ssc_employee_rate'] ?? '') }}" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('نسبة الضمان – المنشأة %') }}<input type="number" step="0.001" name="ssc_employer_rate" required value="{{ old('ssc_employer_rate', $settings['ssc_employer_rate'] ?? $eff['ssc_employer_rate'] ?? '') }}" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('سقف الراتب الخاضع للضمان (0 = بلا سقف)') }}<input type="number" step="0.001" name="ssc_ceiling" value="{{ old('ssc_ceiling', $settings['ssc_ceiling'] ?? $eff['ssc_ceiling'] ?? 0) }}" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('الإعفاء الشهري لضريبة الدخل') }}<input type="number" step="0.001" name="income_tax_monthly_exemption" value="{{ old('income_tax_monthly_exemption', $settings['income_tax_monthly_exemption'] ?? 0) }}" class="w-full border rounded px-2 py-1 font-mono"></label>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 bg-blue-50/60 border border-blue-200 rounded-xl p-2.5">
            <label class="flex items-center gap-2 font-bold text-gray-800 cursor-pointer">
                <input type="checkbox" name="ssc_include_allowances" value="1" {{ ($sscIncludeAllowances ?? false) ? 'checked' : '' }} class="w-4 h-4 text-[#1F2E4A] rounded">
                <span>{{ t('إخضاع البدلات والعلاوات لاقتطاع الضمان الاجتماعي (الأساسي + البدلات)') }}</span>
            </label>
            <a href="{{ route('erp.hr.settings') }}" class="text-[11px] font-bold text-[#1F2E4A] underline">{{ t('خصائص الدوام والإجازات') }}</a>
        </div>
        <div class="space-y-2 border rounded-xl p-3 bg-gray-50/70">
            <div class="flex flex-wrap justify-between items-center gap-2">
                <span class="font-bold text-[#1F2E4A]">{{ t('شرائح ضريبة الدخل الشهرية') }}</span>
                <button type="button" onclick="addTaxBracketRow()" class="px-2.5 py-1 bg-white border border-gray-300 hover:bg-gray-100 rounded text-[11px] font-bold">{{ t('+ إضافة شريحة') }}</button>
            </div>
            <div id="taxBracketsContainer" class="space-y-1.5"></div>
            <input type="hidden" name="income_tax_brackets" id="incomeTaxBracketsJson" value="{{ json_encode($settings['income_tax_brackets'], JSON_UNESCAPED_UNICODE) }}">
        </div>
        @if(!empty($empTaxExemptions))
            <div class="p-2.5 bg-emerald-50 border border-emerald-200 rounded-xl text-[11px] text-emerald-900">
                <span class="font-bold">{{ t('إعفاءات ضريبية فردية مفعّلة لهذا العام:') }}</span>
                @foreach($empTaxExemptions as $ex)
                    <span class="inline-block ms-2 px-2 py-0.5 bg-white border border-emerald-200 rounded font-mono">
                        {{ $ex['employee_name'] ?? ('#' . ($ex['employee_id'] ?? '')) }}: {{ number_format((float) ($ex['monthly_amount'] ?? round(((float) ($ex['annual_amount'] ?? $ex['exemption_amount'] ?? 0)) / 12, 3)), 3) }}/{{ t('شهر') }}
                    </span>
                @endforeach
            </div>
        @endif
        <button class="px-4 py-1.5 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ النسب') }}</button>
    </form>
    <script>
        (function() {
            const hidden = document.getElementById('incomeTaxBracketsJson');
            const box = document.getElementById('taxBracketsContainer');
            if (!hidden || !box) return;
            let brackets = [];
            try { brackets = JSON.parse(hidden.value || '[]') || []; } catch (e) { brackets = []; }
            if (!Array.isArray(brackets) || !brackets.length) {
                brackets = [{ upto: 416.667, rate: 5 }, { upto: 833.333, rate: 10 }, { upto: null, rate: 15 }];
            }
            function syncJson() {
                const rows = Array.from(box.querySelectorAll('.tb-row')).map(r => {
                    const u = r.querySelector('.tb-upto').value.trim();
                    const rt = parseFloat(r.querySelector('.tb-rate').value || '0') || 0;
                    return { upto: u === '' ? null : parseFloat(u), rate: rt };
                });
                hidden.value = JSON.stringify(rows);
            }
            function render() {
                box.innerHTML = brackets.map((b, idx) => `
                    <div class="tb-row grid grid-cols-12 gap-2 items-center">
                        <div class="col-span-5 flex items-center gap-1.5">
                            <span class="text-[11px] text-gray-500 whitespace-nowrap">${@json(t('حتى مبلغ:'))}</span>
                            <input type="number" step="0.001" class="tb-upto w-full border rounded px-2 py-1 font-mono bg-white" placeholder="${@json(t('بلا حد'))}" value="${b.upto ?? ''}" oninput="window.__syncTaxBrackets()">
                        </div>
                        <div class="col-span-5 flex items-center gap-1.5">
                            <span class="text-[11px] text-gray-500 whitespace-nowrap">${@json(t('النسبة %:'))}</span>
                            <input type="number" step="0.1" class="tb-rate w-full border rounded px-2 py-1 font-mono bg-white" value="${b.rate ?? 0}" oninput="window.__syncTaxBrackets()">
                        </div>
                        <div class="col-span-2 text-center">
                            <button type="button" onclick="window.__removeTaxBracket(${idx})" class="text-rose-600 hover:text-rose-800 font-bold px-2">✕</button>
                        </div>
                    </div>
                `).join('');
                syncJson();
            }
            window.__syncTaxBrackets = syncJson;
            window.__removeTaxBracket = function(i) { brackets.splice(i, 1); render(); };
            window.addTaxBracketRow = function() { brackets.push({ upto: null, rate: 10 }); render(); };
            render();
        })();
    </script>

    {{-- 2. Preview --}}
    {{-- 1b. Statutory rules with effective dates (§09-02) --}}
    <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm text-xs space-y-3">
        <div class="flex flex-wrap justify-between items-center gap-2">
            <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('قواعد الرواتب القانونية (سارية المفعول)') }}</h2>
            @if($activeRule)
                <span class="px-2 py-1 rounded bg-emerald-50 text-emerald-800 font-bold">{{ t('السارية عن') }} {{ $month }}: {{ str_replace(' (Pending Sign-off)', '', (string) $activeRule->rule_name) }} {{ t('(موظف') }} {{ rtrim(rtrim(number_format((float)$activeRule->employee_ssc_pct, 3), '0'), '.') }}{{ t('% / منشأة') }} {{ rtrim(rtrim(number_format((float)$activeRule->employer_ssc_pct, 3), '0'), '.') }}%)</span>
            @else
                <span class="px-2 py-1 rounded bg-amber-50 text-amber-800 font-bold">{{ t('لا توجد قاعدة تغطي') }} {{ $month }} {{ t('— سيُستخدم ما هو محفوظ في النسب أعلاه.') }}</span>
            @endif
        </div>
        <form method="POST" action="{{ route('erp.hr.payroll.rules.store') }}" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end no-print">
            @csrf
            <label class="col-span-2">{{ t('اسم القاعدة') }}<input name="rule_name" value="{{ old('rule_name') }}" required maxlength="120" class="w-full border rounded px-2 py-1"></label>
            <label>{{ t('ضمان الموظف %') }}<input type="number" step="0.001" name="employee_ssc_pct" value="{{ old('employee_ssc_pct') }}" required class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('ضمان المنشأة %') }}<input type="number" step="0.001" name="employer_ssc_pct" value="{{ old('employer_ssc_pct') }}" required class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('سقف الاشتراك') }}<input type="number" step="0.001" name="ssc_cap" value="{{ old('ssc_cap') }}" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('سارية من') }}<input type="date" name="effective_from" value="{{ old('effective_from') }}" required class="w-full border rounded px-2 py-1"></label>
            <label>{{ t('سارية حتى') }}<input type="date" name="effective_to" value="{{ old('effective_to') }}" class="w-full border rounded px-2 py-1"></label>
            <button class="bg-[#1F2E4A] text-white rounded px-3 py-1.5 font-bold">{{ t('حفظ القاعدة') }}</button>
        </form>
        <div class="overflow-x-auto">
        <table class="w-full text-start">
            <thead class="bg-gray-100 font-bold"><tr><th class="p-2">{{ t('القاعدة') }}</th><th>{{ t('موظف %') }}</th><th>{{ t('منشأة %') }}</th><th>{{ t('السقف') }}</th><th>{{ t('من') }}</th><th>{{ t('حتى') }}</th><th class="no-print">{{ t('إجراء') }}</th></tr></thead>
            <tbody class="divide-y font-mono">
                @forelse($rules as $r)
                    <tr class="{{ $activeRule && $activeRule->id === $r->id ? 'bg-emerald-50' : '' }}">
                        <td class="p-2 font-sans">{{ str_replace(' (Pending Sign-off)', '', (string) $r->rule_name) }}</td>
                        <td>{{ rtrim(rtrim(number_format((float)$r->employee_ssc_pct, 3), '0'), '.') }}</td>
                        <td>{{ rtrim(rtrim(number_format((float)$r->employer_ssc_pct, 3), '0'), '.') }}</td>
                        <td>{{ $r->ssc_cap === null ? t('بلا سقف') : number_format((float)$r->ssc_cap, 3) }}</td>
                        <td><span dir="ltr" class="inline-block">{{ $r->effective_from }}</span></td>
                        <td><span dir="ltr" class="inline-block">{{ $r->effective_to ?: t('سارية') }}</span></td>
                        <td class="p-1.5 font-sans no-print">
                            @if(empty($r->effective_to))
                                <form method="POST" action="{{ route('erp.hr.payroll.rules.close', $r->id) }}" class="inline-flex items-center gap-1">
                                    @csrf
                                    <input type="date" name="effective_to" value="{{ date('Y-m-d') }}" required class="border rounded px-1.5 py-0.5 font-mono text-[11px]">
                                    <button type="submit" class="px-2 py-0.5 bg-amber-600 hover:bg-amber-700 text-white rounded text-[10px] font-bold">{{ t('إغلاق القاعدة') }}</button>
                                </form>
                            @else
                                <span class="text-[10px] text-gray-400">{{ t('مغلقة') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-3 text-center text-gray-400 font-sans">{{ t('لم تُسجل قواعد قانونية بعد؛ النسب أعلاه هي المرجع.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <form method="GET" action="{{ route('erp.hr.payroll') }}" class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm text-xs flex flex-wrap items-end gap-3">
        <label>{{ t('الشهر') }}<input type="month" name="month" value="{{ $month }}" class="border rounded px-2 py-1 font-mono"></label>
        <button class="px-4 py-1.5 bg-blue-600 text-white font-bold rounded-lg">{{ t('معاينة المسير (بدون ترحيل)') }}</button>
    </form>

    @if($previewError)
        <div class="p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-bold">{{ $previewError }}</div>
    @endif

    @if($preview)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
            <table class="w-full text-xs text-start">
                <thead class="bg-gray-100 font-bold">
                    <tr><th class="p-2">{{ t('الرمز') }}</th><th>{{ t('الموظف') }}</th><th>{{ t('الأساسي') }}</th><th>{{ t('البدلات') }}</th><th>{{ t('ضمان موظف') }}</th><th>{{ t('ضمان منشأة') }}</th><th>{{ t('ضريبة دخل') }}</th><th>{{ t('استقطاعات أخرى') }}</th><th>{{ t('الصافي') }}</th></tr>
                </thead>
                <tbody class="divide-y font-mono">
                    @foreach($preview['lines'] as $l)
                        <tr><td class="p-2">{{ $l['emp_code'] }}</td><td class="font-sans">{{ $l['name'] }}</td>
                            <td>{{ number_format($l['basic'], 3) }}</td><td>{{ number_format($l['allowances'], 3) }}</td>
                            <td>{{ number_format($l['ssc_employee'], 3) }}</td><td>{{ number_format($l['ssc_employer'], 3) }}</td>
                            <td>{{ number_format($l['income_tax'], 3) }}</td><td>{{ number_format($l['other_deductions'], 3) }}</td>
                            <td class="font-black">{{ number_format($l['net'], 3) }}</td></tr>
                    @endforeach
                </tbody>
                @php $d = $preview['totals_display']; @endphp
                <tfoot class="bg-gray-50 font-black font-mono">
                    <tr><td class="p-2" colspan="2">{{ t('الإجمالي (إجمالي الرواتب') }} {{ number_format($d['gross'], 3) }})</td><td></td><td></td>
                        <td>{{ number_format($d['ssc_employee'], 3) }}</td><td>{{ number_format($d['ssc_employer'], 3) }}</td>
                        <td>{{ number_format($d['income_tax'], 3) }}</td><td>{{ number_format($d['other_deductions'], 3) }}</td>
                        <td>{{ number_format($d['net'], 3) }}</td></tr>
                </tfoot>
            </table>
        </div>
        <form method="POST" action="{{ route('erp.hr.run_payroll') }}" onsubmit="return confirm('{{ t('اعتماد مسير :month وترحيل القيد المحاسبي؟', ['month' => $preview['month']]) }}')" class="flex flex-wrap items-center gap-3 text-xs">
            @csrf
            <input type="hidden" name="payroll_date" value="{{ $preview['month'] === date('Y-m') ? date('Y-m-d') : date('Y-m-t', strtotime($preview['month'].'-01')) }}">
            <button class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm">{{ t('اعتماد وترحيل المسير') }}</button>
            <span class="text-gray-500">{{ t('القيد: مدين مصروف الرواتب (الإجمالي + حصة المنشأة) / دائن الرواتب المستحقة + الضمان + الضريبة') }}</span>
        </form>
    @endif

    {{-- 2b. Employee Vouchers relationship & current-month standalone vouchers --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
        <div class="p-3 border-b flex flex-wrap items-center justify-between gap-2 bg-slate-50">
            <div>
                <span class="font-black text-sm text-[#1F2E4A]">{{ t('سندات الموظفين المالية خلال الشهر') }} ({{ $month }})</span>
                <p class="text-[11px] text-gray-500">{{ t('ترحّل سندات الموظفين (سلف، مكافآت، دفعات) قيودها المحاسبية مباشرة عند حفظها ولا تُكرر داخل قيد مسير الرواتب؛ البدلات والاقتطاعات الشهرية الثابتة تُضبط من بطاقة الموظف.') }}</p>
            </div>
            <a href="{{ route('erp.hr.employee_voucher', ['type' => 'payment']) }}" class="px-3 py-1 bg-[#1F2E4A] text-white rounded-lg text-[11px] font-bold">{{ t('+ سند موظف') }}</a>
        </div>
        @if(($monthEmployeeVouchers ?? collect())->isNotEmpty())
            <table class="w-full text-xs text-start">
                <thead class="bg-gray-100 font-bold">
                    <tr>
                        <th class="p-2">{{ t('رقم السند') }}</th>
                        <th class="p-2">{{ t('التاريخ') }}</th>
                        <th class="p-2">{{ t('الموظف') }}</th>
                        <th class="p-2">{{ t('نوع السند') }}</th>
                        <th class="p-2">{{ t('المبلغ بالرئيسية') }}</th>
                        <th class="p-2">{{ t('ملاحظات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @foreach($monthEmployeeVouchers as $mv)
                        <tr>
                            <td class="p-2 font-mono font-bold">{{ $mv->voucher_no }}</td>
                            <td class="p-2 font-mono"><span dir="ltr" class="inline-block">{{ $mv->voucher_date }}</span></td>
                            <td class="p-2 font-bold">{{ $mv->employee_name }}</td>
                            <td class="p-2">{{ $voucherTypeLabels[$mv->voucher_type] ?? $mv->voucher_type }}</td>
                            <td class="p-2 font-mono font-bold">{{ number_format((float) ($mv->amount_base_currency ?? $mv->amount), 3) }}</td>
                            <td class="p-2 text-gray-600">{{ $mv->notes ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- 3. History --}}
    <div id="printablePayrollSummaryArea" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
        <div class="p-3 border-b flex flex-wrap justify-between items-center gap-2">
            <div>
                <div class="font-black text-sm text-[#1F2E4A]">{{ t('سجل المسيرات المرحّلة') }}</div>
                <div class="text-[11px] text-gray-500">{{ app()->getLocale() === 'en' && !empty($tenant->name_en) ? $tenant->name_en : ($tenant->name ?? '') }}</div>
            </div>
            <button type="button" onclick="window.watheeqPrint ? window.watheeqPrint('printablePayrollSummaryArea', 'a4') : window.print()" class="px-3 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg text-xs font-bold no-print">
                {{ t('طباعة ملخص الرواتب (A4)') }}
            </button>
        </div>
        <table class="w-full text-xs text-start">
            <thead class="bg-gray-100 font-bold">
                <tr>
                    <th class="p-2">{{ t('الشهر') }}</th>
                    <th>{{ t('الحالة') }}</th>
                    <th>{{ t('الموظفون') }}</th>
                    <th>{{ t('الإجمالي') }}</th>
                    <th>{{ t('ضمان (موظف+منشأة)') }}</th>
                    <th>{{ t('ضريبة') }}</th>
                    <th>{{ t('الصافي') }}</th>
                    <th>{{ t('القيد') }}</th>
                    <th class="no-print">{{ t('إجراءات') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y font-mono">
                @forelse($runs as $r)
                    @php
                        $isReversedRun = ($r->status ?? '') === 'reversed' || !empty($r->reversed_at);
                        $jeNo = ($journalNumbersById ?? [])[(int) ($r->journal_entry_id ?? 0)] ?? '—';
                        $revJeNo = !empty($r->reversal_journal_entry_id)
                            ? (($journalNumbersById ?? [])[(int) $r->reversal_journal_entry_id] ?? ('#' . $r->reversal_journal_entry_id))
                            : null;
                    @endphp
                    <tr class="{{ $isReversedRun ? 'bg-rose-50/40 text-gray-500' : '' }}">
                        <td class="p-2 font-bold"><span dir="ltr" class="inline-block">{{ $r->month }}</span></td>
                        <td class="font-sans">
                            @if($isReversedRun)
                                <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold">{{ t('معكوس') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">{{ t('مرحّل') }}</span>
                            @endif
                        </td>
                        <td>{{ $r->employees_count }}</td>
                        <td>{{ number_format($r->gross, 3) }}</td>
                        <td>{{ number_format($r->employee_ssc + $r->employer_ssc, 3) }}</td>
                        <td>{{ number_format($r->income_tax, 3) }}</td>
                        <td class="font-black">{{ number_format($r->net, 3) }}</td>
                        <td>
                            <div>{{ $jeNo }}</div>
                            @if($revJeNo)
                                <div class="text-[10px] text-rose-700">{{ t('عكسي:') }} {{ $revJeNo }}</div>
                            @endif
                        </td>
                        <td class="p-1.5 font-sans no-print">
                            <div class="flex flex-wrap items-center gap-2">
                                <a class="underline text-blue-700 font-bold" href="{{ route('erp.hr.payroll', ['run' => $r->id]) }}">{{ t('التفاصيل') }}</a>
                                @unless($isReversedRun)
                                    <form method="POST" action="{{ route('erp.hr.payroll.reverse', $r->id) }}" class="inline-flex items-center gap-1" onsubmit="return confirm('{{ t('هل أنت متأكد من عكس مسير رواتب :month وترحيل قيد عكسي؟', ['month' => $r->month]) }}')">
                                        @csrf
                                        <input type="text" name="reason" required placeholder="{{ t('سبب العكس') }}" class="border rounded px-1.5 py-0.5 text-[11px] w-28">
                                        <button type="submit" class="px-2 py-0.5 bg-rose-600 hover:bg-rose-700 text-white rounded text-[10px] font-bold">{{ t('عكس المسير') }}</button>
                                    </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="p-4 text-center text-gray-400 font-sans">{{ t('لا توجد مسيرات مرحّلة بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($runLines->isNotEmpty())
        <div id="printableRunDetailsArea" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
            <div class="p-3 border-b flex justify-between items-center gap-2">
                <span class="font-black text-sm text-[#1F2E4A]">{{ t('تفاصيل المسير (قسائم الرواتب)') }} @if(!empty($selectedRun)) — <span class="font-mono" dir="ltr">{{ $selectedRun->month }}</span> @endif</span>
                <button type="button" onclick="window.watheeqPrint ? window.watheeqPrint('printableRunDetailsArea', 'a4') : window.print()" class="px-3 py-1 bg-[#1F2E4A] text-white rounded-lg text-xs font-bold no-print">
                    {{ t('طباعة كشف الرواتب (A4)') }}
                </button>
            </div>
            <table class="w-full text-xs text-start">
                <thead class="bg-gray-100 font-bold"><tr><th class="p-2">{{ t('الموظف') }}</th><th>{{ t('الأساسي') }}</th><th>{{ t('البدلات') }}</th><th>{{ t('ضمان') }}</th><th>{{ t('ضريبة') }}</th><th>{{ t('أخرى') }}</th><th>{{ t('الصافي') }} ({{ $currency }})</th></tr></thead>
                <tbody class="divide-y font-mono">
                    @foreach($runLines as $l)
                        <tr><td class="p-2 font-sans">{{ $l->emp_code }} – {{ $l->name }}</td><td>{{ number_format($l->basic, 3) }}</td><td>{{ number_format($l->allowances, 3) }}</td>
                            <td>{{ number_format($l->ssc_employee, 3) }}</td><td>{{ number_format($l->income_tax, 3) }}</td><td>{{ number_format($l->other_deductions, 3) }}</td>
                            <td class="font-black">{{ number_format($l->net, 3) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
