@extends('layouts.app')

@section('title', t('ساعة البصمة والحضور | وثيق HR | وثيق ERP'))

@section('content')
<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Ribbon -->
    <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-3 no-print">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">{{ t('الموارد البشرية (HR)') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">{{ t('بصمة') }}</span>
            </div>
            <h1 class="text-lg font-black text-[#1F2E4A] mt-1">{{ t('ساعة البصمة وسجل الحضور والانصراف') }}</h1>
            <p class="text-xs text-gray-500">{{ t('تسجيل حركات البصمة الفردية أو استيراد ملف CSV دفعة واحدة مع العزل التام للمنشأة') }}</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="window.watheeqPrint ? window.watheeqPrint('printableBiometricArea', 'a4') : window.print()" class="px-4 py-1.5 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold shadow-sm transition">
                {{ t('طباعة السجل (A4)') }}
            </button>
            <a href="{{ route('erp.hr') }}" class="px-4 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold border transition">
                {{ t('رجوع للموارد البشرية') }}
            </a>
        </div>
    </div>

    <!-- Single Punch & CSV Batch Import Forms -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 no-print">

        <!-- Single Punch Form -->
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm space-y-3">
            <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('تسجيل حركة بصمة فردية') }}</h2>
                <span class="text-[11px] font-bold text-gray-400">{{ t('إدخال مباشر') }}</span>
            </div>
            <form method="POST" action="{{ route('erp.hr.biometric.import') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الموظف:') }}</label>
                    <select name="employee_id" required class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 font-bold bg-gray-50">
                        <option value="">{{ t('-- اختر موظف --') }}</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}" {{ (string) old('employee_id') === (string) $emp->id ? 'selected' : '' }}>
                                {{ $emp->emp_code }} — {{ $emp->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('وقت الحركة:') }}</label>
                        <input type="datetime-local" name="punch_time" value="{{ old('punch_time', date('Y-m-d\TH:i')) }}" required class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('نوع الحركة:') }}</label>
                        <select name="punch_type" required class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 font-bold">
                            <option value="check_in" {{ old('punch_type') === 'check_in' ? 'selected' : '' }}>{{ t('تسجيل دخول (Check In)') }}</option>
                            <option value="check_out" {{ old('punch_type') === 'check_out' ? 'selected' : '' }}>{{ t('تسجيل خروج (Check Out)') }}</option>
                            <option value="break_out" {{ old('punch_type') === 'break_out' ? 'selected' : '' }}>{{ t('بدء استراحة (Break Out)') }}</option>
                            <option value="break_in" {{ old('punch_type') === 'break_in' ? 'selected' : '' }}>{{ t('عودة من استراحة (Break In)') }}</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('عنوان جهاز البصمة (IP):') }}</label>
                    <input type="text" name="device_ip" value="{{ old('device_ip', '192.168.1.201') }}" class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 font-mono">
                </div>
                <div class="flex justify-end pt-1">
                    <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold shadow-sm transition">
                        {{ t('تسجيل الحركة') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- CSV Batch Import Form -->
        <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm space-y-3">
            <div class="flex items-center justify-between border-b border-gray-100 pb-2">
                <h2 class="font-black text-sm text-[#1F2E4A]">{{ t('استيراد حركات البصمة (CSV)') }}</h2>
                <span class="text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">{{ t('استيراد جماعي') }}</span>
            </div>
            <form method="POST" action="{{ route('erp.hr.biometric.import') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-1 text-[11px] text-slate-700">
                    <div class="font-bold text-[#1F2E4A]">{{ t('التنسيق المطلوب لملف CSV:') }}</div>
                    <div class="font-mono bg-white border border-slate-200 rounded px-2 py-1 text-start" dir="ltr">
                        employee_code,punch_at,direction<br>
                        EMP-101,2026-12-17 08:00:00,check_in<br>
                        EMP-101,2026-12-17 17:00:00,check_out
                    </div>
                    <div>{{ t('يُقبل في عمود الاتجاه: check_in / in أو check_out / out، ويتم التحقق تلقائياً من تبعية الرمز الوظيفي للمنشأة.') }}</div>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('ملف البصمة (CSV / TXT):') }}</label>
                    <input type="file" name="file" accept=".csv,.txt" required class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('عنوان جهاز البصمة (IP):') }}</label>
                    <input type="text" name="device_ip" value="192.168.1.201" class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 font-mono">
                </div>
                <div class="flex justify-end pt-1">
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold shadow-sm transition">
                        {{ t('استيراد ملف البصمة') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Printable Biometric Log Table -->
    <div id="printableBiometricArea" class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-200 flex flex-wrap justify-between items-center gap-2 bg-[#F8F9FA]">
            <div>
                <h3 class="font-black text-gray-900 text-sm">{{ t('سجل حركات البصمة المعتمدة') }}</h3>
                <p class="text-[11px] text-gray-500">{{ app()->getLocale() === 'en' && !empty($tenant->name_en) ? $tenant->name_en : ($tenant->name ?? '') }}</p>
            </div>
            <span class="text-xs text-gray-600 font-mono font-bold">{{ $punches->count() }} {{ t('حركة') }}</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="bg-gray-50 border-b border-gray-200 text-gray-700 font-bold">
                    <tr>
                        <th class="p-3">#</th>
                        <th class="p-3">{{ t('الرمز') }}</th>
                        <th class="p-3">{{ t('الموظف') }}</th>
                        <th class="p-3">{{ t('وقت الحركة') }}</th>
                        <th class="p-3">{{ t('نوع الحركة') }}</th>
                        <th class="p-3">{{ t('جهاز البصمة') }}</th>
                        <th class="p-3">{{ t('الحالة') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @php
                        $punchLabels = [
                            'check_in' => t('دخول'),
                            'check_out' => t('خروج'),
                            'break_in' => t('عودة من استراحة'),
                            'break_out' => t('بدء استراحة'),
                        ];
                    @endphp
                    @forelse($punches as $index => $punch)
                        <tr class="hover:bg-gray-50">
                            <td class="p-3 font-mono text-gray-400">{{ $index + 1 }}</td>
                            <td class="p-3 font-mono font-bold text-[#1F2E4A]">{{ $punch->emp_code ?? $punch->device_user_id }}</td>
                            <td class="p-3 font-bold text-gray-900">{{ $punch->employee_name ?? t('غير معروف') }}</td>
                            <td class="p-3 font-mono text-gray-700" dir="ltr">{{ $punch->punch_time }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded-full font-bold text-[10px] {{ $punch->punch_type === 'check_in' ? 'bg-emerald-100 text-emerald-800' : ($punch->punch_type === 'check_out' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800') }}">
                                    {{ $punchLabels[$punch->punch_type] ?? $punch->punch_type }}
                                </span>
                            </td>
                            <td class="p-3 font-mono text-gray-500">{{ $punch->device_ip ?? '—' }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[10px]">{{ t('معالج') }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-gray-400">{{ t('لا توجد حركات بصمة مسجلة حالياً.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
