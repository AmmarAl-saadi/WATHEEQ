@extends('layouts.app')

@section('title', t('الدورة التجارية للبيع | وثيق ERP'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $supplierMap = $suppliers->keyBy('id');
    $customerMap = ($customers ?? collect())->keyBy('id');
    $hasQuotations = $quotations->isNotEmpty();
    $firstQuoteId = $hasQuotations ? $quotations->first()->id : null;
    $reservationStatuses = [
        'active' => t('نشط'),
        'released' => t('محرر'),
    ];
    $quoteStatuses = [
        'draft' => t('مسودة'),
        'sent' => t('مرسل'),
        'accepted' => t('مقبول'),
        'converted' => t('محوّل لأمر بيع'),
        'cancelled' => t('ملغي'),
    ];
    // Role-filtered account defaults for supplier debit note (QA-106)
    $apAccounts = $accounts->filter(fn($a) => str_starts_with((string) ($a->code ?? ''), '211') || str_contains(mb_strtolower((string) ($a->name ?? '')), 'دائن') || str_contains(strtolower((string) ($a->name ?? '')), 'payable'));
    $invAccounts = $accounts->filter(fn($a) => str_starts_with((string) ($a->code ?? ''), '113') || str_starts_with((string) ($a->code ?? ''), '114') || str_contains(mb_strtolower((string) ($a->name ?? '')), 'مخزون') || str_contains(strtolower((string) ($a->name ?? '')), 'inventory'));
    $taxAccounts = $accounts->filter(fn($a) => str_starts_with((string) ($a->code ?? ''), '213') || str_starts_with((string) ($a->code ?? ''), '115') || str_contains(mb_strtolower((string) ($a->name ?? '')), 'ضريب') || str_contains(strtolower((string) ($a->name ?? '')), 'tax') || str_contains(strtolower((string) ($a->name ?? '')), 'vat'));
    $apOptions = $apAccounts->isNotEmpty() ? $apAccounts : $accounts;
    $invOptions = $invAccounts->isNotEmpty() ? $invAccounts : $accounts;
    $taxOptions = $taxAccounts->isNotEmpty() ? $taxAccounts : $accounts;
@endphp
<div class="space-y-6" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm">
        <h2 class="text-xl font-bold text-[#1F2E4A]">{{ t('الدورة التجارية: إصدارات العروض والحجوزات وإشعارات الخصم') }}</h2>
        <p class="text-xs text-gray-500">{{ t('إنشاء عروض الأسعار، تحويلها لأوامر بيع، تجميد الإصدارات، الحجز المخزني، وخصم المورد بقيد متوازن') }}</p>
    </div>

    <!-- Quotations Creation & Conversion (QA-071) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('عروض الأسعار') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3 text-start">{{ t('رقم العرض') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('العميل') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('التاريخ') }}</th>
                            <th class="py-2 px-3 text-end">{{ t('الإجمالي') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الحالة') }}</th>
                            <th class="py-2 px-3 text-center">{{ t('تحويل') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($quotations as $q)
                        <tr>
                            <td class="py-2 px-3 font-mono font-bold"><span class="bidi-ltr">{{ $q->quote_no }}</span></td>
                            <td class="py-2 px-3">{{ $customerMap[$q->customer_id]->name ?? ('#' . ($q->customer_id ?? '—')) }}</td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ $q->quote_date ?? '—' }}</span></td>
                            <td class="py-2 px-3 font-mono text-end"><span class="bidi-ltr">{{ number_format((float) ($q->total_amount ?? 0), 3) }} {{ $currency }}</span></td>
                            <td class="py-2 px-3">{{ $quoteStatuses[$q->status ?? 'draft'] ?? ($q->status ?? 'draft') }}</td>
                            <td class="py-2 px-3 text-center whitespace-nowrap">
                                <a href="{{ route('erp.sales.quotations.print', ['id' => $q->id]) }}" class="inline-flex items-center gap-1 px-2.5 py-1 bg-[#1F2E4A] hover:bg-[#162238] text-white rounded text-[11px] font-bold me-1">
                                    <i class="bi bi-printer"></i>{{ t('طباعة') }}
                                </a>
                                @if(($q->status ?? '') !== 'converted')
                                    <form action="{{ route('erp.sales.quotations.convert', ['id' => $q->id]) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-[11px] font-bold whitespace-nowrap">
                                            {{ t('تحويل لأمر بيع') }}
                                        </button>
                                    </form>
                                @else
                                    <span class="text-[11px] text-gray-500 font-semibold">{{ t('محوّل') }}</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-400">{{ t('لا توجد عروض أسعار مسجلة بعد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('إنشاء عرض سعر جديد') }}</h3>
            <form action="{{ route('erp.sales.quotations.store') }}" method="POST" class="space-y-2">
                @csrf
                <label class="block font-bold text-gray-700">{{ t('العميل') }}</label>
                <select name="customer_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach(($customers ?? collect()) as $c)
                        <option value="{{ $c->id }}" {{ (string) old('customer_id') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('تاريخ العرض') }}</label>
                        <input type="date" name="quote_date" value="{{ old('quote_date', date('Y-m-d')) }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('صالح حتى') }}</label>
                        <input type="date" name="valid_until" value="{{ old('valid_until') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                    </div>
                </div>
                <label class="block font-bold text-gray-700">{{ t('الإجمالي') }} (<span class="bidi-ltr">{{ $currency }}</span>)</label>
                <input type="number" step="0.001" min="0" name="total_amount" value="{{ old('total_amount', '0.000') }}" required class="w-full p-2 border rounded-lg bg-gray-50 font-mono">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حفظ عرض السعر') }}</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('إصدارات عروض الأسعار') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3 text-start">{{ t('العرض') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الإصدار') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('السبب') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('مجمّد') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($versions as $version)
                        <tr>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ $version->quote_no }}</span></td>
                            <td class="py-2 px-3 font-bold"><span class="bidi-ltr">v{{ $version->version }}</span></td>
                            <td class="py-2 px-3">{{ $version->change_reason }}</td>
                            <td class="py-2 px-3">{{ $version->frozen_at ? t('نعم') : t('لا') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-400">{{ t('لا توجد إصدارات بعد') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-t bg-gray-50 space-y-2">
                @if(!$hasQuotations)
                    <div class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold">
                        {{ t('لا توجد عروض أسعار مسجلة حالياً؛ يرجى إنشاء عرض سعر أولاً قبل تسجيل إصدار جديد.') }}
                    </div>
                @endif
                <form action="{{ $hasQuotations ? route('erp.sales.quotations.versions.store', ['id' => $firstQuoteId]) : '#' }}" method="POST" class="flex flex-wrap gap-2 text-xs" id="versionForm">
                    @csrf
                    <select id="quotationSelect" class="p-2 border rounded-lg bg-white min-w-0 flex-1" {{ $hasQuotations ? '' : 'disabled' }}>
                        @if($hasQuotations)
                            @foreach($quotations as $quotation)
                                <option value="{{ $quotation->id }}">{{ $quotation->quote_no }}</option>
                            @endforeach
                        @else
                            <option value="">{{ t('لا توجد عروض أسعار') }}</option>
                        @endif
                    </select>
                    <input type="number" step="0.001" name="total" value="{{ old('total') }}" required placeholder="{{ t('الإجمالي') }}" class="p-2 border rounded-lg bg-white font-mono w-32 min-w-0" {{ $hasQuotations ? '' : 'disabled' }}>
                    <input type="text" name="reason" value="{{ old('reason') }}" required placeholder="{{ t('سبب التغيير') }}" class="p-2 border rounded-lg bg-white min-w-0 flex-1" {{ $hasQuotations ? '' : 'disabled' }}>
                    <button type="submit" id="versionSubmitBtn" class="px-3 py-2 bg-[#1F2E4A] text-white font-bold rounded-lg {{ $hasQuotations ? '' : 'opacity-50 cursor-not-allowed' }}" {{ $hasQuotations ? '' : 'disabled' }}>{{ t('إصدار جديد') }}</button>
                </form>
                <script>
                    (function () {
                        const select = document.getElementById('quotationSelect');
                        const form = document.getElementById('versionForm');
                        const syncAction = function () {
                            if (!select || !form) return;
                            const val = (select.value || '').trim();
                            if (val !== '') {
                                form.action = '/commercial/quotations/' + encodeURIComponent(val) + '/versions';
                            } else {
                                form.action = '#';
                            }
                        };
                        if (select) {
                            select.addEventListener('change', syncAction);
                            syncAction();
                        }
                        if (form) {
                            form.addEventListener('submit', function (e) {
                                if (!select || !(select.value || '').trim()) {
                                    e.preventDefault();
                                }
                            });
                        }
                    })();
                </script>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('حجوزات المخزون') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3 text-start">{{ t('الصنف') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('المستند') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الكمية') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الحالة') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($reservations as $reservation)
                        <tr>
                            <td class="py-2 px-3 font-bold">{{ $reservation->product_name ?? $reservation->product_id }}</td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ $reservation->document_type }}#{{ $reservation->document_id }}</span></td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ number_format((float) $reservation->qty, 3) }}</span></td>
                            <td class="py-2 px-3">{{ $reservationStatuses[$reservation->status] ?? $reservation->status }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-400">{{ t('لا توجد حجوزات') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-t bg-gray-50 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <form action="{{ route('erp.sales.reservations.store') }}" method="POST" class="space-y-2 text-xs">
                    @csrf
                    <label class="block font-bold text-gray-700">{{ t('المستودع') }}</label>
                    <select name="warehouse_id" required class="w-full p-2 border rounded-lg bg-white">
                        @forelse(($warehouses ?? collect()) as $wh)
                            <option value="{{ $wh->id }}" {{ (string) old('warehouse_id') === (string) $wh->id ? 'selected' : '' }}>{{ $wh->name }}</option>
                        @empty
                            <option value="1">{{ t('المستودع الرئيسي') }}</option>
                        @endforelse
                    </select>
                    <label class="block font-bold text-gray-700">{{ t('الصنف') }}</label>
                    <select name="product_id" required class="w-full p-2 border rounded-lg bg-white">
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" {{ (string) old('product_id') === (string) $product->id ? 'selected' : '' }}>{{ $product->name }}</option>
                        @endforeach
                    </select>
                    <div class="grid grid-cols-3 gap-2">
                        <input type="text" name="document_type" required value="{{ old('document_type', 'sales_order') }}" aria-label="{{ t('نوع المستند') }}" class="p-2 border rounded-lg bg-white min-w-0">
                        <input type="number" name="document_id" value="{{ old('document_id') }}" required placeholder="{{ t('رقم المستند') }}" aria-label="{{ t('رقم المستند') }}" class="p-2 border rounded-lg bg-white font-mono min-w-0">
                        <input type="number" step="0.001" min="0.001" name="qty" value="{{ old('qty') }}" required placeholder="{{ t('الكمية') }}" aria-label="{{ t('الكمية') }}" class="p-2 border rounded-lg bg-white font-mono min-w-0">
                    </div>
                    <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('حجز') }}</button>
                </form>
                <form action="{{ route('erp.sales.reservations.release') }}" method="POST" class="space-y-2 text-xs">
                    @csrf
                    <label class="block font-bold text-gray-700">{{ t('نوع المستند') }}</label>
                    <input type="text" name="document_type" required value="{{ old('document_type', 'sales_order') }}" class="w-full p-2 border rounded-lg bg-white">
                    <label class="block font-bold text-gray-700">{{ t('رقم المستند') }}</label>
                    <input type="number" name="document_id" value="{{ old('document_id') }}" required placeholder="{{ t('رقم المستند') }}" class="w-full p-2 border rounded-lg bg-white font-mono">
                    <button type="submit" class="w-full py-2 bg-gray-800 text-white font-bold rounded-lg">{{ t('تحرير الحجوزات') }}</button>
                </form>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b bg-gray-50 font-bold text-sm text-[#1F2E4A]">{{ t('إشعارات الخصم من الموردين') }}</div>
            <div class="overflow-x-auto">
                <table class="w-full text-start text-xs">
                    <thead class="bg-[#1F2E4A] text-white">
                        <tr>
                            <th class="py-2 px-3 text-start">{{ t('الرقم') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('المورد') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('السبب') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('الإجمالي') }}</th>
                            <th class="py-2 px-3 text-start">{{ t('القيد') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($debitNotes as $note)
                        <tr>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">#{{ $note->id }}</span></td>
                            <td class="py-2 px-3">{{ $supplierMap[$note->supplier_id]->name ?? ('#' . $note->supplier_id) }}</td>
                            <td class="py-2 px-3">{{ $note->reason }}</td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ number_format((float) $note->total, 3) }} {{ $currency }}</span></td>
                            <td class="py-2 px-3 font-mono"><span class="bidi-ltr">{{ $note->journal_entry_id ?? '—' }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">{{ t('لا توجد إشعارات خصم') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 space-y-2 text-xs">
            <h3 class="font-bold text-sm text-[#1F2E4A]">{{ t('إشعار خصم جديد') }}</h3>
            <form action="{{ route('erp.sales.debit_notes.store') }}" method="POST" class="space-y-2">
                @csrf
                <label class="block font-bold text-gray-700">{{ t('المورد') }}</label>
                <select name="supplier_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" {{ (string) old('supplier_id') === (string) $supplier->id ? 'selected' : '' }}>{{ $supplier->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الصافي') }}</label>
                        <input type="number" step="0.001" min="0" name="subtotal" value="{{ old('subtotal') }}" required placeholder="{{ t('الصافي') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                    </div>
                    <div>
                        <label class="block font-bold text-gray-700 mb-1">{{ t('الضريبة') }}</label>
                        <input type="number" step="0.001" min="0" name="tax_amount" required value="{{ old('tax_amount', '0.000') }}" class="w-full p-2 border rounded-lg bg-gray-50 font-mono min-w-0">
                    </div>
                </div>
                <label class="block font-bold text-gray-700">{{ t('حساب الذمم الدائنة (مدين)') }}</label>
                <select name="ap_account_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($apOptions as $account)
                        <option value="{{ $account->id }}" {{ (string) old('ap_account_id') === (string) $account->id ? 'selected' : '' }}>[{{ $account->code }}] {{ $account->name }}</option>
                    @endforeach
                </select>
                <label class="block font-bold text-gray-700">{{ t('حساب المخزون / المشتريات (دائن)') }}</label>
                <select name="inventory_account_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($invOptions as $account)
                        <option value="{{ $account->id }}" {{ (string) old('inventory_account_id') === (string) $account->id ? 'selected' : '' }}>[{{ $account->code }}] {{ $account->name }}</option>
                    @endforeach
                </select>
                <label class="block font-bold text-gray-700">{{ t('حساب الضريبة (دائن)') }}</label>
                <select name="tax_account_id" required class="w-full p-2 border rounded-lg bg-gray-50">
                    @foreach($taxOptions as $account)
                        <option value="{{ $account->id }}" {{ (string) old('tax_account_id') === (string) $account->id ? 'selected' : '' }}>[{{ $account->code }}] {{ $account->name }}</option>
                    @endforeach
                </select>
                <label class="block font-bold text-gray-700">{{ t('السبب') }}</label>
                <input type="text" name="reason" value="{{ old('reason') }}" required placeholder="{{ t('السبب') }}" class="w-full p-2 border rounded-lg bg-gray-50">
                <button type="submit" class="w-full py-2 bg-[#1F2E4A] text-white font-bold rounded-lg">{{ t('ترحيل الإشعار') }}</button>
            </form>
        </div>
    </div>
</div>
@endsection
