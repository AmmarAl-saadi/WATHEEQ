@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" style="direction: rtl; text-align: right; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;">
    <!-- Top Header -->
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-briefcase-fill me-2"></i>{{ t('إدارة المشاريع والعطاءات والخدمة الميدانية (Projects & Tenders)') }}</h4>
            <span class="text-muted small">{{ t('متابعة ربحية المشاريع، جداول الكميات (BOQ)، التكلفة الفعلية مقابل التقديرية، والمحتجزات النقدية') }}</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm px-3 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#newProjectModal">
                <i class="bi bi-plus-lg me-1"></i>{{ t('مشروع / عطاء جديد') }}
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show py-2" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Visual Appendix Page 53 Metric Cards (Exact Design from PDF Spec) -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-primary border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('إجمالي قيمة العقود (Contracts)') }}</div>
                <div class="fs-4 fw-bold text-dark font-mono">{{ number_format($totalContractValue, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-success small mt-1"><i class="bi bi-check-circle me-1"></i>{{ $activeProjectsCount }} {{ t('مشاريع قيد التنفيذ') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-warning border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('التكلفة التقديرية (Expected Cost)') }}</div>
                <div class="fs-4 fw-bold text-dark font-mono">{{ number_format($totalExpectedCost, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-muted small mt-1">{{ t('بناءً على جداول الكميات BOQ') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-danger border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('التكلفة الفعلية المنفذة (Actual Cost)') }}</div>
                <div class="fs-4 fw-bold text-danger font-mono">{{ number_format($totalActualCost, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-muted small mt-1">{{ t('مشتريات ومصروفات وساعات عمل') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-success border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('إجمالي الربح التقديري (Gross Margin)') }}</div>
                <div class="fs-4 fw-bold text-success font-mono">{{ number_format($totalGrossProfit, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-success small mt-1 fw-bold"><i class="bi bi-graph-up me-1"></i>{{ t('هامش ربح') }} {{ $averageGrossMargin }}%</div>
            </div>
        </div>
    </div>

    <!-- Active Projects Table & Progress Indicators -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 fw-bold d-flex justify-content-between align-items-center border-bottom">
            <span><i class="bi bi-kanban me-2 text-primary"></i>{{ t('سجل المشاريع التنفيذية ونسب الإنجاز والتحصيل المالي') }}</span>
            <span class="badge bg-light text-dark border">{{ t('نظام مراقبة الأداء المتزامن') }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-bordered mb-0 align-middle text-center">
                <thead class="table-light small">
                    <tr>
                        <th>{{ t('كود المشروع') }}</th>
                        <th>{{ t('اسم المشروع / العطاء') }}</th>
                        <th>{{ t('الجهة المالكة / العميل') }}</th>
                        <th>{{ t('قيمة العقد (د.أ)') }}</th>
                        <th>{{ t('التكلفة الفعلية') }}</th>
                        <th>{{ t('نسبة الإنجاز (Completion)') }}</th>
                        <th>{{ t('الميزانية المستهلكة (Budget)') }}</th>
                        <th>{{ t('المبالغ المحصلة (Cash)') }}</th>
                        <th>{{ t('المحتجزات (Retention)') }}</th>
                        <th>{{ t('الحالة') }}</th>
                        <th>{{ t('إجراءات') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($projects as $p)
                        @php
                            $budgetConsumedPct = $p->expected_cost > 0 ? round(($p->actual_cost / $p->expected_cost) * 100) : 0;
                            $cashCollectedPct = $p->contract_value > 0 ? round(($p->cash_collected / $p->contract_value) * 100) : 0;
                        @endphp
                        <tr>
                            <td class="fw-bold font-mono text-primary">{{ $p->code }}</td>
                            <td class="fw-bold text-start">{{ $p->name }}</td>
                            <td>{{ $p->customer_name ?? '—' }}</td>
                            <td class="fw-bold font-mono">{{ number_format($p->contract_value, 3) }}</td>
                            <td class="font-mono text-danger">{{ number_format($p->actual_cost, 3) }}</td>
                            
                            <!-- Completion Bar -->
                            <td style="min-width: 130px;">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 8px;">
                                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ $p->completion_percentage }}%;" aria-valuenow="{{ $p->completion_percentage }}" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                    <span class="small font-mono fw-bold">{{ $p->completion_percentage }}%</span>
                                </div>
                            </td>

                            <!-- Budget Consumed Bar -->
                            <td style="min-width: 130px;">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 8px;">
                                        <div class="progress-bar {{ $budgetConsumedPct > 90 ? 'bg-danger' : 'bg-warning' }}" role="progressbar" style="width: {{ min($budgetConsumedPct, 100) }}%;"></div>
                                    </div>
                                    <span class="small font-mono fw-bold">{{ $budgetConsumedPct }}%</span>
                                </div>
                            </td>

                            <!-- Cash Collected Bar -->
                            <td style="min-width: 130px;">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 8px;">
                                        <div class="progress-bar bg-info" role="progressbar" style="width: {{ min($cashCollectedPct, 100) }}%;"></div>
                                    </div>
                                    <span class="small font-mono fw-bold">{{ $cashCollectedPct }}%</span>
                                </div>
                            </td>

                            <td class="font-mono small">{{ number_format($p->retention_amount, 3) }} ({{ rtrim(rtrim(number_format((float) ($p->retention_rate ?? 0), 2, '.', ''), '0'), '.') }}%)</td>
                            <td>
                                <span class="badge {{ $p->status == 'completed' ? 'bg-success' : ($p->status == 'in_progress' ? 'bg-primary' : 'bg-secondary') }}">
                                    {{ $p->status == 'completed' ? t('مكتمل') : ($p->status == 'in_progress' ? t('قيد التنفيذ') : t('عطاء / مسودة')) }}
                                </span>
                            </td>
                            <td>
                                <button type="button" class="btn btn-outline-primary btn-sm py-1 px-2" onclick="openBoqModal({{ $p->id }}, '{{ $p->name }}')">
                                    <i class="bi bi-list-task me-1"></i>{{ t('جدول الكميات BOQ') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center py-4 text-muted">{{ t('لا يوجد مشاريع مسجلة حالياً. انقر على "مشروع / عطاء جديد" للإضافة.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: New Project -->
<div class="modal fade" id="newProjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow border-0" style="direction: rtl; text-align: right;">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-briefcase me-2"></i>{{ t('تسجيل مشروع أو عطاء حكومي / تجاري جديد') }}</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('erp.projects.store') }}" method="POST">
                @csrf
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ t('كود المشروع:') }}</label>
                            <input type="text" name="code" class="form-control form-control-sm font-mono fw-bold" value="PRJ-{{ date('Y') }}-{{ rand(100, 999) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ t('اسم المشروع / المناقصة:') }}</label>
                            <input type="text" name="name" class="form-control form-control-sm" placeholder="{{ t('مشروع تركيب وتوريد أجهزة...') }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">{{ t('الجهة المالكة / العميل:') }}</label>
                            <select name="customer_id" class="form-select form-select-sm">
                                <option value="">{{ t('اختر العميل...') }}</option>
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">{{ t('قيمة العقد الإجمالية (د.أ):') }}</label>
                            <input type="number" step="0.001" name="contract_value" class="form-control form-control-sm fw-bold text-primary font-mono" value="0.000" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">{{ t('التكلفة التقديرية المخططة (د.أ):') }}</label>
                            <input type="number" step="0.001" name="expected_cost" class="form-control form-control-sm font-mono" value="0.000" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">{{ t('نسبة المحتجزات النقدية (% Retention):') }}</label>
                            <input type="number" step="0.1" name="retention_rate" class="form-control form-control-sm font-mono" value="10.0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">{{ t('تاريخ البدء:') }}</label>
                            <input type="date" name="start_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">{{ t('تاريخ التسليم المتوقع:') }}</label>
                            <input type="date" name="end_date" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold">{{ t('الحالة:') }}</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="in_progress">{{ t('قيد التنفيذ') }}</option>
                                <option value="tender">{{ t('عطاء / قيد الدراسة') }}</option>
                                <option value="approved">{{ t('معتمد') }}</option>
                                <option value="on_hold">{{ t('معلق') }}</option>
                                <option value="completed">{{ t('مكتمل') }}</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">{{ t('ملاحظات ومواصفات المشروع:') }}</label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="{{ t('ملاحظات إضافية...') }}"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ t('إلغاء') }}</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-bold">{{ t('حفظ المشروع') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Project costs posted to the ledger (§10-03) --}}
<div class="card border-0 shadow-sm mt-3">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-receipt-cutoff me-2"></i>{{ t('كلف المشاريع المرحّلة إلى الدفاتر') }}</span>
        <span class="badge bg-primary">{{ t('إجمالي الكلف المرحّلة:') }} {{ number_format((float)($costsTotal ?? 0), 3) }} {{ t('د.أ') }}</span>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('erp.projects.costs.store', ['id' => $projects->first()->id ?? 0]) }}" id="projectCostForm" class="row g-2 align-items-end mb-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">{{ t('المشروع') }}</label>
                <select name="__project" id="projectCostProject" class="form-select form-select-sm" onchange="document.getElementById('projectCostForm').action='/projects/'+this.value+'/costs'">
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}">{{ $p->code }} — {{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">{{ t('نوع الكلفة') }}</label>
                <select name="cost_type" class="form-select form-select-sm" required>
                    <option value="material">{{ t('مواد') }}</option>
                    <option value="labor">{{ t('عمالة') }}</option>
                    <option value="subcontractor">{{ t('مقاول باطن') }}</option>
                    <option value="expense">{{ t('مصروف') }}</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">{{ t('المبلغ (د.أ)') }}</label>
                <input type="number" step="0.001" min="0.001" name="amount" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">{{ t('التاريخ') }}</label>
                <input type="date" name="cost_date" value="{{ date('Y-m-d') }}" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">{{ t('طريقة الدفع') }}</label>
                <select name="payment_method" class="form-select form-select-sm" required>
                    <option value="cash">{{ t('نقداً (صندوق)') }}</option>
                    <option value="bank">{{ t('بنك') }}</option>
                    <option value="payable">{{ t('على الحساب (دائن)') }}</option>
                    <option value="cheque">{{ t('شيك صادر') }}</option>
                </select>
            </div>
            <div class="col-md-1">
                <button class="btn btn-primary btn-sm w-100 fw-bold">{{ t('ترحيل') }}</button>
            </div>
            <div class="col-12">
                <input type="text" name="description" maxlength="500" class="form-control form-control-sm" placeholder="{{ t('وصف الكلفة / المستفيد') }}">
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light small"><tr><th>#</th><th>{{ t('المشروع') }}</th><th>{{ t('النوع') }}</th><th>{{ t('المبلغ') }}</th><th>{{ t('التاريخ') }}</th><th>{{ t('القيد') }}</th></tr></thead>
                <tbody class="small">
                    @forelse(($recentCosts ?? collect()) as $c)
                        <tr>
                            <td>{{ $c->id }}</td>
                            <td>{{ $c->project_code }} — {{ $c->project_name }}</td>
                            <td>{{ ['material' => t('مواد'), 'labor' => t('عمالة'), 'subcontractor' => t('مقاول باطن'), 'expense' => t('مصروف')][$c->cost_type] ?? $c->cost_type }}</td>
                            <td class="font-monospace">{{ number_format((float)$c->amount, 3) }}</td>
                            <td>{{ $c->cost_date }}</td>
                            <td class="font-monospace">{{ $c->journal_entry_id ? \Illuminate\Support\Facades\DB::table('journal_entries')->where('id', $c->journal_entry_id)->value('entry_no') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">{{ t('لا توجد كلف مرحّلة بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function openBoqModal(projectId, projectName) {
    alert(@json(t('مشروع: ')) + projectName + "\n" + @json(t('جدول الكميات مدمج تلقائياً مع فواتير المشتريات ومخزون المواد المخصصة للمشروع!')));
}
</script>
@endsection
