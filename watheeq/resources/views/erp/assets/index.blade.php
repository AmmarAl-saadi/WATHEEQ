@extends('layouts.app')

@section('title', t('سجل الأصول الثابتة ومحرك الإهلاك | وثيق ERP'))

@section('content')
@php $assetCurrency = $tenant->currency ?? 'JOD'; @endphp
<div class="container-fluid py-3" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom no-print">
        <div>
            <h4 class="fw-bold mb-1" style="color:#1F2E4A;"><i class="bi bi-buildings-fill me-2"></i>{{ t('سجل الأصول الثابتة ومحرك الإهلاك الآلي (Fixed Assets & Depreciation)') }}</h4>
            <span class="text-muted small">{{ t('إدارة الأصول الرأسمالية، حساب نسب الإهلاك السنوي، وتوليد القيود المحاسبية التلقائية للأستاذ العام') }}</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm text-white fw-bold" style="background:#1F2E4A;" data-bs-toggle="modal" data-bs-target="#newAssetModal"><i class="bi bi-plus-lg me-1"></i>{{ t('إضافة أصل جديد') }}</button>
            <button type="button" class="btn btn-outline-secondary btn-sm fw-bold" onclick="window.print()"><i class="bi bi-printer me-1"></i>{{ t('طباعة') }}</button>
            <form action="{{ route('erp.assets.depreciate.run') }}" method="POST" class="d-inline">
                @csrf
                <button type="submit" class="btn btn-danger btn-sm px-3 fw-bold shadow-sm" onclick="return confirm(@js(t('هل تريد بالتأكيد تشغيل محرك الإهلاك الآلي وتوليد القيود المحاسبية لهذه الفترة؟')))">
                    <i class="bi bi-calculator me-1"></i>{{ t('تشغيل قيد الإهلاك الآلي الفوري') }}
                </button>
            </form>
        </div>
    </div>

    @include('erp.partials.print_report_header', ['title' => t('سجل الأصول الثابتة ومحرك الإهلاك الآلي')])

    <!-- Top KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-4 p-3 bg-white" style="border-color:#1F2E4A !important;">
                <div class="text-muted small fw-bold mb-1">{{ t('إجمالي تكلفة شراء الأصول') }}</div>
                <div class="fs-4 fw-bold text-dark font-mono">{{ number_format($totalPurchaseCost, 3) }} <small class="fs-7 text-muted">{{ $assetCurrency }}</small></div>
                <div class="text-muted small mt-1">{{ count($assets) }} {{ t('أصل مسجل بالنظام') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-danger border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('مجمع الإهلاك المتراكم') }}</div>
                <div class="fs-4 fw-bold text-danger font-mono">{{ number_format($totalAccumulatedDepreciation, 3) }} <small class="fs-7 text-muted">{{ $assetCurrency }}</small></div>
                <div class="text-danger small mt-1"><i class="bi bi-arrow-down-right me-1"></i>{{ t('إهلاك مرحل دفترياً') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-success border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('صافي القيمة الدفترية الحالية (Book Value)') }}</div>
                <div class="fs-4 fw-bold text-success font-mono">{{ number_format($totalBookValue, 3) }} <small class="fs-7 text-muted">{{ $assetCurrency }}</small></div>
                <div class="text-success small mt-1 fw-bold">{{ t('القيمة الحقيقية في الميزانية') }}</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 border-start border-info border-4 p-3 bg-white">
                <div class="text-muted small fw-bold mb-1">{{ t('دورات الإهلاك المنفذة') }}</div>
                <div class="fs-4 fw-bold text-info font-mono">{{ count($depreciationRuns) }} <small class="fs-7 text-muted">{{ t('عملية') }}</small></div>
                <div class="text-muted small mt-1">{{ t('توليد قيود أوتوماتيكي') }}</div>
            </div>
        </div>
    </div>

    <!-- Assets List Table -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 fw-bold d-flex justify-content-between align-items-center border-bottom">
            <span><i class="bi bi-list-check me-2 text-primary"></i>{{ t('سجل تفاصيل الأصول الثابتة وحساب الإهلاك السنوي') }}</span>
            <span class="badge bg-light text-dark border">{{ t('دليل الأصول المعتمد') }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-bordered mb-0 align-middle text-center">
                <thead class="table-light small">
                    <tr>
                        <th>{{ t('كود الأصل') }}</th>
                        <th>{{ t('اسم الأصل ومواصفاته') }}</th>
                        <th>{{ t('تاريخ الشراء') }}</th>
                        <th>{{ t('الموقع / الفرع') }}</th>
                        <th>{{ t('سعر الشراء') }} ({{ $assetCurrency }})</th>
                        <th>{{ t('نسبة الإهلاك السنوي (%)') }}</th>
                        <th>{{ t('مجمع الإهلاك السابق') }}</th>
                        <th>{{ t('القيمة الدفترية الحالية') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($assets as $a)
                        <tr>
                            <td class="fw-bold font-mono text-primary">{{ $a->asset_code }}</td>
                            <td class="fw-bold text-start">{{ $a->name }}</td>
                            <td>{{ $a->purchase_date }}</td>
                            <td>{{ $a->location }}</td>
                            <td class="fw-bold font-mono">{{ number_format($a->purchase_cost, 3) }}</td>
                            <td class="font-mono text-danger fw-bold">{{ rtrim(rtrim(number_format((float) ($a->depreciation_rate ?? 0), 2, '.', ''), '0'), '.') }}%</td>
                            <td class="font-mono text-danger">{{ number_format($a->accumulated_depreciation, 3) }}</td>
                            <td class="font-mono text-success fw-bold">{{ number_format($a->book_value, 3) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-4 text-muted">{{ t('لا يوجد أصول مسجلة حالياً. استخدم زر "إضافة أصل جديد".') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Depreciation Runs History -->
    @if(count($depreciationRuns) > 0)
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-light py-2 fw-bold text-dark border-bottom">
            <i class="bi bi-clock-history me-2 text-secondary"></i>{{ t('سجل دورات الإهلاك الآلي والقيود المرحلة') }}
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0 text-center small">
                <thead class="table-light">
                    <tr>
                        <th>{{ t('رقم العملية') }}</th>
                        <th>{{ t('الفترة المالية') }}</th>
                        <th>{{ t('تاريخ التشغيل') }}</th>
                        <th>{{ t('مجموع مبلغ الإهلاك') }} ({{ $assetCurrency }})</th>
                        <th>{{ t('عدد الأصول') }}</th>
                        <th>{{ t('رقم قيد اليومية') }}</th>
                        <th>{{ t('الحالة') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($depreciationRuns as $run)
                        <tr>
                            <td class="fw-bold font-mono">{{ $run->run_no }}</td>
                            <td>{{ $run->period_name }}</td>
                            <td>{{ $run->run_date }}</td>
                            <td class="fw-bold font-mono text-danger">{{ number_format($run->total_depreciation, 3) }}</td>
                            <td>{{ $run->assets_count }}</td>
                            <td class="font-mono text-primary fw-bold">{{ $run->journal_entry_no ?? 'AUTO-DEPR-JV' }}</td>
                            <td><span class="badge bg-success">{{ t('مرحل للأستاذ العام') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>

<!-- Modal: New Asset -->
<div class="modal fade" id="newAssetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content shadow border-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
            <div class="modal-header text-white py-2" style="background:#1F2E4A;">
                <h6 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>{{ t('تسجيل أصل رأسمالي جديد في النظام') }}</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="{{ route('erp.fixed_assets.store') }}" method="POST">
                @csrf
                <input type="hidden" name="from_hub" value="1">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">{{ t('كود الأصل:') }}</label>
                        <input type="text" name="asset_code" class="form-control form-control-sm font-mono fw-bold" value="AST-{{ rand(1000, 9999) }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">{{ t('اسم الأصل / الوصف:') }}</label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="{{ t('سيارة توزيع / سيرفر رئيسي...') }}" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ t('تاريخ الشراء:') }}</label>
                            <input type="date" name="purchase_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ t('الموقع:') }}</label>
                            <input type="text" name="location" class="form-control form-control-sm" value="{{ $tenant->city ?? $tenant->name ?? t('المقر الرئيسي') }}">
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ t('تكلفة الشراء') }} ({{ $assetCurrency }}):</label>
                            <input type="number" step="0.001" min="0.001" name="cost" class="form-control form-control-sm font-mono fw-bold" style="color:#1F2E4A;" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ t('نسبة الإهلاك السنوي (%):') }}</label>
                            <input type="number" step="0.1" min="0" max="100" name="depreciation_rate" class="form-control form-control-sm font-mono text-danger fw-bold" value="10.0" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ t('إلغاء') }}</button>
                    <button type="submit" class="btn btn-sm px-4 fw-bold text-white" style="background:#1F2E4A;">{{ t('حفظ الأصل') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
