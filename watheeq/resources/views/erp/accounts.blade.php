@extends('layouts.app')

@section('title', 'شجرة الحسابات وسندات القيد المحاسبية | وثيق ERP')

@section('content')
<div class="space-y-6">
    <!-- Top Action Bar -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 rounded-xl border border-gray-200 shadow-sm no-print">
        <div>
            <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('دليل شجرة الحسابات وسندات القيد (General Ledger & Journal Entries)') }}</h2>
            <p class="text-xs text-gray-500">{{ t('نظام القيد المزدوج، مراكز التكلفة، وأرصدة الحسابات المالية المعتمدة') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <button onclick="document.getElementById('newJournalModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5">
                <i class="bi bi-journal-plus"></i> {{ t('تحرير سند قيد يدوي') }}
            </button>
            <button onclick="document.getElementById('newAccountModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#243b2a] text-white text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5">
                <i class="bi bi-plus-lg"></i> {{ t('إضافة حساب فرعي') }}
            </button>
        </div>
    </div>

    <!-- Ledger Overview Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-2 no-print">
        <button type="button" onclick="switchAccountView('chart')" id="btnTabChart" class="px-4 py-1.5 text-xs font-bold rounded-lg bg-[#1F2E4A] text-white transition">
            {{ t('دليل شجرة الحسابات (COA)') }}
        </button>
        <button type="button" onclick="switchAccountView('journal')" id="btnTabJournal" class="px-4 py-1.5 text-xs font-bold rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition flex items-center gap-1">
            {{ t('سندات القيد المحاسبية اليومية (Journal Entries)') }}
            <span class="px-1.5 py-0.2 bg-[#1F2E4A] text-white rounded-full text-[10px]">{{ $journalEntries->total() ?? 0 }}</span>
        </button>
    </div>

    <!-- Section 1: Chart of Accounts View -->
    <div id="chartView" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-3 px-4">{{ t('رقم / كود الحساب') }}</th>
                        <th class="py-3 px-4">{{ t('اسم الحساب في الدليل') }}</th>
                        <th class="py-3 px-4">{{ t('التبويب المحاسبي') }}</th>
                        <th class="py-3 px-4">{{ t('طبيعة الحساب') }}</th>
                        <th class="py-3 px-4">{{ t('العملة') }}</th>
                        <th class="py-3 px-4 text-left">{{ t('الرصيد المالي الحالي') }}</th>
                        <th class="py-3 px-4 text-center no-print">{{ t('الإجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @foreach($accounts as $acc)
                    @php
                        $isDebitNature = in_array($acc->type, ['asset', 'expense']);
                    @endphp
                    <tr class="hover:bg-gray-50 transition">
                        <td class="py-3.5 px-4 font-mono font-bold text-[#1F2E4A]">{{ $acc->code }}</td>
                        <td class="py-3.5 px-4 font-bold text-gray-800 flex items-center gap-2">
                            <i class="bi bi-folder2 text-slate-400"></i> {{ $acc->name }}
                        </td>
                        <td class="py-3.5 px-4">
                            @if($acc->type === 'asset')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('أصول (موجودات)') }}</span>
                            @elseif($acc->type === 'liability')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-800">{{ t('خصوم (التزامات)') }}</span>
                            @elseif($acc->type === 'equity')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800">{{ t('حقوق ملكية ورأس مال') }}</span>
                            @elseif($acc->type === 'revenue')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800">{{ t('إيرادات ومبيعات') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('مصاريف ونفقات') }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 font-bold {{ $isDebitNature ? 'text-emerald-700' : 'text-red-700' }}">
                            {{ $isDebitNature ? t('مدين (Debit)') : t('دائن (Credit)') }}
                        </td>
                        <td class="py-3.5 px-4 font-mono text-gray-500">{{ $acc->currency }}</td>
                        <td class="py-3.5 px-4 text-left font-mono font-black text-sm text-gray-900">
                            {{ number_format($acc->balance, 3) }} {{ $acc->currency }}
                        </td>
                        <td class="py-3.5 px-4 text-center no-print">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button" onclick="openEditAccountModal({{ $acc->id }}, @js($acc->code), @js($acc->name), @js($acc->type))" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-[#1F2E4A] rounded font-bold text-[11px] transition">{{ t('تعديل') }}</button>
                                <form method="POST" action="{{ route('erp.accounts.delete', $acc->id) }}" class="inline m-0" onsubmit="return confirm(@js(t('هل أنت متأكد من حذف هذا الحساب؟')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded font-bold text-[11px] transition">{{ t('حذف') }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Section 2: Journal Entries View (سندات القيد) -->
    <div id="journalView" class="hidden bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#1F2E4A] text-white font-bold">
                    <tr>
                        <th class="py-3 px-4">{{ t('رقم القيد') }}</th>
                        <th class="py-3 px-4">{{ t('التاريخ') }}</th>
                        <th class="py-3 px-4">{{ t('البيان والشرح العام للقيد') }}</th>
                        <th class="py-3 px-4 text-center">{{ t('إجمالي المدين') }}</th>
                        <th class="py-3 px-4 text-center">{{ t('إجمالي الدائن') }}</th>
                        <th class="py-3 px-4 text-center">{{ t('حالة التوازن') }}</th>
                        <th class="py-3 px-4 text-center no-print">{{ t('الإجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @forelse($journalEntries ?? [] as $jv)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="py-3.5 px-4 font-mono font-bold text-[#1F2E4A]">{{ $jv->entry_no }}</td>
                        <td class="py-3.5 px-4 text-gray-500">{{ $jv->date }}</td>
                        <td class="py-3.5 px-4 font-bold text-gray-800 max-w-sm">{{ $jv->narration }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-[#1F2E4A]">{{ number_format($jv->total_debit, 3) }}</td>
                        <td class="py-3.5 px-4 text-center font-mono font-bold text-[#1F2E4A]">{{ number_format($jv->total_credit, 3) }}</td>
                        <td class="py-3.5 px-4 text-center">
                            @if(abs($jv->total_debit - $jv->total_credit) < 0.001)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('✓ قيد متوازن') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-800">{{ t('غير متوازن') }}</span>
                            @endif
                        </td>
                        <td class="py-3.5 px-4 text-center no-print">
                            <div class="inline-flex items-center gap-1">
                                <button type="button" onclick='openJournalEntryModal("journal", {{ (int) $jv->id }}, @json($jv->entry_no))' class="px-2.5 py-1 bg-gray-100 hover:bg-[#1F2E4A] hover:text-white rounded text-[11px] font-bold transition">
                                     {{ t('تفاصيل القيد') }}
                                </button>
                                @if(empty($jv->reversed_at) && empty($jv->reversal_of_id) && ($jv->status ?? '') !== 'reversed' && in_array($jv->source_type ?? '', ['', 'manual'], true))
                                    <form method="POST" action="{{ route('erp.journals.reverse', $jv->id) }}" class="inline m-0" onsubmit="const r = prompt(@js(t('أدخل سبب عكس القيد المحاسبي (5 أحرف على الأقل):'))); if (!r || r.trim().length < 5) return false; this.querySelector('input[name=reason]').value = r.trim(); return true;">
                                        @csrf
                                        <input type="hidden" name="reason" value="">
                                        <button type="submit" class="px-2 py-1 bg-rose-50 hover:bg-rose-700 text-rose-700 hover:text-white border border-rose-200 rounded text-[11px] font-bold transition">
                                            {{ t('عكس') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-6 text-center text-gray-400">{{ t('لا توجد قيود يومية مسجلة') }}</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100 no-print">{{ $journalEntries->links() }}</div>
    </div>
</div>

<!-- Modal 1: New Account Form -->
<div id="newAccountModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-3 border-b">
            <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('إضافة حساب مالي جديد في الدليل') }}</h3>
            <button onclick="document.getElementById('newAccountModal').classList.add('hidden')" class="text-gray-400 font-bold text-xl">&times;</button>
        </div>

        <form action="{{ route('erp.accounts.store') }}" method="POST" class="space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('رمز / كود الحساب') }}</label>
                    <input type="text" name="code" required placeholder="{{ t('مثال: 505') }}" class="w-full p-2.5 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-semibold mb-1">{{ t('التبويب المحاسبي الرئيسي') }}</label>
                    <select name="type" class="w-full p-2.5 border rounded-lg bg-gray-50">
                        <option value="asset">{{ t('أصول وموجودات (1)') }}</option>
                        <option value="liability">{{ t('خصوم والتزامات (2)') }}</option>
                        <option value="equity">{{ t('حقوق ملكية ورأس مال (3)') }}</option>
                        <option value="revenue">{{ t('إيرادات ومبيعات (4)') }}</option>
                        <option value="expense">{{ t('مصاريف وتكاليف (5)') }}</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold mb-1">{{ t('اسم الحساب الكامل') }}</label>
                <input type="text" name="name" required placeholder="{{ t('مثال: مصاريف الدعاية والإعلان، بنك الإسكان...') }}" class="w-full text-xs p-2.5 border rounded-lg bg-gray-50">
            </div>

            {{-- QA-087: New accounts start at 0.000; opening balances must be posted via a balanced Journal Entry --}}
            <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-700 leading-relaxed">
                <i class="bi bi-info-circle me-1 text-[#1F2E4A]"></i>
                {{ t('يبدأ الحساب الجديد برصيد صفري (0.000) حفاظاً على توازن القيد المزدوج؛ لإدخال رصيد افتتاحي استخدم') }}
                <a href="{{ route('erp.journals.editor') }}" class="font-bold text-[#1F2E4A] underline">{{ t('سند القيد الافتتاحي') }}</a>.
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t">
                <button type="button" onclick="document.getElementById('newAccountModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('حفظ في الدليل المحاسبي') }}</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Create Double-Entry Balanced Journal Entry (سند قيد مزدوج) -->
<div id="newJournalModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-4xl w-full p-6 shadow-2xl space-y-4 my-8">
        <div class="flex justify-between items-center pb-3 border-b">
            <div>
                <h3 class="text-base font-bold text-[#1F2E4A]">{{ t('تحرير سند قيد محاسبي مزدوج (Journal Entry)') }}</h3>
                <p class="text-[11px] text-gray-400">{{ t('يشترط تساوي إجمالي الطرف المدين (Debit) مع الطرف الدائن (Credit) لترحيل القيد') }}</p>
            </div>
            <button onclick="document.getElementById('newJournalModal').classList.add('hidden')" class="text-gray-400 font-bold text-xl">&times;</button>
        </div>

        <form action="{{ route('erp.journals.store') }}" method="POST" id="journalEntryForm" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div>
                    <label class="block font-semibold mb-1">{{ t('تاريخ القيد') }}</label>
                    <input type="date" name="date" value="{{ date('Y-m-d') }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-semibold mb-1">{{ t('البيان والشرح العام للقيد المحاسبي') }}</label>
                    <input type="text" name="narration" required placeholder="{{ t('مثال: تسوية مصاريف الشهر، قيد تسوية مخصص...') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                </div>
            </div>

            <!-- Dynamic Lines Table -->
            <div class="border rounded-xl p-3 bg-gray-50/50 space-y-3">
                <div class="flex justify-between items-center">
                    <h4 class="text-xs font-bold text-[#1F2E4A]">{{ t('أطراف القيد المحاسبي') }}</h4>
                    <button type="button" onclick="addJournalLine()" class="text-xs text-[#1F2E4A] font-bold hover:underline">
                        {{ t('+ إضافة سطر محاسبي جديد') }}
                    </button>
                </div>

                <div id="journalLinesContainer" class="space-y-2"></div>

                <!-- Totals & Balance Verification Strip -->
                <div class="flex flex-col sm:flex-row justify-between items-center bg-white p-3 rounded-lg border text-xs gap-3">
                    <div id="journalBalanceStatus" class="font-bold flex items-center gap-1.5 text-emerald-700">
                        <span>✓</span> {{ t('القيد متوازن ومطابق لمعايير المحاسبة') }}
                    </div>
                    <div class="flex gap-4 font-mono font-bold">
                        <div>{{ t('إجمالي المدين:') }} <span id="jvTotalDebitDisplay" class="text-[#1F2E4A]">0.000</span></div>
                        <div>{{ t('إجمالي الدائن:') }} <span id="jvTotalCreditDisplay" class="text-[#1F2E4A]">0.000</span></div>
                        <div>{{ t('الفرق:') }} <span id="jvDiffDisplay" class="text-gray-900">0.000</span></div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t">
                <button type="button" onclick="document.getElementById('newJournalModal').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-gray-500 bg-gray-100 rounded-lg">{{ t('إلغاء') }}</button>
                <button type="submit" id="btnSubmitJournal" class="px-6 py-2 text-xs font-bold text-white bg-[#1F2E4A] rounded-lg shadow">{{ t('ترحيل واعتماد سند القيد') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    const availableAccounts = @json($accounts);
    let jvLineIndex = 0;

    function switchAccountView(view) {
        if (view === 'chart') {
            document.getElementById('chartView').classList.remove('hidden');
            document.getElementById('journalView').classList.add('hidden');
            document.getElementById('btnTabChart').className = 'px-4 py-1.5 text-xs font-bold rounded-lg bg-[#1F2E4A] text-white transition';
            document.getElementById('btnTabJournal').className = 'px-4 py-1.5 text-xs font-bold rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition flex items-center gap-1';
        } else {
            document.getElementById('chartView').classList.add('hidden');
            document.getElementById('journalView').classList.remove('hidden');
            document.getElementById('btnTabChart').className = 'px-4 py-1.5 text-xs font-bold rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition';
            document.getElementById('btnTabJournal').className = 'px-4 py-1.5 text-xs font-bold rounded-lg bg-[#1F2E4A] text-white transition flex items-center gap-1';
        }
    }

    function escAccHtml(v) {
        return String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function addJournalLine(defaultDebit = 0, defaultCredit = 0) {
        const container = document.getElementById('journalLinesContainer');
        const div = document.createElement('div');
        div.className = 'grid grid-cols-12 gap-2 items-center bg-white p-2 rounded-lg border text-xs';
        div.id = `jvLine_${jvLineIndex}`;

        let options = '';
        availableAccounts.forEach(a => {
            options += `<option value="${Number(a.id) || 0}">[${escAccHtml(a.code)}] ${escAccHtml(a.name)} (${escAccHtml(a.type)})</option>`;
        });

        div.innerHTML = `
            <div class="col-span-5">
                <select name="lines[${jvLineIndex}][account_id]" class="w-full p-1.5 border rounded">
                    ${options}
                </select>
            </div>
            <div class="col-span-2">
                <input type="number" step="0.001" value="${defaultDebit}" name="lines[${jvLineIndex}][debit]" id="jvDebit_${jvLineIndex}" oninput="calcJournalTotals()" placeholder="${escAccHtml(@json(t('مدين')))}" class="w-full p-1.5 border rounded text-center font-mono">
            </div>
            <div class="col-span-2">
                <input type="number" step="0.001" value="${defaultCredit}" name="lines[${jvLineIndex}][credit]" id="jvCredit_${jvLineIndex}" oninput="calcJournalTotals()" placeholder="${escAccHtml(@json(t('دائن')))}" class="w-full p-1.5 border rounded text-center font-mono">
            </div>
            <div class="col-span-2">
                <input type="text" name="lines[${jvLineIndex}][description]" placeholder="${escAccHtml(@json(t('شرح السطر...')))}" class="w-full p-1.5 border rounded">
            </div>
            <div class="col-span-1 text-center">
                <button type="button" onclick="removeJournalLine(${jvLineIndex})" class="text-red-500 font-bold hover:text-red-700">&times;</button>
            </div>
        `;

        container.appendChild(div);
        jvLineIndex++;
        calcJournalTotals();
    }

    function removeJournalLine(idx) {
        const line = document.getElementById(`jvLine_${idx}`);
        if (line) {
            line.remove();
            calcJournalTotals();
        }
    }

    function calcJournalTotals() {
        let totalDebit = 0;
        let totalCredit = 0;

        for (let i = 0; i < jvLineIndex; i++) {
            const deb = document.getElementById(`jvDebit_${i}`);
            const cred = document.getElementById(`jvCredit_${i}`);
            if (deb && cred) {
                totalDebit += parseFloat(deb.value) || 0;
                totalCredit += parseFloat(cred.value) || 0;
            }
        }

        const diff = Math.abs(totalDebit - totalCredit);
        document.getElementById('jvTotalDebitDisplay').innerText = totalDebit.toFixed(3);
        document.getElementById('jvTotalCreditDisplay').innerText = totalCredit.toFixed(3);
        document.getElementById('jvDiffDisplay').innerText = diff.toFixed(3);

        const status = document.getElementById('journalBalanceStatus');
        const submitBtn = document.getElementById('btnSubmitJournal');

        if (diff < 0.001 && (totalDebit > 0 || totalCredit > 0)) {
            status.innerHTML = @json(t('<span>✓</span> القيد متوازن ومطابق لمعايير المحاسبة'));
            status.className = 'font-bold flex items-center gap-1.5 text-emerald-700';
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-40');
        } else {
            status.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> ' + escAccHtml(@json(t('القيد غير متوازن: يجب أن يتساوى المدين مع الدائن')));
            status.className = 'font-bold flex items-center gap-1.5 text-red-600';
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-40');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        addJournalLine(100, 0);
        addJournalLine(0, 100);
    });

    function openEditAccountModal(id, code, name, type) {
        const form = document.getElementById('editAccountForm');
        form.action = '/accounts/' + id;
        document.getElementById('editAccCode').value = code;
        document.getElementById('editAccName').value = name;
        document.getElementById('editAccType').value = type;
        document.getElementById('editAccountModal').classList.remove('hidden');
    }
</script>

<!-- Modal: Edit Account -->
<div id="editAccountModal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
        <div class="flex justify-between items-center border-b pb-3">
            <h3 class="font-bold text-gray-800">{{ t('تعديل بيانات الحساب') }}</h3>
            <button type="button" onclick="document.getElementById('editAccountModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-xl font-bold">&times;</button>
        </div>
        <form id="editAccountForm" method="POST" action="" class="space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('رقم / كود الحساب') }}</label>
                <input type="text" name="code" id="editAccCode" required class="w-full border rounded-lg p-2 font-mono font-bold">
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('اسم الحساب') }}</label>
                <input type="text" name="name" id="editAccName" required class="w-full border rounded-lg p-2 font-bold">
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('التبويب المحاسبي') }}</label>
                <select name="type" id="editAccType" class="w-full border rounded-lg p-2 font-bold">
                    <option value="asset">{{ t('أصول (موجودات)') }}</option>
                    <option value="liability">{{ t('خصوم (التزامات)') }}</option>
                    <option value="equity">{{ t('حقوق ملكية ورأس مال') }}</option>
                    <option value="revenue">{{ t('إيرادات ومبيعات') }}</option>
                    <option value="expense">{{ t('مصاريف ونفقات') }}</option>
                </select>
            </div>
            <div class="pt-3 border-t flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('editAccountModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold">{{ t('حفظ التعديلات') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection


