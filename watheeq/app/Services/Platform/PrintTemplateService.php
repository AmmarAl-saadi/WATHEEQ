<?php

namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for Watheeq ERP Print Options (خيارات الطباعة).
 * Loads saved per-document templates from `print_templates`, resolves merge tags,
 * and formats 3-decimal JOD amounts into Arabic / English words (Tafqeet).
 */
class PrintTemplateService
{
    /**
     * Resolve the active tenant ID strictly (explicit arg -> session active_tenant_id -> active user's tenant_id -> 1).
     */
    public static function resolveTenantId(?int $tenantId = null): int
    {
        if ($tenantId !== null && $tenantId > 0) {
            return $tenantId;
        }

        try {
            if (function_exists('app') && app()->bound('session')) {
                $sessionTenantId = (int) session('active_tenant_id', 0);
                if ($sessionTenantId > 0) {
                    return $sessionTenantId;
                }

                $activeUserId = (int) session('active_user_id', 0);
                if ($activeUserId > 0 && Schema::hasTable('users') && Schema::hasColumn('users', 'tenant_id')) {
                    $userTenantId = (int) (DB::table('users')->where('id', $activeUserId)->value('tenant_id') ?? 0);
                    if ($userTenantId > 0) {
                        return $userTenantId;
                    }
                }
            }
        } catch (\Throwable) {
            // Fallback for headless unit-test invocations without an HTTP session
        }

        return 1;
    }

    /**
     * Validate a #RRGGBB hex color strictly to prevent CSS/HTML injection (QA-007).
     */
    public static function sanitizeHexColor(?string $color, string $default = '#1F2E4A'): string
    {
        $clean = trim((string) $color);
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $clean) === 1 ? $clean : $default;
    }

    public static function defaults(string $docType, ?int $tenantId = null): object
    {
        return (object) [
            'tenant_id' => self::resolveTenantId($tenantId),
            'document_type' => $docType,
            'header_color' => '#555555',
            'header_html' => '[COMPANY_NAME]',
            'header_fields' => [
                'layout_style' => 'watheeq_classic',
                'header_mode' => 'logo_text',
                'letterhead_image_url' => '',
                'letterhead_max_height' => 140,
                'company_logo' => 1,
                'custom_logo_url' => '',
                'logo_placement' => 'end',
                'logo_height' => 62,
                'doc_title_override' => '',
                'show_our_info' => 1,
                'our_info_heading' => '',
                'company_name_override' => '',
                'company_description' => '',
                'company_address_override' => '',
                'company_phone_override' => '',
                'company_email_override' => '',
                'company_tax_override' => '',
                'company_cr_override' => '',
                'show_customer_info' => 1,
                'customer_info_heading' => '',
                'swap_info_boxes' => 0,
                'licensed_operator' => 1,
                'voucher_type' => 1,
                'voucher_no' => 1,
                'date' => 1,
                'due_date' => 1,
                'address' => 1,
                'phone' => 1,
                'mobile' => 1,
                'account_name' => 1,
                'customer_no' => 1,
                'licensed_operator_customers' => 1,
                'is_paid' => 1,
                'thermal_default' => 0,
            ],
            'content_fields' => [
                'row_number' => 0,
                'show_image' => 0,
                'item_no' => 0,
                'item_name' => 1,
                'item_description' => 1,
                'unit' => 0,
                'quantity' => 1,
                'price' => 1,
                'discount' => 0,
                'discount_pct' => 0,
                'total_before_tax' => 1,
                'tax' => 1,
                'vat_amount' => 0,
                'total' => 1,
                'total_quantities' => 1,
                'grand_total' => 1,
                'tax_details_inclusive' => 1,
                'label_row_no' => '',
                'label_image' => '',
                'label_item_name' => '',
                'label_price' => '',
                'label_qty' => '',
                'label_subtotal' => '',
            ],
            'footer_fields' => [
                'show_status_box' => 1,
                'show_summary_box' => 1,
                'swap_summary_status' => 0,
                'current_balance' => 1,
                'spell_out_amount' => 1,
                'qr_tlv' => 1,
                'notes' => 1,
                'user' => 1,
                'employee_signature' => 1,
                'receiver_name_signature' => 1,
                'signature_label' => '',
                'signature_border_color' => '#486FF0',
                'signature_position' => 'end',
                'signature_image_url' => '',
                'signature_use_logo' => 1,
                'show_terms' => 1,
                'terms_heading' => '',
                'payment_terms_heading' => '',
                'payment_terms_text' => '',
                'warranty_terms_heading' => '',
                'warranty_terms_text' => '',
                'show_page_stamp' => 1,
                'footer_custom_text' => '',
            ],
            'notes_html' => t('البضاعة المباعة لا ترد ولا تستبدل بعد 3 أيام من تاريخ الفاتورة. يشترط إحضار أصل الفاتورة.'),
            'send_sms' => 0,
            'sms_template' => t('عزيزي [CUSTOMER_NAME]، تم إصدار الفاتورة رقم [INVOICE_NO] بقيمة [TOTAL_AMOUNT] دينار.'),
            'send_email' => 0,
            'email_template' => t('مرحباً [CUSTOMER_NAME]، تجدون طياً تفاصيل الفاتورة رقم [INVOICE_NO] بمبلغ [TOTAL_AMOUNT] دينار.'),
            'apply_header_to_all' => 0,
            'apply_content_to_all' => 0,
            'apply_footer_to_all' => 0,
        ];
    }

    public static function forDocument(string $docType, ?int $tenantId = null): object
    {
        $tid = self::resolveTenantId($tenantId);
        if (!Schema::hasTable('print_templates')) {
            return self::defaults($docType, $tid);
        }

        $query = DB::table('print_templates')->where('document_type', $docType);
        if (Schema::hasColumn('print_templates', 'tenant_id')) {
            $query->where('tenant_id', $tid);
        }
        $row = $query->first();
        if (!$row) {
            return self::defaults($docType, $tid);
        }

        $row->tenant_id = $tid;
        $row->header_color = self::sanitizeHexColor($row->header_color ?? null);
        if (trim((string) ($row->header_html ?? '')) === 'شركة الوثيق لأنظمة المحاسبة - الترويسة المعتمدة') {
            $row->header_html = '[COMPANY_NAME]';
        }
        $row->header_fields = is_string($row->header_fields)
            ? (json_decode($row->header_fields, true) ?: [])
            : (array) ($row->header_fields ?? []);
        $row->content_fields = is_string($row->content_fields)
            ? (json_decode($row->content_fields, true) ?: [])
            : (array) ($row->content_fields ?? []);
        $row->footer_fields = is_string($row->footer_fields)
            ? (json_decode($row->footer_fields, true) ?: [])
            : (array) ($row->footer_fields ?? []);

        return $row;
    }

    /**
     * Persist per-tenant print template settings strictly scoped by tenant_id (QA-007).
     */
    public static function saveForTenant(int $tenantId, string $docType, array $input): void
    {
        if (!Schema::hasTable('print_templates')) {
            return;
        }

        $hasTenantCol = Schema::hasColumn('print_templates', 'tenant_id');
        $data = [
            'document_type' => $docType,
            'document_name_ar' => $docType,
            'header_html' => $input['header_html'] ?? null,
            'header_color' => self::sanitizeHexColor($input['header_color'] ?? null),
            'header_fields' => json_encode($input['header_fields'] ?? []),
            'content_fields' => json_encode($input['content_fields'] ?? []),
            'footer_fields' => json_encode($input['footer_fields'] ?? []),
            'notes_html' => $input['notes_html'] ?? null,
            'send_sms' => !empty($input['send_sms']) ? 1 : 0,
            'sms_template' => $input['sms_template'] ?? null,
            'send_email' => !empty($input['send_email']) ? 1 : 0,
            'email_template' => $input['email_template'] ?? null,
            'apply_header_to_all' => !empty($input['apply_header_to_all']) ? 1 : 0,
            'apply_content_to_all' => !empty($input['apply_content_to_all']) ? 1 : 0,
            'apply_footer_to_all' => !empty($input['apply_footer_to_all']) ? 1 : 0,
            'updated_at' => now(),
        ];

        if ($hasTenantCol) {
            $data['tenant_id'] = $tenantId;
        }

        $scope = DB::table('print_templates')->where('document_type', $docType);
        if ($hasTenantCol) {
            $scope->where('tenant_id', $tenantId);
        }

        if ($scope->exists()) {
            $updateQuery = DB::table('print_templates')->where('document_type', $docType);
            if ($hasTenantCol) {
                $updateQuery->where('tenant_id', $tenantId);
            }
            $updateQuery->update($data);
        } else {
            $data['created_at'] = now();
            DB::table('print_templates')->insert($data);
        }

        if (!empty($input['apply_header_to_all'])) {
            $q = DB::table('print_templates');
            if ($hasTenantCol) {
                $q->where('tenant_id', $tenantId);
            }
            $q->update(['header_fields' => $data['header_fields'], 'updated_at' => now()]);
        }
        if (!empty($input['apply_content_to_all'])) {
            $q = DB::table('print_templates');
            if ($hasTenantCol) {
                $q->where('tenant_id', $tenantId);
            }
            $q->update(['content_fields' => $data['content_fields'], 'updated_at' => now()]);
        }
        if (!empty($input['apply_footer_to_all'])) {
            $q = DB::table('print_templates');
            if ($hasTenantCol) {
                $q->where('tenant_id', $tenantId);
            }
            $q->update(['footer_fields' => $data['footer_fields'], 'updated_at' => now()]);
        }
    }

    public static function resolveInvoiceDocType(?string $invoiceType): string
    {
        return match ($invoiceType) {
            'purchase' => 'purchase_invoice',
            'return_sale', 'sales_return', 'sale_return' => 'sales_return',
            'return_purchase', 'purchase_return' => 'purchase_return',
            default => 'sales_invoice',
        };
    }

    public static function renderTags(?string $text, ?object $tenant): string
    {
        if (!$text) {
            return '';
        }
        $companyName = (app()->getLocale() === 'en' && !empty($tenant->name_en))
            ? (string) $tenant->name_en
            : (string) ($tenant->name ?? t('وثيق لإدارة الأعمال'));
        $map = [
            '[COMPANY_NAME]' => $companyName,
            '[TAX_NO]' => (string) ($tenant->tax_number ?? ''),
            '[COMMERCIAL_REG]' => (string) ($tenant->commercial_record ?? ''),
            '[BRANCH_PHONE]' => (string) ($tenant->phone ?? ''),
            '[COMPANY_ADDRESS]' => (string) ($tenant->address ?? ''),
        ];
        return str_replace(array_keys($map), array_values($map), $text);
    }

    public static function amountInWords(float $amount, string $currency = 'JOD', string $locale = 'ar'): string
    {
        if ($locale !== 'en') {
            return self::numberToArabic($amount, $currency);
        }

        $isNeg = $amount < -0.0005;
        $abs = abs(round($amount, 3));
        $whole = (int) floor($abs);
        $fils = (int) round(($abs - $whole) * 1000);
        if ($fils >= 1000) {
            $whole += 1;
            $fils = 0;
        }

        $words = self::numberToEnglish($whole);
        $unit = match (strtoupper($currency)) {
            'JOD' => 'Jordanian Dinars',
            'USD' => 'US Dollars',
            'EUR' => 'Euros',
            'SAR' => 'Saudi Riyals',
            'AED' => 'UAE Dirhams',
            default => $currency,
        };
        $sub = $fils > 0 ? " and {$fils}/1000 Fils" : '';
        $prefix = $isNeg ? 'Minus ' : '';
        return $prefix . ucfirst($words) . " {$unit}{$sub} only.";
    }

    /**
     * Pure-PHP Arabic Tafqeet supporting 0 to 999,999,999 + 3-decimal fils (QA-083).
     * Never depends on PHP ext-intl and never falls back to bare digits.
     */
    public static function numberToArabic(float|int $amount, string $currency = 'JOD'): string
    {
        $isNeg = (float) $amount < -0.0005;
        $abs = abs(round((float) $amount, 3));
        $whole = (int) floor($abs);
        $fils = (int) round(($abs - $whole) * 1000);
        if ($fils >= 1000) {
            $whole += 1;
            $fils = 0;
        }

        $cur = strtoupper(trim($currency));
        $currencyMap = [
            'JOD' => ['main' => 'دينار أردني', 'sub' => 'فلس'],
            'KWD' => ['main' => 'دينار كويتي', 'sub' => 'فلس'],
            'BHD' => ['main' => 'دينار بحريني', 'sub' => 'فلس'],
            'OMR' => ['main' => 'ريال عماني', 'sub' => 'بيسة'],
            'IQD' => ['main' => 'دينار عراقي', 'sub' => 'فلس'],
            'USD' => ['main' => 'دولار أمريكي', 'sub' => 'سنت'],
            'EUR' => ['main' => 'يورو', 'sub' => 'سنت'],
            'SAR' => ['main' => 'ريال سعودي', 'sub' => 'هللة'],
            'AED' => ['main' => 'درهم إماراتي', 'sub' => 'فلس'],
            'EGP' => ['main' => 'جنيه مصري', 'sub' => 'قرش'],
        ];
        $mainUnit = $currencyMap[$cur]['main'] ?? $currency;
        $subUnit = $currencyMap[$cur]['sub'] ?? 'فلس';

        $prefix = $isNeg ? 'سالب ' : '';

        if ($whole === 0 && $fils > 0) {
            return 'فقط ' . $prefix . self::spellArabicInt($fils) . " {$subUnit} لا غير.";
        }

        $wholeWords = self::spellArabicInt($whole);
        $subPart = $fils > 0 ? (' و ' . self::spellArabicInt($fils) . " {$subUnit}") : '';

        return 'فقط ' . $prefix . "{$wholeWords} {$mainUnit}{$subPart} لا غير.";
    }

    /**
     * Pure-PHP Arabic cardinal integer speller (0 to 999,999,999,999).
     */
    private static function spellArabicInt(int $n): string
    {
        if ($n < 0) {
            return 'سالب ' . self::spellArabicInt(abs($n));
        }
        if ($n === 0) {
            return 'صفر';
        }

        $parts = [];

        if ($n >= 1000000000) {
            $billions = intdiv($n, 1000000000);
            $n %= 1000000000;
            $parts[] = self::spellArabicScale($billions, 'مليار', 'ملياران', 'مليارات', 'مليار');
        }

        if ($n >= 1000000) {
            $millions = intdiv($n, 1000000);
            $n %= 1000000;
            $parts[] = self::spellArabicScale($millions, 'مليون', 'مليونان', 'ملايين', 'مليون');
        }

        if ($n >= 1000) {
            $thousands = intdiv($n, 1000);
            $n %= 1000;
            $parts[] = self::spellArabicScale($thousands, 'ألف', 'ألفان', 'آلاف', 'ألف');
        }

        if ($n > 0) {
            $parts[] = self::spellArabicBelowThousand($n);
        }

        return implode(' و', $parts);
    }

    private static function spellArabicScale(int $count, string $singular, string $dual, string $plural, string $accusative): string
    {
        if ($count === 1) {
            return $singular;
        }
        if ($count === 2) {
            return $dual;
        }
        if ($count >= 3 && $count <= 10) {
            return self::spellArabicBelowThousand($count) . ' ' . $plural;
        }

        return self::spellArabicBelowThousand($count) . ' ' . $accusative;
    }

    private static function spellArabicBelowThousand(int $num): string
    {
        $ones = [
            0 => '',
            1 => 'واحد',
            2 => 'اثنان',
            3 => 'ثلاثة',
            4 => 'أربعة',
            5 => 'خمسة',
            6 => 'ستة',
            7 => 'سبعة',
            8 => 'ثمانية',
            9 => 'تسعة',
            10 => 'عشرة',
            11 => 'أحد عشر',
            12 => 'اثنا عشر',
            13 => 'ثلاثة عشر',
            14 => 'أربعة عشر',
            15 => 'خمسة عشر',
            16 => 'ستة عشر',
            17 => 'سبعة عشر',
            18 => 'ثمانية عشر',
            19 => 'تسعة عشر',
        ];
        $tens = [
            2 => 'عشرون',
            3 => 'ثلاثون',
            4 => 'أربعون',
            5 => 'خمسون',
            6 => 'ستون',
            7 => 'سبعون',
            8 => 'ثمانون',
            9 => 'تسعون',
        ];
        $hundreds = [
            1 => 'مائة',
            2 => 'مائتان',
            3 => 'ثلاثمائة',
            4 => 'أربعمائة',
            5 => 'خمسمائة',
            6 => 'ستمائة',
            7 => 'سبعمائة',
            8 => 'ثمانمائة',
            9 => 'تسعمائة',
        ];

        $segments = [];
        if ($num >= 100) {
            $segments[] = $hundreds[intdiv($num, 100)];
            $num %= 100;
        }

        if ($num >= 20) {
            $u = $num % 10;
            $t = intdiv($num, 10);
            if ($u > 0) {
                $segments[] = $ones[$u] . ' و' . $tens[$t];
            } else {
                $segments[] = $tens[$t];
            }
        } elseif ($num > 0) {
            $segments[] = $ones[$num];
        }

        return implode(' و', $segments);
    }

    private static function numberToEnglish(int $n): string
    {
        if ($n === 0) {
            return 'zero';
        }
        $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine',
            'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

        $chunk = function (int $num) use ($ones, $tens): string {
            $parts = [];
            if ($num >= 100) {
                $parts[] = $ones[intdiv($num, 100)] . ' hundred';
                $num %= 100;
            }
            if ($num >= 20) {
                $parts[] = $tens[intdiv($num, 10)] . ($num % 10 ? '-' . $ones[$num % 10] : '');
            } elseif ($num > 0) {
                $parts[] = $ones[$num];
            }
            return implode(' ', $parts);
        };

        $scales = ['', 'thousand', 'million', 'billion'];
        $out = [];
        $scaleIdx = 0;
        while ($n > 0) {
            $rem = $n % 1000;
            if ($rem > 0) {
                $label = $chunk($rem) . ($scales[$scaleIdx] ? ' ' . $scales[$scaleIdx] : '');
                array_unshift($out, $label);
            }
            $n = intdiv($n, 1000);
            $scaleIdx++;
        }
        return implode(' ', $out);
    }
}
