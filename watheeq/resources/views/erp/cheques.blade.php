@extends('layouts.app')

@section('title', t('حافظة وعمليات الشيكات البنكية | وثيق ERP'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $companyDisplayName = (app()->getLocale() === 'en' && !empty($tenant->name_en))
        ? $tenant->name_en
        : ($tenant->name ?? t('وثيق لإدارة الأعمال'));

    $allChequesCol = collect($cheques ?? []);
    // QA-090: Real bounced/endorsed KPI computed directly from tenant cheques
    $bouncedTotal = isset($bouncedTotal)
        ? (float) $bouncedTotal
        : (float) $allChequesCol
            ->filter(fn ($c) => in_array((string) ($c->status ?? ''), ['bounced', 'endorsed'], true))
            ->sum(fn ($c) => (float) ($c->amount ?? 0));

    // Distinct banks for live filter dropdown
    $availableBanks = $allChequesCol->pluck('bank_name')->filter()->unique()->sort()->values();

    // QA-090: Working GET filter ribbon
    $filterType = trim((string) request()->query('type', ''));
    $filterBank = trim((string) request()->query('bank', ''));
    $filterStatus = trim((string) request()->query('status', ''));
    $filterDueFrom = trim((string) request()->query('due_from', ''));
    $filterDueTo = trim((string) request()->query('due_to', ''));

    $filteredCheques = $allChequesCol->filter(function ($chq) use ($filterType, $filterBank, $filterStatus, $filterDueFrom, $filterDueTo) {
        if ($filterType !== '' && $filterType !== 'all' && (string) ($chq->type ?? '') !== $filterType) {
            return false;
        }
        if ($filterBank !== '' && $filterBank !== 'all' && stripos((string) ($chq->bank_name ?? ''), $filterBank) === false) {
            return false;
        }
        if ($filterStatus !== '' && $filterStatus !== 'all' && (string) ($chq->status ?? '') !== $filterStatus) {
            return false;
        }
        $due = (string) ($chq->due_date ?? '');
        if ($filterDueFrom !== '' && $due !== '' && $due < $filterDueFrom) {
            return false;
        }
        if ($filterDueTo !== '' && $due !== '' && $due > $filterDueTo) {
            return false;
        }
        return true;
    })->values();

    $hasActiveFilter = $filterType !== '' || $filterBank !== '' || $filterStatus !== '' || $filterDueFrom !== '' || $filterDueTo !== '';

    $statusLabelsMap = [
        'under_collection' => t('برسم التحصيل'),
        'deposited' => t('مودع بالبنك'),
        'cleared' => t('محصل / مسدد'),
        'bounced' => t('مرتجع'),
        'endorsed' => t('مجير'),
    ];
@endphp
<div class="space-y-4 font-sans" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Top Action Bar -->
    <div class="bg-white p-3 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-3 no-print">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('البنوك والشيكات') }}</span>
                <span class="text-xs font-black text-gray-800">{{ t('عمليات الشيكات الصادرة والواردة وتواريخ الاستحقاق') }}</span>
            </div>
            <p class="text-[11px] text-slate-600 mt-0.5">{{ t('إدارة ومتابعة الشيكات الواردة، الصادرة، المجيرة، والمرتجعة في البنوك الأردنية') }}</p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="document.getElementById('newChequeModal').classList.remove('hidden')" class="px-3.5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm inline-flex items-center gap-1.5 cursor-pointer">
                <i class="bi bi-plus-lg"></i> {{ t('+ تسجيل شيك جديد') }}
            </button>
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-3.5 py-1.5 border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold transition inline-flex items-center gap-1.5 cursor-pointer">
                <i class="bi bi-printer"></i> {{ t('طباعة الحافظة') }}
            </button>
        </div>
    </div>

    <!-- Working GET Cheque Search & Filter Ribbon (QA-090) -->
    <form method="GET" action="{{ route('erp.cheques') }}" class="bg-[#F8F9FA] p-3 rounded-xl border border-gray-200 shadow-sm space-y-2.5 text-xs no-print">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-2">
            <span class="font-black text-xs text-[#1F2E4A]">{{ t('البحث عن الشيكات والفلترة السريعة:') }}</span>
            <div class="flex items-center gap-2">
                @if($hasActiveFilter)
                    <a href="{{ route('erp.cheques') }}" class="px-3 py-1 bg-white hover:bg-gray-100 text-slate-700 font-bold rounded border border-gray-300 transition">
                        {{ t('إعادة ضبط') }}
                    </a>
                @endif
                <button type="submit" class="px-4 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded shadow-sm transition cursor-pointer">
                    {{ t('تطبيق الفلتر') }}
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
            <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                <label class="w-14 shrink-0 font-bold text-slate-700 text-end" for="chqFilterType">{{ t('النوع:') }}</label>
                <select id="chqFilterType" name="type" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                    <option value="">{{ t('الكل') }}</option>
                    <option value="received" {{ $filterType === 'received' ? 'selected' : '' }}>{{ t('شيك وارد') }}</option>
                    <option value="issued" {{ $filterType === 'issued' ? 'selected' : '' }}>{{ t('شيك صادر') }}</option>
                </select>
            </div>

            <div class="md:col-span-3 flex items-center gap-2 min-w-0">
                <label class="w-14 shrink-0 font-bold text-slate-700 text-end" for="chqFilterBank">{{ t('البنك:') }}</label>
                <select id="chqFilterBank" name="bank" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1">
                    <option value="">{{ t('الكل (جميع البنوك)') }}</option>
                    @foreach($availableBanks as $bankOpt)
                        <option value="{{ $bankOpt }}" {{ $filterBank === $bankOpt ? 'selected' : '' }}>{{ $bankOpt }}</option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2 flex items-center gap-2 min-w-0">
                <label class="w-12 shrink-0 font-bold text-slate-700 text-end" for="chqFilterStatus">{{ t('الحالة:') }}</label>
                <select id="chqFilterStatus" name="status" class="flex-1 min-w-0 bg-white border border-gray-300 rounded px-2 py-1 font-bold">
                    <option value="">{{ t('الكل') }}</option>
                    <option value="under_collection" {{ $filterStatus === 'under_collection' ? 'selected' : '' }}>{{ t('برسم التحصيل') }}</option>
                    <option value="deposited" {{ $filterStatus === 'deposited' ? 'selected' : '' }}>{{ t('مودع بالبنك') }}</option>
                    <option value="cleared" {{ $filterStatus === 'cleared' ? 'selected' : '' }}>{{ t('محصل / مسدد') }}</option>
                    <option value="endorsed" {{ $filterStatus === 'endorsed' ? 'selected' : '' }}>{{ t('مجير') }}</option>
                    <option value="bounced" {{ $filterStatus === 'bounced' ? 'selected' : '' }}>{{ t('مرتجع') }}</option>
                </select>
            </div>

            <div class="md:col-span-4 flex flex-wrap sm:flex-nowrap items-center gap-1.5 min-w-0">
                <label class="w-16 shrink-0 font-bold text-slate-700 text-end" for="chqDueFrom">{{ t('الاستحقاق:') }}</label>
                <input id="chqDueFrom" type="date" name="due_from" value="{{ $filterDueFrom }}" class="flex-1 min-w-0 bg-white border rounded px-1.5 py-1 font-mono text-[11px]">
                <span class="text-slate-600">{{ t('إلى') }}</span>
                <input id="chqDueTo" type="date" name="due_to" value="{{ $filterDueTo }}" class="flex-1 min-w-0 bg-white border rounded px-1.5 py-1 font-mono text-[11px]">
            </div>
        </div>
    </form>

    <!-- Quick Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs no-print">
        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-slate-600 font-bold mb-1">{{ t('شيكات واردة (حقوق المنشأة)') }}</div>
            <div class="text-xl font-black text-emerald-700"><span class="font-mono bidi-ltr">{{ number_format((float) $receivedSum, 3) }}</span> <span class="text-xs font-normal text-slate-600">{{ $currency }}</span></div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ t('مقبوضة من العملاء برسم التحصيل') }}</div>
        </div>

        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-slate-600 font-bold mb-1">{{ t('شيكات صادرة (التزامات للموردين)') }}</div>
            <div class="text-xl font-black text-rose-600"><span class="font-mono bidi-ltr">{{ number_format((float) $issuedSum, 3) }}</span> <span class="text-xs font-normal text-slate-600">{{ $currency }}</span></div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ t('مسحوبة على حسابات الشركة البنكية') }}</div>
        </div>

        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-slate-600 font-bold mb-1">{{ t('شيكات قيد التحصيل الفوري') }}</div>
            <div class="text-xl font-black text-[#1F2E4A]"><span class="font-mono bidi-ltr">{{ number_format((float) $underCollectionSum, 3) }}</span> <span class="text-xs font-normal text-slate-600">{{ $currency }}</span></div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ t('مستحقة الصرف خلال الـ 30 يوماً القادمة') }}</div>
        </div>

        <div class="bg-white p-3.5 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-[11px] text-slate-600 font-bold mb-1">{{ t('شيكات مجيرة أو مرتجعة') }}</div>
            <div class="text-xl font-black text-amber-700"><span class="font-mono bidi-ltr">{{ number_format($bouncedTotal, 3) }}</span> <span class="text-xs font-normal text-slate-600">{{ $currency }}</span></div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ t('تحت المتابعة القانونية والمالية') }}</div>
        </div>
    </div>

    <!-- Cheques Table / Printable A4 Area (QA-031, QA-082) -->
    <div id="printableA4Area" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden text-xs">
        <div class="px-4 pt-4">
            @include('erp.partials.print_report_header', [
                'reportTitle' => t('حافظة وعمليات الشيكات البنكية'),
                'dateFrom' => $filterDueFrom ?: null,
                'dateTo' => $filterDueTo ?: null,
            ])
        </div>

        <div class="p-3 border-b border-gray-200 bg-gray-50/70 flex justify-between items-center">
            <h2 class="text-xs font-black text-gray-800">{{ t('قائمة الشيكات وسجلات الصرف') }}</h2>
            <span class="text-[11px] text-slate-600 font-mono">{{ t('العدد الإجمالي:') }} {{ $filteredCheques->count() }}</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead>
                    <tr class="bg-gray-100 text-slate-700 border-b border-gray-200 font-bold text-[11px]">
                        <th class="py-2.5 px-3">{{ t('رقم الشيك') }}</th>
                        <th class="py-2.5 px-3">{{ t('النوع') }}</th>
                        <th class="py-2.5 px-3">{{ t('البنك والفرع') }}</th>
                        <th class="py-2.5 px-3">{{ t('الساحب') }}</th>
                        <th class="py-2.5 px-3">{{ t('المستفيد') }}</th>
                        <th class="py-2.5 px-3 font-mono text-center">{{ t('تاريخ الاستحقاق') }}</th>
                        <th class="py-2.5 px-3 text-end font-mono">{{ t('قيمة الشيك') }}</th>
                        <th class="py-2.5 px-3 text-center">{{ t('حالة الشيك') }}</th>
                        <th class="py-2.5 px-3 text-center no-print">{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 font-medium">
                    @forelse($filteredCheques as $chq)
                        @php
                            $chqPrintPayload = [
                                'cheque_no' => $chq->cheque_no,
                                'type' => $chq->type,
                                'bank_name' => $chq->bank_name,
                                'branch' => $chq->branch ?? t('الرئيسي'),
                                'drawer_name' => $chq->drawer_name,
                                'beneficiary' => $chq->beneficiary,
                                'due_date' => $chq->due_date,
                                'amount' => (float) ($chq->amount ?? 0),
                                'amount_in_words' => \App\Services\Platform\PrintTemplateService::amountInWords((float) ($chq->amount ?? 0), $currency, app()->getLocale()),
                                'status_label' => $statusLabelsMap[$chq->status ?? ''] ?? ($chq->status ?? ''),
                                'notes' => $chq->notes ?? '',
                            ];
                        @endphp
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="py-2 px-3 font-mono font-bold text-[#1F2E4A]"><span class="bidi-ltr">{{ $chq->cheque_no }}</span></td>
                            <td class="py-2 px-3">
                                @if($chq->type === 'received')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('شيك وارد') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">{{ t('شيك صادر') }}</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-gray-800">
                                {{ $chq->bank_name }} <span class="text-[10px] text-slate-600">({{ $chq->branch ?? t('الرئيسي') }})</span>
                            </td>
                            <td class="py-2 px-3 text-gray-700">{{ $chq->drawer_name }}</td>
                            <td class="py-2 px-3 text-gray-700 font-medium">{{ $chq->beneficiary }}</td>
                            <td class="py-2 px-3 font-mono font-bold text-gray-900 text-center"><span class="bidi-ltr">{{ $chq->due_date }}</span></td>
                            <td class="py-2 px-3 text-end font-mono font-black text-gray-900 bg-gray-50/50">
                                <span class="bidi-ltr">{{ number_format((float) $chq->amount, 3) }} {{ $currency }}</span>
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($chq->status === 'under_collection')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('برسم التحصيل') }}</span>
                                @elseif($chq->status === 'deposited')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800">{{ t('مودع بالبنك') }}</span>
                                @elseif($chq->status === 'cleared')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('محصل / مسدد') }}</span>
                                @elseif($chq->status === 'bounced')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">{{ t('مرتجع') }}</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 text-gray-800">{{ $statusLabelsMap[$chq->status] ?? $chq->status }}</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-center no-print">
                                <div class="flex items-center justify-center gap-1 flex-wrap">
                                    <button type="button" onclick='printSingleChequeVoucher(@json($chqPrintPayload))' class="px-2 py-0.5 bg-slate-100 hover:bg-[#1F2E4A] hover:text-white text-[#1F2E4A] rounded text-[11px] font-bold border border-slate-200 transition inline-flex items-center gap-1 cursor-pointer" title="{{ t('طباعة سند الشيك') }}">
                                        <i class="bi bi-printer"></i>
                                    </button>
                                    @php
                                        $labels = ['deposited' => [t('إيداع بالبنك'), 'blue'], 'cleared' => [$chq->type === 'issued' ? t('تم الصرف') : t('تم التحصيل'), 'emerald'], 'bounced' => [t('مرتجع'), 'rose'], 'under_collection' => [t('إعادة تقديم'), 'amber']];
                                    @endphp
                                    @foreach(\App\Services\Accounting\ChequeService::allowedFrom($chq->status, $chq->type) as $next)
                                        <form method="POST" action="{{ route('erp.cheques.transition', $chq->id) }}" onsubmit="return confirm('{{ t('تأكيد: :action للشيك رقم :no؟ سيتم ترحيل القيد المحاسبي المناسب.', ['action' => $labels[$next][0], 'no' => $chq->cheque_no]) }}')">
                                            @csrf
                                            <input type="hidden" name="new_status" value="{{ $next }}">
                                            <input type="hidden" name="action_date" value="{{ date('Y-m-d') }}">
                                            <button type="submit" class="px-1.5 py-0.5 bg-{{ $labels[$next][1] }}-50 hover:bg-{{ $labels[$next][1] }}-100 text-{{ $labels[$next][1] }}-700 rounded text-[11px] font-bold border border-{{ $labels[$next][1] }}-200 cursor-pointer">{{ $labels[$next][0] }}</button>
                                        </form>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-8 text-slate-500">
                                {{ $hasActiveFilter ? t('لا توجد شيكات مطابقة لمعايير الفلترة المحددة.') : t('لا توجد شيكات مسجلة حالياً في الحافظة. اضغط على "+ تسجيل شيك جديد" للإضافة.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($filteredCheques->isNotEmpty())
                    <tfoot class="bg-gray-100 font-black border-t-2 text-gray-900">
                        <tr>
                            <td colspan="6" class="py-2.5 px-3 text-end">{{ t('الإجمالي:') }}</td>
                            <td class="py-2.5 px-3 text-end font-mono"><span class="bidi-ltr">{{ number_format((float) $filteredCheques->sum(fn ($c) => (float) ($c->amount ?? 0)), 3) }} {{ $currency }}</span></td>
                            <td class="py-2.5 px-3 text-center" colspan="2"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- Hidden Dedicated Single-Cheque Voucher Print Area (QA-082) -->
    <div id="printableSingleChequeArea" class="hidden bg-white p-6 space-y-4 text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-start pb-3 border-b-2 border-[#1F2E4A]">
            <div>
                <h3 class="text-lg font-black text-[#1F2E4A]">{{ $companyDisplayName }}</h3>
                @if(!empty($tenant->tax_number))
                    <div class="text-[11px] text-slate-600">{{ t('الرقم الضريبي:') }} <span class="font-mono font-bold bidi-ltr">{{ $tenant->tax_number }}</span></div>
                @endif
                @if(!empty($tenant->address))
                    <div class="text-[10px] text-slate-600">{{ $tenant->address }}</div>
                @endif
            </div>
            <div class="text-end">
                <span id="scTypeBadge" class="inline-block px-3 py-1 rounded bg-[#1F2E4A] text-white font-bold text-xs"></span>
                <div class="font-mono font-black text-sm mt-1">#<span id="scChequeNo" class="bidi-ltr"></span></div>
                <div class="text-[10px] text-slate-600">{{ t('تاريخ الطباعة:') }} <span class="font-mono bidi-ltr">{{ date('Y-m-d H:i') }}</span></div>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 bg-gray-50 p-3.5 rounded-xl border border-gray-200">
            <div>
                <span class="text-[10px] text-slate-600 block">{{ t('اسم البنك والفرع:') }}</span>
                <strong id="scBank" class="text-gray-900"></strong>
            </div>
            <div>
                <span class="text-[10px] text-slate-600 block">{{ t('تاريخ الاستحقاق:') }}</span>
                <strong id="scDueDate" class="font-mono text-gray-900 bidi-ltr"></strong>
            </div>
            <div>
                <span class="text-[10px] text-slate-600 block">{{ t('الساحب:') }}</span>
                <strong id="scDrawer" class="text-gray-900"></strong>
            </div>
            <div>
                <span class="text-[10px] text-slate-600 block">{{ t('المستفيد:') }}</span>
                <strong id="scBeneficiary" class="text-gray-900"></strong>
            </div>
        </div>

        <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-300 space-y-1 print-totals print-avoid-break">
            <div class="flex justify-between items-center">
                <span class="font-bold text-slate-700">{{ t('قيمة الشيك:') }}</span>
                <span id="scAmount" class="font-mono font-black text-base text-[#1F2E4A] bidi-ltr"></span>
            </div>
            <div id="scAmountWords" class="text-[11px] font-bold text-slate-700 border-t border-slate-200 pt-1"></div>
            <div class="flex justify-between items-center pt-1 text-[11px]">
                <span class="text-slate-600">{{ t('حالة الشيك:') }}</span>
                <strong id="scStatus" class="text-gray-900"></strong>
            </div>
        </div>

        <div id="scNotesWrap" class="hidden p-3 bg-gray-50 rounded border border-gray-200">
            <span class="text-[10px] text-slate-600 font-bold block mb-0.5">{{ t('ملاحظات:') }}</span>
            <p id="scNotes" class="text-gray-800"></p>
        </div>

        <div class="grid grid-cols-2 gap-8 pt-6 border-t text-center text-slate-600 font-bold print-signatures print-avoid-break">
            <div>
                <div class="mb-6">{{ t('توقيع أمين الصندوق / المحاسب') }}</div>
                <div class="border-t border-dashed border-gray-400"></div>
            </div>
            <div>
                <div class="mb-6">{{ t('توقيع المستلم / المفوض') }}</div>
                <div class="border-t border-dashed border-gray-400"></div>
            </div>
        </div>
    </div>

</div>

<!-- Modal: New Cheque Entry -->
<div id="newChequeModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-5 space-y-4 shadow-2xl" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2">
            <h4 class="font-bold text-sm text-[#1F2E4A]">{{ t('تسجيل شيك بنكي جديد في الحافظة') }}</h4>
            <button type="button" onclick="document.getElementById('newChequeModal').classList.add('hidden')" class="text-slate-500 hover:text-slate-800 font-bold text-sm cursor-pointer">✕</button>
        </div>

        <form method="POST" action="{{ route('erp.cheques.store') }}" class="space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('نوع الشيك:') }}</label>
                    <select name="type" class="w-full bg-white border rounded px-2 py-1 font-bold">
                        <option value="received">{{ t('شيك وارد (مقبوض من عميل)') }}</option>
                        <option value="issued">{{ t('شيك صادر (مدفوع لمورد)') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('رقم الشيك:') }}</label>
                    <input type="text" name="cheque_no" required placeholder="{{ t('مثال: 0092812') }}" class="w-full bg-white border rounded px-2 py-1 font-mono">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('اسم البنك:') }}</label>
                    <input type="text" name="bank_name" required placeholder="{{ t('البنك العربي') }}" class="w-full bg-white border rounded px-2 py-1">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('الفرع:') }}</label>
                    <input type="text" name="branch" placeholder="{{ t('الشميساني') }}" class="w-full bg-white border rounded px-2 py-1">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('الساحب:') }}</label>
                    <input type="text" name="drawer_name" required placeholder="{{ t('اسم محرر الشيك') }}" class="w-full bg-white border rounded px-2 py-1">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('المستفيد:') }}</label>
                    <input type="text" name="beneficiary" required value="{{ $tenant->name ?? '' }}" class="w-full bg-white border rounded px-2 py-1">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('قيمة الشيك:') }}</label>
                    <input type="number" step="0.001" min="0.001" name="amount" required placeholder="1000.000" class="w-full bg-white border rounded px-2 py-1 font-mono font-bold text-end">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">{{ t('تاريخ الاستحقاق:') }}</label>
                    <input type="date" name="due_date" value="{{ date('Y-m-d') }}" required class="w-full bg-white border rounded px-2 py-1 font-mono">
                </div>
            </div>

            <div class="border-t pt-3 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('newChequeModal').classList.add('hidden')" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold rounded-lg text-xs cursor-pointer">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-lg text-xs shadow-sm cursor-pointer">{{ t('حفظ الشيك') }}</button>
            </div>
        </form>
    </div>
</div>

<script>
    function printSingleChequeVoucher(chq) {
        const typeBadge = document.getElementById('scTypeBadge');
        if (typeBadge) {
            typeBadge.textContent = chq.type === 'received'
                ? @json(t('سند شيك وارد (برسم التحصيل)'))
                : @json(t('سند شيك صادر'));
        }
        document.getElementById('scChequeNo').textContent = chq.cheque_no || '';
        document.getElementById('scBank').textContent = (chq.bank_name || '') + (chq.branch ? (' — ' + chq.branch) : '');
        document.getElementById('scDueDate').textContent = chq.due_date || '';
        document.getElementById('scDrawer').textContent = chq.drawer_name || '';
        document.getElementById('scBeneficiary').textContent = chq.beneficiary || '';
        document.getElementById('scAmount').textContent = parseFloat(chq.amount || 0).toFixed(3) + ' ' + @json($currency);
        document.getElementById('scAmountWords').textContent = chq.amount_in_words || '';
        document.getElementById('scStatus').textContent = chq.status_label || '';

        const notesWrap = document.getElementById('scNotesWrap');
        const notesEl = document.getElementById('scNotes');
        if (notesWrap && notesEl) {
            if (chq.notes) {
                notesEl.textContent = chq.notes;
                notesWrap.classList.remove('hidden');
            } else {
                notesWrap.classList.add('hidden');
            }
        }

        watheeqPrint('printableSingleChequeArea', 'a4');
    }
</script>
@endsection
