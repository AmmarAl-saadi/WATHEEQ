@extends('layouts.app')

@section('title', t('سندات الأقساط وجداول التحصيل') . ' | وثيق ERP')

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
@endphp
<div class="container-fluid py-3" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom no-print">
        <div>
            <h4 class="fw-bold mb-1" style="color:#1F2E4A;"><i class="bi bi-calendar3 me-2"></i>{{ t('سندات الأقساط وجداول التحصيل') }}</h4>
            <span class="text-muted small">{{ t('عرض ومتابعة كافة سندات الأقساط المجدولة واستحقاقاتها') }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" onclick="watheeqPrint('printableInstallmentsArea', 'a4')" class="btn btn-outline-secondary btn-sm px-3 fw-bold">
                <i class="bi bi-printer me-1"></i>{{ t('طباعة (A4)') }}
            </button>
            <a href="{{ route('erp.vouchers.installments.create') }}" class="btn btn-sm px-3 fw-bold shadow-sm text-white" style="background-color:#1F2E4A;border-color:#1F2E4A;">
                <i class="bi bi-plus-lg me-1"></i>{{ t('سند أقساط جديد') }}
            </a>
        </div>
    </div>

    <div id="printableInstallmentsArea">
        <div class="d-none d-print-block border-bottom border-2 pb-2 mb-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="fw-bold fs-6" style="color:#1F2E4A;">{{ ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? '') }}</div>
                    <div class="small text-muted">{{ t('سندات الأقساط وجداول التحصيل') }}</div>
                </div>
                <div class="small text-muted font-mono" dir="ltr">{{ date('Y-m-d H:i') }}</div>
            </div>
        </div>

        <div class="card shadow-sm border-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0 text-center align-middle">
                    <thead class="table-light small">
                        <tr>
                            <th>{{ t('رقم السند') }}</th>
                            <th>{{ t('التاريخ') }}</th>
                            <th>{{ t('العميل') }}</th>
                            <th>{{ t('النوع') }}</th>
                            <th>{{ t('المبلغ الإجمالي') }} ({{ $currency }})</th>
                            <th>{{ t('التكرار') }}</th>
                            <th>{{ t('الحالة') }}</th>
                            <th>{{ t('ملاحظات') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($vouchers as $v)
                            <tr>
                                <td class="fw-bold font-mono">{{ $v->voucher_no }}</td>
                                <td class="font-mono"><span dir="ltr" class="inline-block">{{ $v->voucher_date }}</span></td>
                                <td>{{ $v->customer_name ?? '—' }}</td>
                                <td><span class="badge {{ $v->invoice_type == 'debit' ? 'bg-danger' : 'bg-success' }}">{{ $v->invoice_type == 'debit' ? t('مدين') : t('دائن') }}</span></td>
                                <td class="fw-bold font-mono" style="color:#1F2E4A;"><span dir="ltr" class="inline-block">{{ number_format((float) $v->total_amount, 3) }} {{ $currency }}</span></td>
                                <td>{{ $v->recurrence_type == 'monthly' ? t('شهري') : ($v->recurrence_type == 'weekly' ? t('أسبوعي') : t('سنوي')) }}</td>
                                <td><span class="badge bg-info text-dark">{{ $v->status }}</span></td>
                                <td class="small text-muted">{{ $v->notes ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">{{ t('لا يوجد سندات أقساط مسجلة حالياً.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if(method_exists($vouchers, 'links'))
                <div class="card-footer bg-white py-2 no-print">
                    {{ $vouchers->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
