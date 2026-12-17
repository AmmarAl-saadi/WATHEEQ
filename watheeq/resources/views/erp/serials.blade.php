@extends('layouts.app')

@section('title', 'متابعة الأرقام التسلسلية للأصناف | وثيق ERP')

@section('content')
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('erp.products') }}" class="text-xs font-bold text-[#1F2E4A] hover:underline">{{ t('الأصناف والمخزون') }}</a>
                <span class="text-xs text-gray-400">/</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A]">{{ t('الأرقام التسلسلية') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('تتبّع الأرقام التسلسلية (Serial / IMEI)') }}</h1>
            <p class="text-xs text-gray-500">{{ t('كل رقم تسلسلي يُسجَّل عند الاستلام ويُستهلك مرة واحدة عند البيع، ويُعاد للمخزون تلقائياً عند عكس الفاتورة.') }}</p>
        </div>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold p-3 rounded-xl">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold p-3 rounded-xl">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-3 gap-3">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('متاح في المخزون') }}</span>
            <h3 class="text-lg font-black text-emerald-700 mt-1">{{ number_format($summary['available']) }}</h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('محجوز') }}</span>
            <h3 class="text-lg font-black text-amber-600 mt-1">{{ number_format($summary['reserved']) }}</h3>
        </div>
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <span class="text-[11px] font-bold text-gray-500">{{ t('مباع (تم تسليمه)') }}</span>
            <h3 class="text-lg font-black text-[#1F2E4A] mt-1">{{ number_format($summary['sold']) }}</h3>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 no-print">
        <div class="lg:col-span-1 bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <h2 class="text-sm font-black text-[#1F2E4A] mb-3">{{ t('تسجيل أرقام تسلسلية مستلمة') }}</h2>
            <form method="POST" action="{{ route('erp.serials.store') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-[11px] font-bold mb-1">{{ t('الصنف') }}</label>
                    <select name="product_id" required class="w-full text-xs p-2 border rounded-lg bg-gray-50">
                        <option value="">{{ t('— اختر الصنف —') }}</option>
                        @foreach($products as $p)
                            <option value="{{ $p->id }}" {{ (string) old('product_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->code }} — {{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold mb-1">{{ t('الأرقام التسلسلية (سطر أو فاصلة لكل رقم)') }}</label>
                    <textarea name="serials" rows="5" required class="w-full text-xs p-2 border rounded-lg bg-gray-50 font-mono" placeholder="SN-0001&#10;SN-0002"></textarea>
                </div>
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white text-xs font-bold rounded-lg shadow transition">
                    {{ t('تسجيل الأرقام') }}
                </button>
            </form>
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <form method="GET" class="p-3 border-b border-gray-100 flex flex-wrap gap-2 items-end">
                <div>
                    <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('بحث بالرقم') }}</label>
                    <input type="text" name="q" value="{{ request('q') }}" class="text-xs p-2 border rounded-lg w-40" placeholder="SN-...">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('الحالة') }}</label>
                    <select name="status" class="text-xs p-2 border rounded-lg">
                        <option value="">{{ t('الكل') }}</option>
                        <option value="available" {{ request('status') === 'available' ? 'selected' : '' }}>{{ t('متاح') }}</option>
                        <option value="reserved" {{ request('status') === 'reserved' ? 'selected' : '' }}>{{ t('محجوز') }}</option>
                        <option value="sold" {{ request('status') === 'sold' ? 'selected' : '' }}>{{ t('مباع') }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-500 mb-1">{{ t('الصنف') }}</label>
                    <select name="product_id" class="text-xs p-2 border rounded-lg">
                        <option value="">{{ t('الكل') }}</option>
                        @foreach($products as $p)
                            <option value="{{ $p->id }}" {{ (string) request('product_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-xs font-bold rounded-lg">{{ t('تصفية') }}</button>
            </form>

            <div class="overflow-x-auto w-full max-w-full">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white font-bold">
                        <tr>
                            <th class="py-3 px-4">{{ t('الرقم التسلسلي') }}</th>
                            <th class="py-3 px-4">{{ t('الصنف') }}</th>
                            <th class="py-3 px-4">{{ t('الحالة') }}</th>
                            <th class="py-3 px-4">{{ t('المستند المرتبط') }}</th>
                            <th class="py-3 px-4">{{ t('تاريخ التسجيل') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 font-medium">
                        @forelse($list as $row)
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 font-mono font-bold text-[#1F2E4A]">{{ $row->serial_no }}</td>
                            <td class="py-3 px-4">{{ $row->product_name ?? '—' }} <span class="text-[10px] text-gray-400">{{ $row->product_code }}</span></td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold
                                    {{ $row->status === 'available' ? 'bg-emerald-100 text-emerald-800' : ($row->status === 'sold' ? 'bg-[#1F2E4A]/10 text-[#1F2E4A]' : 'bg-amber-100 text-amber-800') }}">
                                    {{ $row->status === 'available' ? t('متاح') : ($row->status === 'sold' ? t('مباع') : t('محجوز')) }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-gray-600">{{ $row->reference_type ? $row->reference_type . ' #' . $row->reference_id : '—' }}</td>
                            <td class="py-3 px-4 text-gray-500">{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('Y-m-d') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد أرقام تسلسلية مسجلة بعد.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $list->links() }}</div>
        </div>
    </div>
</div>
@endsection
