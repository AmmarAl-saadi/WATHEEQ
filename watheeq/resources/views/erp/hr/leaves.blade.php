@extends('layouts.app')

@section('title', t('إجازات الموظفين والموافقات | وثيق ERP'))

@section('content')
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-4 no-print">
        <div>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-purple-50 text-purple-800 border border-purple-200">{{ t('الموارد البشرية (HR)') }}</span>
            <h1 class="text-xl font-black text-[#1F2E4A] mt-1">{{ t('إدارة إجازات الموظفين والأرصدة السنوية') }}</h1>
            <p class="text-xs text-gray-500">{{ t('تسجيل طلبات الإجازة السنوية والمرضية وغير مدفوعة الأجر واعتمادها وفق قانون العمل الأردني') }}</p>
        </div>
        <button type="button" onclick="document.getElementById('newLeaveModal').classList.remove('hidden')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white font-bold rounded-xl shadow">
            + {{ t('تسجيل طلب إجازة') }}
        </button>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-amber-50 border border-amber-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-amber-800">{{ t('طلبات بانتظار الموافقة') }}</span>
            <div class="text-2xl font-black text-amber-900 font-mono mt-1">{{ $leaves->where('status', 'pending')->count() }}</div>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-emerald-800">{{ t('إجازات معتمدة') }}</span>
            <div class="text-2xl font-black text-emerald-900 font-mono mt-1">{{ $leaves->where('status', 'approved')->count() }}</div>
        </div>
        <div class="bg-white border border-gray-200 p-4 rounded-xl">
            <span class="text-[11px] font-bold text-gray-500">{{ t('الرصيد السنوي المعتمد') }}</span>
            <div class="text-2xl font-black text-[#1F2E4A] font-mono mt-1">{{ (int) ($annualLimit ?? 14) }} {{ t('يوم') }}</div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border shadow-sm overflow-x-auto">
        <table class="w-full text-xs text-start border-collapse">
            <thead class="bg-[#1F2E4A] text-white font-bold">
                <tr>
                    <th class="p-2.5">{{ t('الموظف') }}</th>
                    <th class="p-2.5">{{ t('القسم') }}</th>
                    <th class="p-2.5 text-center">{{ t('نوع الإجازة') }}</th>
                    <th class="p-2.5 text-center">{{ t('من تاريخ') }}</th>
                    <th class="p-2.5 text-center">{{ t('إلى تاريخ') }}</th>
                    <th class="p-2.5 text-center">{{ t('الأيام') }}</th>
                    <th class="p-2.5 text-center">{{ t('الحالة') }}</th>
                    <th class="p-2.5">{{ t('السبب') }}</th>
                    <th class="p-2.5 text-center no-print">{{ t('الإجراء') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($leaves as $lv)
                    @php
                        $typeLabels = [
                            'annual' => t('سنوية'),
                            'sick' => t('مرضية'),
                            'unpaid' => t('بدون راتب'),
                            'maternity' => t('أمومة'),
                            'official' => t('رسمية / مهمة'),
                        ];
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="p-2.5 font-bold text-gray-900">{{ $lv->employee_name }} <span class="text-[10px] font-mono text-gray-400">({{ $lv->emp_code }})</span></td>
                        <td class="p-2.5 text-gray-600">{{ $lv->department }}</td>
                        <td class="p-2.5 text-center font-bold">{{ $typeLabels[$lv->leave_type] ?? $lv->leave_type }}</td>
                        <td class="p-2.5 font-mono text-center"><span dir="ltr" class="inline-block">{{ $lv->start_date }}</span></td>
                        <td class="p-2.5 font-mono text-center"><span dir="ltr" class="inline-block">{{ $lv->end_date }}</span></td>
                        <td class="p-2.5 font-mono text-center font-black">{{ $lv->days }}</td>
                        <td class="p-2.5 text-center">
                            @if($lv->status === 'approved')
                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">{{ t('معتمدة') }}</span>
                            @elseif($lv->status === 'rejected')
                                <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]">{{ t('مرفوضة') }}</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold text-[10px]">{{ t('قيد المراجعة') }}</span>
                            @endif
                        </td>
                        <td class="p-2.5 text-gray-600">{{ $lv->reason ?? '—' }}</td>
                        <td class="p-2.5 text-center no-print">
                            @if($lv->status === 'pending')
                                <div class="inline-flex gap-1">
                                    <form method="POST" action="{{ route('erp.hr.leaves.status', $lv->id) }}">
                                        @csrf
                                        <input type="hidden" name="status" value="approved">
                                        <button type="submit" class="px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold">{{ t('موافقة') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('erp.hr.leaves.status', $lv->id) }}">
                                        @csrf
                                        <input type="hidden" name="status" value="rejected">
                                        <button type="submit" class="px-2 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-[10px] font-bold">{{ t('رفض') }}</button>
                                    </form>
                                </div>
                            @else
                                <span class="text-[10px] text-gray-400">{{ $lv->approved_by ?? '—' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="p-6 text-center text-gray-400">{{ t('لا توجد طلبات إجازات مسجلة حالياً.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div id="newLeaveModal" class="{{ ($errors->any() || session('error')) ? '' : 'hidden' }} fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-2xl space-y-3" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
        <div class="flex justify-between items-center border-b pb-2">
            <h3 class="font-black text-sm text-[#1F2E4A]">{{ t('تسجيل طلب إجازة جديد') }}</h3>
            <button type="button" onclick="document.getElementById('newLeaveModal').classList.add('hidden')" class="text-xl font-bold text-gray-400">&times;</button>
        </div>
        <form method="POST" action="{{ route('erp.hr.leaves.store') }}" class="space-y-3 text-xs">
            @csrf
            <div>
                <label class="block font-bold mb-1">{{ t('الموظف') }}</label>
                <select name="employee_id" required class="w-full p-2 border rounded-lg bg-gray-50 font-bold">
                    @foreach($employees as $emp)
                        @php $used = (int) ($usedAnnualByEmp[$emp->id] ?? 0); @endphp
                        <option value="{{ $emp->id }}" {{ (string) old('employee_id') === (string) $emp->id ? 'selected' : '' }}>{{ $emp->name }} ({{ $emp->emp_code }}) — {{ t('المستخدم سنوياً:') }} {{ $used }}/{{ (int) ($annualLimit ?? 14) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold mb-1">{{ t('نوع الإجازة') }}</label>
                <select name="leave_type" required class="w-full p-2 border rounded-lg bg-gray-50 font-bold">
                    <option value="annual" {{ old('leave_type', 'annual') === 'annual' ? 'selected' : '' }}>{{ t('سنوية') }}</option>
                    <option value="sick" {{ old('leave_type') === 'sick' ? 'selected' : '' }}>{{ t('مرضية') }}</option>
                    <option value="unpaid" {{ old('leave_type') === 'unpaid' ? 'selected' : '' }}>{{ t('بدون راتب') }}</option>
                    <option value="maternity" {{ old('leave_type') === 'maternity' ? 'selected' : '' }}>{{ t('أمومة') }}</option>
                    <option value="official" {{ old('leave_type') === 'official' ? 'selected' : '' }}>{{ t('رسمية / مهمة') }}</option>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1">{{ t('من تاريخ') }}</label>
                    <input type="date" name="start_date" value="{{ old('start_date', date('Y-m-d')) }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
                <div>
                    <label class="block font-bold mb-1">{{ t('إلى تاريخ') }}</label>
                    <input type="date" name="end_date" value="{{ old('end_date', date('Y-m-d')) }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold mb-1">{{ t('السبب / ملاحظات') }}</label>
                <textarea name="reason" rows="2" class="w-full p-2 border rounded-lg bg-gray-50">{{ old('reason') }}</textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t">
                <button type="button" onclick="document.getElementById('newLeaveModal').classList.add('hidden')" class="px-4 py-1.5 bg-gray-100 rounded-lg font-bold">{{ t('إلغاء') }}</button>
                <button type="submit" class="px-5 py-1.5 bg-[#1F2E4A] text-white rounded-lg font-bold">{{ t('حفظ الطلب') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection
