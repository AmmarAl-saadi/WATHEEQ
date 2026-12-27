@extends('layouts.app')

@section('title', t('ملخص المشروع وجدول الكميات | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $companyDisplayName = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $statusLabels = [
        'tender' => t('عطاء / قيد الدراسة'),
        'approved' => t('معتمد'),
        'in_progress' => t('قيد التنفيذ'),
        'on_hold' => t('معلق'),
        'completed' => t('مكتمل'),
        'cancelled' => t('ملغي'),
    ];
    $costTypeLabels = [
        'material' => t('مواد'),
        'labor' => t('عمالة'),
        'subcontractor' => t('مقاول باطن'),
        'expense' => t('مصروف'),
    ];
    $budgetBase = $boqTotalEstimated > 0 ? $boqTotalEstimated : (float) ($project->expected_cost ?? 0);
    $activeVariance = \App\Services\Accounting\Money::round($budgetBase - $actualCost);
@endphp
<div class="space-y-4 font-sans text-xs" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-2 no-print">
        <div class="flex items-center gap-3">
            <span class="font-bold text-gray-800 text-sm">{{ t('تقرير المشروع وجدول الكميات (BOQ)') }}</span>
            <span class="font-mono font-bold text-base text-[#1F2E4A]">{{ $project->code }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="watheeqPrint('printableA4Area', 'a4')" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg font-bold shadow-sm transition">
                {{ t('طباعة (A4)') }}
            </button>
            <a href="{{ route('erp.projects') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition">
                {{ t('رجوع إلى المشاريع') }}
            </a>
        </div>
    </div>

    <div id="printableA4Area" class="bg-white text-gray-900 border border-gray-300 shadow-sm p-6 max-w-4xl mx-auto space-y-5" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
        <div class="flex flex-wrap justify-between items-start gap-4 border-b-2 border-[#1F2E4A] pb-4">
            <div>
                <h1 class="text-lg font-black text-[#1F2E4A]">{{ $companyDisplayName }}</h1>
                @if(!empty($tenant->tax_number))
                    <div class="text-[11px] font-mono text-gray-600">{{ t('الرقم الضريبي:') }} {{ $tenant->tax_number }}</div>
                @endif
                @if(!empty($tenant->phone))
                    <div class="text-[11px] font-mono text-gray-600">{{ t('هاتف:') }} {{ $tenant->phone }}</div>
                @endif
            </div>
            <div class="text-end">
                <div class="text-base font-black text-[#1F2E4A]">{{ t('ملخص المشروع وجدول الكميات (BOQ)') }}</div>
                <div class="text-xs font-mono font-bold text-gray-700 mt-1">{{ $project->code }} — {{ $project->name }}</div>
                <div class="text-[11px] text-gray-500 font-mono">{{ t('تاريخ الطباعة:') }} {{ date('Y-m-d H:i') }}</div>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-gray-50 border border-gray-200 rounded-lg p-3 text-[11px]">
            <div>
                <span class="text-gray-500 block">{{ t('الجهة المالكة / العميل') }}</span>
                <strong class="text-gray-900">{{ $customer->name ?? '—' }}</strong>
            </div>
            <div>
                <span class="text-gray-500 block">{{ t('الحالة') }}</span>
                <strong class="text-gray-900">{{ $statusLabels[$project->status] ?? $project->status }}</strong>
            </div>
            <div>
                <span class="text-gray-500 block">{{ t('تاريخ البدء:') }}</span>
                <strong class="font-mono">{{ $project->start_date ?? '—' }}</strong>
            </div>
            <div>
                <span class="text-gray-500 block">{{ t('تاريخ التسليم المتوقع:') }}</span>
                <strong class="font-mono">{{ $project->end_date ?? '—' }}</strong>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-center">
            <div class="border border-gray-200 rounded-lg p-2.5">
                <div class="text-[10px] text-gray-500">{{ t('قيمة العقد') }}</div>
                <div class="font-mono font-black text-sm text-[#1F2E4A]">{{ number_format((float) $project->contract_value, 3) }} {{ $currency }}</div>
            </div>
            <div class="border border-gray-200 rounded-lg p-2.5">
                <div class="text-[10px] text-gray-500">{{ t('التكلفة التقديرية') }}</div>
                <div class="font-mono font-black text-sm text-gray-800">{{ number_format((float) $project->expected_cost, 3) }} {{ $currency }}</div>
            </div>
            <div class="border border-gray-200 rounded-lg p-2.5">
                <div class="text-[10px] text-gray-500">{{ t('إجمالي BOQ التقديري') }}</div>
                <div class="font-mono font-black text-sm text-amber-700">{{ number_format($boqTotalEstimated, 3) }} {{ $currency }}</div>
            </div>
            <div class="border border-gray-200 rounded-lg p-2.5">
                <div class="text-[10px] text-gray-500">{{ t('التكلفة الفعلية') }}</div>
                <div class="font-mono font-black text-sm text-rose-700">{{ number_format($actualCost, 3) }} {{ $currency }}</div>
            </div>
            <div class="border border-gray-200 rounded-lg p-2.5">
                <div class="text-[10px] text-gray-500">{{ t('انحراف الميزانية') }}</div>
                <div class="font-mono font-black text-sm {{ $activeVariance >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($activeVariance, 3) }} {{ $currency }}</div>
            </div>
        </div>

        <div>
            <h2 class="text-xs font-black text-[#1F2E4A] mb-2">{{ t('بنود جدول الكميات (BOQ)') }}</h2>
            <table class="w-full text-start border-collapse border border-gray-300 text-[11px]">
                <thead class="bg-[#1F2E4A] text-white">
                    <tr>
                        <th class="p-2 border border-gray-300 text-start">{{ t('الكود') }}</th>
                        <th class="p-2 border border-gray-300 text-start">{{ t('وصف البند') }}</th>
                        <th class="p-2 border border-gray-300 text-center">{{ t('الوحدة') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('الكمية') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('تكلفة الوحدة') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('إجمالي التكلفة التقديرية') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('قيمة البيع') }}</th>
                        <th class="p-2 border border-gray-300 text-center">{{ t('الإنجاز') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($boqItems as $item)
                        <tr class="border-b">
                            <td class="p-2 border border-gray-300 font-mono font-bold">{{ $item->item_code ?? '—' }}</td>
                            <td class="p-2 border border-gray-300">{{ $item->description }}</td>
                            <td class="p-2 border border-gray-300 text-center">{{ $item->unit }}</td>
                            <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format((float) $item->quantity, 3) }}</td>
                            <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format((float) $item->estimated_unit_cost, 3) }}</td>
                            <td class="p-2 border border-gray-300 font-mono font-bold text-end">{{ number_format((float) $item->total_estimated_cost, 3) }}</td>
                            <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format((float) $item->total_selling_price, 3) }}</td>
                            <td class="p-2 border border-gray-300 font-mono text-center">{{ (int) $item->progress_percentage }}%</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-4 text-center text-gray-500">{{ t('لا توجد بنود BOQ مسجلة لهذا المشروع بعد.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($boqItems->isNotEmpty())
                    <tfoot class="bg-gray-100 font-black">
                        <tr>
                            <td colspan="5" class="p-2 border border-gray-300 text-end">{{ t('المجموع') }}</td>
                            <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format($boqTotalEstimated, 3) }} {{ $currency }}</td>
                            <td class="p-2 border border-gray-300 font-mono text-end">{{ number_format($boqTotalSelling, 3) }} {{ $currency }}</td>
                            <td class="p-2 border border-gray-300"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        <div>
            <h2 class="text-xs font-black text-[#1F2E4A] mb-2">{{ t('كلف المشروع الفعلية المرحّلة') }}</h2>
            <table class="w-full text-start border-collapse border border-gray-300 text-[11px]">
                <thead class="bg-gray-100 text-gray-800">
                    <tr>
                        <th class="p-2 border border-gray-300 text-start">#</th>
                        <th class="p-2 border border-gray-300 text-start">{{ t('التاريخ') }}</th>
                        <th class="p-2 border border-gray-300 text-start">{{ t('نوع الكلفة') }}</th>
                        <th class="p-2 border border-gray-300 text-end">{{ t('المبلغ') }}</th>
                        <th class="p-2 border border-gray-300 text-start">{{ t('القيد') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($costs as $cost)
                        <tr>
                            <td class="p-2 border border-gray-300 font-mono">{{ $cost->id }}</td>
                            <td class="p-2 border border-gray-300 font-mono">{{ $cost->cost_date }}</td>
                            <td class="p-2 border border-gray-300">{{ $costTypeLabels[$cost->cost_type] ?? $cost->cost_type }}</td>
                            <td class="p-2 border border-gray-300 font-mono font-bold text-end">{{ number_format((float) $cost->amount, 3) }} {{ $currency }}</td>
                            <td class="p-2 border border-gray-300 font-mono">{{ $cost->journal_entry_id ? ('#' . $cost->journal_entry_id) : '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-4 text-center text-gray-500">{{ t('لا توجد كلف مرحّلة بعد.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(isset($billings) && $billings->isNotEmpty())
            <div>
                <h2 class="text-xs font-black text-[#1F2E4A] mb-2">{{ t('مستخلصات المشروع والمحتجزات') }}</h2>
                <table class="w-full text-start border-collapse border border-gray-300 text-[11px]">
                    <thead class="bg-gray-100 text-gray-800">
                        <tr>
                            <th class="p-2 border border-gray-300 text-start">#</th>
                            <th class="p-2 border border-gray-300 text-start">{{ t('الفترة') }}</th>
                            <th class="p-2 border border-gray-300 text-end">{{ t('القيمة الإجمالية') }}</th>
                            <th class="p-2 border border-gray-300 text-end">{{ t('المحتجز') }}</th>
                            <th class="p-2 border border-gray-300 text-end">{{ t('الصافي') }}</th>
                            <th class="p-2 border border-gray-300 text-start">{{ t('القيد') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($billings as $b)
                            <tr>
                                <td class="p-2 border border-gray-300 font-mono"><span class="bidi-ltr">{{ $b->id }}</span></td>
                                <td class="p-2 border border-gray-300 font-mono"><span class="bidi-ltr">{{ $b->period_key }}</span></td>
                                <td class="p-2 border border-gray-300 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) ($b->gross_amount ?? 0), 3) }} {{ $currency }}</span></td>
                                <td class="p-2 border border-gray-300 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) ($b->retention_amount ?? 0), 3) }} {{ $currency }}</span></td>
                                <td class="p-2 border border-gray-300 font-mono font-bold text-end"><span class="bidi-ltr">{{ number_format((float) ($b->net_amount ?? 0), 3) }} {{ $currency }}</span></td>
                                <td class="p-2 border border-gray-300 font-mono"><span class="bidi-ltr">{{ $b->journal_entry_id ? ('#' . $b->journal_entry_id) : '—' }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if(!empty($project->notes))
            <div class="border border-gray-200 rounded-lg p-3 text-[11px] bg-gray-50">
                <strong class="text-gray-700">{{ t('ملاحظات:') }}</strong>
                <span class="text-gray-800">{{ $project->notes }}</span>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-8 pt-6 text-center text-[11px] text-gray-600">
            <div class="border-t border-gray-400 pt-2">{{ t('مدير المشروع') }}</div>
            <div class="border-t border-gray-400 pt-2">{{ t('اعتماد الإدارة المالية') }}</div>
        </div>
    </div>
</div>
@endsection
