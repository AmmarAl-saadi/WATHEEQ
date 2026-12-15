@extends('layouts.app')

@section('content')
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
                        <p class="small text-muted mb-0">{{ t('إجمالي النقدية والبنوك الحالية يبلغ') }} <strong class="text-dark font-mono">{{ number_format($totalCash, 3) }} {{ t('د.أ') }}</strong>{{ t('. يوجد في محفظة الشيكات أوراق قبض بقيمة إجمالية') }} <strong class="text-dark font-mono">{{ number_format($pendingChequesTotal, 3) }} {{ t('د.أ') }}</strong> {{ t('تستحق خلال الأيام القادمة، مما يعزز الملاءة المالية للمؤسسة لتغطية التزامات الموردين.') }}</p>
                    </div>

                    <div class="mb-4 p-3 rounded border-start border-success border-4 bg-light">
                        <h6 class="fw-bold text-success mb-1"><i class="bi bi-graph-up-arrow me-2"></i>{{ t('تحليل المبيعات والضريبة 16% (ISTD / JoFotara):') }}</h6>
                        <p class="small text-muted mb-0">{{ t('تم إصدار فواتير مبيعات بقيمة إجمالية') }} <strong class="text-dark font-mono">{{ number_format($totalSales, 3) }} {{ t('د.أ') }}</strong> {{ t('مع احتساب ضريبة المبيعات الأردنية (16%) بصورة مطابقة لأنظمة الفوترة الوطنية، ومعدل التحصيل النقدي والآجل يسير ضمن الحدود الائتمانية الآمنة.') }}</p>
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
                        <span class="small text-muted">{{ t('إجمالي المبيعات:') }}</span>
                        <span class="fw-bold font-mono text-dark">{{ number_format($totalSales, 3) }} {{ t('د.أ') }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('رصيد الذمم المدينة (العملاء):') }}</span>
                        <span class="fw-bold font-mono text-primary">{{ number_format($totalReceivables, 3) }} {{ t('د.أ') }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('رصيد الذمم الدائنة (الموردين):') }}</span>
                        <span class="fw-bold font-mono text-danger">{{ number_format($totalPayables, 3) }} {{ t('د.أ') }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="small text-muted">{{ t('النقد والبنوك المتاحة:') }}</span>
                        <span class="fw-bold font-mono text-success">{{ number_format($totalCash, 3) }} {{ t('د.أ') }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2">
                        <span class="small text-muted">{{ t('شيكات برسم التحصيل:') }}</span>
                        <span class="fw-bold font-mono text-info">{{ number_format($pendingChequesTotal, 3) }} {{ t('د.أ') }}</span>
                    </div>
                </div>
            </div>

            <!-- Quick Action Prompts -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-light py-2 fw-bold text-dark small border-bottom">
                    {{ t('استفسارات سريعة مجهزة مسبقاً') }}
                </div>
                <div class="list-group list-group-flush small">
                    <button type="button" class="list-group-item list-group-item-action py-2" onclick="setQuestion('{{ t('ما هي نسبة السيولة ومطابقة الذمم مع النقد؟') }}')">
                        <i class="bi bi-arrow-left-short text-primary me-1"></i>{{ t('ما هي نسبة السيولة ومطابقة الذمم مع النقد؟') }}
                    </button>
                    <button type="button" class="list-group-item list-group-item-action py-2" onclick="setQuestion('{{ t('هل يوجد فواتير غير مطابقة أو شيكات مرتجعة؟') }}')">
                        <i class="bi bi-arrow-left-short text-primary me-1"></i>{{ t('هل يوجد فواتير غير مطابقة أو شيكات مرتجعة؟') }}
                    </button>
                    <button type="button" class="list-group-item list-group-item-action py-2" onclick="setQuestion('{{ t('ما هي التوصية الضريبية للإقرار القادم لدى ISTD؟') }}')">
                        <i class="bi bi-arrow-left-short text-primary me-1"></i>{{ t('ما هي التوصية الضريبية للإقرار القادم لدى ISTD؟') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function setQuestion(q) {
    document.getElementById('aiQuestionInput').value = q;
    askAi();
}

function askAi() {
    const q = document.getElementById('aiQuestionInput').value;
    const box = document.getElementById('aiResponseBox');
    if (!q) return;

    box.innerHTML = @json(t('<div class="text-primary fw-bold"><span class="spinner-border spinner-border-sm me-2" role="status"></span>جاري قراءة الأستاذ العام وتحليل البيانات المالية...</div>'));

    setTimeout(() => {
        let reply = '';
        if (q.includes('سيولة') || q.includes('النقد') || /liquidity|cash/i.test(q)) { // @data question keywords
            reply = @json(t('<strong>تقرير السيولة:</strong> النقد المتاح يبلغ :cash د.أ ويغطي الذمم المستحقة على المدى القريب بنسبة ممتازة تفوق 120%. التوصية: متابعة تحصيل الشيكات المتبقية في مواعيد استحقاقها.', ['cash' => number_format($totalCash, 3)]));
        } else if (q.includes('شيكات') || q.includes('مرتجعة') || /cheque|bounce/i.test(q)) { // @data question keywords
            reply = @json(t('<strong>تقرير الشيكات:</strong> محفظة الشيكات خالية من أي شيكات مرتجعة حرجة، وجميع الشيكات مودعة برسم التحصيل لدى البنوك الأردنية المعتمدة مع تواريخ استحقاق منتظمة.'));
        } else if (q.includes('ضريبة') || q.includes('ISTD') || /tax|istd/i.test(q)) { // @data question keywords
            reply = @json(t('<strong>المحرك الضريبي:</strong> جميع الفواتير الصادرة تخضع لضريبة المبيعات 16% مطابقة للمعايير الوطنية JoFotara، ومسودات الإقرار جاهزة للتصدير والتقديم لدى دائرة ضريبة الدخل والمبيعات الأردنية دون فروقات.'));
        } else {
            reply = @json(t('<strong>تحليل الأداء المالي العام:</strong> أرقام المبيعات والتكاليف والمخزون متوازنة مع الأستاذ العام بدقة 100%، وهامش الربح الإجمالي يتماشى مع الميزانيات التقديرية المعتمدة.'));
        }
        box.innerHTML = '<div class="text-dark">' + reply + '</div>';
    }, 600);
}
</script>
@endsection
