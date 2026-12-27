@extends('layouts.app')

@section('title', t('معاينة وطباعة عرض السعر') . ' | وثيق ERP')

@section('content')
@php
    $tpl = $printTemplate ?? \App\Services\Platform\PrintTemplateService::forDocument('sales_quotation', $tenant->id ?? null);
    $currency = $tenant->currency ?? 'JOD';
    $barColor = \App\Services\Platform\PrintTemplateService::sanitizeHexColor($tpl->header_color ?? '#555555', '#555555');
    $subtotal = (float) ($quoteTotals['subtotal'] ?? $quotation->total_amount ?? 0);
    $taxTotal = (float) ($quoteTotals['tax_total'] ?? 0);
    $grandTotal = (float) ($quoteTotals['grand_total'] ?? $quotation->total_amount ?? 0);
    $taxRateLabel = $subtotal > 0.0005 && $taxTotal > 0.0005
        ? rtrim(rtrim(number_format(round(($taxTotal / $subtotal) * 100, 2), 2, '.', ''), '0'), '.')
        : rtrim(rtrim(number_format((float) ($tenant->tax_rate ?? 16), 2, '.', ''), '0'), '.');
@endphp
<div class="space-y-4 font-sans text-xs" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="bg-white p-3 sm:p-4 rounded-xl border border-gray-200 shadow-sm flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-3 no-print">
        <div class="flex items-center gap-2 sm:gap-3 flex-wrap">
            <span class="font-bold text-gray-800 text-sm">{{ t('معاينة عرض السعر:') }}</span>
            <span class="font-mono font-bold text-base bidi-ltr" style="color: {{ $barColor }}">{{ $quotation->quote_no }}</span>
        </div>
        <div class="grid grid-cols-2 sm:flex gap-2 sm:flex-wrap">
            <button type="button" onclick="watheeqPrint('printableQuotationA4', 'a4')" class="col-span-2 sm:col-span-1 px-4 sm:px-5 py-2.5 sm:py-2 text-white rounded-lg font-bold shadow-sm transition cursor-pointer inline-flex items-center justify-center gap-1.5 text-xs" style="background-color: {{ $barColor }};">
                <i class="bi bi-printer"></i>
                <span>{{ t('طباعة عرض السعر (A4)') }}</span>
            </button>
            <a href="{{ route('erp.settings.print_options', ['type' => 'sales_quotation']) }}" class="px-3 py-2 bg-amber-50 hover:bg-amber-100 text-amber-900 rounded-lg font-bold border border-amber-300 transition text-center text-xs">
                {{ t('تخصيص قالب عرض السعر') }}
            </a>
            <a href="{{ route('erp.sales.commercial') }}" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-bold border transition text-center text-xs">
                {{ t('رجوع لدورة المبيعات') }}
            </a>
        </div>
    </div>

    <div id="printableQuotationA4" class="bg-white rounded-xl sm:rounded-2xl border border-gray-200 shadow-sm p-4 sm:p-8 print:p-0 print:border-0 print:shadow-none max-w-4xl mx-auto">
        @include('erp.partials.corporate_document', [
            'docKind' => 'quotation',
            'docNumber' => $quotation->quote_no,
            'docDate' => $quotation->quote_date ?? date('Y-m-d'),
            'docDueDate' => $quotation->valid_until ?? '',
            'docTime' => !empty($quotation->created_at) ? \Carbon\Carbon::parse($quotation->created_at)->format('H:i') : '',
            'docTitle' => t('عرض سعر'),
            'isVoided' => in_array((string) ($quotation->status ?? ''), ['cancelled', 'rejected', 'expired'], true),
            'voidReason' => '',
            'customer' => [
                'name' => $customer->name ?? t('عميل'),
                'company' => $customer->company_name ?? '',
                'address' => $customer->address ?? '',
                'email' => $customer->email ?? '',
                'phone' => $customer->phone ?? '',
                'tax_number' => $customer->tax_number ?? '',
                'code' => $customer->code ?? '',
            ],
            'lines' => $lines,
            'subtotal' => $subtotal,
            'discountTotal' => 0.0,
            'taxTotal' => $taxTotal,
            'taxRateLabel' => $taxRateLabel,
            'grandTotal' => $grandTotal,
            'paidAmount' => 0.0,
            'balanceDue' => $grandTotal,
            'statusLabel' => t((string) ($quotation->status ?? 'draft')),
            'paymentLabel' => '',
            'qrImageSrc' => null,
            'jofotaraUuid' => null,
            'tenant' => $tenant,
            'tpl' => $tpl,
            'renderedHeader' => $renderedHeader ?? '',
            'renderedNotes' => $renderedNotes ?? '',
            'currency' => $currency,
            'issuerName' => $issuerName ?? null,
        ])
    </div>
</div>
@endsection
