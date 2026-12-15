@extends('layouts.app')

@section('title', 'مرفقات المستندات | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
        <span class="px-2.5 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('أرشيف المستندات') }}</span>
        <h1 class="text-xl font-black text-gray-900 mt-1.5">{{ t('مرفقات المستندات (فواتير، أوامر شراء، مشاريع، عملاء)') }}</h1>
        <p class="text-xs text-gray-500 font-medium">
            {{ t('تُحفظ الملفات في مساحة خاصة بالمنشأة وتُفتح فقط عبر هذه الشاشة بصلاحية محاسبية — لا يوجد رابط عام للملفات.') }}
            {{ t('الحد الأقصى 10 ميغابايت · PDF، صور، Word، Excel، CSV، نص.') }}
        </p>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-xs font-bold">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-xs font-bold">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4">
        <h2 class="text-sm font-black text-[#1F2E4A]">{{ t('رفع مرفق جديد') }}</h2>
        <form method="POST" action="{{ route('erp.attachments.store') }}" enctype="multipart/form-data"
              class="grid grid-cols-1 md:grid-cols-4 gap-3 text-xs items-end">
            @csrf
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('نوع المستند') }}</label>
                <select name="attachable_type" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
                    @foreach($types as $key => $meta)
                        <option value="{{ $key }}">{{ $meta['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('رقم المستند (ID)') }}</label>
                <input name="attachable_id" type="number" min="1" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2 font-mono">
            </div>
            <div>
                <label class="block font-bold text-gray-700 mb-1">{{ t('الملف') }}</label>
                <input name="file" type="file" required class="w-full bg-gray-50 border border-gray-300 rounded-xl px-3 py-2">
            </div>
            <button class="px-4 py-2 bg-[#1F2E4A] text-white rounded-xl font-bold">{{ t('رفع وربط') }}</button>
        </form>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b bg-gray-50 text-xs font-black text-[#1F2E4A]">{{ t('المرفقات المحفوظة (') }}{{ $attachments->count() }})</div>
        <table class="w-full text-xs text-right">
            <thead class="bg-gray-50 font-bold text-gray-600">
                <tr>
                    <th class="p-2.5">{{ t('الملف') }}</th><th>{{ t('المستند') }}</th><th>{{ t('النوع') }}</th><th>{{ t('الحجم') }}</th>
                    <th>{{ t('تاريخ الرفع') }}</th><th>{{ t('إجراء') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse($attachments as $a)
                    <tr>
                        <td class="p-2.5 font-bold text-[#1F2E4A]">{{ $a->file_name }}</td>
                        <td class="font-mono">{{ $a->attachable_id }}</td>
                        <td>{{ t($types[$a->attachable_type]['label'] ?? $a->attachable_type) }}</td>
                        <td class="font-mono">{{ number_format($a->size_bytes / 1024, 1) }} KB</td>
                        <td>{{ \Illuminate\Support\Str::substr((string) $a->created_at, 0, 16) }}</td>
                        <td class="space-x-1 space-x-reverse">
                            <a href="{{ route('erp.attachments.download', $a->id) }}"
                               class="inline-block px-3 py-1 bg-emerald-700 text-white rounded-lg font-bold">{{ t('تنزيل') }}</a>
                            <form method="POST" action="{{ route('erp.attachments.destroy', $a->id) }}" class="inline"
                                  onsubmit="return confirm('{{ t('حذف المرفق وملفه نهائياً؟') }}')">
                                @csrf
                                <button class="px-3 py-1 bg-red-600 text-white rounded-lg font-bold">{{ t('حذف') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-4 text-center text-gray-400">{{ t('لا توجد مرفقات بعد.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
