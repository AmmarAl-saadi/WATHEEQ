@php
    /**
     * Official Watheeq ERP A4 Invoice Template (Default layout).
     * Clean white header (company info start, logo end), rounded border meta bar,
     * two rounded info boxes (Customer | Currency & Date), sharp 1px black-bordered table,
     * left-aligned stacked totals + Tafqeet, rounded Current Balance pill,
     * Payment Terms rounded box + dotted signatures, JoFotara QR code, and crisp footer stamp.
     *
     * Every image, text, visibility toggle, and placement is driven by $tpl (Print Options).
     */
    $h = (array) ($tpl->header_fields ?? []);
    $c = (array) ($tpl->content_fields ?? []);
    $f = (array) ($tpl->footer_fields ?? []);
    $isEn = app()->getLocale() === 'en';
    $dir = $isEn ? 'ltr' : 'rtl';
    $borderColor = \App\Services\Platform\PrintTemplateService::sanitizeHexColor($tpl->header_color ?? '#1f2937', '#1f2937');

    // Header mode: 'logo_text' (editable logo + text) | 'banner_image' (full-width letterhead banner image)
    $headerMode = (string) ($h['header_mode'] ?? 'logo_text');
    $rawBanner = trim((string) ($h['letterhead_image_url'] ?? ''));
    $bannerSrc = null;
    if ($rawBanner !== '') {
        $bannerSrc = preg_match('/^(https?:\/\/|\/|data:image\/)/i', $rawBanner)
            ? $rawBanner
            : '/storage/' . ltrim($rawBanner, '/');
    }
    $bannerMaxHeight = max(60, min(280, (int) ($h['letterhead_max_height'] ?? 140)));

    // Logo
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
    $logoHeight = max(28, min(140, (int) ($h['logo_height'] ?? 62)));

    // Company Info (editable overrides from Print Options)
    $defaultCompanyName = ($isEn && !empty($tenant->name_en)) ? $tenant->name_en : ($tenant->name ?? t('وثيق لإدارة الأعمال'));
    $companyName = trim((string) ($h['company_name_override'] ?? '')) !== '' ? $h['company_name_override'] : $defaultCompanyName;
    $companyNameEn = (!$isEn && !empty($tenant->name_en)) ? $tenant->name_en : '';
    $companyDesc = trim((string) ($h['company_description'] ?? ''));
    $companyAddress = trim((string) ($h['company_address_override'] ?? '')) !== '' ? $h['company_address_override'] : (string) ($tenant->address ?? '');
    $companyPhone = trim((string) ($h['company_phone_override'] ?? '')) !== '' ? $h['company_phone_override'] : (string) ($tenant->phone ?? '');
    $companyEmail = trim((string) ($h['company_email_override'] ?? '')) !== '' ? $h['company_email_override'] : (string) ($tenant->email ?? '');
    $companyTax = trim((string) ($h['company_tax_override'] ?? '')) !== '' ? $h['company_tax_override'] : (string) ($tenant->tax_number ?? '');
    $companyCr = trim((string) ($h['company_cr_override'] ?? '')) !== '' ? $h['company_cr_override'] : (string) ($tenant->commercial_record ?? '');

    $docTitleFinal = trim((string) ($h['doc_title_override'] ?? '')) !== '' ? $h['doc_title_override'] : $docTitle;
    $currencyNamesAr = ['JOD' => 'دينار أردني', 'USD' => 'دولار أمريكي', 'SAR' => 'ريال سعودي', 'AED' => 'درهم إماراتي', 'EUR' => 'يورو', 'ILS' => 'شيكل'];
    $currencyLabel = $isEn ? $currency : ($currencyNamesAr[strtoupper($currency)] ?? $currency);

    // Table column visibility
    $showRowNo  = !empty($c['row_number']);
    $showItemNo = !empty($c['item_no']);
    $showImage  = !empty($c['show_image']);
    $showName   = !isset($c['item_name']) || !empty($c['item_name']);
    $showDesc   = !isset($c['item_description']) || !empty($c['item_description']);
    $showUnit   = !empty($c['unit']);
    $showQty    = !isset($c['quantity']) || !empty($c['quantity']);
    $showPrice  = !isset($c['price']) || !empty($c['price']);
    $showDisc   = !empty($c['discount']) || !empty($c['discount_pct']);
    $showTaxCol = !isset($c['tax']) || !empty($c['tax']) || !empty($c['vat_amount']);
    $showTotal  = !isset($c['total']) || !empty($c['total']);

    $lblName     = trim((string) ($c['label_item_name'] ?? '')) !== '' ? $c['label_item_name'] : t('الاسم');
    $lblPrice    = trim((string) ($c['label_price'] ?? '')) !== '' ? $c['label_price'] : t('السعر');
    $lblQty      = trim((string) ($c['label_qty'] ?? '')) !== '' ? $c['label_qty'] : t('الكمية');
    $lblSubtotal = trim((string) ($c['label_subtotal'] ?? '')) !== '' ? $c['label_subtotal'] : t('المجموع');

    $showTafqeet  = !isset($f['spell_out_amount']) || !empty($f['spell_out_amount']);
    $showCurrBal  = !isset($f['current_balance']) || !empty($f['current_balance']);
    $showQr       = !isset($f['qr_tlv']) || !empty($f['qr_tlv']);
    $showEmpSig   = !isset($f['employee_signature']) || !empty($f['employee_signature']);
    $showRecSig   = !isset($f['receiver_name_signature']) || !empty($f['receiver_name_signature']);
    $sigLabel     = trim((string) ($f['signature_label'] ?? '')) !== '' ? $f['signature_label'] : t('توقيع الموظف / المحاسب');
    $showTermsBox = (!isset($f['show_terms']) || !empty($f['show_terms'])) && (!isset($f['notes']) || !empty($f['notes']));

    $payTermsHeading = trim((string) ($f['payment_terms_heading'] ?? '')) !== '' ? $f['payment_terms_heading'] : 'Payment Terms:';
    $payTermsRaw = trim((string) ($f['payment_terms_text'] ?? ''));
    $warTermsRaw = trim((string) ($f['warranty_terms_text'] ?? ''));
    $notesText = trim((string) ($renderedNotes ?? ''));
    $footerCustomText = trim((string) ($f['footer_custom_text'] ?? ''));
    $showPageStamp = !isset($f['show_page_stamp']) || !empty($f['show_page_stamp']);

    // Count leading blank cols before Totals stack (attaches totals neatly under the numeric columns)
    $grossItemsSum = round(collect($lines)->sum(fn($l) => (float) ($l['total'] ?? 0)), 3);
    $totalQtySum = collect($lines)->sum(fn($l) => (float) ($l['qty'] ?? 0));
    $fontSizeClass = !empty($h['small_print_size']) ? 'text-[10.5px]' : 'text-[11.5px]';
    $custNoLabel = ($docKind === 'purchase') ? t('رقم المورد:') : t('الرقم :');
@endphp

<div class="relative bg-white text-[#111111] {{ $fontSizeClass }} leading-snug" dir="{{ $dir }}" style="font-family: 'Plus Jakarta Sans', 'Cairo', sans-serif;">
    @if(!empty($isVoided))
        <div class="pointer-events-none select-none absolute inset-0 flex items-center justify-center z-10">
            <span class="text-6xl font-black tracking-widest text-rose-600/15 border-8 border-rose-600/20 px-8 py-3 rounded-2xl uppercase -rotate-12">VOID / REVERSED</span>
        </div>
        <div class="relative z-20 mb-3 p-2.5 rounded border-2 border-rose-600 bg-rose-50 text-rose-800 text-center font-black text-sm print-avoid-break">
            {{ t('مستند ملغى / معكوس (VOID / REVERSED)') }}
            @if(!empty($voidReason))
                <span class="block text-xs font-bold mt-0.5">{{ t('السبب:') }} {{ $voidReason }}</span>
            @endif
        </div>
    @endif

    {{-- =================================================================
         ROW 1: HEADER — Full-Width Banner Image OR Editable Company Info + Logo
         ================================================================= --}}
    @if($headerMode === 'banner_image' && $bannerSrc)
        <div class="mb-3 print-avoid-break text-center">
            <img src="{{ $bannerSrc }}" alt="{{ $companyName }}" class="mx-auto w-full object-contain" style="max-height: {{ $bannerMaxHeight }}px;">
        </div>
    @else
    <div class="flex flex-col-reverse sm:flex-row print:flex-row justify-between items-center sm:items-start print:items-start gap-4 pb-4 mb-3 print-avoid-break">
        <div class="w-full sm:w-3/5 print:w-3/5 text-center sm:text-start print:text-start space-y-0.5">
            <div class="text-base sm:text-lg font-black text-[#111]">{{ $companyName }}</div>
            @if($companyDesc !== '')
                <div class="text-[11px] text-[#333] font-medium">{{ $companyDesc }}</div>
            @elseif($companyNameEn !== '')
                <div class="text-[11px] text-[#333] font-medium">{{ $companyNameEn }}</div>
            @endif
            @if(!empty($companyAddress) && (!isset($h['address']) || !empty($h['address'])))
                <div class="text-[10.5px] text-[#444]">{{ $companyAddress }}</div>
            @endif
            @if(!empty($companyPhone) && (!isset($h['phone']) || !empty($h['phone'])))
                <div class="text-[10.5px] text-[#444]">{{ t('هاتف:') }} <span dir="ltr" class="tabular-nums inline-block">{{ $companyPhone }}</span></div>
            @endif
            @if(!empty($companyEmail))
                <div class="text-[10.5px] text-[#444]"><span dir="ltr" class="inline-block">Email: {{ $companyEmail }}</span></div>
            @endif
            @if(!empty($companyTax) && (!isset($h['licensed_operator']) || !empty($h['licensed_operator'])))
                <div class="text-[10.5px] text-[#222] font-bold"><span dir="ltr" class="tabular-nums inline-block">TAX ID: {{ $companyTax }}</span></div>
            @endif
            @if(!empty($companyCr))
                <div class="text-[10px] text-[#555]">{{ t('السجل التجاري:') }} <span dir="ltr" class="tabular-nums inline-block">{{ $companyCr }}</span></div>
            @endif
        </div>
        @if($logoSrc)
            <div class="w-full sm:w-2/5 print:w-2/5 flex justify-center sm:justify-end print:justify-end items-center">
                <img src="{{ $logoSrc }}" alt="{{ $companyName }}" class="object-contain" style="height: {{ $logoHeight }}px; width: auto; max-width: 240px;">
            </div>
        @endif
    </div>
    @endif

    {{-- =================================================================
         ROW 2: ROUNDED META STRIP (Tax No | Invoice No | Type / Payment)
         ================================================================= --}}
    <div class="rounded-md px-4 py-2.5 mb-3 flex flex-col sm:flex-row print:flex-row justify-between items-start sm:items-center print:items-center gap-2 text-[12px] font-bold print-avoid-break" style="border: 1px solid {{ $borderColor }};">
        @if(!isset($h['licensed_operator']) || !empty($h['licensed_operator']))
            <div>{{ t('رقم الضريبة :') }} <span dir="ltr" class="tabular-nums inline-block">{{ $companyTax ?: '—' }}</span></div>
        @endif
        @if(!isset($h['voucher_no']) || !empty($h['voucher_no']))
            <div>{{ t('الرقم :') }} <span dir="ltr" class="tabular-nums inline-block">{{ $docNumber }}</span></div>
        @endif
        @if(!isset($h['voucher_type']) || !empty($h['voucher_type']))
            <div>
                {{ $docTitleFinal }}
                @if(!empty($paymentLabel))
                    <span class="text-[#333]"> — {{ $paymentLabel }}</span>
                @endif
            </div>
        @endif
    </div>

    {{-- =================================================================
         ROW 3: TWO ROUNDED BOXES (Customer Info | Currency & Date)
         ================================================================= --}}
    <div class="grid grid-cols-1 sm:grid-cols-12 print:grid-cols-12 gap-3 mb-4 print-avoid-break">
        <div class="sm:col-span-7 print:col-span-7 rounded-md px-4 py-2.5 space-y-1 text-[11.5px]" style="border: 1px solid {{ $borderColor }};">
            <div class="flex gap-2">
                <span class="font-bold min-w-[68px]">{{ $docKind === 'purchase' ? t('المورد :') : t('الاسم :') }}</span>
                <span class="font-semibold">{{ $customer['name'] ?? t('عميل نقدي') }}</span>
            </div>
            @if(!empty($customer['code']) && (!isset($h['customer_no']) || !empty($h['customer_no'])))
                <div class="flex gap-2">
                    <span class="font-bold min-w-[68px]">{{ $custNoLabel }}</span>
                    <span class="tabular-nums bidi-ltr">{{ $customer['code'] }}</span>
                </div>
            @endif
            @if(!empty($customer['address']) && (!isset($h['address']) || !empty($h['address'])))
                <div class="flex gap-2">
                    <span class="font-bold min-w-[68px]">{{ t('العنوان :') }}</span>
                    <span>{{ $customer['address'] }}</span>
                </div>
            @endif
            @if(!empty($customer['phone']) && (!isset($h['phone']) || !empty($h['phone'])))
                <div class="flex gap-2">
                    <span class="font-bold min-w-[68px]">{{ t('هاتف:') }}</span>
                    <span class="tabular-nums bidi-ltr">{{ $customer['phone'] }}</span>
                </div>
            @endif
            @if(!empty($customer['tax_number']) && !empty($h['licensed_operator_customers']))
                <div class="flex gap-2">
                    <span class="font-bold min-w-[68px]">{{ t('الرقم الضريبي للعميل (TIN)') }}</span>
                    <span class="tabular-nums bidi-ltr">{{ $customer['tax_number'] }}</span>
                </div>
            @endif
        </div>
        <div class="sm:col-span-5 print:col-span-5 rounded-md px-4 py-2.5 space-y-1 text-[11.5px]" style="border: 1px solid {{ $borderColor }};">
            <div class="flex justify-between gap-2">
                <span class="font-bold">{{ t('العملة :') }}</span>
                <span>{{ $currencyLabel }}</span>
            </div>
            @if(!isset($h['date']) || !empty($h['date']))
                <div class="flex justify-between gap-2">
                    <span class="font-bold">{{ t('التاريخ :') }}</span>
                    <span class="tabular-nums bidi-ltr">{{ $docDate }}@if(!empty($h['time']) && !empty($docTime)) {{ $docTime }}@endif</span>
                </div>
            @endif
            @if(!empty($docDueDate) && !empty($h['due_date']) && $docDueDate !== $docDate)
                <div class="flex justify-between gap-2">
                    <span class="font-bold">{{ t('تاريخ الاستحقاق') }}:</span>
                    <span class="tabular-nums bidi-ltr">{{ $docDueDate }}</span>
                </div>
            @endif
        </div>
    </div>

    {{-- =================================================================
         ROW 4: SHARP 1PX BLACK-BORDERED ITEMS TABLE (No dark header fill)
         ================================================================= --}}
    <div class="overflow-x-auto -mx-2 px-2 sm:mx-0 sm:px-0 print:overflow-visible print:mx-0 print:px-0">
        <table class="w-full min-w-[540px] sm:min-w-0 print:min-w-0 border-collapse text-[11px]">
            <thead>
                <tr>
                    @if($showRowNo)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white" style="width: 5%;">#</th>
                    @endif
                    @if($showItemNo)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white" style="width: 11%;">{{ t('الرقم') }}</th>
                    @endif
                    @if($showImage)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white" style="width: 9%;">{{ t('الصورة') }}</th>
                    @endif
                    @if($showName)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white">{{ $lblName }}</th>
                    @endif
                    @if($showDesc)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white" style="width: 18%;">{{ t('البيان') }}</th>
                    @endif
                    @if($showUnit)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white" style="width: 8%;">{{ t('الوحدة') }}</th>
                    @endif
                    @if($showQty)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white" style="width: 9%;">{{ $lblQty }}</th>
                    @endif
                    @if($showPrice)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white whitespace-nowrap" style="width: 11%;">{{ $lblPrice }}</th>
                    @endif
                    @if($showDisc)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white whitespace-nowrap" style="width: 9%;">{{ t('الخصم') }}</th>
                    @endif
                    @if($showTaxCol)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white whitespace-nowrap" style="width: 10%;">{{ t('الضريبة') }}</th>
                    @endif
                    @if($showTotal)
                        <th class="border border-[#111] px-2 py-1.5 text-center font-bold bg-white whitespace-nowrap" style="width: 12%;">{{ $lblSubtotal }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($lines as $idx => $line)
                    <tr>
                        @if($showRowNo)
                            <td class="border border-[#111] px-2 py-1.5 text-center">{{ $idx + 1 }}</td>
                        @endif
                        @if($showItemNo)
                            <td class="border border-[#111] px-2 py-1.5 text-center tabular-nums text-[10px]"><span dir="ltr">{{ $line['code'] ?: '—' }}</span></td>
                        @endif
                        @if($showImage)
                            <td class="border border-[#111] px-1 py-1 text-center">
                                @if(!empty($line['image']))
                                    <img src="{{ $line['image'] }}" alt="" class="w-9 h-9 object-contain mx-auto">
                                @else
                                    <span class="text-[9px] text-slate-300">—</span>
                                @endif
                            </td>
                        @endif
                        @if($showName)
                            <td class="border border-[#111] px-2 py-1.5 text-start font-medium">{{ $line['name'] }}</td>
                        @endif
                        @if($showDesc)
                            <td class="border border-[#111] px-2 py-1.5 text-center text-[10.5px] text-[#333]">{{ $line['description'] ?: '—' }}</td>
                        @endif
                        @if($showUnit)
                            <td class="border border-[#111] px-2 py-1.5 text-center text-[10.5px]">{{ $line['unit'] ?: '—' }}</td>
                        @endif
                        @if($showQty)
                            <td class="border border-[#111] px-2 py-1.5 text-center tabular-nums whitespace-nowrap"><span dir="ltr">{{ number_format((float) $line['qty'], 3, '.', '') }}</span></td>
                        @endif
                        @if($showPrice)
                            <td class="border border-[#111] px-2 py-1.5 text-center tabular-nums whitespace-nowrap"><span dir="ltr">{{ number_format((float) $line['price'], 3, '.', '') }}</span></td>
                        @endif
                        @if($showDisc)
                            <td class="border border-[#111] px-2 py-1.5 text-center tabular-nums whitespace-nowrap"><span dir="ltr">{{ number_format((float) ($line['discount'] ?? 0), 3, '.', '') }}</span></td>
                        @endif
                        @if($showTaxCol)
                            <td class="border border-[#111] px-2 py-1.5 text-center tabular-nums whitespace-nowrap"><span dir="ltr">{{ number_format((float) ($line['tax'] ?? 0), 3, '.', '') }}</span></td>
                        @endif
                        @if($showTotal)
                            <td class="border border-[#111] px-2 py-1.5 text-center tabular-nums font-semibold whitespace-nowrap"><span dir="ltr">{{ number_format((float) $line['total'], 3, '.', '') }}</span></td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="border border-[#111] px-3 py-5 text-center text-slate-400">{{ t('لا توجد بنود لعرضها') }}</td>
                    </tr>
                @endforelse
            </tbody>
            @php
                $visibleColCount = ($showRowNo ? 1 : 0) + ($showItemNo ? 1 : 0) + ($showImage ? 1 : 0)
                    + ($showName ? 1 : 0) + ($showDesc ? 1 : 0) + ($showUnit ? 1 : 0)
                    + ($showQty ? 1 : 0) + ($showPrice ? 1 : 0) + ($showDisc ? 1 : 0)
                    + ($showTaxCol ? 1 : 0) + ($showTotal ? 1 : 0);
                $totalsLeadCols = max(1, $visibleColCount - 1);
            @endphp
            <tfoot class="print-avoid-break">
                <tr>
                    <td colspan="{{ $totalsLeadCols }}" class="border-0 px-3 py-1 font-semibold text-end whitespace-nowrap align-middle">{{ t('المجموع') }}</td>
                    <td class="border border-[#111] border-t-0 px-2 py-1 text-center tabular-nums font-semibold whitespace-nowrap align-middle"><span dir="ltr">{{ number_format($grossItemsSum > 0 ? $grossItemsSum : (float) $grandTotal, 3, '.', '') }}</span></td>
                </tr>
                @if((float) ($discountTotal ?? 0) > 0.0005)
                    <tr>
                        <td colspan="{{ $totalsLeadCols }}" class="border-0 px-3 py-1 font-semibold text-end whitespace-nowrap align-middle">{{ t('الخصم') }}</td>
                        <td class="border border-[#111] px-2 py-1 text-center tabular-nums text-rose-700 whitespace-nowrap align-middle"><span dir="ltr">-{{ number_format((float) $discountTotal, 3, '.', '') }}</span></td>
                    </tr>
                @endif
                <tr>
                    <td colspan="{{ $totalsLeadCols }}" class="border-0 px-3 py-1 font-semibold text-end whitespace-nowrap align-middle">{{ t('المجموع قبل الضريبة') }}</td>
                    <td class="border border-[#111] px-2 py-1 text-center tabular-nums whitespace-nowrap align-middle"><span dir="ltr">{{ number_format((float) $subtotal, 3, '.', '') }}</span></td>
                </tr>
                <tr>
                    <td colspan="{{ $totalsLeadCols }}" class="border-0 px-3 py-1 font-semibold text-end whitespace-nowrap align-middle">{{ t('الضريبة') }}</td>
                    <td class="border border-[#111] px-2 py-1 text-center tabular-nums whitespace-nowrap align-middle"><span dir="ltr">{{ number_format((float) $taxTotal, 3, '.', '') }}</span></td>
                </tr>
                <tr>
                    <td colspan="{{ $totalsLeadCols }}" class="border-0 px-3 py-1 font-extrabold text-end whitespace-nowrap align-middle">{{ t('المجموع الكلي') }}</td>
                    <td class="border border-[#111] px-2 py-1 text-center tabular-nums font-extrabold whitespace-nowrap align-middle"><span dir="ltr">{{ number_format((float) $grandTotal, 3, '.', '') }}</span></td>
                </tr>
            </tfoot>
        </table>
    </div>

    {{-- =================================================================
         ROW 5: TOTAL QUANTITIES & TAFQEET
         ================================================================= --}}
    @if(!empty($c['total_quantities']) || $showTafqeet)
        <div class="mt-2 space-y-1 text-[11px] print-avoid-break">
            @if(!empty($c['total_quantities']))
                <div class="text-[#333]"><span class="font-bold">{{ t('مجموع الكميات:') }}</span> <span class="tabular-nums">{{ rtrim(rtrim(number_format($totalQtySum, 3, '.', ''), '0'), '.') ?: '0' }}</span></div>
            @endif
            @if($showTafqeet)
                <div class="font-bold text-[#111]">
                    {{ t('كتابة :') }}
                    <span class="font-semibold">{{ \App\Services\Platform\PrintTemplateService::amountInWords((float) $grandTotal, $currency, app()->getLocale()) }}</span>
                </div>
            @endif
        </div>
    @endif

    {{-- =================================================================
         ROW 6: CURRENT BALANCE ROUNDED BOX (Right / Start in AR)
         ================================================================= --}}
    @if($showCurrBal)
        <div class="mt-4 flex justify-start print-avoid-break">
            <div class="rounded-md px-5 py-2 flex items-center gap-8 text-[11.5px] font-bold w-full sm:w-auto sm:min-w-[320px] print:w-auto print:min-w-[320px] justify-between" style="border: 1px solid {{ $borderColor }};">
                <span class="whitespace-nowrap">{{ t('الرصيد الحالي :') }}</span>
                <span class="tabular-nums whitespace-nowrap inline-flex items-center gap-2">
                    <span dir="ltr">{{ number_format((float) $balanceDue, 3, '.', '') }}</span>
                    <span>{{ $currencyLabel }}</span>
                </span>
            </div>
        </div>
    @endif

    {{-- =================================================================
         ROW 7: PAYMENT TERMS BOX (Start) + SIGNATURES & QR (End)
         ================================================================= --}}
    <div class="grid grid-cols-1 sm:grid-cols-12 print:grid-cols-12 gap-5 mt-5 items-start print-avoid-break">
        {{-- Payment Terms / Notes Box (Right in AR) --}}
        <div class="sm:col-span-6 print:col-span-6">
            @if($showTermsBox && ($payTermsRaw !== '' || $warTermsRaw !== '' || $notesText !== ''))
                <div class="rounded-md p-3.5 text-[10.5px] leading-relaxed min-h-[115px]" style="border: 1px solid {{ $borderColor }};">
                    @if($payTermsRaw !== '')
                        <div class="font-extrabold text-[#111] mb-1">{{ $payTermsHeading }}</div>
                        <div class="whitespace-pre-line text-[#222]">{{ $payTermsRaw }}</div>
                    @endif
                    @if($warTermsRaw !== '')
                        <div class="font-extrabold text-[#111] mt-2 mb-1">{{ t('شروط الضمان:') }}</div>
                        <div class="whitespace-pre-line text-[#222]">{{ $warTermsRaw }}</div>
                    @endif
                    @if($payTermsRaw === '' && $warTermsRaw === '' && $notesText !== '')
                        <div class="whitespace-pre-line text-[#222]">{{ $notesText }}</div>
                    @endif
                </div>
            @endif
        </div>

        {{-- Dotted Signatures + JoFotara QR Code (Left in AR) --}}
        <div class="sm:col-span-6 print:col-span-6 flex flex-col items-start sm:items-end print:items-end gap-4">
            <div class="w-full space-y-4 text-[11.5px] font-bold">
                @if($showEmpSig)
                    <div class="flex items-center gap-2 justify-between">
                        <span>{{ $sigLabel }} :</span>
                        <span class="flex-1 border-b border-dotted border-[#222] max-w-[180px] h-4"></span>
                    </div>
                @endif
                @if($showRecSig)
                    <div class="flex items-center gap-2 justify-between">
                        <span>{{ t('اسم وتوقيع المستلم') }} :</span>
                        <span class="flex-1 border-b border-dotted border-[#222] max-w-[180px] h-4"></span>
                    </div>
                @endif
            </div>

            @if($showQr && !empty($qrImageSrc))
                <div class="text-center self-center sm:self-end print:self-end mt-1">
                    <img src="{{ $qrImageSrc }}" alt="JoFotara QR" class="w-32 h-32 block mx-auto" style="border: 0; padding: 0; background: transparent;">
                    @if(!empty($jofotaraUuid))
                        <div class="text-[7px] tabular-nums text-slate-500 max-w-[128px] break-all bidi-ltr mt-0.5">{{ $jofotaraUuid }}</div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- =================================================================
         ROW 8: TINY BOTTOM FOOTER STAMP
         ================================================================= --}}
    @if($footerCustomText !== '' || $showPageStamp)
        <div class="mt-4 pt-1.5 flex flex-wrap justify-between items-center gap-2 text-[9px] text-[#555]">
            <div class="bidi-ltr font-mono">
                {{ $footerCustomText !== '' ? $footerCustomText : ($companyName . ' # ' . $docNumber) }}
            </div>
            @if($showPageStamp)
                <div class="tabular-nums bidi-ltr">1/1 #{{ $docNumber }}</div>
            @endif
        </div>
    @endif
</div>
