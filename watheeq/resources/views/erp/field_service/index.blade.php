@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">{{ t('🛠️ الخدمة الميدانية والصيانة (Field Service)') }}</h4>
            <p class="text-muted small mb-0">{{ t('إدارة أوامر العمل الميدانية وتعيين الفنيين') }}</p>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold">{{ t('أمر خدمة جديد') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('erp.field_service.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label small">{{ t('اسم العميل') }}</label>
                            <input type="text" name="customer_name" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">{{ t('الفني المسؤول') }}</label>
                            <input type="text" name="technician_name" class="form-control form-control-sm">
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small">{{ t('نوع الخدمة') }}</label>
                                <select name="service_type" class="form-select form-select-sm">
                                    <option value="maintenance">{{ t('صيانة دورية') }}</option>
                                    <option value="installation">{{ t('تركيب وتشغيل') }}</option>
                                    <option value="repair">{{ t('إصلاح طارئ') }}</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">{{ t('التاريخ المجدول') }}</label>
                                <input type="date" name="scheduled_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">{{ t('رسوم الخدمة (JOD)') }}</label>
                            <input type="number" step="0.001" name="service_fee" class="form-control form-control-sm" value="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">{{ t('ملاحظات') }}</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100">{{ t('إنشاء أمر الخدمة') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold">{{ t('أوامر الخدمة الميدانية') }}</div>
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
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $o)
                            <tr>
                                <td class="fw-bold">{{ $o->order_no }}</td>
                                <td>{{ $o->customer_name }}</td>
                                <td>{{ $o->technician_name ?? '-' }}</td>
                                <td>{{ $o->service_type }}</td>
                                <td>{{ $o->scheduled_date }}</td>
                                <td>{{ number_format($o->service_fee, 3) }}</td>
                                <td>
                                    <form method="POST" action="{{ route('erp.field_service.status', $o->id) }}" class="d-inline">
                                        @csrf
                                        <select name="status" onchange="this.form.submit()" class="form-select form-select-sm">
                                            @foreach(['scheduled' => 'مجدول', 'in_progress' => 'قيد التنفيذ', 'completed' => 'مكتمل', 'cancelled' => 'ملغي'] as $k => $lbl)
                                                <option value="{{ $k }}" {{ $o->status === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">{{ t('لا توجد أوامر خدمة ميدانية بعد.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
