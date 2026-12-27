@extends('layouts.app')

@section('title', t('إدارة العملاء والفرص البيعية (CRM) | وثيق ERP'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $stageLabels = [
        'new' => t('جديد (New)'),
        'contacted' => t('تم التواصل (Contacted)'),
        'qualified' => t('مؤهل (Qualified)'),
        'proposal' => t('عرض سعر (Proposal)'),
        'won' => t('تم الإغلاق (Won)'),
        'lost' => t('خسارة (Lost)'),
    ];
@endphp
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('إدارة علاقات العملاء (CRM)') }}</span>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('مسار المبيعات والفرص المحتملة (Pipeline)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('تتبع العملاء المحتملين، مراحل التفاوض، المتابعات، وتوقعات الإيرادات') }}</p>
        </div>
        <div class="flex flex-wrap gap-3 text-xs">
            <div class="bg-blue-50 border border-blue-200 px-3.5 py-2 rounded-xl">
                <span class="text-blue-700 font-bold block">{{ t('قيمة الفرص المفتوحة') }}</span>
                <span class="font-mono font-black text-blue-900 text-sm bidi-ltr">{{ number_format((float) $totalPipeline, 3) }} {{ $currency }}</span>
            </div>
            <div class="bg-emerald-50 border border-emerald-200 px-3.5 py-2 rounded-xl">
                <span class="text-emerald-700 font-bold block">{{ t('الصفقات المغلقة (Won)') }}</span>
                <span class="font-mono font-black text-emerald-900 text-sm bidi-ltr">{{ number_format((float) $wonValue, 3) }} {{ $currency }}</span>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5">
        <h2 class="font-black text-sm text-[#1F2E4A] border-b pb-2 mb-4">{{ t('إضافة عميل محتمل / فرصة بيعية جديدة') }}</h2>
        <form method="POST" action="{{ route('erp.crm.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs font-bold">
            @csrf
            <div>
                <label class="block text-gray-700 mb-1">{{ t('اسم العميل / الجهة:') }}</label>
                <input type="text" name="name" value="{{ old('name') }}" required class="w-full p-2 border rounded-lg">
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('الشركة:') }}</label>
                <input type="text" name="company" value="{{ old('company') }}" class="w-full p-2 border rounded-lg">
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('الهاتف:') }}</label>
                <input type="text" name="phone" value="{{ old('phone') }}" class="w-full p-2 border rounded-lg font-mono">
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('المرحلة:') }}</label>
                <select name="stage" class="w-full p-2 border rounded-lg">
                    @foreach($stageLabels as $stKey => $stLabel)
                        <option value="{{ $stKey }}" {{ old('stage', 'new') === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('القيمة المتوقعة') }} (<span class="bidi-ltr">{{ $currency }}</span>):</label>
                <input type="number" step="0.001" min="0" name="expected_value" value="{{ old('expected_value', '0.000') }}" required class="w-full p-2 border rounded-lg font-mono">
            </div>
            <div>
                <label class="block text-gray-700 mb-1">{{ t('تاريخ المتابعة:') }}</label>
                <input type="date" name="follow_up_date" value="{{ old('follow_up_date', date('Y-m-d')) }}" class="w-full p-2 border rounded-lg">
            </div>
            <div class="md:col-span-2 flex items-end">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-lg transition font-bold">
                    {{ t('+ حفظ الفرصة البيعية') }}
                </button>
            </div>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-[#CED4DA]/30 text-gray-700 border-b font-bold">
                    <tr>
                        <th class="p-3 text-start">{{ t('العميل') }}</th>
                        <th class="p-3 text-start">{{ t('الشركة') }}</th>
                        <th class="p-3 text-start">{{ t('الهاتف') }}</th>
                        <th class="p-3 text-start">{{ t('المرحلة') }}</th>
                        <th class="p-3 text-end">{{ t('القيمة المتوقعة') }}</th>
                        <th class="p-3 text-start">{{ t('تاريخ المتابعة') }}</th>
                        <th class="p-3 text-center">{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($leads as $lead)
                        <tr class="hover:bg-gray-50">
                            <td class="p-3 font-bold text-gray-900">{{ $lead->name }}</td>
                            <td class="p-3 text-gray-600">{{ $lead->company ?? '—' }}</td>
                            <td class="p-3 font-mono text-gray-600"><span class="bidi-ltr">{{ $lead->phone ?? '—' }}</span></td>
                            <td class="p-3">
                                <form method="POST" action="{{ route('erp.crm.leads.update', ['id' => $lead->id]) }}" class="flex items-center gap-1">
                                    @csrf
                                    <input type="hidden" name="name" value="{{ $lead->name }}">
                                    <input type="hidden" name="company" value="{{ $lead->company }}">
                                    <input type="hidden" name="phone" value="{{ $lead->phone }}">
                                    <input type="hidden" name="expected_value" value="{{ $lead->expected_value }}">
                                    <input type="hidden" name="follow_up_date" value="{{ $lead->follow_up_date }}">
                                    <select name="stage" onchange="this.form.submit()" class="p-1 border rounded text-[11px] font-bold bg-white">
                                        @foreach($stageLabels as $stKey => $stLabel)
                                            <option value="{{ $stKey }}" {{ $lead->stage === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </td>
                            <td class="p-3 font-mono font-bold text-end"><span class="bidi-ltr">{{ number_format((float) $lead->expected_value, 3) }}</span></td>
                            <td class="p-3 font-mono text-gray-500"><span class="bidi-ltr">{{ $lead->follow_up_date ?? '—' }}</span></td>
                            <td class="p-3">
                                <div class="flex flex-wrap justify-center gap-1">
                                    <form method="POST" action="{{ route('erp.crm.leads.convert', ['id' => $lead->id]) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold whitespace-nowrap">
                                            {{ t('تحويل لعميل') }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('erp.crm.leads.delete', ['id' => $lead->id]) }}" class="inline" onsubmit="return confirm(@json(t('هل أنت متأكد من حذف هذه الفرصة؟')));">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-[10px] font-bold whitespace-nowrap">
                                            {{ t('حذف') }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-6 text-center text-gray-400">{{ t('لا توجد فرص بيعية مسجلة حالياً.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
