@extends('layouts.app')

@section('title', t('سلسلة التوريد: طلب شراء ← منافسة ← عرض ← أمر شراء | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $tenantDisplay = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق ERP'));
    $statusMap = [
        'submitted' => [t('مقدّم للاعتماد'), 'bg-amber-100 text-amber-800'],
        'approved' => [t('معتمد'), 'bg-emerald-100 text-emerald-800'],
        'sourcing' => [t('قيد المنافسة'), 'bg-blue-100 text-blue-800'],
        'awarded' => [t('تمت الترسية'), 'bg-purple-100 text-purple-800'],
        'ordered' => [t('صدر أمر شراء'), 'bg-[#1F2E4A]/10 text-[#1F2E4A]'],
        'open' => [t('مفتوحة'), 'bg-emerald-100 text-emerald-800'],
        'closed' => [t('مغلقة'), 'bg-gray-100 text-gray-700'],
        'partially_received' => [t('استلام جزئي'), 'bg-amber-100 text-amber-800'],
        'received' => [t('مستلم بالكامل'), 'bg-emerald-100 text-emerald-800'],
        'cancelled' => [t('ملغى'), 'bg-rose-100 text-rose-800'],
    ];
    $reqLinesMap = $reqLines ?? collect();
@endphp
<div class="space-y-6 min-w-0 max-w-full" dir="{{ $isEn ? 'ltr' : 'rtl' }}">

    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('المشتريات — سلسلة التوريد') }}</span>
            <h1 class="text-xl font-black text-gray-900 mt-1.5">{{ t('طلب شراء ← منافسة (RFQ) ← عروض الموردين ← الترسية ← أمر شراء') }}</h1>
            <p class="text-xs text-gray-500 font-medium">{{ t('كل خطوة محكومة بحالة سابقة، وكل مستند مرقّم تلقائياً وغير قابل للتخطي.') }}</p>
        </div>
        <a href="{{ route('erp.procurement.matching') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-[#1F2E4A] rounded-xl text-xs font-bold">{{ t('المطابقة الثلاثية') }}</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500 block">{{ t('طلبات بانتظار الاعتماد') }}</span>
            <div class="text-2xl font-black text-[#1F2E4A] font-mono">{{ $stats['awaiting_approval'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500 block">{{ t('منافسات مفتوحة') }}</span>
            <div class="text-2xl font-black text-blue-700 font-mono">{{ $stats['open_rfqs'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500 block">{{ t('عروض بانتظار الترسية') }}</span>
            <div class="text-2xl font-black text-amber-700 font-mono">{{ $stats['awaiting_award'] }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm">
            <span class="text-xs font-bold text-gray-500 block">{{ t('أوامر شراء مفتوحة') }}</span>
            <div class="text-2xl font-black text-emerald-700 font-mono">{{ number_format($stats['open_order_value'], 3) }}</div>
            <div class="text-[11px] text-gray-400">{{ $stats['open_orders'] }} {{ t('أمر ·') }} {{ $currency }}</div>
        </div>
    </div>

    {{-- 1. Requisition --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4 no-print">
        <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('1. طلب شراء جديد') }}</h2>
        <form method="POST" action="{{ route('erp.procurement.requisition.store') }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('عنوان الطلب *') }}</label>
                    <input name="title" required value="{{ old('title') }}" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('مطلوب بحلول') }}</label>
                    <input type="date" name="needed_by" value="{{ old('needed_by') }}" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('ملاحظات') }}</label>
                    <input name="description" value="{{ old('description') }}" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                </div>
            </div>

            <div id="reqLines" class="space-y-2">
                <div class="grid grid-cols-12 gap-2 text-xs req-line">
                    <input name="lines[0][description]" placeholder="{{ t('وصف البند') }}" class="col-span-6 bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    <input name="lines[0][qty]" type="number" step="0.001" min="0.001" value="1" placeholder="{{ t('الكمية') }}" class="col-span-2 bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    <input name="lines[0][unit_price]" type="number" step="0.001" min="0" value="0" placeholder="{{ t('سعر الوحدة') }}" class="col-span-2 bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    <button type="button" onclick="addReqLine()" class="col-span-2 bg-[#1F2E4A] text-white rounded-xl text-[11px] font-bold">{{ t('+ بند') }}</button>
                </div>
            </div>

            <button class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-xl text-xs font-bold">{{ t('رفع الطلب للاعتماد') }}</button>
        </form>
    </div>

    {{-- Requisition queue --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b bg-gray-50 text-xs font-black text-[#1F2E4A]">{{ t('طلبات الشراء') }}</div>
        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-xs text-start">
                <thead class="bg-gray-50 font-bold text-gray-600">
                    <tr>
                        <th class="p-2.5">{{ t('الرقم') }}</th>
                        <th class="p-2.5">{{ t('العنوان') }}</th>
                        <th class="p-2.5">{{ t('مقدم الطلب') }}</th>
                        <th class="p-2.5">{{ t('مطلوب بحلول') }}</th>
                        <th class="p-2.5">{{ t('القيمة التقديرية') }}</th>
                        <th class="p-2.5">{{ t('الحالة') }}</th>
                        <th class="p-2.5 no-print">{{ t('إجراء') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($requisitions as $r)
                        @php
                            [$stText, $stCls] = $statusMap[$r->status] ?? [$r->status, 'bg-gray-100 text-gray-700'];
                            $linesForReq = ($reqLinesMap->get($r->id) ?? collect())->map(fn ($ln) => [
                                'description' => $ln->description,
                                'qty' => number_format((float) $ln->qty, 3),
                                'unit_price' => number_format((float) $ln->unit_price, 3),
                                'line_total' => number_format((float) $ln->line_total, 3),
                            ])->values();
                            $prDoc = [
                                'kind' => t('طلب شراء (Purchase Requisition)'),
                                'doc_no' => $r->req_no,
                                'date' => $r->needed_by ?: substr((string) ($r->created_at ?? date('Y-m-d')), 0, 10),
                                'party' => $r->requested_by_name ?? '—',
                                'ref' => $r->title ?? '—',
                                'status' => $stText,
                                'total' => number_format((float) $r->estimated_total, 3) . ' ' . $currency,
                                'notes' => $r->description ?? '—',
                                'lines' => $linesForReq,
                            ];
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $r->req_no }}</td>
                            <td class="p-2.5 font-bold">{{ $r->title ?? '—' }}</td>
                            <td class="p-2.5">{{ $r->requested_by_name ?? '—' }}</td>
                            <td class="p-2.5 font-mono">{{ $r->needed_by ?? '—' }}</td>
                            <td class="p-2.5 font-mono font-bold">{{ number_format((float) $r->estimated_total, 3) }} {{ $currency }}</td>
                            <td class="p-2.5"><span class="px-2 py-0.5 rounded font-bold text-[10px] {{ $stCls }}">{{ $stText }}</span></td>
                            <td class="p-2.5 no-print">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    @if($r->status === 'submitted')
                                        <form method="POST" action="{{ route('erp.procurement.requisition.approve', $r->id) }}" class="inline">
                                            @csrf
                                            <button class="px-2.5 py-1 bg-[#1F2E4A] text-white rounded-lg font-bold text-[11px]">{{ t('اعتماد') }}</button>
                                        </form>
                                    @endif
                                    <button type="button" data-doc='@json($prDoc)' onclick="openProcurementPrintModal(this)" class="px-2 py-1 bg-slate-100 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded-lg font-bold text-[10px] transition inline-flex items-center gap-1">
                                        <i class="bi bi-printer"></i> A4
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4 text-center text-gray-400">{{ t('لا توجد طلبات شراء بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- 2. RFQ --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
        <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('2. طرح منافسة (RFQ) على طلب معتمد') }}</h2>
        <form method="POST" action="{{ route('erp.procurement.rfq.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs items-end no-print">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('طلب الشراء المعتمد') }}</label>
                <select name="requisition_id" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    <option value="">{{ t('— اختر —') }}</option>
                    @foreach($requisitions->where('status', 'approved') as $r)
                        <option value="{{ $r->id }}">{{ $r->req_no }} — {{ $r->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('آخر موعد للعروض') }}</label>
                <input type="date" name="due_date" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('الموردون المدعوون (Ctrl للاختيار المتعدد)') }}</label>
                <select name="supplier_ids[]" multiple required size="4" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="px-4 py-2 bg-[#1F2E4A] text-white rounded-xl font-bold">{{ t('فتح المنافسة') }}</button>
        </form>

        @if($rfqs->isNotEmpty())
            <div class="overflow-x-auto border border-gray-200 rounded-xl w-full max-w-full">
                <table class="w-full text-xs text-start">
                    <thead class="bg-gray-50 font-bold text-gray-600">
                        <tr>
                            <th class="p-2.5">{{ t('رقم المنافسة') }}</th>
                            <th class="p-2.5">{{ t('رقم طلب الشراء') }}</th>
                            <th class="p-2.5">{{ t('آخر موعد') }}</th>
                            <th class="p-2.5">{{ t('الحالة') }}</th>
                            <th class="p-2.5">{{ t('عدد العروض') }}</th>
                            <th class="p-2.5 no-print">{{ t('طباعة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach($rfqs as $rfq)
                            @php
                                [$rStText, $rStCls] = $statusMap[$rfq->status] ?? [$rfq->status, 'bg-gray-100 text-gray-700'];
                                $linesForRfq = ($reqLinesMap->get($rfq->requisition_id) ?? collect())->map(fn ($ln) => [
                                    'description' => $ln->description,
                                    'qty' => number_format((float) $ln->qty, 3),
                                    'unit_price' => number_format((float) $ln->unit_price, 3),
                                    'line_total' => number_format((float) $ln->line_total, 3),
                                ])->values();
                                $rfqDoc = [
                                    'kind' => t('طلب تسعير ومنافسة (Request for Quotation - RFQ)'),
                                    'doc_no' => $rfq->rfq_no,
                                    'date' => $rfq->due_date ?: date('Y-m-d'),
                                    'party' => t('الموردون المدعوون للمنافسة'),
                                    'ref' => ($rfq->req_no ?? ('#' . $rfq->requisition_id)) . (!empty($rfq->req_title) ? (' — ' . $rfq->req_title) : ''),
                                    'status' => $rStText,
                                    'total' => $quotes->where('rfq_id', $rfq->id)->count() . ' ' . t('عروض'),
                                    'notes' => $rfq->notes ?? '—',
                                    'lines' => $linesForRfq,
                                ];
                            @endphp
                            <tr class="hover:bg-gray-50">
                                <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $rfq->rfq_no }}</td>
                                <td class="p-2.5 font-mono font-semibold">{{ $rfq->req_no ?? ('#' . $rfq->requisition_id) }}</td>
                                <td class="p-2.5 font-mono">{{ $rfq->due_date ?? '—' }}</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 rounded font-bold text-[10px] {{ $rStCls }}">{{ $rStText }}</span></td>
                                <td class="p-2.5 font-mono font-bold">{{ $quotes->where('rfq_id', $rfq->id)->count() }}</td>
                                <td class="p-2.5 no-print">
                                    <button type="button" data-doc='@json($rfqDoc)' onclick="openProcurementPrintModal(this)" class="px-2 py-1 bg-slate-100 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded-lg font-bold text-[10px] transition inline-flex items-center gap-1">
                                        <i class="bi bi-printer"></i> A4
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- 3. Quotes --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
        <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('3. تسجيل عروض الموردين') }}</h2>
        <form method="POST" action="{{ route('erp.procurement.quote.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3 text-xs items-end no-print">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('المنافسة المفتوحة') }}</label>
                <select name="rfq_id" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    <option value="">{{ t('— اختر —') }}</option>
                    @foreach($rfqs->where('status', 'open') as $rfq)
                        <option value="{{ $rfq->id }}">{{ $rfq->rfq_no }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('المورد') }}</label>
                <select name="supplier_id" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    <option value="">{{ t('— اختر —') }}</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('قيمة العرض') }}</label>
                <input name="quoted_total" type="number" step="0.001" min="0" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('مدة التوريد (يوم)') }}</label>
                <input name="lead_days" type="number" min="0" class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
            </div>
            <button class="px-4 py-2 bg-[#1F2E4A] text-white rounded-xl font-bold">{{ t('تسجيل العرض') }}</button>
        </form>

        <div class="overflow-x-auto border border-gray-200 rounded-xl w-full max-w-full">
            <table class="w-full text-xs text-start">
                <thead class="bg-gray-50 font-bold text-gray-600">
                    <tr>
                        <th class="p-2.5">{{ t('المنافسة') }}</th>
                        <th class="p-2.5">{{ t('المورد') }}</th>
                        <th class="p-2.5">{{ t('القيمة') }}</th>
                        <th class="p-2.5">{{ t('المدة (يوم)') }}</th>
                        <th class="p-2.5">{{ t('مرسّى') }}</th>
                        <th class="p-2.5">{{ t('أمر الشراء') }}</th>
                        <th class="p-2.5 no-print">{{ t('إجراء') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($quotes as $q)
                        <tr class="{{ $q->selected ? 'bg-emerald-50' : 'hover:bg-gray-50' }}">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $q->rfq_no ?? ('#' . $q->rfq_id) }}</td>
                            <td class="p-2.5 font-bold">{{ $q->supplier_name ?? '—' }}</td>
                            <td class="p-2.5 font-mono font-bold">{{ number_format((float) $q->quoted_total, 3) }} {{ $currency }}</td>
                            <td class="p-2.5 font-mono">{{ $q->lead_days ?? '—' }}</td>
                            <td class="p-2.5 font-bold {{ $q->selected ? 'text-emerald-700' : 'text-gray-500' }}">{{ $q->selected ? t('نعم') : t('لا') }}</td>
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $q->po_no ?? ($q->purchase_order_id ? ('#' . $q->purchase_order_id) : '—') }}</td>
                            <td class="p-2.5 space-x-1 space-x-reverse no-print">
                                @if(!$q->selected)
                                    <form method="POST" action="{{ route('erp.procurement.quote.award', $q->id) }}" class="inline">
                                        @csrf
                                        <button class="px-3 py-1 bg-amber-600 text-white rounded-lg font-bold">{{ t('ترسية') }}</button>
                                    </form>
                                @elseif(empty($q->purchase_order_id))
                                    <form method="POST" action="{{ route('erp.procurement.quote.po', $q->id) }}" class="inline">
                                        @csrf
                                        <button class="px-3 py-1 bg-emerald-700 text-white rounded-lg font-bold">{{ t('أمر شراء') }}</button>
                                    </form>
                                @else
                                    <span class="text-gray-400">{{ t('مكتمل') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4 text-center text-gray-400">{{ t('لا توجد عروض مسجّلة.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- 4. POs --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b bg-gray-50 text-xs font-black text-[#1F2E4A]">{{ t('4. أوامر الشراء الصادرة') }}</div>
        <div class="overflow-x-auto w-full max-w-full">
            <table class="w-full text-xs text-start">
                <thead class="bg-gray-50 font-bold text-gray-600">
                    <tr>
                        <th class="p-2.5">{{ t('رقم أمر الشراء') }}</th>
                        <th class="p-2.5">{{ t('التاريخ') }}</th>
                        <th class="p-2.5">{{ t('المورد') }}</th>
                        <th class="p-2.5">{{ t('القيمة') }}</th>
                        <th class="p-2.5">{{ t('الحالة') }}</th>
                        <th class="p-2.5">{{ t('طلب الشراء') }}</th>
                        <th class="p-2.5 no-print">{{ t('طباعة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($orders as $po)
                        @php
                            [$poStText, $poStCls] = $statusMap[$po->status] ?? [$po->status, 'bg-gray-100 text-gray-700'];
                            $linesForPo = ($reqLinesMap->get($po->requisition_id) ?? collect())->map(fn ($ln) => [
                                'description' => $ln->description,
                                'qty' => number_format((float) $ln->qty, 3),
                                'unit_price' => number_format((float) $ln->unit_price, 3),
                                'line_total' => number_format((float) $ln->line_total, 3),
                            ])->values();
                            $poDoc = [
                                'kind' => t('أمر شراء معتمد (Purchase Order - PO)'),
                                'doc_no' => $po->po_no,
                                'date' => $po->po_date,
                                'party' => $po->supplier_name ?? '—',
                                'ref' => $po->req_no ?? ($po->requisition_id ? ('#' . $po->requisition_id) : '—'),
                                'status' => $poStText,
                                'total' => number_format((float) $po->total_amount, 3) . ' ' . $currency,
                                'notes' => $po->notes ?? '—',
                                'lines' => $linesForPo,
                            ];
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $po->po_no }}</td>
                            <td class="p-2.5 font-mono">{{ $po->po_date }}</td>
                            <td class="p-2.5 font-bold">{{ $po->supplier_name ?? '—' }}</td>
                            <td class="p-2.5 font-mono font-bold">{{ number_format((float) $po->total_amount, 3) }} {{ $currency }}</td>
                            <td class="p-2.5"><span class="px-2 py-0.5 rounded font-bold text-[10px] {{ $poStCls }}">{{ $poStText }}</span></td>
                            <td class="p-2.5 font-mono font-semibold">{{ $po->req_no ?? ($po->requisition_id ? ('#' . $po->requisition_id) : '—') }}</td>
                            <td class="p-2.5 no-print">
                                <button type="button" data-doc='@json($poDoc)' onclick="openProcurementPrintModal(this)" class="px-2.5 py-1 bg-[#1F2E4A]/10 hover:bg-[#1F2E4A] text-[#1F2E4A] hover:text-white rounded-lg font-bold text-[10px] transition inline-flex items-center gap-1">
                                    <i class="bi bi-printer"></i> {{ t('طباعة PO (A4)') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4 text-center text-gray-400">{{ t('لم يصدر أمر شراء بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: A4 Print for PR / RFQ / PO (QA-082) -->
<div id="procurementPrintModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 my-8" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2.5">
            <h3 id="procPrintTitle" class="text-sm font-black text-[#1F2E4A]"></h3>
            <button type="button" onclick="document.getElementById('procurementPrintModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-700 text-xl font-bold">&times;</button>
        </div>

        <div id="printableProcurementDoc" class="p-4 border border-gray-200 rounded-xl bg-white space-y-4 text-xs">
            <div class="flex justify-between items-start border-b-2 border-[#1F2E4A] pb-3">
                <div>
                    <div class="text-base font-black text-[#1F2E4A]">{{ $tenantDisplay }}</div>
                    <div class="text-[11px] text-gray-500">{{ $tenant->address ?? '' }}</div>
                </div>
                <div class="text-end">
                    <div id="procDocKind" class="text-sm font-black text-[#1F2E4A]"></div>
                    <div id="procDocNo" class="font-mono font-bold text-gray-800"></div>
                    <div id="procDocDate" class="font-mono text-[11px] text-gray-500"></div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 bg-gray-50 p-3 rounded-lg border">
                <div><span class="text-gray-500">{{ t('المورد / مقدم الطلب:') }}</span> <strong id="procDocParty"></strong></div>
                <div><span class="text-gray-500">{{ t('المرجع:') }}</span> <strong id="procDocRef" class="font-mono"></strong></div>
                <div><span class="text-gray-500">{{ t('الحالة:') }}</span> <strong id="procDocStatus"></strong></div>
                <div><span class="text-gray-500">{{ t('الإجمالي:') }}</span> <strong id="procDocTotal" class="font-mono text-[#1F2E4A]"></strong></div>
            </div>

            <div id="procDocLinesWrap" class="hidden border rounded-lg overflow-hidden">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white font-bold">
                        <tr>
                            <th class="py-2 px-3">{{ t('وصف البند') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('الكمية') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('سعر الوحدة') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('الإجمالي') }}</th>
                        </tr>
                    </thead>
                    <tbody id="procDocLinesBody" class="divide-y font-mono"></tbody>
                </table>
            </div>

            <div class="text-[11px] text-gray-700"><span class="font-bold">{{ t('ملاحظات:') }}</span> <span id="procDocNotes"></span></div>

            <div class="grid grid-cols-2 gap-6 pt-6 border-t border-dashed text-center text-[11px] font-bold text-gray-600">
                <div><div class="border-b border-gray-400 h-8 mb-1"></div>{{ t('توقيع قسم المشتريات') }}</div>
                <div><div class="border-b border-gray-400 h-8 mb-1"></div>{{ t('اعتماد الإدارة المالية') }}</div>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-2 border-t">
            <button type="button" onclick="watheeqPrint('printableProcurementDoc', 'a4')" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                <i class="bi bi-printer"></i> {{ t('طباعة المستند (A4)') }}
            </button>
            <button type="button" onclick="document.getElementById('procurementPrintModal').classList.add('hidden')" class="px-4 py-2 border rounded-xl text-xs font-bold">{{ t('إغلاق') }}</button>
        </div>
    </div>
</div>

<script>
    let reqLineIndex = 1;
    function addReqLine() {
        const wrap = document.getElementById('reqLines');
        const row = document.createElement('div');
        row.className = 'grid grid-cols-12 gap-2 text-xs req-line';
        row.innerHTML = `
            <input name="lines[${reqLineIndex}][description]" placeholder="{{ t('وصف البند') }}" class="col-span-6 bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
            <input name="lines[${reqLineIndex}][qty]" type="number" step="0.001" min="0.001" value="1" class="col-span-2 bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
            <input name="lines[${reqLineIndex}][unit_price]" type="number" step="0.001" min="0" value="0" class="col-span-2 bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
            <button type="button" onclick="this.closest('.req-line').remove()" class="col-span-2 bg-gray-200 text-gray-700 rounded-xl text-[11px] font-bold">{{ t('حذف') }}</button>`;
        wrap.appendChild(row);
        reqLineIndex++;
    }

    function escProcHtml(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function openProcurementPrintModal(btn) {
        const d = JSON.parse(btn.getAttribute('data-doc') || '{}');
        document.getElementById('procPrintTitle').textContent = (d.kind || '') + ' — ' + (d.doc_no || '');
        document.getElementById('procDocKind').textContent = d.kind || '';
        document.getElementById('procDocNo').textContent = d.doc_no || '';
        document.getElementById('procDocDate').textContent = d.date || '';
        document.getElementById('procDocParty').textContent = d.party || '—';
        document.getElementById('procDocRef').textContent = d.ref || '—';
        document.getElementById('procDocStatus').textContent = d.status || '—';
        document.getElementById('procDocTotal').textContent = d.total || '—';
        document.getElementById('procDocNotes').textContent = d.notes || '—';

        const wrap = document.getElementById('procDocLinesWrap');
        const body = document.getElementById('procDocLinesBody');
        const lines = Array.isArray(d.lines) ? d.lines : [];
        if (lines.length) {
            wrap.classList.remove('hidden');
            body.innerHTML = lines.map(l =>
                `<tr><td class="py-2 px-3 font-sans font-bold">${escProcHtml(l.description)}</td><td class="py-2 px-3 text-center">${escProcHtml(l.qty)}</td><td class="py-2 px-3 text-center">${escProcHtml(l.unit_price)}</td><td class="py-2 px-3 text-center font-bold">${escProcHtml(l.line_total)}</td></tr>`
            ).join('');
        } else {
            wrap.classList.add('hidden');
            body.innerHTML = '';
        }

        document.getElementById('procurementPrintModal').classList.remove('hidden');
    }
</script>
@endsection
