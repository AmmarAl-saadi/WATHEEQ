@extends('layouts.app')

@section('title', t('خيارات الطباعة') . ' | وثيق ERP')

@section('content')
@php
    $safeAccent = \App\Services\Platform\PrintTemplateService::sanitizeHexColor($template->header_color ?? '#1F2E4A');
    $h = (array) ($template->header_fields ?? []);
    $c = (array) ($template->content_fields ?? []);
    $f = (array) ($template->footer_fields ?? []);
    $currency = $tenant->currency ?? 'JOD';
@endphp
<style>
    .watheeq-po .btn-watheeq-primary {
        background-color: #1F2E4A;
        border-color: #1F2E4A;
        color: #ffffff;
    }
    .watheeq-po .btn-watheeq-primary:hover {
        background-color: #162238;
        border-color: #162238;
        color: #ffffff;
    }
    .watheeq-po .watheeq-card-head {
        background-color: #1F2E4A;
        color: #ffffff;
    }
    .watheeq-po .watheeq-card-head-muted {
        background-color: #334155;
        color: #ffffff;
    }
    .watheeq-po .form-check-input:checked {
        background-color: #1F2E4A;
        border-color: #1F2E4A;
    }
    .watheeq-po .form-select:focus,
    .watheeq-po .form-control:focus {
        border-color: #1F2E4A;
        box-shadow: 0 0 0 0.2rem rgba(31, 46, 74, 0.15);
    }
</style>
<div class="container-fluid py-3 watheeq-po min-w-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
        <div class="min-w-0">
            <h4 class="fw-bold mb-1" style="color: #1F2E4A;"><i class="bi bi-printer-fill me-2"></i>{{ t('خيارات الطباعة وتخصيص السندات والفواتير') }}</h4>
            <span class="text-secondary small d-block">{{ t('تخصيص كامل لترويسة، محتوى، تذييل، وأعمدة طباعة الفواتير والسندات والتقارير مع دعم QR-TLV الأردني') }}</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="previewPrint()"><i class="bi bi-eye me-1"></i>{{ t('معاينة شكل الطباعة') }}</button>
            @if(!empty($sampleInvoiceId))
                <a href="{{ route('erp.invoices.print', $sampleInvoiceId) }}" target="_blank" class="btn btn-outline-success btn-sm fw-bold"><i class="bi bi-file-earmark-check me-1"></i>{{ t('تطبيق ومعاينة على فاتورة حقيقية') }}</a>
            @endif
            <button type="submit" form="printOptionsForm" class="btn btn-watheeq-primary btn-sm px-4 fw-bold shadow-sm"><i class="bi bi-save me-1"></i>{{ t('حفظ التعديلات') }}</button>
        </div>
    </div>

    <form id="printOptionsForm" action="{{ route('erp.settings.print_options.save') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <!-- Document Selector Bar -->
        <div class="card shadow-sm border mb-4 bg-light">
            <div class="card-body py-3">
                <div class="row align-items-center g-2">
                    <label class="col-md-2 col-form-label fw-bold text-dark fs-6" for="documentTypeSelect">{{ t('نوع السند / الفاتورة:') }}</label>
                    <div class="col-md-7 min-w-0">
                        <select name="document_type" id="documentTypeSelect" class="form-select fw-bold w-100" style="border-color: #1F2E4A;" onchange="changeDocType(this.value)">
                            <optgroup label="{{ t('الفواتير الرئيسية') }}">
                                <option value="sales_invoice" {{ $docType == 'sales_invoice' ? 'selected' : '' }}>{{ t('فاتورة مبيعات') }}</option>
                                <option value="sales_quotation" {{ $docType == 'sales_quotation' ? 'selected' : '' }}>{{ t('عرض سعر (Price Quotation)') }}</option>
                                <option value="purchase_invoice" {{ $docType == 'purchase_invoice' ? 'selected' : '' }}>{{ t('فاتورة مشتريات') }}</option>
                                <option value="sales_return" {{ $docType == 'sales_return' ? 'selected' : '' }}>{{ t('مردود مبيعات') }}</option>
                                <option value="purchase_return" {{ $docType == 'purchase_return' ? 'selected' : '' }}>{{ t('مردود مشتريات') }}</option>
                                <option value="pos_invoice" {{ $docType == 'pos_invoice' ? 'selected' : '' }}>{{ t('فاتورة POS') }}</option>
                            </optgroup>
                            <optgroup label="{{ t('السندات المالية') }}">
                                <option value="receipt_voucher" {{ $docType == 'receipt_voucher' ? 'selected' : '' }}>{{ t('سند قبض') }}</option>
                                <option value="payment_voucher" {{ $docType == 'payment_voucher' ? 'selected' : '' }}>{{ t('سند صرف') }}</option>
                                <option value="cheque_voucher" {{ $docType == 'cheque_voucher' ? 'selected' : '' }}>{{ t('سند شيكات') }}</option>
                                <option value="installment_voucher" {{ $docType == 'installment_voucher' ? 'selected' : '' }}>{{ t('سند الأقساط') }}</option>
                            </optgroup>
                            <optgroup label="{{ t('المستودعات والإنتاج') }}">
                                <option value="stock_transfer_voucher" {{ $docType == 'stock_transfer_voucher' ? 'selected' : '' }}>{{ t('سند تحويل بضاعة بين المستودعات') }}</option>
                                <option value="production_voucher" {{ $docType == 'production_voucher' ? 'selected' : '' }}>{{ t('سند إنتاج') }}</option>
                                <option value="maintenance_voucher" {{ $docType == 'maintenance_voucher' ? 'selected' : '' }}>{{ t('سند الصيانة') }}</option>
                            </optgroup>
                            <optgroup label="{{ t('الرواتب وشؤون الموظفين والتقارير') }}">
                                <option value="salary_journal_voucher" {{ $docType == 'salary_journal_voucher' ? 'selected' : '' }}>{{ t('قيد إثبات راتب') }}</option>
                                <option value="reports_header" {{ $docType == 'reports_header' ? 'selected' : '' }}>{{ t('ترويسة - التقارير') }}</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-md-3 text-md-end min-w-0">
                        <span class="badge p-2 text-wrap mw-100" style="background-color: #E2E8F0; color: #1F2E4A;"><i class="bi bi-info-circle me-1"></i>{{ t('تخصيص مباشر لكل نموذج') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section -1: Most Frequently Used / Active Checked Options (Live Two-Way Sync!) -->
        <div class="card shadow-sm border mb-4" style="border-color: #1F2E4A !important;">
            <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center gap-2" style="background-color: #EEF2F7; border-bottom: 1px solid #CBD5E1;">
                <span class="fw-bold fs-6" style="color: #1F2E4A;">
                    <i class="bi bi-star-fill text-warning me-2"></i>{{ t('الخيارات الأكثر استخداماً (المفعّلة حالياً)') }}
                </span>
                <span class="badge rounded-pill" style="background-color: #1F2E4A; color: #fff;" id="frequentOptionsCount">0</span>
            </div>
            <div class="card-body py-3">
                <p class="small text-secondary mb-2">{{ t('تظهر هنا كل الخيارات التي قمت بتفعيلها من أقسام الرأس والمحتوى والتذييل مع بقائها في مكانها الأصلي. يمكنك إلغاء أي خيار من هنا مباشرة وسيتحدث القسم الأصلي فوراً.') }}</p>
                <div id="frequentOptionsGrid" class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-2"></div>
                <div id="frequentOptionsEmpty" class="small text-muted d-none">{{ t('لا توجد خيارات مفعّلة بعد — فعّل أي خيار من الأقسام أدناه ليظهر هنا تلقائياً.') }}</div>
            </div>
        </div>

        <!-- Section 0: Corporate Template Studio (Full Control: Logo, Texts, Placement, Signature, Terms) -->
        <div class="card shadow-sm border mb-4">
            <div class="card-header watheeq-card-head py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold fs-6"><i class="bi bi-sliders me-2"></i>{{ t('تصميم القالب الكامل (الشعار، النصوص، التموضع، التوقيع والشروط)') }}</span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-light py-0 px-2" onclick="setHeaderColorPreset('#555555')">{{ t('رمادي رسمي #555555') }}</button>
                    <button type="button" class="btn btn-sm btn-light py-0 px-2" onclick="setHeaderColorPreset('#1F2E4A')">{{ t('كحلي وثيق #1F2E4A') }}</button>
                </div>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <!-- Layout & Logo -->
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ t('نمط القالب (Layout)') }}</label>
                        <select name="header_fields[layout_style]" class="form-select form-select-sm">
                            <option value="watheeq_classic" {{ ($h['layout_style'] ?? 'watheeq_classic') === 'watheeq_classic' ? 'selected' : '' }}>{{ t('القالب الرسمي المعتمد (فاتورة — وثيق)') }}</option>
                            <option value="dctech_corporate" {{ ($h['layout_style'] ?? '') === 'dctech_corporate' ? 'selected' : '' }}>{{ t('القالب المؤسسي (فاتورة / عرض سعر)') }}</option>
                            <option value="classic" {{ ($h['layout_style'] ?? '') === 'classic' ? 'selected' : '' }}>{{ t('القالب الكلاسيكي القديم') }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ t('عنوان المستند المخصص (اختياري)') }}</label>
                        <input type="text" name="header_fields[doc_title_override]" class="form-control form-control-sm" value="{{ $h['doc_title_override'] ?? '' }}" placeholder="{{ $docType === 'sales_quotation' ? t('عرض سعر / Quotation') : t('فاتورة مبيعات ضريبية') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">{{ t('موقع الشعار') }}</label>
                        <select name="header_fields[logo_placement]" class="form-select form-select-sm">
                            <option value="start" {{ ($h['logo_placement'] ?? 'start') === 'start' ? 'selected' : '' }}>{{ t('البداية (يمين/يسار)') }}</option>
                            <option value="center" {{ ($h['logo_placement'] ?? '') === 'center' ? 'selected' : '' }}>{{ t('الوسط') }}</option>
                            <option value="end" {{ ($h['logo_placement'] ?? '') === 'end' ? 'selected' : '' }}>{{ t('النهاية (معكوس)') }}</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">{{ t('ارتفاع الشعار (px)') }}</label>
                        <input type="number" name="header_fields[logo_height]" min="28" max="140" class="form-control form-control-sm" value="{{ $h['logo_height'] ?? 55 }}">
                    </div>

                    <!-- Header Mode: Banner Image OR Editable Logo + Text -->
                    <div class="col-12">
                        <div class="p-3 rounded border bg-light">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <label class="form-label small fw-bold mb-0"><i class="bi bi-image me-1"></i>{{ t('طريقة عرض الترويسة (صورة كاملة أو شعار + نصوص)') }}</label>
                                <div class="d-flex flex-wrap gap-3">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="header_fields[header_mode]" id="h_mode_logo_text" value="logo_text" {{ ($h['header_mode'] ?? 'logo_text') !== 'banner_image' ? 'checked' : '' }} onchange="toggleHeaderModeUI()">
                                        <label class="form-check-label small fw-bold" for="h_mode_logo_text">{{ t('شعار + نصوص قابلة للتعديل') }}</label>
                                    </div>
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="header_fields[header_mode]" id="h_mode_banner" value="banner_image" {{ ($h['header_mode'] ?? 'logo_text') === 'banner_image' ? 'checked' : '' }} onchange="toggleHeaderModeUI()">
                                        <label class="form-check-label small fw-bold text-primary" for="h_mode_banner">{{ t('صورة ترويسة كاملة (تستبدل الشعار والنص)') }}</label>
                                    </div>
                                </div>
                            </div>
                            <div id="letterheadBannerControls" class="row g-2 align-items-end {{ ($h['header_mode'] ?? 'logo_text') === 'banner_image' ? '' : 'd-none' }}">
                                <div class="col-md-7">
                                    <label class="form-label small fw-bold mb-1">{{ t('رفع صورة الترويسة الكاملة (PNG / JPG / WEBP — بحد أقصى 4MB)') }}</label>
                                    <input type="file" name="letterhead_file" id="letterheadFileInput" accept=".png,.jpg,.jpeg,.webp,image/*" class="form-control form-control-sm" onchange="previewSelectedBanner(this)">
                                    <input type="hidden" name="header_fields[letterhead_image_url]" value="{{ $h['letterhead_image_url'] ?? '' }}">
                                    <div class="form-text small">{{ t('ارفع صورة واحدة جاهزة تحتوي على الشعار واسم الشركة والعنوان والهاتف لتظهر بكامل عرض الورقة.') }}</div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold mb-1">{{ t('أقصى ارتفاع للترويسة (px)') }}</label>
                                    <input type="number" name="header_fields[letterhead_max_height]" min="60" max="280" class="form-control form-control-sm" value="{{ $h['letterhead_max_height'] ?? 140 }}">
                                </div>
                                <div class="col-md-2">
                                    @if(!empty($h['letterhead_image_url']))
                                        <div class="form-check mb-1">
                                            <input class="form-check-input" type="checkbox" name="remove_letterhead" id="removeLetterhead" value="1">
                                            <label class="form-check-label small text-danger fw-bold" for="removeLetterhead">{{ t('حذف الترويسة') }}</label>
                                        </div>
                                    @endif
                                </div>
                                <div class="col-12 mt-2" id="letterheadLivePreviewWrap" style="{{ !empty($h['letterhead_image_url']) ? '' : 'display:none;' }}">
                                    <div class="p-2 bg-white border rounded text-center">
                                        <img id="letterheadLivePreviewImg" src="{{ $h['letterhead_image_url'] ?? '' }}" alt="Letterhead Banner" style="max-height: 120px; max-width: 100%; object-fit: contain;">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Logo Upload -->
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ t('رفع شعار الشركة (PNG / JPG / WEBP — بحد أقصى 2MB)') }}</label>
                        <input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp,image/*" class="form-control form-control-sm">
                        <input type="hidden" name="header_fields[custom_logo_url]" value="{{ $h['custom_logo_url'] ?? '' }}">
                        @if(!empty($h['custom_logo_url']))
                            <div class="d-flex align-items-center gap-3 mt-2 p-2 border rounded bg-light">
                                <img src="{{ $h['custom_logo_url'] }}" alt="Logo" style="height: 40px; max-width: 140px; object-fit: contain;">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" name="remove_logo" id="removeLogo" value="1">
                                    <label class="form-check-label small text-danger fw-bold" for="removeLogo">{{ t('حذف الشعار الحالي') }}</label>
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Signature / Stamp Upload -->
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ t('رفع صورة التوقيع / الختم (اختياري — يستخدم الشعار إن تُرك فارغاً)') }}</label>
                        <input type="file" name="signature_file" accept=".png,.jpg,.jpeg,.webp,image/*" class="form-control form-control-sm">
                        <input type="hidden" name="footer_fields[signature_image_url]" value="{{ $f['signature_image_url'] ?? '' }}">
                        @if(!empty($f['signature_image_url']))
                            <div class="d-flex align-items-center gap-3 mt-2 p-2 border rounded bg-light">
                                <img src="{{ $f['signature_image_url'] }}" alt="Signature" style="height: 36px; max-width: 140px; object-fit: contain;">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" name="remove_signature" id="removeSig" value="1">
                                    <label class="form-check-label small text-danger fw-bold" for="removeSig">{{ t('حذف صورة التوقيع') }}</label>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="col-12"><hr class="my-1"></div>

                    <!-- Our Info & Customer Info Boxes -->
                    <div class="col-md-4">
                        <div class="form-check">
                            <input type="hidden" name="header_fields[show_our_info]" value="0">
                            <input class="form-check-input" type="checkbox" name="header_fields[show_our_info]" id="h_show_our" value="1" {{ (!isset($h['show_our_info']) || !empty($h['show_our_info'])) ? 'checked' : '' }}>
                            <label class="form-check-label fw-bold" for="h_show_our">{{ t('إظهار صندوق بياناتنا (Our Info)') }}</label>
                        </div>
                        <input type="text" name="header_fields[our_info_heading]" class="form-control form-control-sm mt-1" value="{{ $h['our_info_heading'] ?? '' }}" placeholder="{{ t('عنوان الصندوق (مثال: بياناتنا)') }}">
                    </div>
                    <div class="col-md-4">
                        <div class="form-check">
                            <input type="hidden" name="header_fields[show_customer_info]" value="0">
                            <input class="form-check-input" type="checkbox" name="header_fields[show_customer_info]" id="h_show_cust" value="1" {{ (!isset($h['show_customer_info']) || !empty($h['show_customer_info'])) ? 'checked' : '' }}>
                            <label class="form-check-label fw-bold" for="h_show_cust">{{ t('إظهار صندوق بيانات العميل (Customer)') }}</label>
                        </div>
                        <input type="text" name="header_fields[customer_info_heading]" class="form-control form-control-sm mt-1" value="{{ $h['customer_info_heading'] ?? '' }}" placeholder="{{ t('عنوان الصندوق (مثال: العميل)') }}">
                    </div>
                    <div class="col-md-4 d-flex flex-column justify-content-center gap-1">
                        <div class="form-check">
                            <input type="hidden" name="header_fields[swap_info_boxes]" value="0">
                            <input class="form-check-input" type="checkbox" name="header_fields[swap_info_boxes]" id="h_swap_info" value="1" {{ !empty($h['swap_info_boxes']) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="h_swap_info">{{ t('تبديل موقع الصندوقين (العميل أولاً)') }}</label>
                        </div>
                        <div class="form-check">
                            <input type="hidden" name="header_fields[due_date]" value="0">
                            <input class="form-check-input" type="checkbox" name="header_fields[due_date]" id="h_due_date" value="1" {{ (!isset($h['due_date']) || !empty($h['due_date'])) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="h_due_date">{{ t('إظهار تاريخ الاستحقاق / الصلاحية') }}</label>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small text-secondary">{{ t('اسم الشركة المخصص (اختياري)') }}</label>
                        <input type="text" name="header_fields[company_name_override]" class="form-control form-control-sm" value="{{ $h['company_name_override'] ?? '' }}" placeholder="{{ $tenant->name ?? '' }}">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small text-secondary">{{ t('وصف / نشاط الشركة أسفل الاسم أو الشعار (اختياري)') }}</label>
                        <input type="text" name="header_fields[company_description]" class="form-control form-control-sm" value="{{ $h['company_description'] ?? '' }}" placeholder="{{ t('مثال: لتقنية المعلومات والتجارة والخدمات') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-secondary">{{ t('العنوان المخصص (الشارع، المبنى، المدينة)') }}</label>
                        <input type="text" name="header_fields[company_address_override]" class="form-control form-control-sm" value="{{ $h['company_address_override'] ?? '' }}" placeholder="{{ $tenant->address ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('هاتف الشركة') }}</label>
                        <input type="text" name="header_fields[company_phone_override]" class="form-control form-control-sm" value="{{ $h['company_phone_override'] ?? '' }}" placeholder="{{ $tenant->phone ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('البريد الإلكتروني') }}</label>
                        <input type="text" name="header_fields[company_email_override]" class="form-control form-control-sm" value="{{ $h['company_email_override'] ?? '' }}" placeholder="{{ $tenant->email ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('الرقم الضريبي') }}</label>
                        <input type="text" name="header_fields[company_tax_override]" class="form-control form-control-sm" value="{{ $h['company_tax_override'] ?? '' }}" placeholder="{{ $tenant->tax_number ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('السجل التجاري') }}</label>
                        <input type="text" name="header_fields[company_cr_override]" class="form-control form-control-sm" value="{{ $h['company_cr_override'] ?? '' }}" placeholder="{{ $tenant->commercial_record ?? '' }}">
                    </div>

                    <div class="col-12"><hr class="my-1"></div>

                    <!-- Column Labels & Product Image Toggle -->
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('عنوان عمود #') }}</label>
                        <input type="text" name="content_fields[label_row_no]" class="form-control form-control-sm" value="{{ $c['label_row_no'] ?? '' }}" placeholder="#">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('عنوان عمود الصورة') }}</label>
                        <input type="text" name="content_fields[label_image]" class="form-control form-control-sm" value="{{ $c['label_image'] ?? '' }}" placeholder="{{ t('الصورة') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('عنوان الوصف') }}</label>
                        <input type="text" name="content_fields[label_item_name]" class="form-control form-control-sm" value="{{ $c['label_item_name'] ?? '' }}" placeholder="{{ t('الوصف / البيان') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('عنوان السعر') }}</label>
                        <input type="text" name="content_fields[label_price]" class="form-control form-control-sm" value="{{ $c['label_price'] ?? '' }}" placeholder="{{ t('السعر') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('عنوان الكمية') }}</label>
                        <input type="text" name="content_fields[label_qty]" class="form-control form-control-sm" value="{{ $c['label_qty'] ?? '' }}" placeholder="{{ t('الكمية') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-secondary">{{ t('عنوان المجموع') }}</label>
                        <input type="text" name="content_fields[label_subtotal]" class="form-control form-control-sm" value="{{ $c['label_subtotal'] ?? '' }}" placeholder="{{ t('المجموع') }}">
                    </div>

                    <div class="col-12"><hr class="my-1"></div>

                    <!-- Summary, Status & Signature Box Placement -->
                    <div class="col-md-3">
                        <div class="form-check">
                            <input type="hidden" name="footer_fields[show_status_box]" value="0">
                            <input class="form-check-input" type="checkbox" name="footer_fields[show_status_box]" id="f_show_status" value="1" {{ (!isset($f['show_status_box']) || !empty($f['show_status_box'])) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-bold" for="f_show_status">{{ t('إظهار صندوق الحالة والمدفوع') }}</label>
                        </div>
                        <div class="form-check mt-1">
                            <input type="hidden" name="footer_fields[show_summary_box]" value="0">
                            <input class="form-check-input" type="checkbox" name="footer_fields[show_summary_box]" id="f_show_summary" value="1" {{ (!isset($f['show_summary_box']) || !empty($f['show_summary_box'])) ? 'checked' : '' }}>
                            <label class="form-check-label small fw-bold" for="f_show_summary">{{ t('إظهار جدول الملخص والضريبة') }}</label>
                        </div>
                        <div class="form-check mt-1">
                            <input type="hidden" name="footer_fields[swap_summary_status]" value="0">
                            <input class="form-check-input" type="checkbox" name="footer_fields[swap_summary_status]" id="f_swap_summary" value="1" {{ !empty($f['swap_summary_status']) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="f_swap_summary">{{ t('تبديل موقع الملخص والحالة') }}</label>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ t('تسمية صندوق التوقيع') }}</label>
                        <input type="text" name="footer_fields[signature_label]" class="form-control form-control-sm" value="{{ $f['signature_label'] ?? '' }}" placeholder="{{ t('الشخص المفوض / Authorized person') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">{{ t('موقع التوقيع') }}</label>
                        <select name="footer_fields[signature_position]" class="form-select form-select-sm">
                            <option value="end" {{ ($f['signature_position'] ?? 'end') === 'end' ? 'selected' : '' }}>{{ t('النهاية') }}</option>
                            <option value="center" {{ ($f['signature_position'] ?? '') === 'center' ? 'selected' : '' }}>{{ t('الوسط') }}</option>
                            <option value="start" {{ ($f['signature_position'] ?? '') === 'start' ? 'selected' : '' }}>{{ t('البداية') }}</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">{{ t('لون إطار التوقيع') }}</label>
                        <input type="color" name="footer_fields[signature_border_color]" class="form-control form-control-color form-control-sm w-100" value="{{ \App\Services\Platform\PrintTemplateService::sanitizeHexColor($f['signature_border_color'] ?? '#486FF0', '#486FF0') }}">
                    </div>
                    <div class="col-md-2 d-flex flex-column justify-content-center">
                        <div class="form-check">
                            <input type="hidden" name="footer_fields[signature_use_logo]" value="0">
                            <input class="form-check-input" type="checkbox" name="footer_fields[signature_use_logo]" id="f_sig_logo" value="1" {{ (!isset($f['signature_use_logo']) || !empty($f['signature_use_logo'])) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="f_sig_logo">{{ t('استخدام الشعار في صندوق التوقيع') }}</label>
                        </div>
                        <div class="form-check mt-1">
                            <input type="hidden" name="footer_fields[show_page_stamp]" value="0">
                            <input class="form-check-input" type="checkbox" name="footer_fields[show_page_stamp]" id="f_page_stamp" value="1" {{ (!isset($f['show_page_stamp']) || !empty($f['show_page_stamp'])) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="f_page_stamp">{{ t('إظهار 1/1 #رقم المستند') }}</label>
                        </div>
                    </div>

                    <div class="col-12"><hr class="my-1"></div>

                    <!-- Terms & Conditions (Payment Terms + Warranty Terms) -->
                    <div class="col-12">
                        <div class="form-check mb-2">
                            <input type="hidden" name="footer_fields[show_terms]" value="0">
                            <input class="form-check-input" type="checkbox" name="footer_fields[show_terms]" id="f_show_terms" value="1" {{ (!isset($f['show_terms']) || !empty($f['show_terms'])) ? 'checked' : '' }}>
                            <label class="form-check-label fw-bold" for="f_show_terms">{{ t('إظهار قسم الشروط والأحكام (شروط الدفع والضمان)') }}</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-secondary">{{ t('عنوان قسم الشروط') }}</label>
                        <input type="text" name="footer_fields[terms_heading]" class="form-control form-control-sm" value="{{ $f['terms_heading'] ?? '' }}" placeholder="{{ t('الشروط والأحكام:') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-secondary">{{ t('عنوان شروط الدفع') }}</label>
                        <input type="text" name="footer_fields[payment_terms_heading]" class="form-control form-control-sm" value="{{ $f['payment_terms_heading'] ?? '' }}" placeholder="{{ t('شروط الدفع:') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-secondary">{{ t('عنوان شروط الضمان') }}</label>
                        <input type="text" name="footer_fields[warranty_terms_heading]" class="form-control form-control-sm" value="{{ $f['warranty_terms_heading'] ?? '' }}" placeholder="{{ t('شروط الضمان:') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-secondary">{{ t('بنود شروط الدفع (كل سطر = بند مرقّم)') }}</label>
                        <textarea name="footer_fields[payment_terms_text]" class="form-control form-control-sm" rows="3" placeholder="{{ t('مثال: تستحق الفاتورة خلال 5 أيام من تاريخ الإصدار.') }}">{{ $f['payment_terms_text'] ?? '' }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-secondary">{{ t('بنود شروط الضمان (كل سطر = بند مرقّم)') }}</label>
                        <textarea name="footer_fields[warranty_terms_text]" class="form-control form-control-sm" rows="3" placeholder="{{ t('مثال: يشمل المنتج ضمان 12 شهراً ضد عيوب التصنيع.') }}">{{ $f['warranty_terms_text'] ?? '' }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small text-secondary">{{ t('نص تذييل مخصص أسفل الصفحة (اختياري)') }}</label>
                        <input type="text" name="footer_fields[footer_custom_text]" class="form-control form-control-sm" value="{{ $f['footer_custom_text'] ?? '' }}" placeholder="{{ t('شكراً لتعاملكم معنا') }}">
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 1: Header / الترويسة -->
        <div class="card shadow-sm border mb-4">
            <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
                <span class="fw-bold text-dark fs-6"><i class="bi bi-card-heading me-2" style="color: #1F2E4A;"></i>{{ t('ترويسة المستند (Header Designer)') }}</span>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <label class="small text-secondary mb-0" for="headerColor">{{ t('لون الترويسة والحدود:') }}</label>
                    <input type="color" name="header_color" class="form-control form-control-color" id="headerColor" value="{{ $safeAccent }}" title="{{ t('اختر اللون') }}">
                    <span class="small font-mono text-secondary bidi-ltr" id="headerColorHex">{{ $safeAccent }}</span>
                </div>
            </div>
            <div class="card-body">
                <div class="mb-2">
                    <label class="form-label small text-secondary" for="headerHtml">{{ t('محتوى وترويسة السند (نص ترحيبي، شعار، أسماء الفروع، أرقام السجلات التجارية، أو ترويسة مخصصة):') }}</label>
                    <textarea name="header_html" id="headerHtml" class="form-control" rows="3" placeholder="{{ t('اكتب نص الترويسة المخصصة أو استخدم الوسوم أدناه...') }}">{{ $template->header_html ?? '' }}</textarea>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[COMPANY_NAME]')">{{ t('+ اسم الشركة') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[TAX_NO]')">{{ t('+ الرقم الضريبي') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[COMMERCIAL_REG]')">{{ t('+ السجل التجاري') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[BRANCH_PHONE]')">{{ t('+ هاتف الفرع') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[COMPANY_ADDRESS]')">{{ t('+ العنوان') }}</button>
                </div>
            </div>
        </div>

        <!-- Section 2: Header Fields Matrix (Strictly Active & Wired Options — QA-029) -->
        <div class="card shadow-sm border mb-4">
            <div class="card-header watheeq-card-head py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold fs-6"><i class="bi bi-layout-text-window-reverse me-2"></i>{{ t('خيارات الرأس (بيانات رأس الفاتورة / السند)') }}</span>
                <div class="form-check form-check-inline text-white mb-0">
                    <input class="form-check-input" type="checkbox" name="apply_header_to_all" id="applyHeaderToAll" value="1" {{ !empty($template->apply_header_to_all) ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold text-warning" for="applyHeaderToAll">{{ t('تطبيق خيارات الرأس على كل السندات') }}</label>
                </div>
            </div>
            <div class="card-body">
                <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-2">
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[company_logo]" id="h_logo" value="1" {{ !empty($h['company_logo']) ? 'checked' : '' }}><label class="form-check-label" for="h_logo">{{ t('طباعة شعار الشركة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[licensed_operator]" id="h_lic" value="1" {{ !empty($h['licensed_operator']) ? 'checked' : '' }}><label class="form-check-label" for="h_lic">{{ t('الرقم الضريبي للمنشأة (ISTD)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[address]" id="h_addr" value="1" {{ !empty($h['address']) ? 'checked' : '' }}><label class="form-check-label" for="h_addr">{{ t('العنوان') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[phone]" id="h_phone" value="1" {{ !empty($h['phone']) ? 'checked' : '' }}><label class="form-check-label" for="h_phone">{{ t('هاتف') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[mobile]" id="h_mobile" value="1" {{ !empty($h['mobile']) ? 'checked' : '' }}><label class="form-check-label" for="h_mobile">{{ t('موبايل') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[voucher_type]" id="h_type" value="1" {{ !empty($h['voucher_type']) ? 'checked' : '' }}><label class="form-check-label" for="h_type">{{ t('نوع السند') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[voucher_no]" id="h_vno" value="1" {{ !empty($h['voucher_no']) ? 'checked' : '' }}><label class="form-check-label" for="h_vno">{{ t('رقم السند') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[date]" id="h_date" value="1" {{ !empty($h['date']) ? 'checked' : '' }}><label class="form-check-label" for="h_date">{{ t('التاريخ') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[day]" id="h_day" value="1" {{ !empty($h['day']) ? 'checked' : '' }}><label class="form-check-label" for="h_day">{{ t('اليوم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[time]" id="h_time" value="1" {{ !empty($h['time']) ? 'checked' : '' }}><label class="form-check-label" for="h_time">{{ t('الوقت') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[account_name]" id="h_accname" value="1" {{ !empty($h['account_name']) ? 'checked' : '' }}><label class="form-check-label" for="h_accname">{{ t('اسم الحساب') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[customer_no]" id="h_cno" value="1" {{ !empty($h['customer_no']) ? 'checked' : '' }}><label class="form-check-label" for="h_cno">{{ t('رقم العميل') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[licensed_operator_customers]" id="h_liccust" value="1" {{ !empty($h['licensed_operator_customers']) ? 'checked' : '' }}><label class="form-check-label" for="h_liccust">{{ t('الرقم الضريبي للعميل (TIN)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[is_paid]" id="h_paid" value="1" {{ !empty($h['is_paid']) ? 'checked' : '' }}><label class="form-check-label" for="h_paid">{{ t('مسدد') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[exchange_rate]" id="h_exrate" value="1" {{ !empty($h['exchange_rate']) ? 'checked' : '' }}><label class="form-check-label" for="h_exrate">{{ t('سعر الصرف') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[small_print_size]" id="h_small" value="1" {{ !empty($h['small_print_size']) ? 'checked' : '' }}><label class="form-check-label" for="h_small">{{ t('حجم الطباعة صغير') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[thermal_default]" id="h_thermal_def" value="1" {{ !empty($h['thermal_default']) ? 'checked' : '' }}><label class="form-check-label fw-bold" style="color: #1F2E4A;" for="h_thermal_def">{{ t('تفعيل الطباعة الحرارية (80mm) افتراضياً') }}</label></div></div>
                </div>
            </div>
        </div>

        <!-- Section 3: Content / جدول البنود (Strictly Active & Wired Columns — QA-029) -->
        <div class="card shadow-sm border mb-4">
            <div class="card-header watheeq-card-head-muted py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold fs-6"><i class="bi bi-table me-2"></i>{{ t('خيارات المحتوى وجدول البنود (Line Items & Columns)') }}</span>
                <div class="form-check form-check-inline text-white mb-0">
                    <input class="form-check-input" type="checkbox" name="apply_content_to_all" id="applyContentToAll" value="1" {{ !empty($template->apply_content_to_all) ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold text-warning" for="applyContentToAll">{{ t('تطبيق خيارات المحتوى على كل السندات') }}</label>
                </div>
            </div>
            <div class="card-body">
                <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-2">
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[row_number]" id="c_row" value="1" {{ !empty($c['row_number']) ? 'checked' : '' }}><label class="form-check-label" for="c_row">{{ t('# (الترقيم)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[show_image]" id="c_img" value="1" {{ !empty($c['show_image']) ? 'checked' : '' }}><label class="form-check-label fw-bold" style="color: #1F2E4A;" for="c_img">{{ t('صورة المنتج') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[item_no]" id="c_ino" value="1" {{ !empty($c['item_no']) ? 'checked' : '' }}><label class="form-check-label" for="c_ino">{{ t('الرقم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[item_name]" id="c_name" value="1" {{ !empty($c['item_name']) ? 'checked' : '' }}><label class="form-check-label" for="c_name">{{ t('الاسم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[item_description]" id="c_desc" value="1" {{ (!isset($c['item_description']) || !empty($c['item_description'])) ? 'checked' : '' }}><label class="form-check-label" for="c_desc">{{ t('البيان') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[unit]" id="c_unit" value="1" {{ !empty($c['unit']) ? 'checked' : '' }}><label class="form-check-label" for="c_unit">{{ t('الوحدة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[quantity]" id="c_qty" value="1" {{ !empty($c['quantity']) ? 'checked' : '' }}><label class="form-check-label" for="c_qty">{{ t('الكمية') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[price]" id="c_prc" value="1" {{ !empty($c['price']) ? 'checked' : '' }}><label class="form-check-label" for="c_prc">{{ t('السعر') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[discount]" id="c_dscval" value="1" {{ !empty($c['discount']) ? 'checked' : '' }}><label class="form-check-label" for="c_dscval">{{ t('الخصم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[discount_pct]" id="c_dpct" value="1" {{ !empty($c['discount_pct']) ? 'checked' : '' }}><label class="form-check-label" for="c_dpct">{{ t('الخصم %') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[total_before_tax]" id="c_totbt" value="1" {{ !empty($c['total_before_tax']) ? 'checked' : '' }}><label class="form-check-label" for="c_totbt">{{ t('المجموع قبل الضريبة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[tax]" id="c_tx" value="1" {{ !empty($c['tax']) ? 'checked' : '' }}><label class="form-check-label" for="c_tx">{{ t('الضريبة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[vat_amount]" id="c_vatamt" value="1" {{ !empty($c['vat_amount']) ? 'checked' : '' }}><label class="form-check-label" for="c_vatamt">{{ t('قيمة الضريبة المضافة*') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[total]" id="c_tot" value="1" {{ !empty($c['total']) ? 'checked' : '' }}><label class="form-check-label" for="c_tot">{{ t('المجموع') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[total_quantities]" id="c_tqty" value="1" {{ !empty($c['total_quantities']) ? 'checked' : '' }}><label class="form-check-label" for="c_tqty">{{ t('مجموع الكميات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[grand_total]" id="c_gtot" value="1" {{ !empty($c['grand_total']) ? 'checked' : '' }}><label class="form-check-label" for="c_gtot">{{ t('المجموع الكلي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[tax_details_inclusive]" id="c_taxinc" value="1" {{ !empty($c['tax_details_inclusive']) ? 'checked' : '' }}><label class="form-check-label" for="c_taxinc">{{ t('تفاصيل الضريبة في حال شامل') }}</label></div></div>
                </div>
            </div>
        </div>

        <!-- Section 4: Footer / تذييل (Strictly Active & Wired Options — QA-029) -->
        <div class="card shadow-sm border mb-4">
            <div class="card-header watheeq-card-head-muted py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold fs-6"><i class="bi bi-layout-text-window me-2"></i>{{ t('خيارات التذييل (بيانات أسفل الفاتورة والختام)') }}</span>
                <div class="form-check form-check-inline text-white mb-0">
                    <input class="form-check-input" type="checkbox" name="apply_footer_to_all" id="applyFooterToAll" value="1" {{ !empty($template->apply_footer_to_all) ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold text-warning" for="applyFooterToAll">{{ t('تطبيق خيارات التذييل على كل السندات') }}</label>
                </div>
            </div>
            <div class="card-body">
                <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-2">
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[qr_tlv]" id="f_qrtlv" value="1" {{ !empty($f['qr_tlv']) ? 'checked' : '' }}><label class="form-check-label text-success fw-bold" for="f_qrtlv">{{ t('QR-TLV (الضريبة الأردنية / JoFotara)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[spell_out_amount]" id="f_spell" value="1" {{ !empty($f['spell_out_amount']) ? 'checked' : '' }}><label class="form-check-label fw-bold" for="f_spell">{{ t('كتابة (تفقيط المبلغ بالحروف)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[current_balance]" id="f_currbal" value="1" {{ !empty($f['current_balance']) ? 'checked' : '' }}><label class="form-check-label" for="f_currbal">{{ t('الرصيد الحالي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[user]" id="f_usr" value="1" {{ !empty($f['user']) ? 'checked' : '' }}><label class="form-check-label" for="f_usr">{{ t('المستخدم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[employee_signature]" id="f_empsig" value="1" {{ !empty($f['employee_signature']) ? 'checked' : '' }}><label class="form-check-label" for="f_empsig">{{ t('توقيع الموظف') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[receiver_name_signature]" id="f_recsig" value="1" {{ !empty($f['receiver_name_signature']) ? 'checked' : '' }}><label class="form-check-label" for="f_recsig">{{ t('اسم و توقيع المستلم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[notes]" id="f_notes" value="1" {{ !empty($f['notes']) ? 'checked' : '' }}><label class="form-check-label" for="f_notes">{{ t('ملاحظات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[align_right]" id="f_right" value="1" {{ !empty($f['align_right']) ? 'checked' : '' }}><label class="form-check-label" for="f_right">{{ t('يمين') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[align_center]" id="f_center" value="1" {{ !empty($f['align_center']) ? 'checked' : '' }}><label class="form-check-label" for="f_center">{{ t('( وسط )') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[align_left]" id="f_left" value="1" {{ !empty($f['align_left']) ? 'checked' : '' }}><label class="form-check-label" for="f_left">{{ t('( يسار )') }}</label></div></div>
                </div>
            </div>
        </div>

        <!-- Section 5: Document Notes / ملاحظات السند -->
        <div class="card shadow-sm border mb-4">
            <div class="card-header bg-white py-2 border-bottom">
                <span class="fw-bold text-dark fs-6"><i class="bi bi-chat-left-text me-2" style="color: #1F2E4A;"></i>{{ t('ملاحظات وشروط أسفل المستند المطبوع') }}</span>
            </div>
            <div class="card-body">
                <div class="mb-0">
                    <label class="form-label small text-secondary" for="notesHtml">{{ t('ملاحظات السند المطبوعة أسفل الفاتورة (شروط البيع، سياسة التبديل والإرجاع 3 أيام، الضمان، شروط التحصيل):') }}</label>
                    <textarea name="notes_html" id="notesHtml" class="form-control" rows="3" placeholder="{{ t('شروط البيع، الضمان، سياسة الاستبدال...') }}">{{ $template->notes_html ?? '' }}</textarea>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- Live Print Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
            <div class="modal-header py-2 d-flex justify-content-between align-items-center" style="background: #1F2E4A; color: #ffffff;">
                <h6 class="modal-title fw-bold mb-0 text-white"><i class="bi bi-printer me-2"></i>{{ t('معاينة شكل الفاتورة المطبوعة (A4 / Thermal)') }}</h6>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-light btn-sm fw-bold py-0 px-2" onclick="printLivePreviewFrame()"><i class="bi bi-printer me-1"></i>{{ t('طباعة المعاينة') }}</button>
                    <button type="button" class="btn-close btn-close-white m-0" data-bs-dismiss="modal" aria-label="{{ t('إغلاق') }}"></button>
                </div>
            </div>
            <div class="modal-body p-0 bg-secondary bg-opacity-25 position-relative" id="previewArea" style="height: 80vh; min-height: 520px;">
                <div id="livePreviewLoader" class="position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-90" style="z-index: 5;">
                    <div class="spinner-border text-primary mb-2" role="status"></div>
                    <div class="small fw-bold text-secondary">{{ t('جاري تحميل المعاينة المطابقة للطباعة الفعلية...') }}</div>
                </div>
                <iframe id="livePrintPreviewFrame" title="{{ t('معاينة شكل الطباعة') }}" style="width: 100%; height: 100%; border: 0; background: #e5e7eb;"></iframe>
            </div>
            <div class="modal-footer py-1 justify-content-between">
                <span class="small text-secondary">{{ t('المعاينة تعكس إعداداتك الحالية مباشرة (الشعار، الترويسة، الألوان، الخيارات، التوقيع والشروط) حتى قبل الحفظ.') }}</span>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ t('إغلاق') }}</button>
            </div>
        </div>
    </div>
</div>

<script>
function toggleHeaderModeUI() {
    const isBanner = document.getElementById('h_mode_banner')?.checked;
    const panel = document.getElementById('letterheadBannerControls');
    if (panel) panel.classList.toggle('d-none', !isBanner);
}

function previewSelectedBanner(input) {
    const wrap = document.getElementById('letterheadLivePreviewWrap');
    const img = document.getElementById('letterheadLivePreviewImg');
    if (!input || !input.files || !input.files[0] || !img || !wrap) return;
    const reader = new FileReader();
    reader.onload = function (ev) {
        if (typeof ev.target?.result === 'string') {
            img.src = ev.target.result;
            wrap.style.display = 'block';
        }
    };
    reader.readAsDataURL(input.files[0]);
}

function printLivePreviewFrame() {
    const frame = document.getElementById('livePrintPreviewFrame');
    if (frame && frame.contentWindow) {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    }
}

document.getElementById('headerColor')?.addEventListener('input', function() {
    const hexEl = document.getElementById('headerColorHex');
    if (hexEl && /^#[0-9A-Fa-f]{6}$/.test(this.value)) {
        hexEl.textContent = this.value;
    }
});

function setHeaderColorPreset(hex) {
    const input = document.getElementById('headerColor');
    const hexEl = document.getElementById('headerColorHex');
    if (input) input.value = hex;
    if (hexEl) hexEl.textContent = hex;
}

function changeDocType(type) {
    window.location.href = "{{ route('erp.settings.print_options') }}?type=" + encodeURIComponent(type);
}

function insertHeaderTag(tag) {
    const el = document.getElementById('headerHtml');
    if (!el) return;
    el.value = (el.value ? el.value + ' ' : '') + tag;
}

async function previewPrint() {
    const form = document.getElementById('printOptionsForm');
    const modalEl = document.getElementById('previewModal');
    const frame = document.getElementById('livePrintPreviewFrame');
    const loader = document.getElementById('livePreviewLoader');
    if (!form || !modalEl || !frame) return;

    if (loader) loader.classList.remove('d-none');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    try {
        const fd = new FormData(form);
        const res = await fetch("{{ route('erp.settings.print_options.preview') }}", {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html'
            },
            body: fd,
            credentials: 'same-origin'
        });
        const html = await res.text();
        if (!res.ok) {
            throw new Error('Preview request failed with status ' + res.status);
        }
        frame.srcdoc = html;
    } catch (err) {
        frame.srcdoc = '<div style="font-family:sans-serif;padding:24px;text-align:center;color:#b91c1c;">' +
            @json(t('تعذّر تحميل المعاينة، يرجى التحقق من المدخلات والمحاولة مرة أخرى.')) +
            '</div>';
    } finally {
        if (loader) loader.classList.add('d-none');
    }
}

// Live two-way synced "Most Frequently Used / Active Options" panel (zero innerHTML, pure DOM APIs)
function refreshFrequentOptionsPanel() {
    const grid = document.getElementById('frequentOptionsGrid');
    const empty = document.getElementById('frequentOptionsEmpty');
    const countEl = document.getElementById('frequentOptionsCount');
    const form = document.getElementById('printOptionsForm');
    if (!grid || !form) return;

    const checkboxes = form.querySelectorAll(
        'input[type="checkbox"][name^="header_fields["], input[type="checkbox"][name^="content_fields["], input[type="checkbox"][name^="footer_fields["]'
    );
    grid.textContent = '';
    let count = 0;

    checkboxes.forEach(function (src) {
        if (src.dataset.freqClone === '1' || !src.checked) return;
        const lbl = form.querySelector('label[for="' + src.id + '"]');
        const labelText = lbl ? lbl.textContent.trim() : src.name;

        const col = document.createElement('div');
        col.className = 'col';

        const wrap = document.createElement('div');
        wrap.className = 'form-check bg-light border rounded px-2 py-1 d-flex align-items-center gap-2';

        const clone = document.createElement('input');
        clone.type = 'checkbox';
        clone.className = 'form-check-input m-0 flex-shrink-0';
        clone.checked = true;
        clone.dataset.freqClone = '1';
        clone.id = 'freq_' + src.id;
        clone.addEventListener('change', function () {
            src.checked = clone.checked;
            src.dispatchEvent(new Event('change', { bubbles: true }));
        });

        const cloneLabel = document.createElement('label');
        cloneLabel.className = 'form-check-label small fw-bold mb-0';
        cloneLabel.htmlFor = clone.id;
        cloneLabel.textContent = labelText;

        wrap.appendChild(clone);
        wrap.appendChild(cloneLabel);
        col.appendChild(wrap);
        grid.appendChild(col);
        count++;
    });

    if (countEl) countEl.textContent = String(count);
    if (empty) empty.classList.toggle('d-none', count > 0);
}

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('printOptionsForm');
    if (form) {
        form.addEventListener('change', function (e) {
            if (e.target && e.target.type === 'checkbox' && e.target.dataset.freqClone !== '1') {
                refreshFrequentOptionsPanel();
            }
        });
    }
    refreshFrequentOptionsPanel();
});
</script>
@endsection
