@extends('layouts.app')

@section('title', t('إدارة المشاريع والعطاءات والخدمة الميدانية (Projects & Tenders)'))

@section('content')
@php
    $isEn = app()->getLocale() === 'en';
    $dir = $isEn ? 'ltr' : 'rtl';
    $tenantId = (int) ($tenant->id ?? session('active_tenant_id') ?? auth()->user()?->tenant_id ?? 1);
    $boqByProject = [];
    if (\Illuminate\Support\Facades\Schema::hasTable('project_boq_items')) {
        $boqQuery = \Illuminate\Support\Facades\DB::table('project_boq_items');
        if (\Illuminate\Support\Facades\Schema::hasColumn('project_boq_items', 'tenant_id')) {
            $boqQuery->where('tenant_id', $tenantId);
        } else {
            $boqQuery->whereIn('project_id', $projects->pluck('id')->all() ?: [0]);
        }
        foreach ($boqQuery->orderBy('id')->get() as $item) {
            $boqByProject[(int) $item->project_id][] = [
                'id' => (int) $item->id,
                'item_code' => $item->item_code ?? '',
                'description' => $item->description,
                'unit' => $item->unit,
                'quantity' => number_format((float) $item->quantity, 3, '.', ''),
                'estimated_unit_cost' => number_format((float) $item->estimated_unit_cost, 3, '.', ''),
                'selling_unit_price' => number_format((float) $item->selling_unit_price, 3, '.', ''),
                'total_estimated_cost' => number_format((float) $item->total_estimated_cost, 3, '.', ''),
                'total_selling_price' => number_format((float) $item->total_selling_price, 3, '.', ''),
                'progress_percentage' => (int) ($item->progress_percentage ?? 0),
            ];
        }
    }
    $projectMetaMap = [];
    foreach ($projects as $projItem) {
        $items = $boqByProject[(int) $projItem->id] ?? [];
        $boqEst = 0.0;
        $boqSell = 0.0;
        foreach ($items as $it) {
            $boqEst += (float) $it['total_estimated_cost'];
            $boqSell += (float) $it['total_selling_price'];
        }
        $act = (float) ($projItem->actual_cost ?? 0);
        $projectMetaMap[(int) $projItem->id] = [
            'id' => (int) $projItem->id,
            'code' => $projItem->code,
            'name' => $projItem->name,
            'expected_cost' => number_format((float) ($projItem->expected_cost ?? 0), 3, '.', ''),
            'actual_cost' => number_format($act, 3, '.', ''),
            'boq_total_estimated' => number_format($boqEst, 3, '.', ''),
            'boq_total_selling' => number_format($boqSell, 3, '.', ''),
            'variance' => number_format(($boqEst > 0 ? $boqEst : (float) ($projItem->expected_cost ?? 0)) - $act, 3, '.', ''),
            'items' => $items,
            'store_url' => route('erp.projects.boq.store', ['id' => $projItem->id]),
            'print_url' => route('erp.projects.print', ['id' => $projItem->id]),
        ];
    }
@endphp
<div class="container-fluid py-3 text-start" dir="{{ $dir }}">
    <!-- Top Header -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
        <div class="min-w-0">
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-briefcase-fill me-2"></i>{{ t('إدارة المشاريع والعطاءات والخدمة الميدانية (Projects & Tenders)') }}</h4>
            <span class="text-muted small">{{ t('متابعة ربحية المشاريع، جداول الكميات (BOQ)، التكلفة الفعلية مقابل التقديرية، والمحتجزات النقدية') }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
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
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show py-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show py-2" role="alert">
            {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Metric Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 border-start border-primary border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('إجمالي قيمة العقود (Contracts)') }}</div>
                <div class="fs-4 fw-bold text-dark font-mono">{{ number_format($totalContractValue, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-success small mt-1"><i class="bi bi-check-circle me-1"></i>{{ $activeProjectsCount }} {{ t('مشاريع قيد التنفيذ') }}</div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 border-start border-warning border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('التكلفة التقديرية (Expected Cost)') }}</div>
                <div class="fs-4 fw-bold text-dark font-mono">{{ number_format($totalExpectedCost, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-muted small mt-1">{{ t('بناءً على جداول الكميات BOQ') }}</div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 border-start border-danger border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('التكلفة الفعلية المنفذة (Actual Cost)') }}</div>
                <div class="fs-4 fw-bold text-danger font-mono">{{ number_format($totalActualCost, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-muted small mt-1">{{ t('مشتريات ومصروفات وساعات عمل') }}</div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card shadow-sm border-0 border-start border-success border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('إجمالي الربح التقديري (Gross Margin)') }}</div>
                <div class="fs-4 fw-bold text-success font-mono">{{ number_format($totalGrossProfit, 3) }} <small class="fs-7 text-muted">{{ t('د.أ') }}</small></div>
                <div class="text-success small mt-1 fw-bold"><i class="bi bi-graph-up me-1"></i>{{ t('هامش ربح') }} {{ $averageGrossMargin }}%</div>
            </div>
        </div>
    </div>

    <!-- Active Projects Table & Progress Indicators -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 fw-bold d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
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
                            $boqCount = count($boqByProject[(int) $p->id] ?? []);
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
                                <div class="d-flex flex-wrap justify-content-center gap-1">
                                    <button type="button" class="btn btn-outline-primary btn-sm py-1 px-2" data-project-id="{{ $p->id }}" onclick="openBoqModal(this.dataset.projectId)">
                                        <i class="bi bi-list-task me-1"></i>{{ t('جدول الكميات BOQ') }} ({{ $boqCount }})
                                    </button>
                                    <a href="{{ route('erp.projects.print', ['id' => $p->id]) }}" class="btn btn-outline-dark btn-sm py-1 px-2">
                                        <i class="bi bi-printer me-1"></i>{{ t('طباعة') }}
                                    </a>
                                </div>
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
        <div class="modal-content shadow border-0 text-start" dir="{{ $dir }}">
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

<!-- Modal: Project BOQ CRUD & Variance -->
<div class="modal fade" id="boqModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0 text-start" dir="{{ $dir }}">
            <div class="modal-header bg-[#1F2E4A] text-white py-2">
                <h6 class="modal-title fw-bold">
                    <i class="bi bi-list-task me-2"></i>{{ t('جدول الكميات BOQ') }} — <span id="boqModalProjectTitle"></span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 space-y-4">
                <!-- BOQ vs Actual Cost Summary -->
                <div class="row g-2 text-center">
                    <div class="col-md-3 col-6">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">{{ t('إجمالي BOQ التقديري') }}</div>
                            <div class="fw-bold font-mono text-primary" id="boqStatEstimated">0.000</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">{{ t('إجمالي القيمة البيعية') }}</div>
                            <div class="fw-bold font-mono text-dark" id="boqStatSelling">0.000</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">{{ t('التكلفة الفعلية') }}</div>
                            <div class="fw-bold font-mono text-danger" id="boqStatActual">0.000</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6">
                        <div class="border rounded p-2 bg-light">
                            <div class="small text-muted">{{ t('انحراف الميزانية') }}</div>
                            <div class="fw-bold font-mono" id="boqStatVariance">0.000</div>
                        </div>
                    </div>
                </div>

                <!-- Persisted BOQ Items Table -->
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>{{ t('الكود') }}</th>
                                <th>{{ t('وصف البند') }}</th>
                                <th>{{ t('الوحدة') }}</th>
                                <th>{{ t('الكمية') }}</th>
                                <th>{{ t('تكلفة الوحدة') }}</th>
                                <th>{{ t('إجمالي التكلفة التقديرية') }}</th>
                                <th>{{ t('قيمة البيع') }}</th>
                                <th>{{ t('الإنجاز') }}</th>
                            </tr>
                        </thead>
                        <tbody id="boqItemsTbody" class="small"></tbody>
                    </table>
                </div>

                <!-- Add BOQ Item Form -->
                <form method="POST" action="" id="boqStoreForm" class="border rounded p-3 bg-light">
                    @csrf
                    <div class="fw-bold small mb-2 text-primary">{{ t('إضافة بند جديد إلى جدول الكميات (BOQ)') }}</div>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-2">
                            <label class="form-label small fw-bold mb-1">{{ t('الكود') }}</label>
                            <input type="text" name="item_code" class="form-control form-control-sm font-mono" placeholder="BOQ-001">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold mb-1">{{ t('وصف البند') }}</label>
                            <input type="text" name="description" required class="form-control form-control-sm" placeholder="{{ t('توريد وتركيب...') }}">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small fw-bold mb-1">{{ t('الوحدة') }}</label>
                            <input type="text" name="unit" value="{{ t('متر') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small fw-bold mb-1">{{ t('الكمية') }}</label>
                            <input type="number" step="0.001" min="0.001" name="quantity" value="1.000" required class="form-control form-control-sm font-mono">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold mb-1">{{ t('تكلفة الوحدة') }}</label>
                            <input type="number" step="0.001" min="0" name="estimated_unit_cost" value="0.000" required class="form-control form-control-sm font-mono">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold mb-1">{{ t('سعر البيع للوحدة') }}</label>
                            <input type="number" step="0.001" min="0" name="selling_unit_price" value="0.000" class="form-control form-control-sm font-mono">
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">{{ t('إضافة') }}</button>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <a href="#" id="boqPrintLink" class="btn btn-outline-dark btn-sm fw-bold">
                    <i class="bi bi-printer me-1"></i>{{ t('طباعة (A4)') }}
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ t('إغلاق') }}</button>
            </div>
        </div>
    </div>
</div>

{{-- Project costs posted to the ledger (§10-03) --}}
<div class="card border-0 shadow-sm mt-3 text-start" dir="{{ $dir }}">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-receipt-cutoff me-2"></i>{{ t('كلف المشاريع المرحّلة إلى الدفاتر') }}</span>
        <span class="badge bg-primary">{{ t('إجمالي الكلف المرحّلة:') }} {{ number_format((float)($costsTotal ?? 0), 3) }} {{ t('د.أ') }}</span>
    </div>
    <div class="card-body">
        @php $hasProjects = isset($projects) && count($projects) > 0; @endphp
        <form method="POST" action="{{ $hasProjects ? route('erp.projects.costs.store', ['id' => $projects->first()->id]) : '#' }}" id="projectCostForm" class="row g-2 align-items-end mb-3">
            @csrf
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">{{ t('المشروع') }}</label>
                <select name="__project" id="projectCostProject" class="form-select form-select-sm" {{ $hasProjects ? '' : 'disabled' }} onchange="document.getElementById('projectCostForm').action='/projects/'+this.value+'/costs'">
                    @forelse($projects as $p)
                        <option value="{{ $p->id }}">{{ $p->code }} — {{ $p->name }}</option>
                    @empty
                        <option value="">{{ t('لا توجد مشاريع بعد') }}</option>
                    @endforelse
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
                <button type="submit" {{ $hasProjects ? '' : 'disabled' }} class="btn btn-primary btn-sm w-100 fw-bold">{{ t('ترحيل') }}</button>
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
const watheeqProjectBoqMap = @json($projectMetaMap);
const watheeqBoqEmptyText = @json(t('لا توجد بنود BOQ مسجلة لهذا المشروع بعد.'));
const watheeqCurrencyCode = @json($tenant->currency ?? 'JOD');

function escapeBoqHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function openBoqModal(projectId) {
    const meta = watheeqProjectBoqMap[String(projectId)];
    if (!meta) return;

    document.getElementById('boqModalProjectTitle').textContent = meta.code + ' — ' + meta.name;
    document.getElementById('boqStatEstimated').textContent = meta.boq_total_estimated + ' ' + watheeqCurrencyCode;
    document.getElementById('boqStatSelling').textContent = meta.boq_total_selling + ' ' + watheeqCurrencyCode;
    document.getElementById('boqStatActual').textContent = meta.actual_cost + ' ' + watheeqCurrencyCode;

    const varEl = document.getElementById('boqStatVariance');
    varEl.textContent = meta.variance + ' ' + watheeqCurrencyCode;
    varEl.className = 'fw-bold font-mono ' + (parseFloat(meta.variance) >= 0 ? 'text-success' : 'text-danger');

    document.getElementById('boqStoreForm').action = meta.store_url;
    document.getElementById('boqPrintLink').href = meta.print_url;

    const tbody = document.getElementById('boqItemsTbody');
    if (!meta.items || meta.items.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-3">' + escapeBoqHtml(watheeqBoqEmptyText) + '</td></tr>';
    } else {
        tbody.innerHTML = meta.items.map(function (it) {
            return '<tr>' +
                '<td class="font-mono fw-bold">' + escapeBoqHtml(it.item_code || '—') + '</td>' +
                '<td>' + escapeBoqHtml(it.description) + '</td>' +
                '<td class="text-center">' + escapeBoqHtml(it.unit) + '</td>' +
                '<td class="font-mono text-end">' + escapeBoqHtml(it.quantity) + '</td>' +
                '<td class="font-mono text-end">' + escapeBoqHtml(it.estimated_unit_cost) + '</td>' +
                '<td class="font-mono fw-bold text-end">' + escapeBoqHtml(it.total_estimated_cost) + '</td>' +
                '<td class="font-mono text-end">' + escapeBoqHtml(it.total_selling_price) + '</td>' +
                '<td class="font-mono text-center">' + escapeBoqHtml(it.progress_percentage) + '%</td>' +
            '</tr>';
        }).join('');
    }

    const modalEl = document.getElementById('boqModal');
    if (window.bootstrap && window.bootstrap.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const reopenId = @json(session('open_boq_project'));
    if (reopenId) {
        openBoqModal(reopenId);
    }
});
</script>
@endsection
