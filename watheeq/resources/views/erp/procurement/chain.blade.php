@extends('layouts.app')

@section('title', 'سلسلة التوريد: طلب شراء ← منافسة ← عرض ← أمر شراء | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('المشتريات — سلسلة التوريد') }}</span>
            <h1 class="text-xl font-black text-gray-900 mt-1.5">{{ t('طلب شراء ← منافسة (RFQ) ← عروض الموردين ← الترسية ← أمر شراء') }}</h1>
            <p class="text-xs text-gray-500 font-medium">{{ t('كل خطوة محكومة بحالة سابقة، وكل مستند مرقّم تلقائياً وغير قابل للتخطي.') }}</p>
        </div>
        <a href="{{ route('erp.procurement.matching') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-[#1F2E4A] rounded-xl text-xs font-bold">{{ t('المطابقة الثلاثية') }}</a>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-xs font-bold">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-xs font-bold">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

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
            <div class="text-[11px] text-gray-400">{{ $stats['open_orders'] }} {{ t('أمر ·') }} {{ $tenant->currency ?? 'JOD' }}</div>
        </div>
    </div>

    {{-- 1. Requisition --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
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
        <table class="w-full text-xs text-right">
            <thead class="bg-gray-50 font-bold text-gray-600">
                <tr>
                    <th class="p-2.5">{{ t('الرقم') }}</th><th>{{ t('العنوان') }}</th><th>{{ t('مقدم الطلب') }}</th><th>{{ t('مطلوب بحلول') }}</th>
                    <th>{{ t('القيمة التقديرية') }}</th><th>{{ t('الحالة') }}</th><th>{{ t('إجراء') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($requisitions as $r)
                    <tr>
                        <td class="p-2.5 font-mono font-bold">{{ $r->req_no }}</td>
                        <td>{{ $r->title ?? '—' }}</td>
                        <td>{{ $r->requested_by_name ?? '—' }}</td>
                        <td>{{ $r->needed_by ?? '—' }}</td>
                        <td class="font-mono">{{ number_format((float) $r->estimated_total, 3) }}</td>
                        <td><span class="px-2 py-0.5 rounded bg-gray-100 font-bold">{{ $r->status }}</span></td>
                        <td>
                            @if($r->status === 'submitted')
                                <form method="POST" action="{{ route('erp.procurement.requisition.approve', $r->id) }}">
                                    @csrf
                                    <button class="px-3 py-1 bg-[#1F2E4A] text-white rounded-lg font-bold">{{ t('اعتماد') }}</button>
                                </form>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-4 text-center text-gray-400">{{ t('لا توجد طلبات شراء بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- 2. RFQ --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
        <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('2. طرح منافسة (RFQ) على طلب معتمد') }}</h2>
        <form method="POST" action="{{ route('erp.procurement.rfq.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs items-end">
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
            <div class="overflow-hidden border border-gray-200 rounded-xl">
                <table class="w-full text-xs text-right">
                    <thead class="bg-gray-50 font-bold text-gray-600">
                        <tr><th class="p-2.5">{{ t('الرقم') }}</th><th>{{ t('الطلب') }}</th><th>{{ t('آخر موعد') }}</th><th>{{ t('الحالة') }}</th><th>{{ t('عدد العروض') }}</th></tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach($rfqs as $rfq)
                            <tr>
                                <td class="p-2.5 font-mono font-bold">{{ $rfq->rfq_no }}</td>
                                <td class="font-mono">{{ $rfq->requisition_id }}</td>
                                <td>{{ $rfq->due_date ?? '—' }}</td>
                                <td><span class="px-2 py-0.5 rounded bg-gray-100 font-bold">{{ $rfq->status }}</span></td>
                                <td class="font-mono">{{ $quotes->where('rfq_id', $rfq->id)->count() }}</td>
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
        <form method="POST" action="{{ route('erp.procurement.quote.store') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3 text-xs items-end">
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

        <div class="overflow-hidden border border-gray-200 rounded-xl">
            <table class="w-full text-xs text-right">
                <thead class="bg-gray-50 font-bold text-gray-600">
                    <tr><th class="p-2.5">{{ t('المنافسة') }}</th><th>{{ t('المورد') }}</th><th>{{ t('القيمة') }}</th><th>{{ t('المدة') }}</th><th>{{ t('مرسّى') }}</th><th>{{ t('أمر الشراء') }}</th><th>{{ t('إجراء') }}</th></tr>
                </thead>
                <tbody class="divide-y">
                    @forelse($quotes as $q)
                        <tr class="{{ $q->selected ? 'bg-emerald-50' : '' }}">
                            <td class="p-2.5 font-mono">{{ $q->rfq_id }}</td>
                            <td>{{ $q->supplier_name ?? '—' }}</td>
                            <td class="font-mono font-bold">{{ number_format((float) $q->quoted_total, 3) }}</td>
                            <td>{{ $q->lead_days ?? '—' }}</td>
                            <td>{{ $q->selected ? t('نعم') : t('لا') }}</td>
                            <td class="font-mono">{{ $q->purchase_order_id ?? '—' }}</td>
                            <td class="space-x-1 space-x-reverse">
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
        <table class="w-full text-xs text-right">
            <thead class="bg-gray-50 font-bold text-gray-600">
                <tr><th class="p-2.5">{{ t('الرقم') }}</th><th>{{ t('التاريخ') }}</th><th>{{ t('المورد') }}</th><th>{{ t('القيمة') }}</th><th>{{ t('الحالة') }}</th><th>{{ t('طلب الشراء') }}</th></tr>
            </thead>
            <tbody class="divide-y">
                @forelse($orders as $po)
                    <tr>
                        <td class="p-2.5 font-mono font-bold">{{ $po->po_no }}</td>
                        <td>{{ $po->po_date }}</td>
                        <td>{{ $po->supplier_name ?? '—' }}</td>
                        <td class="font-mono">{{ number_format((float) $po->total_amount, 3) }}</td>
                        <td><span class="px-2 py-0.5 rounded bg-gray-100 font-bold">{{ $po->status }}</span></td>
                        <td class="font-mono">{{ $po->requisition_id ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-4 text-center text-gray-400">{{ t('لم يصدر أمر شراء بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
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
</script>
@endsection
