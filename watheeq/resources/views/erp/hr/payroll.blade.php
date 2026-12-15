@extends('layouts.app')

@section('title', 'مسير الرواتب | وثيق ERP')

@section('content')
<div class="space-y-5" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex justify-between items-center">
        <div>
            <h1 class="text-lg font-black text-gray-900">{{ t('مسير الرواتب الشهري') }}</h1>
            <p class="text-xs text-gray-500">{{ t('معاينة بدون ترحيل ← اعتماد (يسجل المسير والقيد المحاسبي دفعة واحدة) ← سجل المسيرات') }}</p>
        </div>
        <a href="{{ route('erp.hr') }}" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 rounded-lg text-xs font-bold">{{ t('رجوع للموارد البشرية') }}</a>
    </div>

    {{-- 1. Rates (entered by the accountant; never hardcoded) --}}
    <form method="POST" action="{{ route('erp.hr.payroll.rates') }}" class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm text-xs space-y-3">
        @csrf
        <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('النسب المعتمدة (من المحاسب القانوني)') }}</h2>
        @unless(\App\Services\Accounting\PayrollService::configured())
            <div class="p-2 bg-amber-50 border border-amber-200 text-amber-800 rounded-lg font-bold">{{ t('لن يعمل المسير قبل إدخال نسبة الضمان للموظف والمنشأة.') }}</div>
        @endunless
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <label>{{ t('نسبة الضمان – الموظف %') }}<input type="number" step="0.001" name="ssc_employee_rate" required value="{{ $settings['ssc_employee_rate'] }}" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('نسبة الضمان – المنشأة %') }}<input type="number" step="0.001" name="ssc_employer_rate" required value="{{ $settings['ssc_employer_rate'] }}" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('سقف الراتب الخاضع للضمان (0 = بلا سقف)') }}<input type="number" step="0.001" name="ssc_ceiling" value="{{ $settings['ssc_ceiling'] }}" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('الإعفاء الشهري لضريبة الدخل') }}<input type="number" step="0.001" name="income_tax_monthly_exemption" value="{{ $settings['income_tax_monthly_exemption'] }}" class="w-full border rounded px-2 py-1 font-mono"></label>
        </div>
        <div class="space-y-2 border rounded-xl p-3 bg-gray-50/70">
            <div class="flex justify-between items-center">
                <span class="font-bold text-[#1F2E4A]">{{ t('شرائح ضريبة الدخل الشهرية') }}</span>
                <button type="button" onclick="addTaxBracketRow()" class="px-2.5 py-1 bg-white border border-gray-300 hover:bg-gray-100 rounded text-[11px] font-bold">{{ t('+ إضافة شريحة') }}</button>
            </div>
            <div id="taxBracketsContainer" class="space-y-1.5"></div>
            <input type="hidden" name="income_tax_brackets" id="incomeTaxBracketsJson" value="{{ json_encode($settings['income_tax_brackets'], JSON_UNESCAPED_UNICODE) }}">
        </div>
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
        <div class="flex justify-between items-center">
            <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('قواعد الرواتب القانونية (سارية المفعول)') }}</h2>
            @if($activeRule)
                <span class="px-2 py-1 rounded bg-emerald-50 text-emerald-800 font-bold">{{ t('السارية عن') }} {{ $month }}: {{ str_replace(' (Pending Sign-off)', '', (string) $activeRule->rule_name) }} {{ t('(موظف') }} {{ rtrim(rtrim(number_format((float)$activeRule->employee_ssc_pct, 3), '0'), '.') }}{{ t('% / منشأة') }} {{ rtrim(rtrim(number_format((float)$activeRule->employer_ssc_pct, 3), '0'), '.') }}%)</span>
            @else
                <span class="px-2 py-1 rounded bg-amber-50 text-amber-800 font-bold">{{ t('لا توجد قاعدة تغطي') }} {{ $month }} {{ t('— سيُستخدم ما هو محفوظ في النسب أعلاه.') }}</span>
            @endif
        </div>
        <form method="POST" action="{{ route('erp.hr.payroll.rules.store') }}" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end">
            @csrf
            <label class="col-span-2">{{ t('اسم القاعدة') }}<input name="rule_name" required maxlength="120" class="w-full border rounded px-2 py-1"></label>
            <label>{{ t('ضمان الموظف %') }}<input type="number" step="0.001" name="employee_ssc_pct" required class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('ضمان المنشأة %') }}<input type="number" step="0.001" name="employer_ssc_pct" required class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('سقف الاشتراك') }}<input type="number" step="0.001" name="ssc_cap" class="w-full border rounded px-2 py-1 font-mono"></label>
            <label>{{ t('سارية من') }}<input type="date" name="effective_from" required class="w-full border rounded px-2 py-1"></label>
            <label>{{ t('سارية حتى') }}<input type="date" name="effective_to" class="w-full border rounded px-2 py-1"></label>
            <button class="bg-[#1F2E4A] text-white rounded px-3 py-1.5 font-bold">{{ t('حفظ القاعدة') }}</button>
        </form>
        <table class="w-full text-right">
            <thead class="bg-gray-100 font-bold"><tr><th class="p-2">{{ t('القاعدة') }}</th><th>{{ t('موظف %') }}</th><th>{{ t('منشأة %') }}</th><th>{{ t('السقف') }}</th><th>{{ t('من') }}</th><th>{{ t('حتى') }}</th></tr></thead>
            <tbody class="divide-y font-mono">
                @forelse($rules as $r)
                    <tr class="{{ $activeRule && $activeRule->id === $r->id ? 'bg-emerald-50' : '' }}">
                        <td class="p-2 font-sans">{{ str_replace(' (Pending Sign-off)', '', (string) $r->rule_name) }}</td>
                        <td>{{ rtrim(rtrim(number_format((float)$r->employee_ssc_pct, 3), '0'), '.') }}</td>
                        <td>{{ rtrim(rtrim(number_format((float)$r->employer_ssc_pct, 3), '0'), '.') }}</td>
                        <td>{{ $r->ssc_cap === null ? t('بلا سقف') : number_format((float)$r->ssc_cap, 3) }}</td>
                        <td>{{ $r->effective_from }}</td>
                        <td>{{ $r->effective_to ?: t('سارية') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-3 text-center text-gray-400 font-sans">{{ t('لم تُسجل قواعد قانونية بعد؛ النسب أعلاه هي المرجع.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form method="GET" action="{{ route('erp.hr.payroll') }}" class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm text-xs flex items-end gap-3">
        <label>{{ t('الشهر') }}<input type="month" name="month" value="{{ $month }}" class="border rounded px-2 py-1 font-mono"></label>
        <button class="px-4 py-1.5 bg-blue-600 text-white font-bold rounded-lg">{{ t('معاينة المسير (بدون ترحيل)') }}</button>
    </form>

    @if($previewError)
        <div class="p-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl text-xs font-bold">{{ $previewError }}</div>
    @endif

    @if($preview)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
            <table class="w-full text-xs text-right">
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
        <form method="POST" action="{{ route('erp.hr.run_payroll') }}" onsubmit="return confirm('{{ t('اعتماد مسير :month وترحيل القيد المحاسبي؟', ['month' => $preview['month']]) }}')" class="flex items-center gap-3 text-xs">
            @csrf
            <input type="hidden" name="payroll_date" value="{{ $preview['month'] === date('Y-m') ? date('Y-m-d') : date('Y-m-t', strtotime($preview['month'].'-01')) }}">
            <button class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm">{{ t('اعتماد وترحيل المسير') }}</button>
            <span class="text-gray-500">{{ t('القيد: مدين مصروف الرواتب (الإجمالي + حصة المنشأة) / دائن الرواتب المستحقة + الضمان + الضريبة') }}</span>
        </form>
    @endif

    {{-- 3. History --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
        <div class="p-3 border-b font-black text-sm">{{ t('سجل المسيرات المرحّلة') }}</div>
        <table class="w-full text-xs text-right">
            <thead class="bg-gray-100 font-bold"><tr><th class="p-2">{{ t('الشهر') }}</th><th>{{ t('الموظفون') }}</th><th>{{ t('الإجمالي') }}</th><th>{{ t('ضمان (موظف+منشأة)') }}</th><th>{{ t('ضريبة') }}</th><th>{{ t('الصافي') }}</th><th>{{ t('القيد') }}</th><th></th></tr></thead>
            <tbody class="divide-y font-mono">
                @forelse($runs as $r)
                    <tr><td class="p-2 font-bold">{{ $r->month }}</td><td>{{ $r->employees_count }}</td><td>{{ number_format($r->gross, 3) }}</td>
                        <td>{{ number_format($r->employee_ssc + $r->employer_ssc, 3) }}</td><td>{{ number_format($r->income_tax, 3) }}</td>
                        <td class="font-black">{{ number_format($r->net, 3) }}</td>
                        <td>{{ \Illuminate\Support\Facades\DB::table('journal_entries')->where('id', $r->journal_entry_id)->value('entry_no') }}</td>
                        <td><a class="underline text-blue-700" href="{{ route('erp.hr.payroll', ['run' => $r->id]) }}">{{ t('التفاصيل') }}</a></td></tr>
                @empty
                    <tr><td colspan="8" class="p-4 text-center text-gray-400 font-sans">{{ t('لا توجد مسيرات مرحّلة بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($runLines->isNotEmpty())
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-x-auto">
            <div class="p-3 border-b font-black text-sm">{{ t('تفاصيل المسير (قسائم الرواتب)') }}</div>
            <table class="w-full text-xs text-right">
                <thead class="bg-gray-100 font-bold"><tr><th class="p-2">{{ t('الموظف') }}</th><th>{{ t('الأساسي') }}</th><th>{{ t('البدلات') }}</th><th>{{ t('ضمان') }}</th><th>{{ t('ضريبة') }}</th><th>{{ t('أخرى') }}</th><th>{{ t('الصافي') }}</th></tr></thead>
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
