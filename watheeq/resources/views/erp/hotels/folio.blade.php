@extends('layouts.app')

@section('title', t('كشف حساب وفاتورة النزيل | وثيق ERP'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
    $companyName = (app()->getLocale() === 'en' && !empty($tenant->name_en))
        ? $tenant->name_en
        : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $isCheckedOut = $booking->status === 'checked_out';
    $isCancelled = $booking->status === 'cancelled';
    $canOperate = !$isCheckedOut && !$isCancelled;
@endphp

<style>
    @media print {
        @page { size: A4 portrait; margin: 12mm; }
        .no-print { display: none !important; }
        #printableFolioArea {
            box-shadow: none !important;
            border: 1px solid #cbd5e1 !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 16px !important;
        }
    }
</style>

<div class="space-y-5 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Top Action Bar -->
    <div class="bg-white p-4 rounded-2xl border border-gray-200 shadow-sm flex flex-wrap justify-between items-center gap-3 no-print">
        <div class="flex items-center gap-3 flex-wrap">
            <span class="px-2.5 py-1 rounded-lg bg-[#1F2E4A] text-white font-bold text-xs">{{ t('كشف حساب النزيل (Guest Folio)') }}</span>
            <span class="font-mono font-black text-base text-[#1F2E4A]">{{ $booking->booking_no }}</span>
            @if($isCheckedOut)
                <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[11px] border border-emerald-200">{{ t('تمت المغادرة والتسوية') }}</span>
            @elseif($isCancelled)
                <span class="px-2.5 py-0.5 rounded-full bg-gray-100 text-gray-700 font-bold text-[11px] border border-gray-200">{{ t('ملغى') }}</span>
            @else
                <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[11px] border border-rose-200">{{ t('نزيل مقيم (Checked-in)') }}</span>
            @endif
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="watheeqPrint('printableFolioArea', 'a4')" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl font-bold shadow-sm transition cursor-pointer">
                {{ t('طباعة كشف النزيل (A4)') }}
            </button>
            <button type="button" onclick='openJournalEntryModal("hotel_booking", {{ (int) $booking->id }}, @json($booking->booking_no))' class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded-xl font-bold border border-slate-300 transition cursor-pointer">
                {{ t('عرض القيد المحاسبي') }}
            </button>
            <a href="{{ route('erp.hotels') }}" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl font-bold border transition">
                {{ t('لوحة الغرف (Room Rack)') }}
            </a>
        </div>
    </div>

    <!-- Printable A4 Folio Document -->
    <div id="printableFolioArea" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 max-w-4xl mx-auto space-y-6">
        <!-- Letterhead -->
        <div class="border-b-2 border-[#1F2E4A] pb-4 flex flex-col sm:flex-row justify-between items-start gap-4">
            <div class="space-y-1">
                <h1 class="text-xl font-black text-[#1F2E4A]">{{ $companyName }}</h1>
                @if(!empty($tenant->tax_number))
                    <div class="text-[11px] text-gray-600">{{ t('الرقم الضريبي:') }} <span class="font-mono font-bold">{{ $tenant->tax_number }}</span></div>
                @endif
                @if(!empty($tenant->phone) || !empty($tenant->address))
                    <div class="text-[11px] text-gray-500">
                        @if(!empty($tenant->phone))<span>{{ t('هاتف:') }} {{ $tenant->phone }}</span>@endif
                        @if(!empty($tenant->phone) && !empty($tenant->address)) <span>·</span> @endif
                        @if(!empty($tenant->address))<span>{{ $tenant->address }}</span>@endif
                    </div>
                @endif
            </div>
            <div class="text-start sm:text-end space-y-1">
                <div class="inline-block px-3 py-1 bg-[#1F2E4A] text-white font-bold rounded text-xs">
                    {{ t('فاتورة وكشف حساب نزيل (Guest Folio)') }}
                </div>
                <div class="font-mono font-black text-sm text-gray-900">{{ $booking->booking_no }}</div>
                <div class="text-[11px] text-gray-500 font-mono">{{ t('تاريخ الطباعة:') }} {{ date('Y-m-d H:i') }}</div>
            </div>
        </div>

        <!-- Guest & Stay Metadata Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 bg-gray-50 border border-gray-200 rounded-xl p-4 text-xs">
            <div>
                <span class="block text-[10px] text-gray-500 font-semibold">{{ t('اسم النزيل') }}</span>
                <strong class="text-gray-900 text-sm">{{ $booking->guest_name }}</strong>
            </div>
            <div>
                <span class="block text-[10px] text-gray-500 font-semibold">{{ t('رقم الهاتف') }}</span>
                <strong class="font-mono text-gray-800">{{ $booking->guest_phone ?: ($guestRecord->phone ?? '-') }}</strong>
            </div>
            <div>
                <span class="block text-[10px] text-gray-500 font-semibold">{{ t('الرقم الوطني') }}</span>
                <strong class="font-mono text-gray-800">{{ $guestRecord->national_id ?? '-' }}</strong>
            </div>
            <div>
                <span class="block text-[10px] text-gray-500 font-semibold">{{ t('رقم الغرفة') }}</span>
                <strong class="font-mono text-[#1F2E4A]">{{ $booking->room_number }} ({{ $booking->room_type }})</strong>
            </div>
            <div>
                <span class="block text-[10px] text-gray-500 font-semibold">{{ t('فترة الإقامة') }}</span>
                <strong class="font-mono text-gray-800">{{ $booking->check_in }} → {{ $booking->check_out }}</strong>
            </div>
            <div>
                <span class="block text-[10px] text-gray-500 font-semibold">{{ t('عدد الليالي / سعر الليلة') }}</span>
                <strong class="font-mono text-gray-800">{{ $nights }} × {{ number_format($nightlyRate, 3) }} {{ $currency }}</strong>
            </div>
        </div>

        <!-- Itemized Folio Statement Table -->
        <div class="border border-gray-200 rounded-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-start border-collapse">
                    <thead class="bg-[#1F2E4A] text-white text-[11px]">
                        <tr>
                            <th class="p-2.5 text-center w-10">#</th>
                            <th class="p-2.5 text-start">{{ t('التاريخ') }}</th>
                            <th class="p-2.5 text-start">{{ t('البيان والشرح التفصيلي') }}</th>
                            <th class="p-2.5 text-center">{{ t('النوع') }}</th>
                            <th class="p-2.5 text-end">{{ t('المبلغ') }} ({{ $currency }})</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <tr class="bg-slate-50/60">
                            <td class="p-2.5 text-center font-mono text-gray-500">1</td>
                            <td class="p-2.5 font-mono text-gray-700">{{ $booking->check_in }}</td>
                            <td class="p-2.5 font-bold text-gray-900">
                                {{ t('رسوم الإقامة الفندقية') }} — {{ t('غرفة') }} {{ $booking->room_number }} ({{ $nights }} {{ t('ليلة') }} × {{ number_format($nightlyRate, 3) }} {{ $currency }})
                            </td>
                            <td class="p-2.5 text-center">
                                <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 text-[10px] font-bold">{{ t('إقامة') }}</span>
                            </td>
                            <td class="p-2.5 text-end font-mono font-bold text-gray-900">{{ number_format($roomTotal, 3) }}</td>
                        </tr>
                        @forelse($extraCharges as $idx => $chg)
                            <tr>
                                <td class="p-2.5 text-center font-mono text-gray-500">{{ $idx + 2 }}</td>
                                <td class="p-2.5 font-mono text-gray-700">{{ $chg['date'] ?? date('Y-m-d') }}</td>
                                <td class="p-2.5 font-semibold text-gray-800">{{ $chg['description'] ?? '' }}</td>
                                <td class="p-2.5 text-center">
                                    <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">{{ t('رسوم إضافية') }}</span>
                                </td>
                                <td class="p-2.5 text-end font-mono font-bold text-gray-900">{{ number_format((float) ($chg['amount'] ?? 0), 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-3 text-center text-gray-400 text-[11px]">{{ t('لا توجد رسوم خدمات إضافية مسجلة على هذا الحجز.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Totals Summary -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
            @php
                $bookingStatusLabels = [
                    'confirmed' => t('مؤكد'),
                    'checked_in' => t('نزيل مقيم (Checked-in)'),
                    'checked_out' => t('تمت المغادرة والتسوية'),
                    'cancelled' => t('ملغى'),
                ];
                $roomStatusLabels = [
                    'available' => t('شاغرة وجاهزة'),
                    'occupied' => t('مشغولة'),
                    'cleaning' => t('تحت التنظيف'),
                    'maintenance' => t('تحت الصيانة'),
                ];
            @endphp
            <div class="bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-1.5 text-[11px] text-gray-600">
                <div class="font-bold text-gray-800">{{ t('حالة الحساب الفندقي:') }}</div>
                <div>{{ t('حالة الحجز:') }} <strong class="text-gray-900">{{ $bookingStatusLabels[$booking->status ?? ''] ?? ($booking->status ?? '-') }}</strong></div>
                <div>{{ t('حالة الغرفة الحالية:') }} <strong class="text-gray-900">{{ $roomStatusLabels[$booking->room_status ?? ''] ?? ($booking->room_status ?? '-') }}</strong></div>
            </div>
            <div class="border border-gray-200 rounded-xl overflow-hidden">
                <div class="p-3.5 space-y-2 text-xs bg-white">
                    <div class="flex justify-between">
                        <span class="text-gray-600">{{ t('إجمالي الإقامة:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($roomTotal, 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">{{ t('إجمالي الرسوم الإضافية:') }}</span>
                        <span class="font-mono font-bold">{{ number_format($extraTotal, 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between border-t pt-2 font-bold text-gray-900">
                        <span>{{ t('إجمالي الفاتورة المستحق:') }}</span>
                        <span class="font-mono">{{ number_format($totalAmount, 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between text-emerald-700 font-bold">
                        <span>{{ t('المدفوع حتى الآن:') }}</span>
                        <span class="font-mono">{{ number_format($paidAmount, 3) }} {{ $currency }}</span>
                    </div>
                    <div class="flex justify-between border-t-2 border-[#1F2E4A] pt-2 text-sm font-black {{ $remainingBalance > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                        <span>{{ t('المتبقي للدفع:') }}</span>
                        <span class="font-mono">{{ number_format($remainingBalance, 3) }} {{ $currency }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Print Signatures -->
        <div class="grid grid-cols-2 gap-6 pt-6 text-center text-[11px] text-gray-600 border-t border-dashed border-gray-300">
            <div>
                <div class="font-bold mb-8">{{ t('توقيع الاستقبال / المحاسب') }}</div>
                <div class="border-t border-dashed border-gray-400 pt-1">{{ t('الاسم والتوقيع') }}</div>
            </div>
            <div>
                <div class="font-bold mb-8">{{ t('توقيع النزيل') }}</div>
                <div class="border-t border-dashed border-gray-400 pt-1">{{ $booking->guest_name }}</div>
            </div>
        </div>
    </div>

    <!-- Interactive Operations: Add Extra Charge & Checkout Settlement -->
    @if($canOperate)
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-4xl mx-auto no-print">

            <!-- Add Extra Charge -->
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-3">
                <div class="border-b pb-2">
                    <h3 class="font-black text-sm text-[#1F2E4A]">{{ t('+ إضافة رسوم إضافية على الفاتورة') }}</h3>
                    <p class="text-[11px] text-gray-500">{{ t('مطعم، خدمة غرف، غسيل، مينى بار أو تمديد خدمات — يرحل قيداً محاسبياً متوازناً') }}</p>
                </div>
                <form method="POST" action="{{ route('erp.hotels.bookings.charges.store', $booking->id) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('وصف الخدمة / الرسم الإضافي:') }}</label>
                        <input type="text" name="description" required value="{{ old('description') }}" placeholder="{{ t('مثال: خدمة غرف / عشاء مطعم') }}" class="w-full border rounded-lg px-3 py-2 font-bold">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('المبلغ') }} ({{ $currency }}):</label>
                            <input type="number" step="0.001" min="0.001" name="amount" required value="{{ old('amount') }}" placeholder="0.000" class="w-full border rounded-lg px-3 py-2 font-mono font-bold">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('التاريخ') }}:</label>
                            <input type="date" name="charge_date" value="{{ old('charge_date', date('Y-m-d')) }}" class="w-full border rounded-lg px-3 py-2 font-mono">
                        </div>
                    </div>
                    <button type="submit" class="w-full py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl font-bold shadow-sm transition cursor-pointer">
                        {{ t('إضافة الرسم وترحيل القيد') }}
                    </button>
                </form>
            </div>

            <!-- Checkout & Settlement -->
            <div class="bg-white rounded-2xl border border-emerald-200 shadow-sm p-5 space-y-3">
                <div class="border-b pb-2">
                    <h3 class="font-black text-sm text-emerald-800">{{ t('تسوية الحساب وتسجيل المغادرة (Checkout)') }}</h3>
                    <p class="text-[11px] text-gray-500">{{ t('تحصيل الرصيد المتبقي، ترحيل قيد التسوية، وإغلاق الحجز وتحويل الغرفة للتنظيف') }}</p>
                </div>
                <form method="POST" action="{{ route('erp.hotels.bookings.checkout', $booking->id) }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('مبلغ التحصيل عند المغادرة') }} ({{ $currency }}):</label>
                            <input type="number" step="0.001" min="0" name="payment_amount" value="{{ old('payment_amount', number_format($remainingBalance, 3, '.', '')) }}" class="w-full border rounded-lg px-3 py-2 font-mono font-bold">
                        </div>
                        <div>
                            <label class="block font-bold text-gray-700 mb-1">{{ t('طريقة الدفع') }}:</label>
                            <select name="payment_method" class="w-full border rounded-lg px-3 py-2 font-bold">
                                <option value="cash">{{ t('نقدي') }}</option>
                                <option value="card">{{ t('بطاقة') }}</option>
                                <option value="bank">{{ t('بنك') }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('حالة الغرفة بعد المغادرة:') }}</label>
                        <select name="room_status" class="w-full border rounded-lg px-3 py-2 font-bold">
                            <option value="cleaning" selected>{{ t('صيانة / تنظيف') }}</option>
                            <option value="available">{{ t('شاغرة') }}</option>
                        </select>
                    </div>
                    <button type="submit" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold shadow-sm transition cursor-pointer">
                        {{ t('تسجيل المغادرة وتسوية الحساب') }}
                    </button>
                </form>
            </div>

        </div>
    @endif

    <!-- Linked Journal Entries -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 max-w-4xl mx-auto space-y-3 no-print">
        <h3 class="font-black text-sm text-[#1F2E4A]">{{ t('القيود المحاسبية المرتبطة بالحجز') }}</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-start border-collapse">
                <thead class="bg-gray-100 text-gray-700 text-[11px]">
                    <tr>
                        <th class="p-2">{{ t('رقم السند') }}</th>
                        <th class="p-2">{{ t('التاريخ') }}</th>
                        <th class="p-2">{{ t('نوع الحركة') }}</th>
                        <th class="p-2">{{ t('البيان والشرح التفصيلي') }}</th>
                        <th class="p-2 text-end">{{ t('المبلغ') }} ({{ $currency }})</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($journalEntries as $je)
                        <tr class="hover:bg-gray-50">
                            <td class="p-2 font-mono font-bold text-[#1F2E4A]">{{ $je->entry_no }}</td>
                            <td class="p-2 font-mono text-gray-600">{{ $je->date }}</td>
                            <td class="p-2 font-mono text-[11px]">{{ $je->source_type }}</td>
                            <td class="p-2 text-gray-800">{{ $je->narration }}</td>
                            <td class="p-2 text-end font-mono font-bold">{{ number_format((float) ($je->total_debit ?? 0), 3) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-4 text-center text-gray-400">{{ t('لا توجد قيود محاسبية مرتبطة بهذا الحجز.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
