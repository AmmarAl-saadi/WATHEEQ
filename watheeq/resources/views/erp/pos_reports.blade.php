@extends('layouts.app')

@section('title', t('كشف فواتير وحركات نقاط البيع POS | وثيق ERP'))

@section('content')
@php
    $fmtPosTax = rtrim(rtrim(number_format((float) ($tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.');
    $currency = $tenant->currency ?? 'JOD';
    $activeReport = $reportType ?? 'invoices';
    $rData = $reportData ?? ['title' => t('كشف فواتير POS'), 'mode' => 'summary', 'rows' => collect()];
@endphp
<div class="space-y-4 font-sans text-xs min-w-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Top Ribbon & Filter Header -->
    <div class="bg-white p-3 rounded-xl border border-gray-200 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm font-black text-gray-800">{{ $rData['title'] ?? t('كشف فواتير نقاط البيع (POS Invoices Report)') }}</span>
            <span class="bg-[#1F2E4A] text-white text-[11px] px-2 py-0.5 rounded font-black">{{ t('وثيق POS') }}</span>
            @if($activeReport !== 'invoices')
                <a href="{{ route('erp.pos.reports') }}" class="px-2 py-0.5 rounded bg-gray-100 hover:bg-gray-200 text-gray-700 text-[10px] font-bold">
                    {{ t('عرض كافة الفواتير') }}
                </a>
            @endif
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" onclick="window.print()" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('طباعة الكشف') }}
            </button>
            <a href="{{ route('erp.pos.hub') }}" class="px-3.5 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded font-bold border transition">
                {{ t('لوحة تحكم POS') }}
            </a>
            <a href="{{ route('erp.pos') }}" class="px-3.5 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold transition shadow-sm">
                {{ t('نقطة البيع POS') }}
            </a>
        </div>
    </div>

    <!-- Real GET Filter Form -->
    <form method="GET" action="{{ route('erp.pos.reports') }}" class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm space-y-3 no-print">
        <input type="hidden" name="report" value="{{ $activeReport }}">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('من تاريخ:') }}</label>
                <input type="date" name="from" value="{{ $from ?? date('Y-m-01') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('إلى تاريخ:') }}</label>
                <input type="date" name="to" value="{{ $to ?? date('Y-m-d') }}" class="w-full border rounded px-2.5 py-1">
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('طريقة الدفع:') }}</label>
                <select name="payment_method" class="w-full border rounded px-2 py-1 font-bold">
                    <option value="all" {{ ($paymentMethod ?? 'all') === 'all' ? 'selected' : '' }}>{{ t('الكل (نقدي، ذمم، بطاقات)') }}</option>
                    <option value="cash" {{ ($paymentMethod ?? '') === 'cash' ? 'selected' : '' }}>{{ t('نقدي') }}</option>
                    <option value="card" {{ ($paymentMethod ?? '') === 'card' ? 'selected' : '' }}>{{ t('بطاقات ائتمان') }}</option>
                    <option value="credit" {{ ($paymentMethod ?? '') === 'credit' ? 'selected' : '' }}>{{ t('ذمم') }}</option>
                </select>
            </div>
            <div>
                <label class="block text-gray-600 font-bold mb-1">{{ t('حالة الفاتورة:') }}</label>
                <select name="status" class="w-full border rounded px-2 py-1">
                    <option value="all" {{ ($status ?? 'all') === 'all' ? 'selected' : '' }}>{{ t('الكل') }}</option>
                    <option value="completed" {{ ($status ?? '') === 'completed' ? 'selected' : '' }}>{{ t('مسددة بالكامل') }}</option>
                    <option value="unpaid" {{ ($status ?? '') === 'unpaid' ? 'selected' : '' }}>{{ t('معلقة / ذمم') }}</option>
                </select>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
            <div class="flex flex-wrap items-center gap-4 text-[11px] font-bold">
                <span class="text-gray-600">{{ t('عدد الفواتير:') }} <strong class="font-mono text-[#1F2E4A]">{{ $summary['count'] ?? count($invoices) }}</strong></span>
                <span class="text-emerald-700">{{ t('نقدي:') }} <strong class="font-mono">{{ number_format((float) ($rData['cash_total'] ?? 0), 3) }}</strong></span>
                <span class="text-blue-700">{{ t('بطاقات:') }} <strong class="font-mono">{{ number_format((float) ($rData['card_total'] ?? 0), 3) }}</strong></span>
                <span class="text-[#1F2E4A]">{{ t('إجمالي المبيعات:') }} <strong class="font-mono">{{ number_format((float) ($summary['grand'] ?? 0), 3) }} {{ $currency }}</strong></span>
            </div>
            <button type="submit" class="px-6 py-1.5 bg-[#1F2E4A] text-white font-bold rounded shadow-sm hover:bg-[#343A40] transition">
                {{ t('تطبيق الفلتر') }}
            </button>
        </div>
    </form>

    <!-- Analytical Breakdown Panel (when navigated from any of the 15 POS Hub Report Tiles) -->
    @if(($rData['mode'] ?? 'summary') !== 'summary')
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-2.5 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <h2 class="text-xs font-black text-[#1F2E4A]">{{ $rData['title'] }}</h2>
            <span class="text-[10px] font-mono text-gray-500">{{ $from }} — {{ $to }}</span>
        </div>
        <div class="overflow-x-auto">
            @if($rData['mode'] === 'items')
                <table class="w-full border-collapse text-start text-xs">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2.5 border">{{ t('كود الصنف') }}</th>
                            <th class="p-2.5 border">{{ t('الصنف') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الكمية المباعة') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('إجمالي المبيعات') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('التكلفة التقديرية') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الربح الإجمالي') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($rData['rows'] as $row)
                            @php $margin = (float) $row->total_amount - (float) $row->total_cost; @endphp
                            <tr>
                                <td class="p-2.5 border font-mono">{{ $row->code }}</td>
                                <td class="p-2.5 border font-bold">{{ $row->item_name }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->total_qty, 3) }}</td>
                                <td class="p-2.5 border font-mono font-bold">{{ number_format((float) $row->total_amount, 3) }} {{ $currency }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->total_cost, 3) }} {{ $currency }}</td>
                                <td class="p-2.5 border font-mono font-bold {{ $margin >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($margin, 3) }} {{ $currency }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-4 text-center text-gray-400">{{ t('لا توجد بيانات ضمن الفترة المحددة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif($rData['mode'] === 'times')
                <table class="w-full border-collapse text-start text-xs">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2.5 border">{{ t('الساعة') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('عدد الفواتير') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('إجمالي المبيعات') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($rData['rows'] as $row)
                            <tr>
                                <td class="p-2.5 border font-mono font-bold">{{ $row->label }}</td>
                                <td class="p-2.5 border font-mono">{{ $row->count }}</td>
                                <td class="p-2.5 border font-mono font-bold">{{ number_format((float) $row->total, 3) }} {{ $currency }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="p-4 text-center text-gray-400">{{ t('لا توجد بيانات ضمن الفترة المحددة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif($rData['mode'] === 'tables')
                <table class="w-full border-collapse text-start text-xs">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2.5 border">{{ t('رقم الطاولة') }}</th>
                            <th class="p-2.5 border">{{ t('الصالة') }}</th>
                            <th class="p-2.5 border">{{ t('الحالة') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('قيمة الطلب') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($rData['rows'] as $row)
                            <tr>
                                <td class="p-2.5 border font-mono font-bold">{{ $row->table_number }}</td>
                                <td class="p-2.5 border">{{ $row->section }}</td>
                                <td class="p-2.5 border">{{ $row->status }}</td>
                                <td class="p-2.5 border font-mono font-bold">{{ number_format((float) ($row->current_order_total ?? 0), 3) }} {{ $currency }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-4 text-center text-gray-400">{{ t('لا توجد طاولات مشغولة حالياً.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif($rData['mode'] === 'shifts')
                <table class="w-full border-collapse text-start text-xs">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2.5 border">{{ t('رقم الوردية') }}</th>
                            <th class="p-2.5 border">{{ t('الكاشير') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('وقت الفتح') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('عهدة البداية') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('المتوقع') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الفعلي بالدرج') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الفارق') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($rData['rows'] as $row)
                            <tr>
                                <td class="p-2.5 border font-mono font-bold">{{ $row->shift_no }}</td>
                                <td class="p-2.5 border font-bold">{{ $row->cashier_name }}</td>
                                <td class="p-2.5 border font-mono">{{ $row->opened_at }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->opening_cash, 3) }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->expected_cash, 3) }}</td>
                                <td class="p-2.5 border font-mono">{{ $row->actual_cash !== null ? number_format((float) $row->actual_cash, 3) : '-' }}</td>
                                <td class="p-2.5 border font-mono font-bold {{ (float) $row->difference < 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $row->closed_at ? number_format((float) $row->difference, 3) : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-4 text-center text-gray-400">{{ t('لا توجد ورديات مسجلة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif($rData['mode'] === 'staff')
                <table class="w-full border-collapse text-start text-xs">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2.5 border">{{ t('الكاشير') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('عدد الفواتير') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('مبيعات الكاش') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('مبيعات البطاقات') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الإجمالي') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($rData['rows'] as $row)
                            <tr>
                                <td class="p-2.5 border font-bold">{{ $row->cashier }}</td>
                                <td class="p-2.5 border font-mono">{{ $row->count }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->cash_total, 3) }} {{ $currency }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->card_total, 3) }} {{ $currency }}</td>
                                <td class="p-2.5 border font-mono font-bold">{{ number_format((float) $row->total, 3) }} {{ $currency }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-4 text-center text-gray-400">{{ t('لا توجد بيانات ضمن الفترة المحددة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif($rData['mode'] === 'months')
                <table class="w-full border-collapse text-start text-xs">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2.5 border">{{ t('الشهر') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('عدد الفواتير') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الصافي') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الضريبة') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('الإجمالي') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($rData['rows'] as $row)
                            <tr>
                                <td class="p-2.5 border font-mono font-bold">{{ $row->month }}</td>
                                <td class="p-2.5 border font-mono">{{ $row->count }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->subtotal, 3) }} {{ $currency }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $row->tax, 3) }} {{ $currency }}</td>
                                <td class="p-2.5 border font-mono font-bold">{{ number_format((float) $row->total, 3) }} {{ $currency }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-4 text-center text-gray-400">{{ t('لا توجد بيانات ضمن الفترة المحددة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif($rData['mode'] === 'campaigns')
                <table class="w-full border-collapse text-start text-xs">
                    <thead>
                        <tr class="bg-gray-100 text-gray-700 font-bold">
                            <th class="p-2.5 border">{{ t('اسم الحملة / العرض') }}</th>
                            <th class="p-2.5 border">{{ t('نوع الحملة') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('نسبة الخصم %') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('مضاعف النقاط') }}</th>
                            <th class="p-2.5 border font-mono">{{ t('نقاط مكتسبة بالفترة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($rData['rows'] as $camp)
                            <tr>
                                <td class="p-2.5 border font-bold">{{ $camp->title }}</td>
                                <td class="p-2.5 border">{{ $camp->type }}</td>
                                <td class="p-2.5 border font-mono">{{ number_format((float) $camp->discount_rate, 2) }}%</td>
                                <td class="p-2.5 border font-mono">{{ $camp->points_multiplier }}X</td>
                                <td class="p-2.5 border font-mono font-bold">{{ $rData['points_total'] ?? 0 }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-4 text-center text-gray-400">{{ t('لا توجد حملات ترويجية مسجلة حالياً.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
    </div>
    @endif

    <!-- Data Grid Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full border-collapse border border-gray-200 text-start text-xs">
            <thead>
                <tr class="bg-gray-100 text-gray-700 font-bold">
                    <th class="p-2.5 border">{{ t('رقم الفاتورة') }}</th>
                    <th class="p-2.5 border">{{ t('التاريخ والوقت') }}</th>
                    <th class="p-2.5 border">{{ t('نقطة البيع (Terminal)') }}</th>
                    <th class="p-2.5 border">{{ t('الكاشير') }}</th>
                    <th class="p-2.5 border">{{ t('العميل / الطاولة') }}</th>
                    <th class="p-2.5 border">{{ t('طريقة الدفع') }}</th>
                    <th class="p-2.5 border">{{ t('الصافي') }}</th>
                    <th class="p-2.5 border">{{ t('الضريبة') }} ({{ $fmtPosTax }}%)</th>
                    <th class="p-2.5 border">{{ t('الإجمالي') }}</th>
                    <th class="p-2.5 border text-center">{{ t('الحالة') }}</th>
                    <th class="p-2.5 border text-center no-print">{{ t('طباعة') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($invoices as $inv)
                    @php
                        $isPaidPos = ($inv->status ?? '') === 'paid' || in_array((string) ($inv->payment_method ?? ''), ['cash', 'card'], true);
                        $pmLabel = match ((string) ($inv->payment_method ?? 'cash')) {
                            'cash' => t('نقدي'),
                            'card' => t('بطاقة'),
                            'credit' => t('ذمم'),
                            'cheque' => t('شيك'),
                            default => $inv->payment_method,
                        };
                    @endphp
                    <tr class="hover:bg-gray-50 transition">
                        <td class="p-2.5 border font-bold text-[#1F2E4A] font-mono">{{ $inv->invoice_no }}</td>
                        <td class="p-2.5 border text-gray-600 font-mono">{{ $inv->date ?? date('Y-m-d') }}</td>
                        <td class="p-2.5 border font-mono">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ !empty($inv->is_pos) ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-gray-100 text-gray-600' }}">
                                {{ $inv->terminal_label ?? ($inv->is_pos ? 'POS-01' : t('فوترة مباشرة')) }}
                            </span>
                        </td>
                        <td class="p-2.5 border font-bold">{{ $inv->cashier_display ?? t('كاشير الصالة') }}</td>
                        <td class="p-2.5 border">
                            {{ $inv->contact_name ?? t('عميل نقدي') }}
                            @if(!empty($inv->table_label))
                                <span class="ms-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 font-mono text-[10px]">{{ $inv->table_label }}</span>
                            @endif
                        </td>
                        <td class="p-2.5 border font-bold">{{ $pmLabel }}</td>
                        <td class="p-2.5 border font-mono">{{ number_format((float) ($inv->subtotal ?? 0), 3) }}</td>
                        <td class="p-2.5 border font-mono text-emerald-700">{{ number_format((float) ($inv->tax_total ?? 0), 3) }}</td>
                        <td class="p-2.5 border font-mono font-black text-gray-900">{{ number_format((float) ($inv->grand_total ?? 0), 3) }} {{ $currency }}</td>
                        <td class="p-2.5 border text-center">
                            @if($isPaidPos)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ t('مسددة') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">{{ t('ذمم / غير مسددة') }}</span>
                            @endif
                        </td>
                        <td class="p-2.5 border text-center no-print">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('erp.invoices.print', $inv->id) }}" target="_blank" class="px-2 py-0.5 rounded bg-[#1F2E4A] hover:bg-[#343A40] text-white text-[10px] font-bold transition">A4</a>
                                <a href="{{ route('erp.invoices.print', ['id' => $inv->id, 'format' => 'thermal']) }}" target="_blank" class="px-2 py-0.5 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-[10px] font-bold transition">80mm</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="p-8 text-center text-gray-400">{{ t('لا توجد حركات فواتير معلقة حتى الآن') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
