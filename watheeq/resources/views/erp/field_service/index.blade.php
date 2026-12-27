@extends('layouts.app')

@section('title', t('الخدمة الميدانية والصيانة (Field Service)'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $currency = $tenant->currency ?? 'JOD';
    $serviceTypeLabels = [
        'maintenance' => t('صيانة دورية'),
        'installation' => t('تركيب وتشغيل'),
        'repair' => t('إصلاح طارئ'),
    ];
    $statusLabels = [
        'scheduled' => t('مجدول'),
        'in_progress' => t('قيد التنفيذ'),
        'completed' => t('مكتمل'),
        'cancelled' => t('ملغي'),
    ];
@endphp
<div class="container-fluid py-4 text-start" dir="{{ $isEn ? 'ltr' : 'rtl' }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div class="min-w-0">
            <h4 class="fw-bold mb-1" style="color:#1F2E4A;">{{ t('الخدمة الميدانية والصيانة (Field Service)') }}</h4>
            <p class="text-muted small mb-0">{{ t('إدارة أوامر العمل الميدانية وتعيين الفنيين') }}</p>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold" style="color:#1F2E4A;">{{ t('أمر خدمة جديد') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('erp.field_service.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label small fw-bold">{{ t('العميل (من الدليل)') }}</label>
                            <select name="contact_id" id="fsContactSelect" class="form-select form-select-sm" onchange="var opt = this.options[this.selectedIndex]; if (opt && opt.value) { document.getElementById('fsCustomerName').value = opt.dataset.name || ''; }">
                                <option value="">{{ t('— اختياري: اختر عميلاً مسجلاً —') }}</option>
                                @foreach(($customers ?? collect()) as $c)
                                    <option value="{{ $c->id }}" data-name="{{ $c->name }}" {{ (string) old('contact_id') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold">{{ t('اسم العميل') }}</label>
                            <input type="text" id="fsCustomerName" name="customer_name" value="{{ old('customer_name') }}" class="form-control form-control-sm">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold">{{ t('الفني المسؤول') }}</label>
                            <input type="text" name="technician_name" value="{{ old('technician_name') }}" class="form-control form-control-sm">
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-bold">{{ t('نوع الخدمة') }}</label>
                                <select name="service_type" class="form-select form-select-sm">
                                    <option value="maintenance" {{ old('service_type') === 'maintenance' ? 'selected' : '' }}>{{ t('صيانة دورية') }}</option>
                                    <option value="installation" {{ old('service_type') === 'installation' ? 'selected' : '' }}>{{ t('تركيب وتشغيل') }}</option>
                                    <option value="repair" {{ old('service_type') === 'repair' ? 'selected' : '' }}>{{ t('إصلاح طارئ') }}</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">{{ t('التاريخ المجدول') }}</label>
                                <input type="date" name="scheduled_date" class="form-control form-control-sm font-mono" value="{{ old('scheduled_date', date('Y-m-d')) }}">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold">{{ t('رسوم الخدمة') }} (<span class="bidi-ltr">{{ $currency }}</span>)</label>
                            <input type="number" step="0.001" min="0" name="service_fee" class="form-control form-control-sm font-mono" value="{{ old('service_fee', '0.000') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">{{ t('ملاحظات') }}</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2">{{ old('notes') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-sm w-100 text-white fw-bold" style="background-color:#1F2E4A;">{{ t('إنشاء أمر الخدمة') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold" style="color:#1F2E4A;">{{ t('أوامر الخدمة الميدانية') }}</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>{{ t('رقم الأمر') }}</th>
                                <th>{{ t('العميل') }}</th>
                                <th>{{ t('الفني') }}</th>
                                <th>{{ t('النوع') }}</th>
                                <th>{{ t('الموعد') }}</th>
                                <th>{{ t('الرسوم') }}</th>
                                <th>{{ t('الحالة') }}</th>
                                <th>{{ t('طباعة') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $o)
                            <tr>
                                <td class="fw-bold font-mono"><span class="bidi-ltr">{{ $o->order_no }}</span></td>
                                <td>{{ $o->customer_name }}</td>
                                <td>{{ $o->technician_name ?? '—' }}</td>
                                <td>{{ $serviceTypeLabels[$o->service_type] ?? $o->service_type }}</td>
                                <td class="font-mono"><span class="bidi-ltr">{{ $o->scheduled_date }}</span></td>
                                <td class="font-mono"><span class="bidi-ltr">{{ number_format((float) $o->service_fee, 3) }} {{ $currency }}</span></td>
                                <td>
                                    @if($o->status === 'cancelled')
                                        <span class="badge bg-secondary">{{ $statusLabels['cancelled'] }}</span>
                                    @else
                                        <form method="POST" action="{{ route('erp.field_service.status', $o->id) }}" class="d-inline">
                                            @csrf
                                            <select name="status" onchange="this.form.submit()" class="form-select form-select-sm" aria-label="{{ t('الحالة') }}">
                                                @foreach($statusLabels as $k => $lbl)
                                                    <option value="{{ $k }}" {{ $o->status === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ route('erp.field_service.print', ['id' => $o->id]) }}" class="btn btn-outline-dark btn-sm py-1 px-2 whitespace-nowrap">
                                        <i class="bi bi-printer me-1"></i>{{ t('طباعة') }}
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">{{ t('لا توجد أوامر خدمة ميدانية بعد.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
