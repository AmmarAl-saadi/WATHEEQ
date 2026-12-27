@php
    /**
     * Reusable DCTech-style Executive Corporate A4 Document Template.
     * Used by Sales/Purchase Invoices, Returns, and Price Quotations.
     * Every image, text, color, visibility toggle, and placement is driven by $tpl (Print Options).
     *
     * Expected variables:
     *   $docKind       : 'invoice' | 'quotation'
     *   $docNumber     : string
     *   $docDate       : string (Y-m-d)
     *   $docDueDate    : string (Y-m-d) | ''
     *   $docTime       : string (H:i) | ''
     *   $docTitle      : string (fallback title when override empty)
     *   $isVoided      : bool
     *   $voidReason    : string
     *   $customer      : array{name, company, address, email, phone, tax_number, code}
     *   $lines         : array of ['name', 'code', 'description', 'unit', 'image', 'qty', 'price', 'discount', 'discount_pct', 'net', 'tax', 'tax_rate', 'total']
     *   $subtotal      : float (before tax, after discounts)
     *   $discountTotal : float
     *   $taxTotal      : float
     *   $taxRateLabel  : string (e.g. '16')
     *   $grandTotal    : float
     *   $paidAmount    : float
     *   $balanceDue    : float
     *   $statusLabel   : string
     *   $paymentLabel  : string
     *   $qrImageSrc    : string|null
     *   $jofotaraUuid  : string|null
     *   $tenant        : object
     *   $tpl           : object (from PrintTemplateService::forDocument)
     *   $renderedNotes : string|null
     *   $currency      : string
     *   $issuerName    : string|null
     */
    $h = (array) ($tpl->header_fields ?? []);
    $c = (array) ($tpl->content_fields ?? []);
    $f = (array) ($tpl->footer_fields ?? []);
    $isEn = app()->getLocale() === 'en';
    $dir = $isEn ? 'ltr' : 'rtl';
    $barColor = \App\Services\Platform\PrintTemplateService::sanitizeHexColor($tpl->header_color ?? '#555555', '#555555');
    $sigBorderColor = \App\Services\Platform\PrintTemplateService::sanitizeHexColor($f['signature_border_color'] ?? '#486FF0', '#486FF0');

    // Logo resolution: custom uploaded logo > tenant logo > clean company text wordmark
    $rawLogo = !empty($h['custom_logo_url'])
        ? $h['custom_logo_url']
        : ($tenant->logo ?? ($tenant->logo_url ?? ($tenant->logo_path ?? '')));
    $showLogo = !isset($h['company_logo']) || !empty($h['company_logo']);
    $logoSrc = null;
    if ($showLogo && trim((string) $rawLogo) !== '') {
        $rawLogoStr = trim((string) $rawLogo);
        $logoSrc = preg_match('/^(https?:\/\/|\/|data:image\/)/i', $rawLogoStr)
            ? $rawLogoStr
            : '/storage/' . ltrim($rawLogoStr, '/');
    }
    $logoHeight = max(28, min(140, (int) ($h['logo_height'] ?? 55)));
    $logoPlacementRaw = (string) ($h['logo_placement'] ?? 'start');
    $logoPlacement = in_array($logoPlacementRaw, ['start', 'center', 'end'], true) ? $logoPlacementRaw : 'start';

    // Company Info (editable overrides from Print Options)
    $defaultCompanyName = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $companyName = trim((string) ($h['company_name_override'] ?? '')) !== '' ? $h['company_name_override'] : $defaultCompanyName;
    $companyDesc = trim((string) ($h['company_description'] ?? ''));
    $companyAddress = trim((string) ($h['company_address_override'] ?? '')) !== '' ? $h['company_address_override'] : (string) ($tenant->address ?? '');
    $companyPhone = trim((string) ($h['company_phone_override'] ?? '')) !== '' ? $h['company_phone_override'] : (string) ($tenant->phone ?? '');
    $companyEmail = trim((string) ($h['company_email_override'] ?? '')) !== '' ? $h['company_email_override'] : (string) ($tenant->email ?? '');
    $companyTax = trim((string) ($h['company_tax_override'] ?? '')) !== '' ? $h['company_tax_override'] : (string) ($tenant->tax_number ?? '');
    $companyCr = trim((string) ($h['company_cr_override'] ?? '')) !== '' ? $h['company_cr_override'] : (string) ($tenant->commercial_record ?? '');

    $docTitleFinal = trim((string) ($h['doc_title_override'] ?? '')) !== '' ? $h['doc_title_override'] : $docTitle;
    $ourInfoHeading = trim((string) ($h['our_info_heading'] ?? '')) !== '' ? $h['our_info_heading'] : t('بياناتنا');
    $customerInfoHeading = trim((string) ($h['customer_info_heading'] ?? '')) !== '' ? $h['customer_info_heading'] : ($docKind === 'purchase' ? t('المورد') : t('العميل'));
    $showOurInfo = !isset($h['show_our_info']) || !empty($h['show_our_info']);
    $showCustomerInfo = !isset($h['show_customer_info']) || !empty($h['show_customer_info']);
    $swapInfoBoxes = !empty($h['swap_info_boxes']);

    // Content column toggles & custom labels
    $showRowNo   = !isset($c['row_number']) || !empty($c['row_number']);
    $showItemNo  = !empty($c['item_no']);
    $showImage   = !empty($c['show_image']);
    $showName    = !isset($c['item_name']) || !empty($c['item_name']);
    $showUnit    = !empty($c['unit']);
    $showPrice   = !isset($c['price']) || !empty($c['price']);
    $showQty     = !isset($c['quantity']) || !empty($c['quantity']);
    $showDisc    = !empty($c['discount']) || !empty($c['discount_pct']);
    $showNet     = !empty($c['total_before_tax']);
    $showTaxCol  = !empty($c['tax']) || !empty($c['vat_amount']);
    $showTotal   = !isset($c['total']) || !empty($c['total']);

    $lblRowNo    = trim((string) ($c['label_row_no'] ?? '')) !== '' ? $c['label_row_no'] : '#';
    $lblImage    = trim((string) ($c['label_image'] ?? '')) !== '' ? $c['label_image'] : t('الصورة');
    $lblName     = trim((string) ($c['label_item_name'] ?? '')) !== '' ? $c['label_item_name'] : t('الوصف / البيان');
    $lblPrice    = trim((string) ($c['label_price'] ?? '')) !== '' ? $c['label_price'] : t('السعر');
    $lblQty      = trim((string) ($c['label_qty'] ?? '')) !== '' ? $c['label_qty'] : t('الكمية');
    $lblSubtotal = trim((string) ($c['label_subtotal'] ?? '')) !== '' ? $c['label_subtotal'] : t('المجموع');

    // Summary / Status / Signature / Terms
    $showStatusBox   = !isset($f['show_status_box']) || !empty($f['show_status_box']);
    $showSummaryBox  = !isset($f['show_summary_box']) || !empty($f['show_summary_box']);
    $swapSummary     = !empty($f['swap_summary_status']);
    $showQr          = !isset($f['qr_tlv']) || !empty($f['qr_tlv']);
    $showTafqeet     = !isset($f['spell_out_amount']) || !empty($f['spell_out_amount']);
    $showSigBox      = !isset($f['employee_signature']) || !empty($f['employee_signature']);
    $sigLabel        = trim((string) ($f['signature_label'] ?? '')) !== '' ? $f['signature_label'] : t('الشخص المفوض');
    $sigPositionRaw  = (string) ($f['signature_position'] ?? 'end');
    $sigPosition     = in_array($sigPositionRaw, ['start', 'center', 'end'], true) ? $sigPositionRaw : 'end';
    $sigUseLogo      = !isset($f['signature_use_logo']) || !empty($f['signature_use_logo']);
    $sigCustomSrc    = !empty($f['signature_image_url']) ? $f['signature_image_url'] : null;
    $sigImgSrc       = $sigCustomSrc ?: ($sigUseLogo ? $logoSrc : null);

    $showTerms       = !isset($f['show_terms']) || !empty($f['show_terms']);
    $termsHeading    = trim((string) ($f['terms_heading'] ?? '')) !== '' ? $f['terms_heading'] : t('الشروط والأحكام:');
    $payTermsHeading = trim((string) ($f['payment_terms_heading'] ?? '')) !== '' ? $f['payment_terms_heading'] : t('شروط الدفع:');
    $warTermsHeading = trim((string) ($f['warranty_terms_heading'] ?? '')) !== '' ? $f['warranty_terms_heading'] : t('شروط الضمان:');

    $payTermsRaw = trim((string) ($f['payment_terms_text'] ?? ''));
    $payTermsLines = $payTermsRaw !== '' ? array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $payTermsRaw)))) : [];

    $warTermsRaw = trim((string) ($f['warranty_terms_text'] ?? ''));
    $warTermsLines = $warTermsRaw !== '' ? array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $warTermsRaw)))) : [];

    $showNotes = !empty($f['notes']) && trim((string) ($renderedNotes ?? '')) !== '';
    $showPageStamp = !isset($f['show_page_stamp']) || !empty($f['show_page_stamp']);
    $footerCustomText = trim((string) ($f['footer_custom_text'] ?? ''));

    $fontSizeClass = !empty($h['small_print_size']) ? 'text-[10.5px]' : 'text-[11.5px]';
    $sigFlexClass = match ($sigPosition) {
        'start' => 'justify-start',
        'center' => 'justify-center',
        default => 'justify-end',
    };
@endphp

<div class="relative bg-white text-[#333333] {{ $fontSizeClass }} leading-relaxed" dir="{{ $dir }}" style="font-family: 'Plus Jakarta Sans', 'Cairo', sans-serif;">
    @if(!empty($isVoided))
        <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center z-10">
            <span class="text-6xl font-black tracking-widest text-rose-600/15 border-8 border-rose-600/20 px-8 py-3 rounded-2xl uppercase -rotate-12">VOID / REVERSED</span>
        </div>
        <div class="relative z-20 mb-4 p-3 rounded border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-sm print-avoid-break">
            {{ t('مستند ملغى / معكوس (VOID / REVERSED)') }}
            @if(!empty($voidReason))
                <span class="block text-xs font-bold mt-0.5">{{ t('السبب:') }} {{ $voidReason }}</span>
            @endif
        </div>
    @endif

    {{-- Optional custom top header banner --}}
    @if(!empty($renderedHeader) && trim((string) $renderedHeader) !== trim((string) $companyName) && trim((string) $renderedHeader) !== trim((string) ($tenant->name ?? '')))
        <div class="text-center pb-2 mb-3 border-b text-[11px] font-bold" style="color: {{ $barColor }}; border-color: {{ $barColor }}33;">
            {!! nl2br(e($renderedHeader)) !!}
        </div>
    @endif

    {{-- =================================================================
         SECTION 1: HEADER (Logo + Document Title & Meta Stack)
         Supports logo placement: start | center | end
         ================================================================= --}}
    <div class="mb-4 print-avoid-break">
        @if($logoPlacement === 'center')
            <div class="text-center mb-3">
                @if($logoSrc)
                    <img src="{{ $logoSrc }}" alt="{{ $companyName }}" class="mx-auto object-contain" style="height: {{ $logoHeight }}px; width: auto;">
                @else
                    <div class="text-xl font-black tracking-tight" style="color: {{ $barColor }};">{{ $companyName }}</div>
                    @if($companyDesc !== '')
                        <div class="text-[10.5px] text-slate-600 mt-0.5">{{ $companyDesc }}</div>
                    @endif
                @endif
            </div>
            <div class="flex flex-wrap justify-between items-center gap-3 border-t border-b py-2" style="border-color: #e5e7eb;">
                <div class="text-lg font-extrabold" style="color: {{ $barColor }};">{{ $docTitleFinal }}</div>
                <table class="text-[11px] border-collapse">
                    <tr>
                        <td class="text-slate-600 pe-4">{{ $docKind === 'quotation' ? t('رقم العرض:') : t('رقم الفاتورة:') }}</td>
                        <td class="font-bold font-mono bidi-ltr">#{{ $docNumber }}</td>
                    </tr>
                    @if(!isset($h['date']) || !empty($h['date']))
                    <tr>
                        <td class="text-slate-600 pe-4">{{ t('التاريخ:') }}</td>
                        <td class="font-mono bidi-ltr">{{ $docDate }}@if(!empty($h['time']) && !empty($docTime)) {{ $docTime }}@endif</td>
                    </tr>
                    @endif
                    @if(!empty($docDueDate) && (!isset($h['due_date']) || !empty($h['due_date'])))
                    <tr>
                        <td class="text-slate-600 pe-4">{{ $docKind === 'quotation' ? t('صالح لغاية:') : t('تاريخ الاستحقاق:') }}</td>
                        <td class="font-mono bidi-ltr">{{ $docDueDate }}</td>
                    </tr>
                    @endif
                </table>
            </div>
        @else
            <div class="flex {{ $logoPlacement === 'end' ? 'flex-row-reverse' : 'flex-row' }} justify-between items-start gap-6">
                <div class="w-1/2 {{ $logoPlacement === 'end' ? 'text-end' : 'text-start' }}">
                    @if($logoSrc)
                        <img src="{{ $logoSrc }}" alt="{{ $companyName }}" class="object-contain {{ $logoPlacement === 'end' ? 'ms-auto' : '' }}" style="height: {{ $logoHeight }}px; width: auto; max-width: 240px;">
                    @else
                        <div class="text-2xl font-black tracking-tight" style="color: {{ $barColor }};">{{ $companyName }}</div>
                    @endif
                    @if($companyDesc !== '' && $logoSrc)
                        <div class="text-[10.5px] text-slate-600 mt-1">{{ $companyDesc }}</div>
                    @elseif($companyDesc !== '')
                        <div class="text-[11px] font-semibold text-slate-600 mt-0.5">{{ $companyDesc }}</div>
                    @endif
                </div>
                <div class="w-1/2 flex {{ $logoPlacement === 'end' ? 'justify-start' : 'justify-end' }}">
                    <div class="{{ $logoPlacement === 'end' ? 'text-start' : 'text-end' }}">
                        <div class="text-lg font-extrabold mb-1" style="color: {{ $barColor }};">{{ $docTitleFinal }}</div>
                        <table class="text-[11px] border-collapse {{ $logoPlacement === 'end' ? '' : 'ms-auto' }}">
                            @if(!isset($h['voucher_no']) || !empty($h['voucher_no']))
                            <tr>
                                <td class="text-slate-600 pe-4 text-start">{{ $docKind === 'quotation' ? t('عرض سعر') : t('فاتورة') }}</td>
                                <td class="font-bold font-mono text-start bidi-ltr">#{{ $docNumber }}</td>
                            </tr>
                            @endif
                            @if(!isset($h['date']) || !empty($h['date']))
                            <tr>
                                <td class="text-slate-600 pe-4 text-start">{{ t('التاريخ') }}</td>
                                <td class="font-mono text-start bidi-ltr">{{ $docDate }}@if(!empty($h['time']) && !empty($docTime)) {{ $docTime }}@endif</td>
                            </tr>
                            @endif
                            @if(!empty($docDueDate) && (!isset($h['due_date']) || !empty($h['due_date'])))
                            <tr>
                                <td class="text-slate-600 pe-4 text-start">{{ $docKind === 'quotation' ? t('صالح لغاية') : t('تاريخ الاستحقاق') }}</td>
                                <td class="font-mono text-start bidi-ltr">{{ $docDueDate }}</td>
                            </tr>
                            @endif
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>

    {{-- =================================================================
         SECTION 2: TWO-COLUMN INFO CARDS ("Our Info" | "Customer")
         ================================================================= --}}
    @if($showOurInfo || $showCustomerInfo)
        @php
            $ourCard = function () use ($ourInfoHeading, $companyName, $companyDesc, $companyAddress, $companyPhone, $companyEmail, $companyTax, $companyCr, $barColor, $h) {
                return view()->make('erp.partials._corp_info_card', [
                    'heading' => $ourInfoHeading,
                    'barColor' => $barColor,
                    'title' => $companyName,
                    'rows' => array_filter([
                        $companyDesc !== '' ? ['label' => '', 'value' => $companyDesc, 'bidi' => false] : null,
                        (!empty($companyAddress) && (!isset($h['address']) || !empty($h['address']))) ? ['label' => '', 'value' => $companyAddress, 'bidi' => false] : null,
                        (!empty($companyPhone) && (!isset($h['phone']) || !empty($h['phone']))) ? ['label' => t('هاتف:'), 'value' => $companyPhone, 'bidi' => true] : null,
                        !empty($companyEmail) ? ['label' => t('البريد:'), 'value' => $companyEmail, 'bidi' => true] : null,
                        (!empty($companyTax) && (!isset($h['licensed_operator']) || !empty($h['licensed_operator']))) ? ['label' => t('الرقم الضريبي:'), 'value' => $companyTax, 'bidi' => true] : null,
                        !empty($companyCr) ? ['label' => t('السجل التجاري:'), 'value' => $companyCr, 'bidi' => true] : null,
                    ]),
                ])->render();
            };

            $custName = $customer['name'] ?? t('عميل نقدي');
            $custRows = array_filter([
                !empty($customer['company']) ? ['label' => t('الشركة:'), 'value' => $customer['company'], 'bidi' => false] : null,
                (!empty($customer['address']) && (!isset($h['address']) || !empty($h['address']))) ? ['label' => '', 'value' => $customer['address'], 'bidi' => false] : null,
                !empty($customer['email']) ? ['label' => t('البريد:'), 'value' => $customer['email'], 'bidi' => true] : null,
                !empty($customer['phone']) ? ['label' => t('هاتف:'), 'value' => $customer['phone'], 'bidi' => true] : null,
                (!empty($customer['tax_number']) && (!isset($h['licensed_operator_customers']) || !empty($h['licensed_operator_customers']))) ? ['label' => t('الرقم الضريبي:'), 'value' => $customer['tax_number'], 'bidi' => true] : null,
                (!empty($customer['code']) && (!isset($h['customer_no']) || !empty($h['customer_no']))) ? ['label' => $docKind === 'purchase' ? t('رقم المورد:') : t('رقم العميل:'), 'value' => $customer['code'], 'bidi' => true] : null,
            ]);
        @endphp
        <table class="w-full border-collapse mb-4 print-avoid-break">
            <thead>
                <tr>
                    @if($showOurInfo && $showCustomerInfo)
                        <th class="text-white text-[12px] font-bold px-3 py-1.5 text-start" style="width: 48%; background-color: {{ $barColor }};">
                            {{ $swapInfoBoxes ? $customerInfoHeading : $ourInfoHeading }}
                        </th>
                        <td style="width: 4%;"></td>
                        <th class="text-white text-[12px] font-bold px-3 py-1.5 text-start" style="width: 48%; background-color: {{ $barColor }};">
                            {{ $swapInfoBoxes ? $ourInfoHeading : $customerInfoHeading }}
                        </th>
                    @elseif($showOurInfo)
                        <th class="text-white text-[12px] font-bold px-3 py-1.5 text-start" style="background-color: {{ $barColor }};">{{ $ourInfoHeading }}</th>
                    @else
                        <th class="text-white text-[12px] font-bold px-3 py-1.5 text-start" style="background-color: {{ $barColor }};">{{ $customerInfoHeading }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                <tr>
                    @if($showOurInfo && $showCustomerInfo)
                        @php
                            $firstIsCustomer = $swapInfoBoxes;
                        @endphp
                        <td class="border border-[#ddd] p-2.5 align-top leading-relaxed" style="width: 48%;">
                            @if($firstIsCustomer)
                                <strong class="block text-[#111] mb-0.5">{{ $custName }}</strong>
                                @foreach($custRows as $r)
                                    <div>@if($r['label'])<span>{{ $r['label'] }}</span> @endif<span class="{{ $r['bidi'] ? 'bidi-ltr font-mono' : '' }}">{{ $r['value'] }}</span></div>
                                @endforeach
                            @else
                                <strong class="block text-[#111] mb-0.5">{{ $companyName }}</strong>
                                @if($companyDesc !== '')<div class="text-slate-600">{{ $companyDesc }}</div>@endif
                                @if(!empty($companyAddress))<div>{{ $companyAddress }}</div>@endif
                                @if(!empty($companyPhone))<div>{{ t('هاتف:') }} <span class="bidi-ltr font-mono">{{ $companyPhone }}</span></div>@endif
                                @if(!empty($companyEmail))<div>{{ t('البريد:') }} <span class="bidi-ltr font-mono">{{ $companyEmail }}</span></div>@endif
                                @if(!empty($companyTax))<div>{{ t('الرقم الضريبي:') }} <span class="bidi-ltr font-mono">{{ $companyTax }}</span></div>@endif
                                @if(!empty($companyCr))<div>{{ t('السجل التجاري:') }} <span class="bidi-ltr font-mono">{{ $companyCr }}</span></div>@endif
                            @endif
                        </td>
                        <td style="width: 4%;"></td>
                        <td class="border border-[#ddd] p-2.5 align-top leading-relaxed" style="width: 48%;">
                            @if(!$firstIsCustomer)
                                <strong class="block text-[#111] mb-0.5">{{ $custName }}</strong>
                                @foreach($custRows as $r)
                                    <div>@if($r['label'])<span>{{ $r['label'] }}</span> @endif<span class="{{ $r['bidi'] ? 'bidi-ltr font-mono' : '' }}">{{ $r['value'] }}</span></div>
                                @endforeach
                            @else
                                <strong class="block text-[#111] mb-0.5">{{ $companyName }}</strong>
                                @if($companyDesc !== '')<div class="text-slate-600">{{ $companyDesc }}</div>@endif
                                @if(!empty($companyAddress))<div>{{ $companyAddress }}</div>@endif
                                @if(!empty($companyPhone))<div>{{ t('هاتف:') }} <span class="bidi-ltr font-mono">{{ $companyPhone }}</span></div>@endif
                                @if(!empty($companyEmail))<div>{{ t('البريد:') }} <span class="bidi-ltr font-mono">{{ $companyEmail }}</span></div>@endif
                                @if(!empty($companyTax))<div>{{ t('الرقم الضريبي:') }} <span class="bidi-ltr font-mono">{{ $companyTax }}</span></div>@endif
                                @if(!empty($companyCr))<div>{{ t('السجل التجاري:') }} <span class="bidi-ltr font-mono">{{ $companyCr }}</span></div>@endif
                            @endif
                        </td>
                    @elseif($showOurInfo)
                        <td class="border border-[#ddd] p-2.5 align-top leading-relaxed">
                            <strong class="block text-[#111] mb-0.5">{{ $companyName }}</strong>
                            @if($companyDesc !== '')<div class="text-slate-600">{{ $companyDesc }}</div>@endif
                            @if(!empty($companyAddress))<div>{{ $companyAddress }}</div>@endif
                            @if(!empty($companyPhone))<div>{{ t('هاتف:') }} <span class="bidi-ltr font-mono">{{ $companyPhone }}</span></div>@endif
                            @if(!empty($companyEmail))<div>{{ t('البريد:') }} <span class="bidi-ltr font-mono">{{ $companyEmail }}</span></div>@endif
                            @if(!empty($companyTax))<div>{{ t('الرقم الضريبي:') }} <span class="bidi-ltr font-mono">{{ $companyTax }}</span></div>@endif
                            @if(!empty($companyCr))<div>{{ t('السجل التجاري:') }} <span class="bidi-ltr font-mono">{{ $companyCr }}</span></div>@endif
                        </td>
                    @else
                        <td class="border border-[#ddd] p-2.5 align-top leading-relaxed">
                            <strong class="block text-[#111] mb-0.5">{{ $custName }}</strong>
                            @foreach($custRows as $r)
                                <div>@if($r['label'])<span>{{ $r['label'] }}</span> @endif<span class="{{ $r['bidi'] ? 'bidi-ltr font-mono' : '' }}">{{ $r['value'] }}</span></div>
                            @endforeach
                        </td>
                    @endif
                </tr>
            </tbody>
        </table>
    @endif

    {{-- =================================================================
         SECTION 3: LINE ITEMS TABLE (DCTech Striped Clean Table)
         ================================================================= --}}
    <table class="w-full border-collapse mb-4">
        <thead>
            <tr>
                @if($showRowNo)
                    <th class="text-white px-2 py-2 font-normal text-center" style="width: 5%; background-color: {{ $barColor }};">{{ $lblRowNo }}</th>
                @endif
                @if($showItemNo)
                    <th class="text-white px-2 py-2 font-normal text-start" style="width: 11%; background-color: {{ $barColor }};">{{ t('الرمز') }}</th>
                @endif
                @if($showImage)
                    <th class="text-white px-2 py-2 font-normal text-center" style="width: 10%; background-color: {{ $barColor }};">{{ $lblImage }}</th>
                @endif
                @if($showName)
                    <th class="text-white px-2 py-2 font-normal text-start" style="background-color: {{ $barColor }};">{{ $lblName }}</th>
                @endif
                @if($showUnit)
                    <th class="text-white px-2 py-2 font-normal text-center" style="width: 8%; background-color: {{ $barColor }};">{{ t('الوحدة') }}</th>
                @endif
                @if($showPrice)
                    <th class="text-white px-2 py-2 font-normal text-start whitespace-nowrap" style="width: 13%; background-color: {{ $barColor }};">{{ $lblPrice }}</th>
                @endif
                @if($showQty)
                    <th class="text-white px-2 py-2 font-normal text-center" style="width: 7%; background-color: {{ $barColor }};">{{ $lblQty }}</th>
                @endif
                @if($showDisc)
                    <th class="text-white px-2 py-2 font-normal text-start whitespace-nowrap" style="width: 10%; background-color: {{ $barColor }};">{{ t('الخصم') }}</th>
                @endif
                @if($showNet)
                    <th class="text-white px-2 py-2 font-normal text-start whitespace-nowrap" style="width: 12%; background-color: {{ $barColor }};">{{ t('الصافي') }}</th>
                @endif
                @if($showTaxCol)
                    <th class="text-white px-2 py-2 font-normal text-start whitespace-nowrap" style="width: 10%; background-color: {{ $barColor }};">{{ t('الضريبة') }}</th>
                @endif
                @if($showTotal)
                    <th class="text-white px-2 py-2 font-normal text-start whitespace-nowrap" style="width: 15%; background-color: {{ $barColor }};">{{ $lblSubtotal }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($lines as $idx => $line)
                <tr class="{{ $idx % 2 === 1 ? 'bg-[#f9f9f9]' : 'bg-white' }}" style="border-bottom: 1px solid #eeeeee;">
                    @if($showRowNo)
                        <td class="px-2 py-2 text-center align-middle">{{ $idx + 1 }}</td>
                    @endif
                    @if($showItemNo)
                        <td class="px-2 py-2 text-start font-mono text-[10px] align-middle bidi-ltr">{{ $line['code'] ?: '—' }}</td>
                    @endif
                    @if($showImage)
                        <td class="px-2 py-2 text-center align-middle">
                            @if(!empty($line['image']))
                                <img src="{{ $line['image'] }}" alt="" class="w-12 h-12 object-contain border border-[#f0f0f0] mx-auto bg-white">
                            @else
                                <div class="text-[9px] text-slate-300">{{ t('بدون صورة') }}</div>
                            @endif
                        </td>
                    @endif
                    @if($showName)
                        <td class="px-2 py-2 text-start align-middle">
                            <strong class="text-[#111]">{{ $line['name'] }}</strong>
                            @if(!empty($line['description']))
                                <div class="text-[10px] text-slate-500 mt-0.5 whitespace-pre-line">{{ $line['description'] }}</div>
                            @endif
                        </td>
                    @endif
                    @if($showUnit)
                        <td class="px-2 py-2 text-center align-middle text-[10.5px]">{{ $line['unit'] ?: '—' }}</td>
                    @endif
                    @if($showPrice)
                        <td class="px-2 py-2 text-start align-middle font-mono whitespace-nowrap bidi-ltr">{{ $currency }} {{ number_format((float) $line['price'], 3) }}</td>
                    @endif
                    @if($showQty)
                        <td class="px-2 py-2 text-center align-middle font-mono">{{ rtrim(rtrim(number_format((float) $line['qty'], 3, '.', ''), '0'), '.') ?: '0' }}</td>
                    @endif
                    @if($showDisc)
                        <td class="px-2 py-2 text-start align-middle font-mono whitespace-nowrap bidi-ltr">{{ number_format((float) ($line['discount'] ?? 0), 3) }}</td>
                    @endif
                    @if($showNet)
                        <td class="px-2 py-2 text-start align-middle font-mono whitespace-nowrap bidi-ltr">{{ $currency }} {{ number_format((float) ($line['net'] ?? 0), 3) }}</td>
                    @endif
                    @if($showTaxCol)
                        <td class="px-2 py-2 text-start align-middle font-mono whitespace-nowrap bidi-ltr">{{ number_format((float) ($line['tax'] ?? 0), 3) }}</td>
                    @endif
                    @if($showTotal)
                        <td class="px-2 py-2 text-start align-middle font-mono font-bold whitespace-nowrap bidi-ltr">{{ $currency }} {{ number_format((float) $line['total'], 3) }}</td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="px-3 py-6 text-center text-slate-400">{{ t('لا توجد بنود لعرضها') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- =================================================================
         SECTION 4: STATUS BOX + SUMMARY TABLE (Swappable Placement!)
         ================================================================= --}}
    @if($showStatusBox || $showSummaryBox)
        <div class="flex flex-wrap {{ $swapSummary ? 'flex-row-reverse' : 'flex-row' }} justify-between items-start gap-4 mt-2 print-avoid-break">
            @if($showStatusBox)
                <div class="border border-[#ddd] p-3 flex justify-between items-start gap-3" style="width: {{ $showSummaryBox ? '38%' : '100%' }}; min-height: 86px;">
                    <div class="space-y-1 text-[11px]">
                        <div class="text-sm font-extrabold {{ !empty($isVoided) ? 'text-rose-700' : 'text-[#333]' }}">
                            {{ t('الحالة:') }} {{ $statusLabel }}
                        </div>
                        <div>{{ t('الإجمالي:') }} <span class="font-mono font-bold bidi-ltr">{{ $currency }} {{ number_format((float) $grandTotal, 3) }}</span></div>
                        @if($docKind !== 'quotation')
                            <div>{{ t('المدفوع:') }} <span class="font-mono font-bold bidi-ltr">{{ $currency }} {{ number_format((float) $paidAmount, 3) }}</span></div>
                        @endif
                        @if(!empty($paymentLabel))
                            <div class="text-slate-600">{{ t('طريقة الدفع:') }} <span class="font-semibold">{{ $paymentLabel }}</span></div>
                        @endif
                    </div>
                    @if($showQr && !empty($qrImageSrc))
                        <div class="text-center shrink-0">
                            <img src="{{ $qrImageSrc }}" alt="QR" class="w-20 h-20 border border-slate-200 p-0.5 bg-white mx-auto">
                            @if(!empty($jofotaraUuid))
                                <div class="text-[7px] font-mono text-slate-500 max-w-[82px] break-all bidi-ltr mt-0.5">{{ $jofotaraUuid }}</div>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            @if($showSummaryBox)
                <div style="width: {{ $showStatusBox ? '58%' : '100%' }};">
                    <table class="w-full border-collapse">
                        <tr class="border border-[#eee]">
                            <td class="bg-[#fcfcfc] px-3 py-1.5 font-bold" style="width: 58%;">{{ t('الملخص') }}</td>
                            <td class="px-3 py-1.5 text-end font-mono text-[10px] text-slate-500" style="width: 42%;">
                                @if(!empty($c['total_quantities']))
                                    {{ t('مجموع الكميات:') }} {{ rtrim(rtrim(number_format(collect($lines)->sum('qty'), 3, '.', ''), '0'), '.') ?: '0' }}
                                @endif
                            </td>
                        </tr>
                        <tr class="border border-[#eee]">
                            <td class="bg-[#fcfcfc] px-3 py-1.5">{{ t('المجموع الفرعي:') }}</td>
                            <td class="px-3 py-1.5 text-start font-bold font-mono whitespace-nowrap bidi-ltr">{{ $currency }} {{ number_format((float) $subtotal, 3) }}</td>
                        </tr>
                        @if((float) ($discountTotal ?? 0) > 0.0005)
                            <tr class="border border-[#eee]">
                                <td class="bg-[#fcfcfc] px-3 py-1.5">{{ t('الخصم:') }}</td>
                                <td class="px-3 py-1.5 text-start font-mono text-rose-700 whitespace-nowrap bidi-ltr">-{{ $currency }} {{ number_format((float) $discountTotal, 3) }}</td>
                            </tr>
                        @endif
                        <tr class="border border-[#eee]">
                            <td class="bg-[#fcfcfc] px-3 py-1.5">{{ t('الضريبة (:rate%):', ['rate' => $taxRateLabel]) }}</td>
                            <td class="px-3 py-1.5 text-start font-mono text-[#555] whitespace-nowrap bidi-ltr">{{ $currency }} {{ number_format((float) $taxTotal, 3) }}</td>
                        </tr>
                        <tr class="border border-[#eee] bg-[#f9f9f9] font-bold text-[13px]">
                            <td class="px-3 py-2">{{ $docKind === 'quotation' ? t('الإجمالي الكلي:') : t('الرصيد المستحق:') }}</td>
                            <td class="px-3 py-2 text-start font-mono whitespace-nowrap bidi-ltr">{{ $currency }} {{ number_format((float) ($docKind === 'quotation' ? $grandTotal : $balanceDue), 3) }}</td>
                        </tr>
                    </table>
                    @if($showTafqeet)
                        <div class="mt-1.5 text-[10.5px] text-slate-600 px-1">
                            <span class="font-bold">{{ t('فقط:') }}</span>
                            {{ \App\Services\Platform\PrintTemplateService::amountInWords((float) $grandTotal, $currency, app()->getLocale()) }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- =================================================================
         SECTION 5: AUTHORIZED PERSON SIGNATURE / STAMP BOX
         ================================================================= --}}
    @if($showSigBox || !empty($f['receiver_name_signature']))
        <div class="mt-8 flex flex-wrap {{ $sigFlexClass }} gap-6 print-avoid-break">
            @if(!empty($f['receiver_name_signature']))
                <div class="text-center" style="width: 220px;">
                    <p class="mb-1 text-[11.5px] font-semibold text-[#333]">{{ t('اسم وتوقيع المستلم') }}</p>
                    <div class="border border-dashed border-slate-400 p-2 min-h-[50px] flex items-end justify-center text-[10px] text-slate-400">
                        {{ $customer['name'] ?? '' }}
                    </div>
                </div>
            @endif
            @if($showSigBox)
                <div class="text-center" style="width: 240px;">
                    <p class="mb-1 text-[11.5px] font-semibold text-[#333]">{{ $sigLabel }}</p>
                    <div class="p-2 min-h-[52px] flex items-center justify-center bg-white" style="border: 1px solid {{ $sigBorderColor }};">
                        @if($sigImgSrc)
                            <img src="{{ $sigImgSrc }}" alt="{{ $companyName }}" class="object-contain mx-auto" style="height: 36px; width: auto; max-width: 200px;">
                        @else
                            <span class="text-[11px] font-extrabold tracking-wide" style="color: {{ $sigBorderColor }};">{{ $companyName }}</span>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- =================================================================
         SECTION 6: TERMS & CONDITIONS (Payment Terms + Warranty Terms)
         ================================================================= --}}
    @if($showTerms && (count($payTermsLines) > 0 || count($warTermsLines) > 0 || $showNotes))
        <div class="mt-7 pt-3.5 border-t border-[#eeeeee] print-avoid-break">
            <h5 class="m-0 mb-2 text-[13px] font-bold text-black">{{ $termsHeading }}</h5>

            @if(count($payTermsLines) > 0)
                <p class="mb-1 font-bold text-[11px] text-[#222]">{{ $payTermsHeading }}</p>
                <ol class="ps-5 m-0 text-[10.5px] text-[#333] list-decimal space-y-1">
                    @foreach($payTermsLines as $pLine)
                        <li>{{ $pLine }}</li>
                    @endforeach
                </ol>
            @endif

            @if(count($warTermsLines) > 0)
                <h5 class="mt-3 mb-1 text-[11.5px] font-bold text-black">{{ $warTermsHeading }}</h5>
                <ol class="ps-5 m-0 text-[10.5px] text-[#333] list-decimal space-y-1">
                    @foreach($warTermsLines as $wLine)
                        <li>{{ $wLine }}</li>
                    @endforeach
                </ol>
            @endif

            @if($showNotes)
                <div class="mt-2.5 text-[10.5px] text-[#444] whitespace-pre-line">{{ $renderedNotes }}</div>
            @endif
        </div>
    @endif

    {{-- =================================================================
         SECTION 7: FOOTER NOTE & PAGE STAMP
         ================================================================= --}}
    @if($footerCustomText !== '' || $showPageStamp || (!empty($f['user']) && !empty($issuerName)))
        <div class="mt-5 pt-2 border-t border-[#f1f5f9] flex flex-wrap justify-between items-center gap-2 text-[10px] text-[#888]">
            <div>
                @if($footerCustomText !== '')
                    <span>{{ $footerCustomText }}</span>
                @elseif(!empty($f['user']) && !empty($issuerName))
                    <span>{{ t('أصدر بواسطة:') }} {{ $issuerName }}</span>
                @endif
            </div>
            @if($showPageStamp)
                <div class="font-mono bidi-ltr">1/1 #{{ $docNumber }}</div>
            @endif
        </div>
    @endif
</div>
