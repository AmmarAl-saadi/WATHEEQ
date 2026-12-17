@extends('layouts.app')

@section('content')
<div class="container-fluid py-3" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-printer-fill me-2"></i>{{ t('خيارات الطباعة وتخصيص السندات والفواتير') }}</h4>
            <span class="text-muted small">{{ t('تخصيص كامل لأدق تفاصيل ترويسة، محتوى، تذييل، وأعمدة طباعة كافة الفواتير والسندات مع دعم QR-TLV الأردني') }}</span>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="previewPrint()"><i class="bi bi-eye me-1"></i>{{ t('معاينة شكل الطباعة') }}</button>
            @if(!empty($sampleInvoiceId))
                <a href="{{ route('erp.invoices.print', $sampleInvoiceId) }}" target="_blank" class="btn btn-outline-success btn-sm fw-bold"><i class="bi bi-file-earmark-check me-1"></i>{{ t('تطبيق ومعاينة على فاتورة حقيقية') }}</a>
            @endif
            <button type="submit" form="printOptionsForm" class="btn btn-primary btn-sm px-4 fw-bold shadow-sm"><i class="bi bi-save me-1"></i>{{ t('حفظ التعديلات') }}</button>
        </div>
    </div>

    <form id="printOptionsForm" action="{{ route('erp.settings.print_options.save') }}" method="POST">
        @csrf
        
        <!-- Document Selector Bar (Hesabate Style Dropdown) -->
        <div class="card shadow-sm border-0 mb-4 bg-light">
            <div class="card-body py-3">
                <div class="row align-items-center">
                    <label class="col-md-2 col-form-label fw-bold text-dark fs-6">{{ t('نوع السند / الفاتورة:') }}</label>
                    <div class="col-md-7">
                        <select name="document_type" id="documentTypeSelect" class="form-select form-select-lg border-primary fw-bold" onchange="changeDocType(this.value)">
                            <optgroup label="الفواتير الرئيسية">
                                <option value="sales_invoice" {{ $docType == 'sales_invoice' ? 'selected' : '' }}>{{ t('فاتورة مبيعات') }}</option>
                                <option value="purchase_invoice" {{ $docType == 'purchase_invoice' ? 'selected' : '' }}>{{ t('فاتورة مشتريات') }}</option>
                                <option value="sales_return" {{ $docType == 'sales_return' ? 'selected' : '' }}>{{ t('مردود مبيعات') }}</option>
                                <option value="purchase_return" {{ $docType == 'purchase_return' ? 'selected' : '' }}>{{ t('مردود مشتريات') }}</option>
                                <option value="pos_invoice" {{ $docType == 'pos_invoice' ? 'selected' : '' }}>{{ t('فاتورة POS') }}</option>
                                <option value="pos_kiosk" {{ $docType == 'pos_kiosk' ? 'selected' : '' }}>{{ t('فاتورة POS Kiosk') }}</option>
                                <option value="kitchen_kiosk" {{ $docType == 'kitchen_kiosk' ? 'selected' : '' }}>{{ t('إلى المطبخ Kiosk') }}</option>
                                <option value="pending_invoices" {{ $docType == 'pending_invoices' ? 'selected' : '' }}>{{ t('فواتير معلقة') }}</option>
                            </optgroup>
                            <optgroup label="السندات المالية">
                                <option value="receipt_voucher" {{ $docType == 'receipt_voucher' ? 'selected' : '' }}>{{ t('سند قبض') }}</option>
                                <option value="payment_voucher" {{ $docType == 'payment_voucher' ? 'selected' : '' }}>{{ t('سند صرف') }}</option>
                                <option value="cheque_voucher" {{ $docType == 'cheque_voucher' ? 'selected' : '' }}>{{ t('سند شيكات') }}</option>
                                <option value="bank_transfer_voucher" {{ $docType == 'bank_transfer_voucher' ? 'selected' : '' }}>{{ t('سند تحويل من حساب البنك') }}</option>
                                <option value="dues_settlement_voucher" {{ $docType == 'dues_settlement_voucher' ? 'selected' : '' }}>{{ t('سند تسديد مستحقات') }}</option>
                                <option value="profit_withdrawal_voucher" {{ $docType == 'profit_withdrawal_voucher' ? 'selected' : '' }}>{{ t('سند سحب من أرباح') }}</option>
                                <option value="installment_voucher" {{ $docType == 'installment_voucher' ? 'selected' : '' }}>{{ t('سند الأقساط') }}</option>
                            </optgroup>
                            <optgroup label="المستودعات والإنتاج">
                                <option value="stock_in_voucher" {{ $docType == 'stock_in_voucher' ? 'selected' : '' }}>{{ t('سند إدخال بضاعة') }}</option>
                                <option value="stock_out_voucher" {{ $docType == 'stock_out_voucher' ? 'selected' : '' }}>{{ t('سند إخراج بضاعة') }}</option>
                                <option value="stock_transfer_voucher" {{ $docType == 'stock_transfer_voucher' ? 'selected' : '' }}>{{ t('سند تحويل بضاعة بين المستودعات') }}</option>
                                <option value="production_voucher" {{ $docType == 'production_voucher' ? 'selected' : '' }}>{{ t('سند إنتاج') }}</option>
                                <option value="waste_voucher" {{ $docType == 'waste_voucher' ? 'selected' : '' }}>{{ t('سند إتلاف') }}</option>
                                <option value="packing_list" {{ $docType == 'packing_list' ? 'selected' : '' }}>{{ t('قائمة التعبئة') }}</option>
                                <option value="rental_agreement" {{ $docType == 'rental_agreement' ? 'selected' : '' }}>{{ t('اتفاقية تأجير') }}</option>
                                <option value="maintenance_voucher" {{ $docType == 'maintenance_voucher' ? 'selected' : '' }}>{{ t('سند الصيانة') }}</option>
                                <option value="receipt_delivery_voucher" {{ $docType == 'receipt_delivery_voucher' ? 'selected' : '' }}>{{ t('سند الاستلام والتسليم') }}</option>
                            </optgroup>
                            <optgroup label="الرواتب وشؤون الموظفين والتقارير">
                                <option value="salary_journal_voucher" {{ $docType == 'salary_journal_voucher' ? 'selected' : '' }}>{{ t('قيد إثبات راتب') }}</option>
                                <option value="employee_advance_voucher" {{ $docType == 'employee_advance_voucher' ? 'selected' : '' }}>{{ t('سند سلفة موظف') }}</option>
                                <option value="employee_deduction_voucher" {{ $docType == 'employee_deduction_voucher' ? 'selected' : '' }}>{{ t('سند خصم') }}</option>
                                <option value="employee_overtime_voucher" {{ $docType == 'employee_overtime_voucher' ? 'selected' : '' }}>{{ t('سند عمل إضافي') }}</option>
                                <option value="reports_header" {{ $docType == 'reports_header' ? 'selected' : '' }}>{{ t('ترويسة - التقارير') }}</option>
                                <option value="font_options" {{ $docType == 'font_options' ? 'selected' : '' }}>{{ t('خيارات الخطوط') }}</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-md-3 text-start">
                        <span class="badge bg-info text-dark p-2 fs-7"><i class="bi bi-info-circle me-1"></i>{{ t('تخصيص مباشر لكل نموذج') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section 1: Header / الترويسة -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center border-bottom">
                <span class="fw-bold text-dark fs-6"><i class="bi bi-card-heading text-primary me-2"></i>{{ t('ترويسة المستند (Header Designer)') }}</span>
                <div class="d-flex align-items-center gap-2">
                    <label class="small text-muted mb-0">{{ t('لون الترويسة والحدود:') }}</label>
                    <input type="color" name="header_color" class="form-control form-control-color" id="headerColor" value="{{ $template->header_color ?? '#1e293b' }}" title="{{ t('اختر اللون') }}">
                </div>
            </div>
            <div class="card-body">
                <div class="mb-2">
                    <label class="form-label small text-muted">{{ t('محتوى وترويسة السند (نص ترحيبي، شعار، أسماء الفروع، أرقام السجلات التجارية، آيات قرآنية أو ترويسة مخصصة):') }}</label>
                    <textarea name="header_html" id="headerHtml" class="form-control" rows="4" placeholder="{{ t('اكتب نص الترويسة المخصصة أو استخدم الوسوم أدناه...') }}">{{ $template->header_html ?? '' }}</textarea>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[COMPANY_NAME]')">{{ t('+ اسم الشركة') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[TAX_NO]')">{{ t('+ الرقم الضريبي') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[COMMERCIAL_REG]')">{{ t('+ السجل التجاري') }}</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertHeaderTag('[BRANCH_PHONE]')">{{ t('+ هاتف الفرع') }}</button>
                </div>
            </div>
        </div>

        <!-- Section 2: Header Fields Matrix / رأس -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-secondary text-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold fs-6"><i class="bi bi-layout-text-window-reverse me-2"></i>{{ t('خيارات الرأس (بيانات رأس الفاتورة / السند)') }}</span>
                <div class="form-check form-check-inline text-white mb-0">
                    <input class="form-check-input" type="checkbox" name="apply_header_to_all" id="applyHeaderToAll" value="1" {{ !empty($template->apply_header_to_all) ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold text-warning" for="applyHeaderToAll">{{ t('تطبيق خيارات الرأس على كل السندات') }}</label>
                </div>
            </div>
            <div class="card-body">
                @php
                    $h = $template->header_fields ?? [];
                @endphp
                <div class="row row-cols-2 row-cols-md-4 row-cols-lg-6 g-2">
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[company_logo]" id="h_logo" value="1" {{ !empty($h['company_logo']) ? 'checked' : '' }}><label class="form-check-label" for="h_logo">{{ t('طباعة شعار الشركة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[mobile]" id="h_mobile" value="1" {{ !empty($h['mobile']) ? 'checked' : '' }}><label class="form-check-label" for="h_mobile">{{ t('موبايل') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[voucher_book]" id="h_book" value="1" {{ !empty($h['voucher_book']) ? 'checked' : '' }}><label class="form-check-label" for="h_book">{{ t('دفتر السندات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[tax_exchange_rate]" id="h_tax_rate" value="1" {{ !empty($h['tax_exchange_rate']) ? 'checked' : '' }}><label class="form-check-label" for="h_tax_rate">{{ t('سعر الصرف الضريبة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[e_default]" id="h_edef" value="1" {{ !empty($h['e_default']) ? 'checked' : '' }}><label class="form-check-label" for="h_edef">{{ t('E- افتراضي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[day]" id="h_day" value="1" {{ !empty($h['day']) ? 'checked' : '' }}><label class="form-check-label" for="h_day">{{ t('اليوم') }}</label></div></div>
                    
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[licensed_operator]" id="h_lic" value="1" {{ !empty($h['licensed_operator']) ? 'checked' : '' }}><label class="form-check-label" for="h_lic">{{ t('الرقم الضريبي للمنشأة (ISTD)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[vehicle_no_type]" id="h_veh" value="1" {{ !empty($h['vehicle_no_type']) ? 'checked' : '' }}><label class="form-check-label" for="h_veh">{{ t('رقم / نوع المركبة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[clearance_invoice]" id="h_clear" value="1" {{ !empty($h['clearance_invoice']) ? 'checked' : '' }}><label class="form-check-label" for="h_clear">{{ t('فاتورة ضريبية معتمدة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[fax]" id="h_fax" value="1" {{ !empty($h['fax']) ? 'checked' : '' }}><label class="form-check-label" for="h_fax">{{ t('فاكس') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[time]" id="h_time" value="1" {{ !empty($h['time']) ? 'checked' : '' }}><label class="form-check-label" for="h_time">{{ t('الوقت') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[voucher_type]" id="h_type" value="1" {{ !empty($h['voucher_type']) ? 'checked' : '' }}><label class="form-check-label" for="h_type">{{ t('نوع السند') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[date]" id="h_date" value="1" {{ !empty($h['date']) ? 'checked' : '' }}><label class="form-check-label" for="h_date">{{ t('التاريخ') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[tax_classification]" id="h_tax_cls" value="1" {{ !empty($h['tax_classification']) ? 'checked' : '' }}><label class="form-check-label" for="h_tax_cls">{{ t('التصنيف الضريبي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[zero_tax_rate]" id="h_zero" value="1" {{ !empty($h['zero_tax_rate']) ? 'checked' : '' }}><label class="form-check-label" for="h_zero">{{ t('خاضع لنسبة صفر') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[is_paid]" id="h_paid" value="1" {{ !empty($h['is_paid']) ? 'checked' : '' }}><label class="form-check-label" for="h_paid">{{ t('مسدد') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[customer_no]" id="h_cno" value="1" {{ !empty($h['customer_no']) ? 'checked' : '' }}><label class="form-check-label" for="h_cno">{{ t('رقم العميل') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[manual_date]" id="h_mdate" value="1" {{ !empty($h['manual_date']) ? 'checked' : '' }}><label class="form-check-label" for="h_mdate">{{ t('التاريخ اليدوي') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[barcode_no]" id="h_bcode" value="1" {{ !empty($h['barcode_no']) ? 'checked' : '' }}><label class="form-check-label" for="h_bcode">{{ t('رقم الباركود') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[income_tax_file_no]" id="h_incometax" value="1" {{ !empty($h['income_tax_file_no']) ? 'checked' : '' }}><label class="form-check-label" for="h_incometax">{{ t('رقم ملف ضريبة الدخل') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[customer_levels]" id="h_clevels" value="1" {{ !empty($h['customer_levels']) ? 'checked' : '' }}><label class="form-check-label" for="h_clevels">{{ t('مستويات العملاء') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[address]" id="h_addr" value="1" {{ !empty($h['address']) ? 'checked' : '' }}><label class="form-check-label" for="h_addr">{{ t('العنوان') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[vat_calculation_date]" id="h_vatdate" value="1" {{ !empty($h['vat_calculation_date']) ? 'checked' : '' }}><label class="form-check-label" for="h_vatdate">{{ t('تاريخ احتساب ض.م') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[voucher_no]" id="h_vno" value="1" {{ !empty($h['voucher_no']) ? 'checked' : '' }}><label class="form-check-label" for="h_vno">{{ t('رقم السند') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[small_print_size]" id="h_small" value="1" {{ !empty($h['small_print_size']) ? 'checked' : '' }}><label class="form-check-label" for="h_small">{{ t('حجم الطباعة صغير') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[customer_class]" id="h_ccls" value="1" {{ !empty($h['customer_class']) ? 'checked' : '' }}><label class="form-check-label" for="h_ccls">{{ t('تصنيف العملاء') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[phone]" id="h_phone" value="1" {{ !empty($h['phone']) ? 'checked' : '' }}><label class="form-check-label" for="h_phone">{{ t('هاتف') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[manual_voucher]" id="h_mvoucher" value="1" {{ !empty($h['manual_voucher']) ? 'checked' : '' }}><label class="form-check-label" for="h_mvoucher">{{ t('سند يدوي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[exchange_rate]" id="h_exrate" value="1" {{ !empty($h['exchange_rate']) ? 'checked' : '' }}><label class="form-check-label" for="h_exrate">{{ t('سعر الصرف') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[licensed_operator_customers]" id="h_liccust" value="1" {{ !empty($h['licensed_operator_customers']) ? 'checked' : '' }}><label class="form-check-label" for="h_liccust">{{ t('الرقم الضريبي للعميل (TIN)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="header_fields[account_name]" id="h_accname" value="1" {{ !empty($h['account_name']) ? 'checked' : '' }}><label class="form-check-label" for="h_accname">{{ t('اسم الحساب') }}</label></div></div>
                </div>
            </div>
        </div>

        <!-- Section 3: Content / محتوى وجدول البنود -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-secondary text-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold fs-6"><i class="bi bi-table me-2"></i>{{ t('خيارات المحتوى وجدول البنود (Line Items & Columns)') }}</span>
                <div class="form-check form-check-inline text-white mb-0">
                    <input class="form-check-input" type="checkbox" name="apply_content_to_all" id="applyContentToAll" value="1" {{ !empty($template->apply_content_to_all) ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold text-warning" for="applyContentToAll">{{ t('تطبيق خيارات المحتوى على كل السندات') }}</label>
                </div>
            </div>
            <div class="card-body">
                @php
                    $c = $template->content_fields ?? [];
                @endphp
                <div class="row row-cols-2 row-cols-md-4 row-cols-lg-6 g-2">
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[row_number]" id="c_row" value="1" {{ !empty($c['row_number']) ? 'checked' : '' }}><label class="form-check-label" for="c_row">{{ t('# (الترقيم)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[warehouse]" id="c_wh" value="1" {{ !empty($c['warehouse']) ? 'checked' : '' }}><label class="form-check-label" for="c_wh">{{ t('المخزن') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[bonus]" id="c_bonus" value="1" {{ !empty($c['bonus']) ? 'checked' : '' }}><label class="form-check-label" for="c_bonus">{{ t('بونس') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[total]" id="c_tot" value="1" {{ !empty($c['total']) ? 'checked' : '' }}><label class="form-check-label" for="c_tot">{{ t('المجموع') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[main_category]" id="c_mcat" value="1" {{ !empty($c['main_category']) ? 'checked' : '' }}><label class="form-check-label" for="c_mcat">{{ t('الصنف الرئيسي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[tax_details_inclusive]" id="c_taxinc" value="1" {{ !empty($c['tax_details_inclusive']) ? 'checked' : '' }}><label class="form-check-label" for="c_taxinc">{{ t('تفاصيل الضريبة في حال شامل') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[main_unit]" id="c_munit" value="1" {{ !empty($c['main_unit']) ? 'checked' : '' }}><label class="form-check-label" for="c_munit">{{ t('الوحدة الرئيسية') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[categories]" id="c_cats" value="1" {{ !empty($c['categories']) ? 'checked' : '' }}><label class="form-check-label" for="c_cats">{{ t('التصنيفات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[avg_price]" id="c_avgp" value="1" {{ !empty($c['avg_price']) ? 'checked' : '' }}><label class="form-check-label" for="c_avgp">{{ t('معدل السعر') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[factory_no]" id="c_fno" value="1" {{ !empty($c['factory_no']) ? 'checked' : '' }}><label class="form-check-label" for="c_fno">{{ t('رقم المصنع') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[unit]" id="c_unit" value="1" {{ !empty($c['unit']) ? 'checked' : '' }}><label class="form-check-label" for="c_unit">{{ t('الوحدة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[date]" id="c_dt" value="1" {{ !empty($c['date']) ? 'checked' : '' }}><label class="form-check-label" for="c_dt">{{ t('التاريخ') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[total_quantities]" id="c_tqty" value="1" {{ !empty($c['total_quantities']) ? 'checked' : '' }}><label class="form-check-label" for="c_tqty">{{ t('مجموع الكميات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[manufacturer_company]" id="c_mfg" value="1" {{ !empty($c['manufacturer_company']) ? 'checked' : '' }}><label class="form-check-label" for="c_mfg">{{ t('الشركة المنتجة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[length]" id="c_len" value="1" {{ !empty($c['length']) ? 'checked' : '' }}><label class="form-check-label" for="c_len">{{ t('طول') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[discount_col]" id="c_dsc" value="1" {{ !empty($c['discount_col']) ? 'checked' : '' }}><label class="form-check-label" for="c_dsc">{{ t('الخصم* ←') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[show_units_details]" id="c_unitdet" value="1" {{ !empty($c['show_units_details']) ? 'checked' : '' }}><label class="form-check-label" for="c_unitdet">{{ t('إظهار تفاصيل الوحدات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[total_quantities_arrow]" id="c_tqtyarr" value="1" {{ !empty($c['total_quantities_arrow']) ? 'checked' : '' }}><label class="form-check-label" for="c_tqtyarr">{{ t('مجموع الكميات ←') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[original_no]" id="c_orig" value="1" {{ !empty($c['original_no']) ? 'checked' : '' }}><label class="form-check-label" for="c_orig">{{ t('الرقم الأصلي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[width]" id="c_wth" value="1" {{ !empty($c['width']) ? 'checked' : '' }}><label class="form-check-label" for="c_wth">{{ t('عرض') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[price]" id="c_prc" value="1" {{ !empty($c['price']) ? 'checked' : '' }}><label class="form-check-label" for="c_prc">{{ t('السعر') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[invoice_discount]" id="c_invdsc" value="1" {{ !empty($c['invoice_discount']) ? 'checked' : '' }}><label class="form-check-label" for="c_invdsc">{{ t('الخصم في الفاتورة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[trade_mark]" id="c_tm" value="1" {{ !empty($c['trade_mark']) ? 'checked' : '' }}><label class="form-check-label" for="c_tm">{{ t('العلامة التجارية') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[rtl_item_name]" id="c_rtl" value="1" {{ !empty($c['rtl_item_name']) ? 'checked' : '' }}><label class="form-check-label" for="c_rtl">{{ t('طباعة اسم الصنف من اليسار إلى اليمين') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[locations]" id="c_loc" value="1" {{ !empty($c['locations']) ? 'checked' : '' }}><label class="form-check-label" for="c_loc">{{ t('الأماكن') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[price_before_tax]" id="c_pbtax" value="1" {{ !empty($c['price_before_tax']) ? 'checked' : '' }}><label class="form-check-label" for="c_pbtax">{{ t('السعر قبل الضريبة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[barcode]" id="c_barc" value="1" {{ !empty($c['barcode']) ? 'checked' : '' }}><label class="form-check-label" for="c_barc">{{ t('باركود') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[thickness]" id="c_thk" value="1" {{ !empty($c['thickness']) ? 'checked' : '' }}><label class="form-check-label" for="c_thk">{{ t('سماكة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[discount]" id="c_dscval" value="1" {{ !empty($c['discount']) ? 'checked' : '' }}><label class="form-check-label" for="c_dscval">{{ t('الخصم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[invoice_discount_pct]" id="c_dscpct" value="1" {{ !empty($c['invoice_discount_pct']) ? 'checked' : '' }}><label class="form-check-label" for="c_dscpct">{{ t('الخصم في الفاتورة %') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[model]" id="c_mdl" value="1" {{ !empty($c['model']) ? 'checked' : '' }}><label class="form-check-label" for="c_mdl">{{ t('الموديل') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[tax_rate]" id="c_txr" value="1" {{ !empty($c['tax_rate']) ? 'checked' : '' }}><label class="form-check-label" for="c_txr">{{ t('الضريبة*') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[discount_down_arrow]" id="c_dndsc" value="1" {{ !empty($c['discount_down_arrow']) ? 'checked' : '' }}><label class="form-check-label" for="c_dndsc">{{ t('الخصم* ↓') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[measures]" id="c_meas" value="1" {{ !empty($c['measures']) ? 'checked' : '' }}><label class="form-check-label" for="c_meas">{{ t('قياسات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[item_no]" id="c_ino" value="1" {{ !empty($c['item_no']) ? 'checked' : '' }}><label class="form-check-label" for="c_ino">{{ t('الرقم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[count]" id="c_cnt" value="1" {{ !empty($c['count']) ? 'checked' : '' }}><label class="form-check-label" for="c_cnt">{{ t('عدد') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[discount_pct]" id="c_dpct" value="1" {{ !empty($c['discount_pct']) ? 'checked' : '' }}><label class="form-check-label" for="c_dpct">{{ t('الخصم %') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[tax]" id="c_tx" value="1" {{ !empty($c['tax']) ? 'checked' : '' }}><label class="form-check-label" for="c_tx">{{ t('الضريبة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[pattern]" id="c_ptrn" value="1" {{ !empty($c['pattern']) ? 'checked' : '' }}><label class="form-check-label" for="c_ptrn">{{ t('الطراز') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[total_before_tax]" id="c_totbt" value="1" {{ !empty($c['total_before_tax']) ? 'checked' : '' }}><label class="form-check-label" for="c_totbt">{{ t('المجموع قبل الضريبة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[vat_amount]" id="c_vatamt" value="1" {{ !empty($c['vat_amount']) ? 'checked' : '' }}><label class="form-check-label" for="c_vatamt">{{ t('قيمة الضريبة المضافة*') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[units_count]" id="c_ucnt" value="1" {{ !empty($c['units_count']) ? 'checked' : '' }}><label class="form-check-label" for="c_ucnt">{{ t('عدد الوحدات') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[item_name]" id="c_name" value="1" {{ !empty($c['item_name']) ? 'checked' : '' }}><label class="form-check-label" for="c_name">{{ t('الاسم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[quantity]" id="c_qty" value="1" {{ !empty($c['quantity']) ? 'checked' : '' }}><label class="form-check-label" for="c_qty">{{ t('الكمية') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[statement]" id="c_stmt" value="1" {{ !empty($c['statement']) ? 'checked' : '' }}><label class="form-check-label" for="c_stmt">{{ t('البيان') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[grand_total]" id="c_gtot" value="1" {{ !empty($c['grand_total']) ? 'checked' : '' }}><label class="form-check-label" for="c_gtot">{{ t('المجموع الكلي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[color]" id="c_clr" value="1" {{ !empty($c['color']) ? 'checked' : '' }}><label class="form-check-label" for="c_clr">{{ t('اللون') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[image]" id="c_img" value="1" {{ !empty($c['image']) ? 'checked' : '' }}><label class="form-check-label" for="c_img">{{ t('الصورة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[price_after_discount]" id="c_pad" value="1" {{ !empty($c['price_after_discount']) ? 'checked' : '' }}><label class="form-check-label" for="c_pad">{{ t('السعر بعد الخصم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="content_fields[show_barcode_image]" id="c_bimg" value="1" {{ !empty($c['show_barcode_image']) ? 'checked' : '' }}><label class="form-check-label" for="c_bimg">{{ t('إظهار الباركود الصورة') }}</label></div></div>
                </div>
            </div>
        </div>

        <!-- Section 4: Footer / تذييل -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-secondary text-white py-2 d-flex justify-content-between align-items-center">
                <span class="fw-bold fs-6"><i class="bi bi-layout-text-window me-2"></i>{{ t('خيارات التذييل (بيانات أسفل الفاتورة والختام)') }}</span>
                <div class="form-check form-check-inline text-white mb-0">
                    <input class="form-check-input" type="checkbox" name="apply_footer_to_all" id="applyFooterToAll" value="1" {{ !empty($template->apply_footer_to_all) ? 'checked' : '' }}>
                    <label class="form-check-label fw-bold text-warning" for="applyFooterToAll">{{ t('تطبيق خيارات التذييل على كل السندات') }}</label>
                </div>
            </div>
            <div class="card-body">
                @php
                    $f = $template->footer_fields ?? [];
                @endphp
                <div class="row row-cols-2 row-cols-md-4 row-cols-lg-6 g-2">
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[current_balance]" id="f_currbal" value="1" {{ !empty($f['current_balance']) ? 'checked' : '' }}><label class="form-check-label" for="f_currbal">{{ t('الرصيد الحالي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[print_serial_with_vouchers]" id="f_serial" value="1" {{ !empty($f['print_serial_with_vouchers']) ? 'checked' : '' }}><label class="form-check-label" for="f_serial">{{ t('طباعة السيريال مع السندات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[balance_to_date]" id="f_baltodt" value="1" {{ !empty($f['balance_to_date']) ? 'checked' : '' }}><label class="form-check-label" for="f_baltodt">{{ t('الرصيد حتى تاريخه') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[qr_tlv]" id="f_qrtlv" value="1" {{ !empty($f['qr_tlv']) ? 'checked' : '' }}><label class="form-check-label text-success fw-bold" for="f_qrtlv">{{ t('QR-TLV (الضريبة الأردنية / JoFotara)') }}</label></div></div>
                    
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[print_internal_voucher_with_invoice]" id="f_invint" value="1" {{ !empty($f['print_internal_voucher_with_invoice']) ? 'checked' : '' }}><label class="form-check-label" for="f_invint">{{ t('طباعة السند الداخلي مع الفاتورة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[spell_out_amount]" id="f_spell" value="1" {{ !empty($f['spell_out_amount']) ? 'checked' : '' }}><label class="form-check-label fw-bold" for="f_spell">{{ t('كتابة (تفقيط المبلغ بالحروف)') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[custom_footer]" id="f_custfoot" value="1" {{ !empty($f['custom_footer']) ? 'checked' : '' }}><label class="form-check-label" for="f_custfoot">{{ t('تذييل') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[qr_link]" id="f_qrlink" value="1" {{ !empty($f['qr_link']) ? 'checked' : '' }}><label class="form-check-label" for="f_qrlink">QR-Link</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[show_representative]" id="f_rep" value="1" {{ !empty($f['show_representative']) ? 'checked' : '' }}><label class="form-check-label" for="f_rep">{{ t('إظهار المندوب') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[employee_signature]" id="f_empsig" value="1" {{ !empty($f['employee_signature']) ? 'checked' : '' }}><label class="form-check-label" for="f_empsig">{{ t('توقيع الموظف') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[align_center]" id="f_center" value="1" {{ !empty($f['align_center']) ? 'checked' : '' }}><label class="form-check-label" for="f_center">{{ t('( وسط )') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[qr_workspace]" id="f_qrwork" value="1" {{ !empty($f['qr_workspace']) ? 'checked' : '' }}><label class="form-check-label" for="f_qrwork">{{ t('مكان العمل QR') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[cost_center]" id="f_cc" value="1" {{ !empty($f['cost_center']) ? 'checked' : '' }}><label class="form-check-label" for="f_cc">{{ t('مركز التكلفة') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[receiver_name_signature]" id="f_recsig" value="1" {{ !empty($f['receiver_name_signature']) ? 'checked' : '' }}><label class="form-check-label" for="f_recsig">{{ t('اسم و توقيع المستلم') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[align_right]" id="f_right" value="1" {{ !empty($f['align_right']) ? 'checked' : '' }}><label class="form-check-label" for="f_right">{{ t('يمين') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[deal]" id="f_deal" value="1" {{ !empty($f['deal']) ? 'checked' : '' }}><label class="form-check-label" for="f_deal">{{ t('الصفقة') }}</label></div></div>

                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[internal_voucher_summary]" id="f_intsum" value="1" {{ !empty($f['internal_voucher_summary']) ? 'checked' : '' }}><label class="form-check-label" for="f_intsum">{{ t('ملخص السند الداخلي') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[align_left]" id="f_left" value="1" {{ !empty($f['align_left']) ? 'checked' : '' }}><label class="form-check-label" for="f_left">{{ t('( يسار )') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[notes]" id="f_notes" value="1" {{ !empty($f['notes']) ? 'checked' : '' }}><label class="form-check-label" for="f_notes">{{ t('ملاحظات') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[auto_notes]" id="f_autonotes" value="1" {{ !empty($f['auto_notes']) ? 'checked' : '' }}><label class="form-check-label" for="f_autonotes">{{ t('ملاحظات آلية') }}</label></div></div>
                    <div class="col"><div class="form-check"><input class="form-check-input" type="checkbox" name="footer_fields[user]" id="f_usr" value="1" {{ !empty($f['user']) ? 'checked' : '' }}><label class="form-check-label" for="f_usr">{{ t('المستخدم') }}</label></div></div>
                </div>
            </div>
        </div>

        <!-- Section 5: Document Notes & Automated Messaging / ملاحظات السند والرسائل -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white py-2 border-bottom">
                <span class="fw-bold text-dark fs-6"><i class="bi bi-chat-left-text me-2 text-primary"></i>{{ t('ملاحظات السند وقوالب المراسلة التلقائية (SMS & Email)') }}</span>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label small text-muted">{{ t('ملاحظات السند المطبوعة أسفل الفاتورة (شروط البيع، سياسة التبديل والإرجاع 3 أيام، الضمان، شروط التحصيل):') }}</label>
                    <textarea name="notes_html" id="notesHtml" class="form-control" rows="3" placeholder="{{ t('شروط البيع، الضمان، سياسة الاستبدال...') }}">{{ $template->notes_html ?? '' }}</textarea>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="p-3 border rounded bg-light">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="send_sms" id="sendSms" value="1" {{ !empty($template->send_sms) ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold" for="sendSms"><i class="bi bi-chat-dots-fill text-success me-1"></i>{{ t('إرسال رسالة قصيرة SMS تلقائياً للعميل عند الحفظ') }}</label>
                            </div>
                            <div class="input-group mb-2">
                                <select class="form-select form-select-sm" id="smsInsertTag">
                                    <option value="[CUSTOMER_NAME]">{{ t('اسم العميل') }}</option>
                                    <option value="[INVOICE_NO]">{{ t('رقم الفاتورة') }}</option>
                                    <option value="[TOTAL_AMOUNT]">{{ t('المبلغ الإجمالي') }}</option>
                                    <option value="[DUE_DATE]">{{ t('تاريخ الاستحقاق') }}</option>
                                    <option value="[COMPANY_NAME]">{{ t('اسم الشركة') }}</option>
                                </select>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertTag('smsTemplate', 'smsInsertTag')">{{ t('إدراج المتغير') }}</button>
                            </div>
                            <textarea name="sms_template" id="smsTemplate" class="form-control" rows="2" placeholder="{{ t('نص رسالة SMS التلقائية...') }}">{{ $template->sms_template ?? '' }}</textarea>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="p-3 border rounded bg-light">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="send_email" id="sendEmail" value="1" {{ !empty($template->send_email) ? 'checked' : '' }}>
                                <label class="form-check-label fw-bold" for="sendEmail"><i class="bi bi-envelope-fill text-primary me-1"></i>{{ t('إرسال إيميل Email تلقائياً للعميل مع الفاتورة المرفقة') }}</label>
                            </div>
                            <div class="input-group mb-2">
                                <select class="form-select form-select-sm" id="emailInsertTag">
                                    <option value="[CUSTOMER_NAME]">{{ t('اسم العميل') }}</option>
                                    <option value="[INVOICE_NO]">{{ t('رقم الفاتورة') }}</option>
                                    <option value="[TOTAL_AMOUNT]">{{ t('المبلغ الإجمالي') }}</option>
                                    <option value="[INVOICE_LINK]">{{ t('رابط تحميل الفاتورة') }}</option>
                                </select>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="insertTag('emailTemplate', 'emailInsertTag')">{{ t('إدراج المتغير') }}</button>
                            </div>
                            <textarea name="email_template" id="emailTemplate" class="form-control" rows="2" placeholder="{{ t('نص رسالة البريد الإلكتروني...') }}">{{ $template->email_template ?? '' }}</textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- Live Print Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow border-0" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
            <div class="modal-header bg-primary text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-printer me-2"></i>{{ t('معاينة شكل الفاتورة المطبوعة (A4 / Thermal)') }}</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-white" id="previewArea">
                <div class="border p-4 rounded" style="font-family: Arial, sans-serif; min-height: 400px; border-color: #cbd5e1 !important;">
                    <div id="modalHeaderPreview" class="text-center pb-3 mb-3 border-bottom"></div>
                    <div class="row mb-3 small" id="modalMetaPreview"></div>
                    <div class="table-responsive mb-3">
                        <table class="table table-bordered table-sm text-center small mb-0" id="modalTablePreview">
                            <thead class="table-light" id="modalTableHead"></thead>
                            <tbody>
                                <tr>
                                    <td>1</td>
                                    <td>{{ t('منتج تجريبي 1') }}</td>
                                    <td>2</td>
                                    <td>10.000</td>
                                    <td>20.000</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-3 border-top" id="modalFooterPreview">
                        <div>
                            <div class="fw-bold">{{ t('المجموع الكلي: 20.000 د.أ') }}</div>
                            <div class="text-muted small">{{ t('فقط عشرون ديناراً أردنياً لا غير') }}</div>
                        </div>
                        <div class="text-center p-2 border rounded bg-light" style="width: 80px; height: 80px;">
                            <i class="bi bi-qr-code fs-1 text-dark"></i>
                            <div style="font-size: 8px;">QR-TLV JoFotara</div>
                        </div>
                    </div>
                    <div class="mt-3 small text-muted border-top pt-2" id="modalNotesPreview"></div>
                </div>
            </div>
            <div class="modal-footer py-1">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ t('إغلاق') }}</button>
            </div>
        </div>
    </div>
</div>

<script>
function changeDocType(type) {
    window.location.href = "{{ route('erp.settings.print_options') }}?type=" + type;
}

function insertHeaderTag(tag) {
    const el = document.getElementById('headerHtml');
    el.value += ' ' + tag;
}

function insertTag(targetId, selectId) {
    const el = document.getElementById(targetId);
    const sel = document.getElementById(selectId);
    el.value += ' ' + sel.value;
}

function previewPrint() {
    const accent = document.getElementById('headerColor')?.value || '#1F2E4A';
    const headerHtml = (document.getElementById('headerHtml').value || @json($tenant->name ?? t('وثيق لإدارة الأعمال')))
        .replace(/\[COMPANY_NAME\]/g, @json($tenant->name ?? t('وثيق لإدارة الأعمال')))
        .replace(/\[TAX_NO\]/g, @json($tenant->tax_number ?? '—'))
        .replace(/\[COMMERCIAL_REG\]/g, @json($tenant->commercial_record ?? ''))
        .replace(/\[BRANCH_PHONE\]/g, @json($tenant->phone ?? ''));
    const notesHtml = document.getElementById('notesHtml').value || @json(t('البضاعة المباعة لا ترد ولا تستبدل بعد مرور 3 أيام من تاريخ الفاتورة.'));

    const hdr = document.getElementById('modalHeaderPreview');
    hdr.style.borderBottom = '2px solid ' + accent;
    hdr.textContent = '';
    const hdrHeading = document.createElement('h5');
    hdrHeading.className = 'fw-bold mb-1';
    hdrHeading.style.color = accent;
    hdrHeading.textContent = headerHtml;
    hdr.appendChild(hdrHeading);
    document.getElementById('modalNotesPreview').innerText = notesHtml;

    const cols = [];
    if (document.getElementById('c_row')?.checked) cols.push(['#', '1']);
    if (document.getElementById('c_ino')?.checked) cols.push([@json(t('الرقم')), 'ITM-001']);
    if (document.getElementById('c_name')?.checked) cols.push([@json(t('اسم الصنف')), @json(t('منتج تجريبي 1'))]);
    if (document.getElementById('c_unit')?.checked) cols.push([@json(t('الوحدة')), @json(t('قطعة'))]);
    if (document.getElementById('c_qty')?.checked) cols.push([@json(t('الكمية')), '2']);
    if (document.getElementById('c_prc')?.checked) cols.push([@json(t('السعر')), '10.000']);
    if (document.getElementById('c_dscval')?.checked) cols.push([@json(t('الخصم')), '0.000']);
    if (document.getElementById('c_totbt')?.checked) cols.push([@json(t('المجموع الصافي')), '20.000']);
    if (document.getElementById('c_tx')?.checked) cols.push([@json(t('الضريبة')), '3.200']);
    if (document.getElementById('c_tot')?.checked) cols.push([@json(t('المجموع')), '23.200']);

    const thead = document.getElementById('modalTableHead');
    thead.style.backgroundColor = accent;
    thead.style.color = '#ffffff';
    thead.innerHTML = '<tr>' + cols.map(c => '<th style="background:' + accent + ';color:#fff">' + c[0] + '</th>').join('') + '</tr>';
    const tbody = document.querySelector('#modalTablePreview tbody');
    if (tbody) tbody.innerHTML = '<tr>' + cols.map(c => '<td>' + c[1] + '</td>').join('') + '</tr>';

    const qrBox = document.querySelector('#modalFooterPreview .bi-qr-code')?.closest('div');
    if (qrBox) qrBox.style.display = document.getElementById('f_qrtlv')?.checked ? 'block' : 'none';

    const modal = new bootstrap.Modal(document.getElementById('previewModal'));
    modal.show();
}
</script>
@endsection