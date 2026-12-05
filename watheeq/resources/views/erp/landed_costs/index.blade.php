@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">{{ t('🚢 التكاليف الاستيرادية (Import Landed Costing)') }}</h4>
            <p class="text-muted small mb-0">{{ t('توزيع الشحن والجمارك والتخليص على فواتير الاستيراد') }}</p>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold">{{ t('إضافة ملف تكلفة استيرادية') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('erp.landed_costs.store') }}">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label small">{{ t('رقم المرجع / البيان الجمركي') }}</label>
                            <input type="text" name="reference_no" class="form-control form-control-sm" placeholder="IMP-2026-001" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">{{ t('المورد') }}</label>
                            <input type="text" name="supplier_name" class="form-control form-control-sm">
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small">{{ t('قيمة البضاعة (FOB)') }}</label>
                                <input type="number" step="0.001" name="fob_amount" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">{{ t('الشحن') }}</label>
                                <input type="number" step="0.001" name="freight_cost" class="form-control form-control-sm" value="0">
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small">{{ t('الرسوم الجمركية') }}</label>
                                <input type="number" step="0.001" name="customs_duty" class="form-control form-control-sm" value="0">
                            </div>
                            <div class="col-6">
                                <label class="form-label small">{{ t('مصاريف التخليص') }}</label>
                                <input type="number" step="0.001" name="clearance_fees" class="form-control form-control-sm" value="0">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small">{{ t('ملاحظات') }}</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100">{{ t('حفظ واحتساب التكلفة') }}</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-bold">{{ t('سجل التكاليف الاستيرادية') }}</div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>{{ t('المرجع') }}</th>
                                <th>{{ t('المورد') }}</th>
                                <th>FOB</th>
                                <th>{{ t('الشحن') }}</th>
                                <th>{{ t('الجمارك') }}</th>
                                <th>{{ t('التخليص') }}</th>
                                <th>{{ t('الإجمالي الواصل') }}</th>
                                <th>{{ t('الحالة') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $r)
                            <tr>
                                <td class="fw-bold">{{ $r->reference_no }}</td>
                                <td>{{ $r->supplier_name ?? '-' }}</td>
                                <td>{{ number_format($r->fob_amount, 3) }}</td>
                                <td>{{ number_format($r->freight_cost, 3) }}</td>
                                <td>{{ number_format($r->customs_duty, 3) }}</td>
                                <td>{{ number_format($r->clearance_fees, 3) }}</td>
                                <td class="fw-bold text-primary">{{ number_format($r->total_landed_cost, 3) }}</td>
                                <td><span class="badge bg-success">{{ $r->status }}</span></td>
                            </tr>
                            @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">{{ t('لا توجد سجلات استيرادية بعد.') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
