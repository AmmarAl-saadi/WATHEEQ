@extends('layouts.app')

@section('title', t('المساعد المالي الذكي | وثيق ERP'))

@section('content')
@php
    $aiCurrency = $tenant->currency ?? 'JOD';
    $aiArrowIcon = app()->getLocale() === 'en' ? 'bi-arrow-right-short' : 'bi-arrow-left-short';
@endphp
<div class="container-fluid py-3" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-robot me-2"></i>{{ t('المساعد المالي الذكي للمدير والمحاسب (ERP Executive AI Assistant)') }}</h4>
            <span class="text-muted small">{{ t('تحليل أداء المبيعات، كشف مخاطر السيولة، تنبيهات الشيكات المستحقة، وتحليل هوامش الربحية آلياً') }}</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm px-3 fw-bold" onclick="location.reload()"><i class="bi bi-arrow-clockwise me-1"></i>{{ t('تحديث التحليل الذكي') }}</button>
        </div>
    </div>

    <!-- AI Security & Guardrails Badge -->
    <div class="alert alert-info py-2 small d-flex align-items-center justify-content-between mb-4 border-0 shadow-sm" role="alert">
        <div>
            <i class="bi bi-shield-lock-fill me-2 fs-6"></i>
            <strong>{{ t('ضوابط الأمان الحكومية والمحاسبية (AI Governance):') }}</strong> {{ t('يعمل الذكاء الاصطناعي بصلاحية القراءة فقط (Scoped Read-Only) ولا يقوم بالترحيل أو الدفع الذاتي دون اعتماد بشري مباشر (Human Confirmation).') }}
        </div>
        <span class="badge bg-primary">{{ t('نظام حماية ضد حقن الأوامر (Prompt-Defense)') }}</span>
    </div>

    <div class="row g-3">
        <!-- Main AI Insights Feed -->
        <div class="col-md-8">
            <!-- Strategic Recommendations Card -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 fw-bold border-bottom d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-stars text-warning me-2"></i>{{ t('التوصيات الاستراتيجية والتحليل المالي المباشر') }}</span>
                    <span class="badge bg-success">{{ t('تم التوليد في الوقت الحقيقي') }}</span>
                </div>
                <div class="card-body p-4">
                    <div class="mb-4 p-3 rounded border-start border-primary border-4 bg-light">
                        <h6 class="fw-bold text-primary mb-1"><i class="bi bi-cash-stack me-2"></i>{{ t('موقف السيولة النقدية والمقبوضات المتوقعة:') }}</h6>
                        <p class="small text-muted mb-0">{{ t('إجمالي النقدية والبنوك الحالية يبلغ') }} <strong class="text-dark font-mono">{{ number_format($totalCash, 3) }} {{ $aiCurrency }}</strong>{{ t('. يوجد في محفظة الشيكات أوراق قبض بقيمة إجمالية') }} <strong class="text-dark font-mono">{{ number_format($pendingChequesTotal, 3) }} {{ $aiCurrency }}</strong>@if($liquidityRatio !== null) — {{ t('نسبة تغطية النقد للذمم الدائنة:') }} <strong class="text-dark font-mono">{{ number_format($liquidityRatio, 1) }}%</strong>@endif.</p>
                    </div>

                    <div class="mb-4 p-3 rounded border-start {{ ($jofotaraRejectedCount ?? 0) > 0 ? 'border-danger' : 'border-success' }} border-4 bg-light">
                        <h6 class="fw-bold {{ ($jofotaraRejectedCount ?? 0) > 0 ? 'text-danger' : 'text-success' }} mb-1"><i class="bi bi-graph-up-arrow me-2"></i>{{ t('تحليل المبيعات وحالة JoFotara (ISTD):') }}</h6>
                        <p class="small text-muted mb-0">{{ t('صافي المبيعات (بعد المرتجعات) يبلغ') }} <strong class="text-dark font-mono">{{ number_format($totalSales, 3) }} {{ $aiCurrency }}</strong>. {{ t('حالة الربط مع نظام الفوترة الوطني:') }} <strong class="text-success font-mono">{{ $jofotaraSubmittedCount ?? 0 }}</strong> {{ t('مرسلة/مقبولة') }} | <strong class="text-warning text-dark font-mono">{{ $jofotaraPendingCount ?? 0 }}</strong> {{ t('معلقة') }} | <strong class="text-danger font-mono">{{ $jofotaraRejectedCount ?? 0 }}</strong> {{ t('مرفوضة') }}.</p>
                    </div>

                    <div class="mb-0 p-3 rounded border-start {{ $lowStockCount > 0 ? 'border-warning' : 'border-success' }} border-4 bg-light">
                        <h6 class="fw-bold {{ $lowStockCount > 0 ? 'text-warning text-dark' : 'text-success' }} mb-1"><i class="bi bi-box-seam me-2"></i>{{ t('حركة المخزون وإعادة الطلب:') }}</h6>
                        @if($lowStockCount > 0)
                            <p class="small text-muted mb-0">{{ t('تم رصد') }} <strong class="text-dark">{{ $lowStockCount }} {{ t('أصناف') }}</strong> {{ t('وصلت إلى حد الأمان أو الحد الأدنى لإعادة الطلب. يُوصى بإنشاء أوامر شراء (PO) جديدة لتفادي نفاد المخزون التشغيلي.') }}</p>
                        @else
                            <p class="small text-muted mb-0">{{ t('جميع الأصناف ضمن مستويات المخزون الآمنة حالياً، ولا توجد أصناف تحت الحد الأدنى لإعادة الطلب.') }}</p>
                        @endif
                    </div>
                </div>
            </div>

            <!-- AI Interactive Question Box -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3 fw-bold border-bottom">
                    <i class="bi bi-chat-dots-fill text-primary me-2"></i>{{ t('اسأل المساعد المالي الذكي (CFO / Auditor AI Assistant)') }}
                </div>
                <div class="card-body p-4">
                    <div class="input-group mb-3">
                        <input type="text" class="form-control" id="aiQuestionInput" placeholder="{{ t('مثال: ما هو هامش الربح المتوقع هذا الشهر؟ أو ما هي أعلى المصروفات؟') }}">
                        <button class="btn btn-primary px-4 fw-bold" type="button" onclick="askAi()"><i class="bi bi-send me-1"></i>{{ t('تحليل') }}</button>
                    </div>
                    <div id="aiResponseBox" class="p-3 bg-light rounded text-muted small" style="min-height: 80px;">
                        {{ t('انقر على أحد الأسئلة السريعة أو اكتب استفسارك المالي لتحليله فورياً بناءً على بيانات الأستاذ العام والمبيعات والمخزون.') }}
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar Financial Pulse -->
        <div class="col-md-4">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white py-3 fw-bold border-bottom">
                    <i class="bi bi-speedometer2 text-primary me-2"></i>{{ t('مؤشرات النبض المالي (Financial Pulse)') }}
                </div>
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('صافي المبيعات:') }}</span>
                        <span class="fw-bold font-mono text-dark">{{ number_format($totalSales, 3) }} {{ $aiCurrency }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('رصيد الذمم المدينة (العملاء):') }}</span>
                        <span class="fw-bold font-mono text-primary">{{ number_format($totalReceivables, 3) }} {{ $aiCurrency }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('رصيد الذمم الدائنة (الموردين):') }}</span>
                        <span class="fw-bold font-mono text-danger">{{ number_format($totalPayables, 3) }} {{ $aiCurrency }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('النقد والبنوك المتاحة:') }}</span>
                        <span class="fw-bold font-mono text-success">{{ number_format($totalCash, 3) }} {{ $aiCurrency }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('شيكات برسم التحصيل:') }}</span>
                        <span class="fw-bold font-mono text-info">{{ number_format($pendingChequesTotal, 3) }} {{ $aiCurrency }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('شيكات مرتجعة:') }}</span>
                        <span class="fw-bold font-mono {{ ($bouncedChequesCount ?? 0) > 0 ? 'text-danger' : 'text-success' }}">{{ $bouncedChequesCount ?? 0 }} ({{ number_format($bouncedChequesTotal ?? 0, 3) }} {{ $aiCurrency }})</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2">
                        <span class="small text-muted">{{ t('فرق ميزان المراجعة:') }}</span>
                        <span class="fw-bold font-mono {{ ($trialBalanceDrift ?? 0) > 0.0005 ? 'text-danger' : 'text-success' }}">{{ number_format($trialBalanceDrift ?? 0, 3) }} {{ $aiCurrency }}</span>
                    </div>
                </div>
            </div>

            <!-- Quick Action Prompts -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-light py-2 fw-bold text-dark small border-bottom">
                    {{ t('استفسارات سريعة مجهزة مسبقاً') }}
                </div>
                <div class="list-group list-group-flush small">
                    <button type="button" class="list-group-item list-group-item-action py-2" onclick="setQuestion(@js(t('ما هي نسبة السيولة ومطابقة الذمم مع النقد؟')))">
                        <i class="bi {{ $aiArrowIcon }} text-primary me-1"></i>{{ t('ما هي نسبة السيولة ومطابقة الذمم مع النقد؟') }}
                    </button>
                    <button type="button" class="list-group-item list-group-item-action py-2" onclick="setQuestion(@js(t('هل يوجد فواتير غير مطابقة أو شيكات مرتجعة؟')))">
                        <i class="bi {{ $aiArrowIcon }} text-primary me-1"></i>{{ t('هل يوجد فواتير غير مطابقة أو شيكات مرتجعة؟') }}
                    </button>
                    <button type="button" class="list-group-item list-group-item-action py-2" onclick="setQuestion(@js(t('ما هي التوصية الضريبية للإقرار القادم لدى ISTD؟')))">
                        <i class="bi {{ $aiArrowIcon }} text-primary me-1"></i>{{ t('ما هي التوصية الضريبية للإقرار القادم لدى ISTD؟') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const AI_METRICS = {
    currency: @json($aiCurrency),
    cash: @json(number_format($totalCash, 3)),
    payables: @json(number_format($totalPayables, 3)),
    receivables: @json(number_format($totalReceivables, 3)),
    sales: @json(number_format($totalSales, 3)),
    liquidityRatio: @json($liquidityRatio),
    pendingCheques: @json(number_format($pendingChequesTotal, 3)),
    bouncedCount: @json((int) ($bouncedChequesCount ?? 0)),
    bouncedTotal: @json(number_format($bouncedChequesTotal ?? 0, 3)),
    jofotaraSubmitted: @json((int) ($jofotaraSubmittedCount ?? 0)),
    jofotaraPending: @json((int) ($jofotaraPendingCount ?? 0)),
    jofotaraRejected: @json((int) ($jofotaraRejectedCount ?? 0)),
    tbDrift: @json(number_format($trialBalanceDrift ?? 0, 3)),
    tbDriftRaw: @json((float) ($trialBalanceDrift ?? 0)),
    lowStock: @json((int) $lowStockCount),
};

function setQuestion(q) {
    document.getElementById('aiQuestionInput').value = q;
    askAi();
}

function askAi() {
    const q = (document.getElementById('aiQuestionInput').value || '').trim();
    const box = document.getElementById('aiResponseBox');
    if (!q) return;

    box.innerHTML = '';
    const wrapper = document.createElement('div');
    wrapper.className = 'text-dark';

    const title = document.createElement('strong');
    const body = document.createTextNode(' ');

    if (q.includes(@json('سيولة')) || q.includes(@json('النقد')) || /liquidity|cash/i.test(q)) {
        title.textContent = @json(t('تقرير السيولة الفعلي:'));
        const ratioText = AI_METRICS.liquidityRatio === null
            ? @json(t('لا توجد ذمم دائنة قائمة لحساب النسبة.'))
            : (@json(t('نسبة النقد إلى الذمم الدائنة:')) + ' ' + AI_METRICS.liquidityRatio + '%');
        body.textContent = ' '
            + @json(t('النقد والبنوك:')) + ' ' + AI_METRICS.cash + ' ' + AI_METRICS.currency
            + ' | ' + @json(t('الذمم الدائنة:')) + ' ' + AI_METRICS.payables + ' ' + AI_METRICS.currency
            + ' | ' + ratioText
            + ' | ' + @json(t('شيكات برسم التحصيل:')) + ' ' + AI_METRICS.pendingCheques + ' ' + AI_METRICS.currency + '.';
    } else if (q.includes(@json('شيكات')) || q.includes(@json('مرتجعة')) || /cheque|bounce/i.test(q)) {
        title.textContent = @json(t('تقرير الشيكات الفعلي:'));
        body.textContent = ' '
            + @json(t('عدد الشيكات المرتجعة:')) + ' ' + AI_METRICS.bouncedCount
            + ' (' + AI_METRICS.bouncedTotal + ' ' + AI_METRICS.currency + ')'
            + ' | ' + @json(t('قيمة الشيكات قيد التحصيل:')) + ' ' + AI_METRICS.pendingCheques + ' ' + AI_METRICS.currency + '.';
    } else if (q.includes(@json('ضريبة')) || q.includes('ISTD') || /tax|istd|jofotara/i.test(q)) {
        title.textContent = @json(t('حالة الضريبة و JoFotara الفعلية:'));
        body.textContent = ' '
            + @json(t('الفواتير المرسلة/المقبولة:')) + ' ' + AI_METRICS.jofotaraSubmitted
            + ' | ' + @json(t('المعلقة:')) + ' ' + AI_METRICS.jofotaraPending
            + ' | ' + @json(t('المرفوضة:')) + ' ' + AI_METRICS.jofotaraRejected + '.';
    } else {
        title.textContent = @json(t('ملخص المؤشرات الفعلية:'));
        const tbText = AI_METRICS.tbDriftRaw > 0.0005
            ? (@json(t('يوجد فرق في ميزان المراجعة بقيمة')) + ' ' + AI_METRICS.tbDrift + ' ' + AI_METRICS.currency)
            : @json(t('ميزان المراجعة متوازن (فرق 0.000)'));
        body.textContent = ' '
            + @json(t('صافي المبيعات:')) + ' ' + AI_METRICS.sales + ' ' + AI_METRICS.currency
            + ' | ' + tbText
            + ' | ' + @json(t('أصناف عند/دون حد إعادة الطلب:')) + ' ' + AI_METRICS.lowStock + '.';
    }

    wrapper.appendChild(title);
    wrapper.appendChild(body);
    box.appendChild(wrapper);
}
</script>
@endsection
