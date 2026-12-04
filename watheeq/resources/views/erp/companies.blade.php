@extends('layouts.app')

@section('title', 'الشركات والفروع وأسعار الصرف | وثيق ERP')

@section('content')
<div class="space-y-6" dir="rtl">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
        <div class="flex items-center gap-2">
            <a href="{{ route('erp.definitions') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">الضوابط والتعريفات</a>
            <span class="text-xs text-gray-400">/</span>
            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">§13-01 الهيكل القانوني والعملات</span>
        </div>
        <h1 class="text-xl font-black text-gray-900 mt-1">الشركات والفروع وأسعار الصرف</h1>
        <p class="text-xs text-gray-500">العملة الأساسية للمنشأة: <span class="font-bold">{{ $baseCurrency }}</span> — تُحفظ أسعار الصرف بتاريخ سريانها ولا يُعاد كتابة تاريخ سابق.</p>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold p-3 rounded-xl">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold p-3 rounded-xl">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#1F2E4A] text-white px-4 py-3 font-black text-sm">الشركات القانونية</div>
            <table class="w-full text-right text-xs">
                <thead class="bg-gray-50 text-gray-500">
                    <tr>
                        <th class="py-2 px-3">الشركة</th>
                        <th class="py-2 px-3">الرقم الضريبي</th>
                        <th class="py-2 px-3">العملة</th>
                        <th class="py-2 px-3">الحالة</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($companies as $company)
                    <tr class="{{ $company->is_default ? 'bg-amber-50/50' : '' }}">
                        <td class="py-2.5 px-3">
                            <div class="font-bold">{{ $company->name }}</div>
                            <div class="text-[10px] text-gray-400">{{ $company->name_en }}</div>
                        </td>
                        <td class="py-2.5 px-3 font-mono">{{ $company->tax_number ?? '—' }}</td>
                        <td class="py-2.5 px-3">{{ $company->currency }}</td>
                        <td class="py-2.5 px-3">
                            @if($company->is_default)
                                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">الافتراضية</span>
                            @else
                                <span class="px-2 py-0.5 rounded bg-gray-100 text-gray-600 text-[10px] font-bold">فرعية</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-400">لا توجد شركات.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <h2 class="text-sm font-black text-[#1F2E4A] mb-3">إضافة شركة قانونية</h2>
            <form method="POST" action="{{ route('erp.companies.store') }}" class="grid grid-cols-2 gap-2">
                @csrf
                <input name="name" required placeholder="الاسم بالعربية *" class="col-span-2 text-xs p-2 border rounded-lg">
                <input name="name_en" placeholder="الاسم بالإنجليزية" class="text-xs p-2 border rounded-lg">
                <input name="tax_number" placeholder="الرقم الضريبي" class="text-xs p-2 border rounded-lg">
                <input name="commercial_record" placeholder="السجل التجاري" class="text-xs p-2 border rounded-lg">
                <input name="currency" placeholder="العملة (JOD)" maxlength="3" class="text-xs p-2 border rounded-lg">
                <input name="phone" placeholder="الهاتف" class="text-xs p-2 border rounded-lg">
                <input name="address" placeholder="العنوان" class="text-xs p-2 border rounded-lg">
                <button type="submit" class="col-span-2 py-2 bg-[#1F2E4A] text-white text-xs font-bold rounded-lg">حفظ الشركة</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#343A40] text-white px-4 py-3 font-black text-sm">الفروع</div>
            <table class="w-full text-right text-xs">
                <thead class="bg-gray-50 text-gray-500">
                    <tr>
                        <th class="py-2 px-3">الكود</th>
                        <th class="py-2 px-3">الفرع</th>
                        <th class="py-2 px-3">الشركة</th>
                        <th class="py-2 px-3">الحالة</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($branches as $branch)
                    <tr>
                        <td class="py-2.5 px-3 font-mono">{{ $branch->code }}</td>
                        <td class="py-2.5 px-3 font-bold">{{ $branch->name }}</td>
                        <td class="py-2.5 px-3 text-gray-600">{{ $branch->company_name ?? '—' }}</td>
                        <td class="py-2.5 px-3">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $branch->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-500' }}">
                                {{ $branch->is_active ? 'نشط' : 'موقوف' }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-400">لا توجد فروع.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <h2 class="text-sm font-black text-[#1F2E4A] mb-3">إضافة فرع</h2>
            <form method="POST" action="{{ route('erp.branches.store') }}" class="grid grid-cols-2 gap-2">
                @csrf
                <select name="company_id" required class="col-span-2 text-xs p-2 border rounded-lg">
                    <option value="">— الشركة —</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                    @endforeach
                </select>
                <input name="name" required placeholder="اسم الفرع *" class="text-xs p-2 border rounded-lg">
                <input name="code" placeholder="الكود (تلقائي)" class="text-xs p-2 border rounded-lg">
                <input name="manager" placeholder="مدير الفرع" class="text-xs p-2 border rounded-lg">
                <input name="phone" placeholder="الهاتف" class="text-xs p-2 border rounded-lg">
                <input name="address" placeholder="العنوان" class="col-span-2 text-xs p-2 border rounded-lg">
                <label class="col-span-2 flex items-center gap-2 text-xs font-bold text-gray-600">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded"> فرع نشط
                </label>
                <button type="submit" class="col-span-2 py-2 bg-[#343A40] text-white text-xs font-bold rounded-lg">حفظ الفرع</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="bg-[#35573E] text-white px-4 py-3 font-black text-sm">سجل أسعار الصرف</div>
            <table class="w-full text-right text-xs">
                <thead class="bg-gray-50 text-gray-500">
                    <tr>
                        <th class="py-2 px-3">العملة</th>
                        <th class="py-2 px-3">السعر مقابل {{ $baseCurrency }}</th>
                        <th class="py-2 px-3">تاريخ السريان</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rates as $rate)
                    <tr>
                        <td class="py-2.5 px-3 font-bold">{{ $rate->currency }}</td>
                        <td class="py-2.5 px-3 font-mono">{{ number_format((float) $rate->rate, 6) }}</td>
                        <td class="py-2.5 px-3 text-gray-600">{{ $rate->effective_from }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" class="py-6 text-center text-gray-400">لا توجد أسعار صرف مسجلة (العملة الأساسية فقط).</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <h2 class="text-sm font-black text-[#1F2E4A] mb-3">تسجيل سعر صرف</h2>
            <form method="POST" action="{{ route('erp.exchange_rates.store') }}" class="space-y-2">
                @csrf
                <input name="currency" required maxlength="3" placeholder="USD" class="w-full text-xs p-2 border rounded-lg uppercase">
                <input name="rate" required type="number" step="0.000001" min="0.000001" placeholder="0.708000" class="w-full text-xs p-2 border rounded-lg">
                <input name="effective_from" type="date" value="{{ date('Y-m-d') }}" class="w-full text-xs p-2 border rounded-lg">
                <button type="submit" class="w-full py-2 bg-[#35573E] text-white text-xs font-bold rounded-lg">حفظ السعر</button>
            </form>
            <p class="text-[10px] text-gray-400 mt-2 leading-5">السعر = كم وحدة من {{ $baseCurrency }} تساوي وحدة واحدة من العملة الأجنبية.</p>
        </div>
    </div>
</div>
@endsection
