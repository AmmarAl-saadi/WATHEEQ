@extends('layouts.app')

@section('title', t('إدارة الفنادق والضيافة | وثيق ERP'))

@section('content')
@php
    $currency = $tenant->currency ?? 'JOD';
@endphp
<div class="space-y-6" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">

    <!-- Header & Action Bar -->
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('نظام إدارة الفنادق والشقق') }}</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[#1F2E4A]/10 text-[#1F2E4A] border border-[#1F2E4A]/20">{{ t('إدارة الفنادق') }}</span>
            </div>
            <h1 class="text-xl font-black text-gray-900 mt-1">{{ t('إدارة الفنادق: الغرف، الحجوزات، وسجل النزلاء') }}</h1>
            <p class="text-xs text-gray-500">{{ t('متابعة فورية لحالة الغرف، تسجيل الدخول/المغادرة، والفواتير والتحصيلات وسجل النزلاء') }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('erp.hotels.guests') }}" class="px-4 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('سجل واستعلام النزلاء (Guests)') }}
            </a>
            <button onclick="document.getElementById('newRoomModal').classList.remove('hidden')" class="px-4 py-2 bg-sky-700 hover:bg-sky-800 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ إضافة غرفة / جناح') }}
            </button>
            <button onclick="openHotelBookingModal(null)" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-sm">
                {{ t('+ تسكين وحجز غرفة') }}
            </button>
            <button onclick="window.print()" class="px-4 py-2 border border-gray-300 hover:bg-gray-50 text-gray-700 rounded-xl text-xs font-bold transition">
                {{ t('طباعة تقرير الإشغال (A4)') }}
            </button>
        </div>
    </div>

    <!-- Quick KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('إجمالي الغرف') }}</div>
            <div class="text-2xl font-black text-gray-900">{{ count($rooms) }} <span class="text-xs font-normal text-gray-600">{{ t('غرفة/جناح') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('كامل الطاقة الاستيعابية') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('الغرف المشغولة حالياً') }}</div>
            <div class="text-2xl font-black text-rose-600">{{ $occupiedCount }} <span class="text-xs font-normal text-gray-600">{{ t('مشغولة') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('نسبة الإشغال') }} {{ count($rooms) > 0 ? round(($occupiedCount/count($rooms))*100) : 0 }}%</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('الغرف الشاغرة الجاهزة') }}</div>
            <div class="text-2xl font-black text-emerald-600">{{ $availableCount }} <span class="text-xs font-normal text-gray-600">{{ t('شاغرة') }}</span></div>
            <div class="text-[11px] text-gray-400 mt-1">{{ t('جاهزة لاستقبال النزلاء') }}</div>
        </div>

        <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
            <div class="text-xs text-gray-500 font-semibold mb-1">{{ t('ذمم فندقية جارية (المتبقي للتحصيل)') }}</div>
            <div class="text-2xl font-black text-[#1F2E4A]">{{ number_format((float) ($openReceivableBalance ?? 0), 3) }} <span class="text-xs font-normal text-gray-600">{{ $currency }}</span></div>
            <div class="text-[11px] text-gray-500 mt-1">{{ t('إجمالي الإيرادات النشطة:') }} {{ number_format((float) ($totalRevenue ?? $totalRev ?? 0), 3) }} {{ $currency }}</div>
        </div>
    </div>

    <!-- 3 Master Modules of watheeq Hotels -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 no-print">

        <!-- Card 1: تعريفات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('1. تعريفات الفندق') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('غرف') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.hotels.guests') }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سجل وقائمة النزلاء') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('استعلام') }}</span>
                </a>
                <a href="#roomRackSection" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• الغرف ومخطط الطوابق') }}</span>
                    <span class="text-[9px] text-gray-400">{{ t('مخطط') }}</span>
                </a>
                <a href="#roomRackSection" onclick="document.getElementById('newRoomModal').classList.remove('hidden')" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• تعديل وإضافة أسعار الغرف') }}</span>
                    <span class="text-[9px] text-amber-600 font-bold">{{ t('تسعير') }}</span>
                </a>
                <a href="#roomRackSection" class="block p-1 rounded hover:bg-gray-50">{{ t('• أنواع الغرف والأجنحة') }}</a>
                <a href="#roomRackSection" class="block p-1 rounded hover:bg-gray-50">{{ t('• محتويات الغرف والرهن والأوراق الثبوتية') }}</a>
            </div>
        </div>

        <!-- Card 2: الخصائص العامة -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('2. الخصائص العامة') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-gray-100 text-gray-600">{{ t('سياسات') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <a href="{{ route('erp.settings.preferences') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• وقت تسجيل الدخول والخروج الرسمي (Check-in/out)') }}</a>
                <a href="{{ route('erp.settings.preferences') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سياسات التأمين والضمان المالي') }}</a>
                <a href="#roomRackSection" class="block p-1 rounded hover:bg-gray-50">{{ t('• جدول تنظيف وصيانة الغرف اليومي') }}</a>
            </div>
        </div>

        <!-- Card 3: الحجوزات والعمليات -->
        <div class="bg-white rounded-xl border border-gray-200 p-4 shadow-sm space-y-2.5">
            <div class="flex items-center justify-between border-b pb-1.5">
                <h3 class="text-xs font-black text-[#1F2E4A]">{{ t('3. الحجوزات والعمليات') }}</h3>
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">{{ t('تسكين') }}</span>
            </div>
            <div class="space-y-1 text-xs text-gray-700">
                <button type="button" onclick="openHotelBookingModal(null)" class="w-full text-start block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• تسجيل حجز فردي') }}</span>
                    <span class="text-[9px] text-[#1F2E4A] font-bold">{{ t('+ حجز') }}</span>
                </button>
                <a href="{{ route('erp.vouchers.editor', ['type' => 'receipt']) }}" class="block p-1 rounded hover:bg-gray-50 flex justify-between items-center">
                    <span>{{ t('• سند قبض دفعة مسبقة من نزيل') }}</span>
                    <span class="text-[9px] text-emerald-600 font-bold">{{ t('قبض') }}</span>
                </a>
                <a href="{{ route('erp.vouchers.payment_editor') }}" class="block p-1 rounded hover:bg-gray-50">{{ t('• سند دفع / إرجاع تأمين لنزيل') }}</a>
                <a href="#bookingsTableSection" class="block p-1 rounded hover:bg-gray-50">{{ t('• سجل الحجوزات وكشوفات النزلاء (Folios)') }}</a>
            </div>
        </div>

    </div>

    <!-- Visual Interactive Room Rack Grid (شاشة الـ Room Rack التفاعلية) -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-4" id="roomRackSection">
        <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-2 border-b pb-3">
            <div>
                <h3 class="font-bold text-gray-900 text-sm">{{ t('مخطط إشغال الغرف التفاعلي (Live Room Rack)') }}</h3>
                <p class="text-[11px] text-gray-500">{{ t('حالة الغرف والنزلاء والتسكين الفعلي') }}</p>
            </div>
            <div class="flex items-center gap-3 text-xs">
                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span> {{ t('شاغرة') }}</span>
                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span> {{ t('مشغولة') }}</span>
                <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span> {{ t('صيانة / تنظيف') }}</span>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8 gap-3">
            @foreach($rooms as $room)
                @php
                    $roomNumber = is_array($room) ? $room['number'] : $room->room_number;
                    $roomType = is_array($room) ? $room['type'] : $room->room_type;
                    $roomStatus = is_array($room) ? $room['status'] : $room->status;
                    $roomRate = is_array($room) ? $room['rate'] : $room->nightly_rate;
                    $currentGuest = is_array($room) ? ($room['guest'] ?? null) : $room->current_guest;
                    $isOccupied = $roomStatus === 'occupied';
                    $isMaintenance = in_array($roomStatus, ['maintenance', 'cleaning']);
                @endphp
                <div class="rounded-xl border p-3 flex flex-col justify-between transition hover:shadow-md {{ $isOccupied ? 'border-rose-300 bg-rose-50/50' : ($isMaintenance ? 'border-amber-300 bg-amber-50/50' : 'border-emerald-300 bg-emerald-50/50') }}">
                    <div class="flex justify-between items-start">
                        <span class="font-mono font-black text-sm text-gray-900">{{ t('غ') }} {{ $roomNumber }}</span>
                        <span class="w-2 h-2 rounded-full {{ $isOccupied ? 'bg-rose-500' : ($isMaintenance ? 'bg-amber-500' : 'bg-emerald-500') }}"></span>
                    </div>
                    <div class="my-2">
                        <span class="text-[10px] block text-gray-500">{{ $roomType }}</span>
                        @if($isOccupied)
                            <span class="text-xs font-bold text-rose-800 block truncate">{{ $currentGuest ?? t('نزيل') }}</span>
                            <span class="text-[10px] font-mono text-gray-500">{{ t('حالة: مشغولة') }}</span>
                        @else
                            <span class="text-xs font-bold text-emerald-800 block">{{ $isMaintenance ? t('صيانة / تنظيف') : t('شاغرة وجاهزة') }}</span>
                            <span class="text-[10px] font-mono text-gray-500">{{ number_format((float) $roomRate, 3) }} {{ $tenant->currency ?? 'JOD' }} / {{ t('ليلة') }}</span>
                        @endif
                    </div>
                    @php
                        $roomId = is_array($room) ? ($room['id'] ?? null) : ($room->id ?? null);
                        $activeBooking = ($roomId && isset($activeBookingsByRoom)) ? $activeBookingsByRoom->get($roomId) : null;
                    @endphp
                    <div class="space-y-1 no-print">
                        @if($isOccupied && $roomId)
                            @php
                                $activeRemaining = $activeBooking
                                    ? round(max(0.0, (float) ($activeBooking->total_amount ?? 0) - (float) ($activeBooking->paid_amount ?? 0)), 3)
                                    : 0.0;
                            @endphp
                            @if($activeBooking)
                                <a href="{{ route('erp.hotels.bookings.folio', $activeBooking->id) }}" class="block w-full py-1 text-center bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-[10px] font-bold">
                                    {{ $activeRemaining > 0 ? t('تسوية ومغادرة (كشف النزيل)') : t('كشف النزيل') }}
                                </a>
                            @endif
                            @if(!$activeBooking || $activeRemaining <= 0)
                                <form method="POST" action="{{ route('erp.hotels.rooms.status', $roomId) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="cleaning">
                                    <button type="submit" class="w-full py-1 bg-white border border-rose-300 hover:bg-rose-100 text-rose-700 rounded text-[10px] font-bold">
                                        {{ t('مغادرة → تنظيف') }}
                                    </button>
                                </form>
                            @endif
                        @elseif($isMaintenance && $roomId)
                            <form method="POST" action="{{ route('erp.hotels.rooms.status', $roomId) }}">
                                @csrf
                                <input type="hidden" name="status" value="available">
                                <button type="submit" class="w-full py-1 bg-white border border-emerald-300 hover:bg-emerald-100 text-emerald-700 rounded text-[10px] font-bold">
                                    {{ t('تجهيز (متاحة)') }}
                                </button>
                            </form>
                        @else
                            <button type="button" onclick="openHotelBookingModal({{ $roomId ?? 'null' }})" class="w-full py-1 bg-white border border-emerald-300 hover:bg-emerald-100 text-emerald-700 rounded text-[10px] font-bold">
                                {{ t('تسكين سريع') }}
                            </button>
                            @if($roomId)
                                <form method="POST" action="{{ route('erp.hotels.rooms.status', $roomId) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="maintenance">
                                    <button type="submit" class="w-full py-0.5 bg-white/80 border border-amber-200 hover:bg-amber-100 text-amber-800 rounded text-[9px] font-bold">
                                        {{ t('تحويل للصيانة') }}
                                    </button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Bookings & Guest Folios Table -->
    <div id="bookingsTableSection" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 space-y-3">
        <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-2 border-b pb-3">
            <div>
                <h3 class="font-bold text-gray-900 text-sm">{{ t('سجل الحجوزات النشطة وكشوفات النزلاء (Folios)') }}</h3>
                <p class="text-[11px] text-gray-500">{{ t('إدارة الإقامة، إضافة الرسوم الإضافية، طباعة كشف النزيل A4، وتسوية المغادرة') }}</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-mono font-bold text-xs">
                {{ t('العدد:') }} {{ count($bookings) }}
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-start border-collapse text-xs">
                <thead class="bg-[#1F2E4A] text-white text-[11px]">
                    <tr>
                        <th class="p-2.5 text-start">{{ t('رقم الحجز') }}</th>
                        <th class="p-2.5 text-start">{{ t('الغرفة') }}</th>
                        <th class="p-2.5 text-start">{{ t('النزيل') }}</th>
                        <th class="p-2.5 text-center">{{ t('الدخول / المغادرة') }}</th>
                        <th class="p-2.5 text-center">{{ t('الليالي') }}</th>
                        <th class="p-2.5 text-end">{{ t('الإجمالي') }}</th>
                        <th class="p-2.5 text-end">{{ t('المدفوع') }}</th>
                        <th class="p-2.5 text-end">{{ t('المتبقي للدفع') }}</th>
                        <th class="p-2.5 text-center">{{ t('الحالة') }}</th>
                        <th class="p-2.5 text-center no-print">{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @php
                        $bookingStatusMap = [
                            'checked_in' => ['label' => t('مقيم'), 'cls' => 'bg-rose-100 text-rose-800'],
                            'checked_out' => ['label' => t('مغادر'), 'cls' => 'bg-emerald-100 text-emerald-800'],
                            'confirmed' => ['label' => t('مؤكد'), 'cls' => 'bg-sky-100 text-sky-800'],
                            'cancelled' => ['label' => t('ملغى'), 'cls' => 'bg-gray-200 text-gray-700'],
                        ];
                    @endphp
                    @forelse($bookings as $b)
                        @php
                            $bTotal = round((float) ($b->total_amount ?? 0), 3);
                            $bPaid = round((float) ($b->paid_amount ?? 0), 3);
                            $bRem = round(max(0.0, $bTotal - $bPaid), 3);
                            $bStInfo = $bookingStatusMap[$b->status ?? ''] ?? ['label' => t((string) ($b->status ?? '')), 'cls' => 'bg-gray-100 text-gray-700'];
                        @endphp
                        <tr class="hover:bg-gray-50 transition">
                            <td class="p-2.5 font-mono font-bold text-[#1F2E4A]">{{ $b->booking_no }}</td>
                            <td class="p-2.5 font-mono font-bold">{{ $b->room_number }} <span class="font-sans font-normal text-gray-500">({{ $b->room_type }})</span></td>
                            <td class="p-2.5">
                                <div class="font-bold text-gray-900">{{ $b->guest_name }}</div>
                                @if(!empty($b->guest_phone))
                                    <div class="text-[10px] font-mono text-gray-500"><span dir="ltr" class="inline-block">{{ $b->guest_phone }}</span></div>
                                @endif
                            </td>
                            <td class="p-2.5 text-center font-mono text-[11px] text-gray-700"><span dir="ltr" class="inline-block">{{ $b->check_in }} → {{ $b->check_out }}</span></td>
                            <td class="p-2.5 text-center font-mono font-bold">{{ $b->nights }}</td>
                            <td class="p-2.5 text-end font-mono font-bold text-gray-900">{{ number_format($bTotal, 3) }}</td>
                            <td class="p-2.5 text-end font-mono text-emerald-700 font-bold">{{ number_format($bPaid, 3) }}</td>
                            <td class="p-2.5 text-end font-mono font-bold {{ $bRem > 0 ? 'text-rose-700' : 'text-gray-500' }}">{{ number_format($bRem, 3) }}</td>
                            <td class="p-2.5 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $bStInfo['cls'] }}">{{ $bStInfo['label'] }}</span>
                            </td>
                            <td class="p-2.5 text-center no-print">
                                <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                    <a href="{{ route('erp.hotels.bookings.folio', $b->id) }}" class="px-2.5 py-1 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded text-[10px] font-bold transition">
                                        {{ t('كشف النزيل') }}
                                    </a>
                                    @if($b->status === 'checked_in')
                                        <form method="POST" action="{{ route('erp.hotels.bookings.checkout', $b->id) }}" class="inline m-0">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[10px] font-bold transition cursor-pointer">
                                                {{ t('مغادرة وتسوية') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="p-6 text-center text-gray-400 font-bold">{{ t('لا توجد حجوزات فندقية مسجلة بعد.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal to Add Booking -->
    <div id="newBookingModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-2xl max-w-lg w-full p-5 space-y-4 shadow-2xl border border-gray-200 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b pb-2">
                <h3 class="font-black text-[#1F2E4A] text-base">{{ t('تسجيل حجز وتسكين نزيل جديد') }}</h3>
                <button type="button" onclick="document.getElementById('newBookingModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-lg">✕</button>
            </div>
            <form method="POST" action="{{ route('erp.hotels.store') }}" class="space-y-3">
                @csrf
                @if(isset($guests) && $guests->count() > 0)
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('اختيار من سجل النزلاء (اختياري):') }}</label>
                        <select name="guest_id" id="bookingGuestSelect" onchange="fillBookingGuest()" class="w-full border rounded px-3 py-1.5 font-bold bg-slate-50">
                            <option value="">{{ t('-- نزيل جديد / إدخال يدوي --') }}</option>
                            @foreach($guests as $g)
                                <option
                                    value="{{ $g->id }}"
                                    data-name="{{ $g->name }}"
                                    data-nid="{{ $g->national_id ?? '' }}"
                                    data-phone="{{ $g->phone ?? '' }}"
                                    data-blacklisted="{{ !empty($g->is_blacklisted) ? '1' : '0' }}"
                                    {{ (string) old('guest_id', request()->query('guest_id')) === (string) $g->id ? 'selected' : '' }}
                                >
                                    {{ $g->guest_no }} — {{ $g->name }} @if(!empty($g->is_blacklisted)) [{{ t('محظور (Blacklisted)') }}] @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div id="bookingBlacklistAlert" class="hidden p-2.5 rounded-lg bg-rose-50 border border-rose-300 text-rose-800 text-xs font-bold">
                    {{ t('تحذير: هذا النزيل مدرج في القائمة السوداء (Blacklist) ولا يمكن تسكينه.') }}
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('اسم النزيل الكامل:') }}</label>
                    <input type="text" name="guest_name" id="bookingGuestName" required value="{{ old('guest_name') }}" placeholder="{{ t('الاسم الرباعي') }}" class="w-full border rounded px-3 py-1.5 font-bold">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الرقم الوطني / جواز السفر:') }}</label>
                        <input type="text" name="national_id" id="bookingGuestNid" value="{{ old('national_id') }}" placeholder="{{ t('رقم الإثبات') }}" class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('رقم الهاتف:') }}</label>
                        <input type="text" name="phone" id="bookingGuestPhone" value="{{ old('phone') }}" placeholder="079..." class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('اختر الغرفة:') }}</label>
                        <select name="room_id" id="bookingRoomSelect" onchange="syncBookingRoomRate()" class="w-full border rounded px-3 py-1.5 font-bold font-mono">
                            @foreach($rooms as $r)
                                @php
                                    $rStatus = is_array($r) ? ($r['status'] ?? '') : ($r->status ?? '');
                                    $rNum = is_array($r) ? ($r['number'] ?? $r['room_number'] ?? '') : ($r->room_number ?? $r->number ?? '');
                                    $rType = is_array($r) ? ($r['type'] ?? $r['room_type'] ?? '') : ($r->room_type ?? $r->type ?? '');
                                    $rRate = (float) (is_array($r) ? ($r['rate'] ?? $r['nightly_rate'] ?? 50) : ($r->nightly_rate ?? $r->rate ?? 50));
                                    $rId = is_array($r) ? ($r['id'] ?? '') : ($r->id ?? '');
                                @endphp
                                @if($rStatus === 'available' || $rStatus === 'vacant')
                                    <option value="{{ $rId }}" data-rate="{{ number_format($rRate, 3, '.', '') }}">{{ t('غرفة') }} {{ $rNum }} ({{ $rType }} - {{ number_format($rRate, 3) }} {{ $tenant->currency ?? 'JOD' }})</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('سعر الليلة') }} ({{ $currency }}):</label>
                        <input type="number" step="0.001" min="0" name="rate" id="bookingRateInput" value="{{ old('rate', '50.000') }}" class="w-full border rounded px-3 py-1.5 font-mono font-bold">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ الدخول:') }}</label>
                        <input type="date" name="check_in" value="{{ old('check_in', date('Y-m-d')) }}" class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ المغادرة المتوقع:') }}</label>
                        <input type="date" name="check_out" value="{{ old('check_out', date('Y-m-d', strtotime('+2 days'))) }}" class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-gray-700 mb-1">{{ t('الدفعة النقدية المستلمة') }} ({{ $currency }}):</label>
                    <input type="number" step="0.001" min="0" name="paid_amount" value="{{ old('paid_amount', '0') }}" class="w-full border rounded px-3 py-1.5 font-mono font-bold">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t">
                    <button type="button" onclick="document.getElementById('newBookingModal').classList.add('hidden')" class="px-4 py-2 border rounded font-bold text-gray-600">{{ t('إلغاء') }}</button>
                    <button type="submit" class="px-5 py-2 bg-[#1F2E4A] hover:bg-[#343A40] text-white rounded font-bold">{{ t('تسكين وتأكيد الحجز') }}</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal to Add Hotel Room / Suite -->
    <div id="newRoomModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 no-print">
        <div class="bg-white rounded-2xl max-w-md w-full p-5 space-y-4 shadow-2xl border border-gray-200 max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b pb-2">
                <h3 class="font-black text-[#1F2E4A] text-base">{{ t('إضافة غرفة أو جناح فندقي جديد') }}</h3>
                <button type="button" onclick="document.getElementById('newRoomModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 font-bold text-lg">✕</button>
            </div>
            <form method="POST" action="{{ route('erp.hotels.rooms.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('رقم الغرفة:') }}</label>
                        <input type="text" name="room_number" value="{{ old('room_number') }}" required placeholder="101" class="w-full border rounded px-3 py-1.5 font-mono font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الطابق:') }}</label>
                        <input type="number" name="floor" min="0" max="200" step="1" value="{{ old('floor', '1') }}" class="w-full border rounded px-3 py-1.5 font-mono">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('نوع الغرفة:') }}</label>
                        <select name="room_type" class="w-full border rounded px-3 py-1.5 font-bold">
                            <option value="غرفة مفردة" {{ old('room_type') === 'غرفة مفردة' ? 'selected' : '' }}>{{ t('غرفة مفردة') }}</option>
                            <option value="غرفة مزدوجة" {{ old('room_type') === 'غرفة مزدوجة' ? 'selected' : '' }}>{{ t('غرفة مزدوجة') }}</option>
                            <option value="جناح تنفيذي" {{ old('room_type') === 'جناح تنفيذي' ? 'selected' : '' }}>{{ t('جناح تنفيذي') }}</option>
                            <option value="جناح ملكي" {{ old('room_type') === 'جناح ملكي' ? 'selected' : '' }}>{{ t('جناح ملكي') }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('سعر الليلة') }} ({{ $currency }}):</label>
                        <input type="number" step="0.001" min="0.001" name="nightly_rate" value="{{ old('nightly_rate', '65.000') }}" required class="w-full border rounded px-3 py-1.5 font-mono font-bold">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t">
                    <button type="button" onclick="document.getElementById('newRoomModal').classList.add('hidden')" class="px-4 py-2 border rounded font-bold text-gray-600">{{ t('إلغاء') }}</button>
                    <button type="submit" class="px-5 py-2 bg-sky-700 hover:bg-sky-800 text-white rounded font-bold">{{ t('حفظ الغرفة') }}</button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
    function syncBookingRoomRate() {
        const sel = document.getElementById('bookingRoomSelect');
        const rateInput = document.getElementById('bookingRateInput');
        if (!sel || !rateInput) return;
        const opt = sel.options[sel.selectedIndex];
        const r = opt ? opt.getAttribute('data-rate') : null;
        if (r && !isNaN(parseFloat(r))) {
            rateInput.value = parseFloat(r).toFixed(3);
        }
    }
    function fillBookingGuest() {
        const sel = document.getElementById('bookingGuestSelect');
        const alertBox = document.getElementById('bookingBlacklistAlert');
        if (!sel) return;
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) {
            if (alertBox) alertBox.classList.add('hidden');
            return;
        }
        const nameEl = document.getElementById('bookingGuestName');
        const nidEl = document.getElementById('bookingGuestNid');
        const phoneEl = document.getElementById('bookingGuestPhone');
        if (nameEl && opt.dataset.name) nameEl.value = opt.dataset.name;
        if (nidEl) nidEl.value = opt.dataset.nid || '';
        if (phoneEl) phoneEl.value = opt.dataset.phone || '';
        if (alertBox) {
            alertBox.classList.toggle('hidden', opt.dataset.blacklisted !== '1');
        }
    }
    function openHotelBookingModal(roomId) {
        const sel = document.getElementById('bookingRoomSelect');
        if (sel && roomId !== null && roomId !== undefined) {
            sel.value = String(roomId);
        }
        syncBookingRoomRate();
        document.getElementById('newBookingModal').classList.remove('hidden');
    }
    document.addEventListener('DOMContentLoaded', function() {
        syncBookingRoomRate();
        const guestSel = document.getElementById('bookingGuestSelect');
        const preselectedGuest = @json(request()->query('guest_id'));
        if (guestSel && preselectedGuest) {
            guestSel.value = String(preselectedGuest);
            fillBookingGuest();
            openHotelBookingModal(null);
        } else if (guestSel && guestSel.value) {
            fillBookingGuest();
        }
    });
</script>
@endsection

