@php
    $rptTenant = $tenant ?? null;
    $rptTpl = \App\Services\Platform\PrintTemplateService::forDocument('reports_header', $rptTenant->id ?? null);
    $rptHeaderFields = (array) ($rptTpl->header_fields ?? []);
    $rptAccent = \App\Services\Platform\PrintTemplateService::sanitizeHexColor($rptTpl->header_color ?? ($rptTenant->primary_color ?? '#1F2E4A'));
    $rptLocale = app()->getLocale() === 'en' ? 'en' : 'ar';
    $rptCompanyNameAr = $rptTenant->name ?? t('وثيق لإدارة الأعمال');
    $rptCompanyNameEn = $rptTenant->name_en ?? '';
    $rptRawLogo = $rptTenant->logo ?? ($rptTenant->logo_url ?? ($rptTenant->logo_path ?? null));
    $rptLogoSrc = null;
    if (!empty($rptRawLogo) && (!isset($rptHeaderFields['company_logo']) || !empty($rptHeaderFields['company_logo']))) {
        $rptRawLogoStr = trim((string) $rptRawLogo);
        if (preg_match('/^(https?:\/\/|\/|data:image\/)/i', $rptRawLogoStr)) {
            $rptLogoSrc = $rptRawLogoStr;
        } else {
            $rptLogoSrc = '/storage/' . ltrim($rptRawLogoStr, '/');
        }
    }
    $rptTitle = $reportTitle ?? trim(strip_tags($__env->yieldContent('title', t('تقرير مالي'))));
    $rptSubtitle = $subtitle ?? null;
    $rptDateFrom = $dateFrom ?? null;
    $rptDateTo = $dateTo ?? null;
    $rptAsOf = $asOf ?? null;
    $rptCurrency = $rptTenant->currency ?? 'JOD';
@endphp
<div class="hidden print:block watheeq-print-only print-avoid-break bg-white pb-3 mb-4" style="border-bottom: 2px solid {{ $rptAccent }};" dir="{{ $rptLocale === 'en' ? 'ltr' : 'rtl' }}">
    <div class="flex justify-between items-start gap-4">
        <div class="flex items-start gap-3 min-w-0">
            @if($rptLogoSrc)
                <img src="{{ $rptLogoSrc }}" alt="{{ $rptCompanyNameAr }}" class="h-14 w-auto max-w-[120px] object-contain shrink-0">
            @endif
            <div class="space-y-0.5 min-w-0">
                <div class="text-lg font-black leading-tight" style="color: {{ $rptAccent }};">
                    {{ $rptLocale === 'en' && $rptCompanyNameEn ? $rptCompanyNameEn : $rptCompanyNameAr }}
                </div>
                @if($rptLocale !== 'en' && !empty($rptCompanyNameEn))
                    <div class="text-xs font-semibold text-slate-600">{{ $rptCompanyNameEn }}</div>
                @elseif($rptLocale === 'en' && !empty($rptCompanyNameAr) && $rptCompanyNameAr !== $rptCompanyNameEn)
                    <div class="text-xs font-semibold text-slate-600">{{ $rptCompanyNameAr }}</div>
                @endif
                <div class="text-[11px] text-slate-700 flex flex-wrap gap-x-3 gap-y-0.5 pt-0.5">
                    @if(!empty($rptTenant->tax_number))
                        <span>{{ t('الرقم الضريبي:') }} <strong class="font-mono bidi-ltr">{{ $rptTenant->tax_number }}</strong></span>
                    @endif
                    @if(!empty($rptTenant->commercial_record))
                        <span>{{ t('السجل التجاري:') }} <strong class="font-mono bidi-ltr">{{ $rptTenant->commercial_record }}</strong></span>
                    @endif
                    @if(!empty($rptTenant->phone))
                        <span>{{ t('هاتف:') }} <strong class="font-mono bidi-ltr">{{ $rptTenant->phone }}</strong></span>
                    @endif
                </div>
                @if(!empty($rptTenant->address))
                    <div class="text-[10px] text-slate-600">{{ $rptTenant->address }}</div>
                @endif
            </div>
        </div>

        <div class="text-end shrink-0 space-y-1">
            <div class="inline-block px-3 py-1 rounded text-xs font-black text-white" style="background-color: {{ $rptAccent }};">
                {{ $rptTitle }}
            </div>
            @if(!empty($rptSubtitle))
                <div class="text-[11px] font-bold text-slate-800">{{ $rptSubtitle }}</div>
            @endif
            <div class="text-[10px] text-slate-700 space-y-0.5">
                @if(!empty($rptDateFrom) || !empty($rptDateTo))
                    <div>
                        {{ t('الفترة المالية:') }}
                        <span class="font-mono font-bold bidi-ltr">{{ $rptDateFrom ?: '—' }} &rarr; {{ $rptDateTo ?: '—' }}</span>
                    </div>
                @elseif(!empty($rptAsOf))
                    <div>
                        {{ t('كما في:') }}
                        <span class="font-mono font-bold bidi-ltr">{{ $rptAsOf }}</span>
                    </div>
                @endif
                <div>
                    {{ t('تاريخ الطباعة:') }}
                    <span class="font-mono bidi-ltr">{{ date('Y-m-d H:i') }}</span>
                    <span class="mx-1">|</span>
                    {{ t('العملة:') }} <strong class="font-mono">{{ $rptCurrency }}</strong>
                </div>
            </div>
        </div>
    </div>
</div>
