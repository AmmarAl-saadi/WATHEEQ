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
    public static function defaults(string $docType): object
    {
        return (object) [
            'document_type' => $docType,
            'header_color' => '#1F2E4A',
            'header_html' => '[COMPANY_NAME]',
            'header_fields' => [
                'company_logo' => 1,
                'licensed_operator' => 1,
                'voucher_type' => 1,
                'voucher_no' => 1,
                'date' => 1,
                'address' => 1,
                'phone' => 1,
                'mobile' => 1,
                'account_name' => 1,
                'is_paid' => 1,
            ],
            'content_fields' => [
                'row_number' => 1,
                'item_no' => 1,
                'item_name' => 1,
                'unit' => 1,
                'quantity' => 1,
                'price' => 1,
                'discount' => 1,
                'total_before_tax' => 1,
                'tax' => 1,
                'total' => 1,
                'total_quantities' => 1,
                'grand_total' => 1,
                'tax_details_inclusive' => 1,
            ],
            'footer_fields' => [
                'current_balance' => 1,
                'spell_out_amount' => 1,
                'qr_tlv' => 1,
                'notes' => 1,
                'user' => 1,
                'employee_signature' => 1,
                'receiver_name_signature' => 1,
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

    public static function forDocument(string $docType): object
    {
        if (!Schema::hasTable('print_templates')) {
            return self::defaults($docType);
        }

        $row = DB::table('print_templates')->where('document_type', $docType)->first();
        if (!$row) {
            return self::defaults($docType);
        }

        $row->header_color = $row->header_color ?: '#1F2E4A';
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

    public static function resolveInvoiceDocType(?string $invoiceType): string
    {
        return match ($invoiceType) {
            'purchase' => 'purchase_invoice',
            'return_sale', 'sales_return' => 'sales_return',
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
        $abs = abs(round($amount, 3));
        $whole = (int) floor($abs);
        $fils = (int) round(($abs - $whole) * 1000);
        if ($fils >= 1000) {
            $whole += 1;
            $fils = 0;
        }

        if ($locale === 'en') {
            $words = self::numberToEnglish($whole);
            $unit = $currency === 'JOD' ? 'Jordanian Dinars' : $currency;
            $sub = $fils > 0 ? " and {$fils}/1000 Fils" : '';
            return ucfirst($words) . " {$unit}{$sub} only.";
        }

        $unitAr = $currency === 'JOD' ? 'ديناراً أردنياً' : $currency;
        $subAr = $fils > 0 ? " و {$fils} فلساً" : '';
        return 'فقط ' . self::numberToArabic($whole) . " {$unitAr}{$subAr} لا غير.";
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

    private static function numberToArabic(int $n): string
    {
        if ($n === 0) {
            return 'صفر';
        }
        if (class_exists(\NumberFormatter::class)) {
            $fmt = new \NumberFormatter('ar', \NumberFormatter::SPELLOUT);
            $spelled = $fmt->format($n);
            if (is_string($spelled) && $spelled !== '') {
                return $spelled;
            }
        }
        return number_format($n, 0);
    }
}
