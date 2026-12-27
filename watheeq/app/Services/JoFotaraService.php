<?php

namespace App\Services;

use App\Services\Security\TotpService;
use App\Support\ErrorSanitizer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class JoFotaraService
{
    public const DEFAULT_ENDPOINT = 'https://backend.jofotara.gov.jo/core/invoices/';

    /**
     * Validate that a JoFotara endpoint URL uses HTTPS and targets an official
     * ISTD JoFotara host (*.jofotara.gov.jo) or an explicitly configured env allowlist.
     */
    public static function isAllowedEndpoint(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return false;
        }
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        if (! empty($parts['user']) || ! empty($parts['pass'])) {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            return false;
        }

        if ($host === 'jofotara.gov.jo' || str_ends_with($host, '.jofotara.gov.jo')) {
            return true;
        }

        $extraHosts = (string) env('JOFOTARA_ALLOWED_HOSTS', '');
        if ($extraHosts !== '') {
            foreach (array_filter(array_map('trim', explode(',', strtolower($extraHosts)))) as $allowed) {
                if ($allowed === $host) {
                    return true;
                }
                if (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1)) && strlen($host) > strlen($allowed) - 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Encrypt JoFotara API secret for storage at rest (idempotent if already encrypted).
     */
    public static function encryptSecret(?string $plain): ?string
    {
        $val = trim((string) $plain);
        if ($val === '') {
            return null;
        }

        try {
            Crypt::decryptString($val);

            return $val;
        } catch (\Throwable) {
            return Crypt::encryptString($val);
        }
    }

    /**
     * Decrypt stored JoFotara API secret with graceful plaintext fallback for legacy rows.
     */
    public static function decryptSecret(?string $stored): string
    {
        $val = trim((string) $stored);
        if ($val === '') {
            return '';
        }

        try {
            return Crypt::decryptString($val);
        } catch (\Throwable) {
            return $val;
        }
    }

    /**
     * Normalize a live EINV_QR raw Base64 TLV string (or existing data URI) into a renderable SVG data URI.
     */
    public function normalizeQrDataUri(string $qrPayload): string
    {
        $trimmed = trim($qrPayload);
        if ($trimmed === '') {
            return '';
        }
        if (str_starts_with($trimmed, 'data:image/')) {
            return $trimmed;
        }

        $svg = TotpService::renderQrSvg($trimmed, 200);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Build standard Base64 TLV payload with 3-decimal JOD precision for JoFotara/ISTD QR codes.
     */
    public function buildTlvBase64($tenant, $invoice, string $uuid): string
    {
        $sellerName = (string) ($tenant->name ?? 'وثيق لإدارة الأعمال');
        $sellerTaxNo = (string) ($tenant->tax_number ?? '1004829103');
        $dateIso = date('Y-m-d\TH:i:s', strtotime((string) ($invoice->created_at ?? now())));
        $total = number_format((float) ($invoice->grand_total ?? 0), 3, '.', '');
        $tax = number_format((float) ($invoice->tax_total ?? 0), 3, '.', '');

        $fields = [
            1 => $sellerName,
            2 => $sellerTaxNo,
            3 => $dateIso,
            4 => $total,
            5 => $tax,
            6 => $uuid,
        ];

        $tlv = '';
        foreach ($fields as $tag => $value) {
            $bytes = substr((string) $value, 0, 255);
            $tlv .= chr($tag) . chr(strlen($bytes)) . $bytes;
        }

        return base64_encode($tlv);
    }
    /**
     * Submit an invoice to the Jordanian National E-Invoicing System (JoFotara / ISTD)
     *
     * @param int $invoiceId
     * @param int|null $tenantId Optional tenant constraint for strict domain-level multi-tenancy
     * @return array [success => bool, status => string, message => string, uuid => string, qr => string]
     */
    public function submitInvoice(int $invoiceId, ?int $tenantId = null): array
    {
        $query = DB::table('invoices')->where('id', $invoiceId);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }
        $invoice = $query->first();

        if (!$invoice) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => t('الفاتورة غير موجودة أو لا تنتمي لهذه المنشأة')
            ];
        }

        $tenant = DB::table('tenants')->where('id', $invoice->tenant_id)->first();
        if (!$tenant) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => t('بيانات المنشأة الضريبية غير متوفرة')
            ];
        }

        $items = DB::table('invoice_items')->where('invoice_id', $invoiceId)->get();

        // Generate or retain existing UUID
        $uuid = $invoice->jofotara_uuid ?? (string) Str::uuid();

        // Build Jordanian compliant UBL 2.1 XML
        $xmlContent = $this->buildUbl21Xml($invoice, $tenant, $items, $uuid);
        $base64Xml = base64_encode($xmlContent);

        $clientId = trim((string) ($tenant->jofotara_client_id ?? ''));
        $secretKey = self::decryptSecret($tenant->jofotara_secret_key ?? null);
        $env = $tenant->jofotara_environment ?? 'sandbox';

        // Check if actual credentials are provided
        if ($clientId !== '' && $secretKey !== '') {
            try {
                $endpoint = $this->resolveEndpoint($tenant);

                $response = Http::withHeaders([
                    'Client-Id' => $clientId,
                    'Secret-Key' => $secretKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->withoutRedirecting()->timeout(10)->post($endpoint, [
                    'invoice' => $base64Xml
                ]);

                if ($response->successful()) {
                    $resData = $response->json();
                    $einvStatus = $resData['EINV_STATUS'] ?? 'SUBMITTED';
                    $einvUuid = $resData['EINV_INV_UUID'] ?? $uuid;
                    $rawQr = trim((string) ($resData['EINV_QR'] ?? ''));
                    $qrCode = $rawQr !== ''
                        ? $this->normalizeQrDataUri($rawQr)
                        : $this->generateQrDataUri($tenant, $invoice, $einvUuid);

                    DB::table('invoices')->where('id', $invoiceId)->update([
                        'jofotara_uuid' => $einvUuid,
                        'jofotara_status' => $einvStatus,
                        'jofotara_qr' => $qrCode,
                        'jofotara_message' => $resData['EINV_MESSAGE'] ?? t('تم إرسال الفاتورة واعتمادها بنجاح لدى دائرة ضريبة الدخل والمبيعات الأردنية'),
                        'jofotara_submitted_at' => now(),
                        'updated_at' => now()
                    ]);

                    return [
                        'success' => true,
                        'status' => $einvStatus,
                        'message' => t('تم اعتماد الفاتورة رسمياً في نظام الفوترة الوطني الأردني (JoFotara)'),
                        'uuid' => $einvUuid,
                        'qr' => $qrCode,
                        'mode' => 'live_istd'
                    ];
                } else {
                    $resJson = $response->json();
                    $safeDetail = is_array($resJson) && ! empty($resJson['EINV_MESSAGE'])
                        ? mb_substr(strip_tags((string) $resJson['EINV_MESSAGE']), 0, 200)
                        : ('HTTP ' . $response->status());
                    $errorMessage = t('فشل الربط مع خادم الفوترة الوطني: :error', ['error' => $safeDetail]);
                    DB::table('invoices')->where('id', $invoiceId)->update([
                        'jofotara_status' => 'REJECTED',
                        'jofotara_message' => $errorMessage,
                        'updated_at' => now()
                    ]);

                    return [
                        'success' => false,
                        'status' => 'REJECTED',
                        'message' => $errorMessage,
                        'mode' => 'live_istd'
                    ];
                }
            } catch (\Throwable $e) {
                // If live credentials are provided and network fails, DO NOT report simulation success
                $connError = t('تعذر الاتصال ببوابة الفوترة الوطنية (انقطاع الاتصال أو خادم الضريبة لا يستجيب): :error', [
                    'error' => ErrorSanitizer::message($e, 'jofotara.submit'),
                ]);
                DB::table('invoices')->where('id', $invoiceId)->update([
                    'jofotara_status' => 'CONNECTION_FAILED',
                    'jofotara_message' => $connError,
                    'updated_at' => now()
                ]);

                return [
                    'success' => false,
                    'status' => 'CONNECTION_FAILED',
                    'message' => $connError,
                    'mode' => 'live_istd'
                ];
            }
        }

        // SIMULATION / SANDBOX PREVIEW MODE (Only when no credentials configured)
        $simulatedQr = $this->generateQrDataUri($tenant, $invoice, $uuid);

        DB::table('invoices')->where('id', $invoiceId)->update([
            'jofotara_uuid' => $uuid,
            'jofotara_status' => 'SIMULATED',
            'jofotara_qr' => $simulatedQr,
            'jofotara_message' => t('تم الاعتماد التجريبي للفاتورة بنجاح وفق معايير UBL 2.1 (وضع المحاكاة الضريبية التجريبي - لم يتم الإرسال المباشر لعدم ضبط مفاتيح الربط)'),
            'jofotara_submitted_at' => now(),
            'updated_at' => now()
        ]);

        return [
            'success' => true,
            'status' => 'SIMULATED',
            'message' => t('تم إصدار الفاتورة واعتمادها في وضع المحاكاة التجريبي (JoFotara Sandbox Preview)'),
            'uuid' => $uuid,
            'qr' => $simulatedQr,
            'mode' => 'sandbox_simulation'
        ];
    }

    /**
     * Resolve the active JoFotara API endpoint (official ISTD default or tenant-configured override).
     */
    public function resolveEndpoint(object $tenant): string
    {
        $custom = trim((string) ($tenant->jofotara_endpoint ?? ''));
        if ($custom !== '' && self::isAllowedEndpoint($custom)) {
            return $custom;
        }

        return self::DEFAULT_ENDPOINT;
    }

    /**
     * Safe non-submitting connectivity & credential probe against JoFotara ISTD API.
     *
     * @return array{success:bool,status:string,message:string,endpoint:string}
     */
    public function testConnection(object $tenant): array
    {
        $endpoint = $this->resolveEndpoint($tenant);
        $clientId = trim((string) ($tenant->jofotara_client_id ?? ''));
        $secretKey = self::decryptSecret($tenant->jofotara_secret_key ?? null);

        if ($clientId === '' || $secretKey === '') {
            return [
                'success' => false,
                'status' => 'MISSING_CREDENTIALS',
                'endpoint' => $endpoint,
                'message' => t('يرجى إدخال معرف العميل (Client ID) والمفتاح السري (Secret Key) أولاً ثم حفظ الإعدادات.'),
            ];
        }

        try {
            $response = Http::withHeaders([
                'Client-Id' => $clientId,
                'Secret-Key' => $secretKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])->withoutRedirecting()->timeout(8)->post($endpoint, ['invoice' => '']);

            $code = $response->status();
            if ($code === 401 || $code === 403) {
                return [
                    'success' => false,
                    'status' => 'AUTH_FAILED',
                    'endpoint' => $endpoint,
                    'message' => t('الخادم متصل، لكن معرف العميل أو المفتاح السري غير معتمد (HTTP :code).', ['code' => $code]),
                ];
            }

            if ($code >= 200 && $code < 500) {
                return [
                    'success' => true,
                    'status' => 'CONNECTED',
                    'endpoint' => $endpoint,
                    'message' => t('تم الاتصال بنجاح ببوابة الفوترة الوطنية الأردنية (HTTP :code) — مفاتيح الربط والخادم جاهزان للاعتماد المباشر.', ['code' => $code]),
                ];
            }

            return [
                'success' => false,
                'status' => 'SERVER_ERROR',
                'endpoint' => $endpoint,
                'message' => t('خادم الفوترة الوطنية أعاد خطأ مؤقتاً (HTTP :code).', ['code' => $code]),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => 'UNREACHABLE',
                'endpoint' => $endpoint,
                'message' => t('تعذر الوصول إلى خادم JoFotara: :error', [
                    'error' => ErrorSanitizer::message($e, 'jofotara.test_connection'),
                ]),
            ];
        }
    }

    /**
     * §04-04 / W-24 — read the upstream state of a submission before anything is
     * resent. A timeout does not prove the invoice was not accepted, so the only
     * safe recovery is to ask JoFotara what it holds for our UUID.
     *
     * @return array{success:bool,outcome:string,status?:string,uuid?:string,qr?:string,message:string}
     */
    public function fetchSubmissionStatus(int $invoiceId, ?int $tenantId = null): array
    {
        $query = DB::table('invoices')->where('id', $invoiceId);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }
        $invoice = $query->first();

        if (!$invoice) {
            return ['success' => false, 'outcome' => 'not_found', 'message' => t('الفاتورة غير موجودة أو لا تنتمي لهذه المنشأة')];
        }

        $tenant = DB::table('tenants')->where('id', $invoice->tenant_id)->first();
        $clientId = trim((string) ($tenant->jofotara_client_id ?? ''));
        $secretKey = self::decryptSecret($tenant->jofotara_secret_key ?? null);

        if ($clientId === '' || $secretKey === '') {
            // Nothing was ever transmitted in simulation mode: report the state
            // the invoice holds so the screen never invents an ISTD answer.
            return [
                'success' => true,
                'outcome' => 'simulated',
                'status' => $invoice->jofotara_status,
                'uuid' => $invoice->jofotara_uuid,
                'message' => t('لا توجد مفاتيح ربط حقيقية؛ الفاتورة في وضع المحاكاة ولا يوجد إرسال حكومي للمطابقة.'),
            ];
        }

        if (empty($invoice->jofotara_uuid)) {
            return ['success' => false, 'outcome' => 'unknown', 'message' => t('لا يوجد معرف ضريبي (UUID) لهذه الفاتورة، ولا يمكن الاستعلام عن حالتها.')]; 
        }

        $env = $tenant->jofotara_environment ?? 'sandbox';
        $base = ($env === 'production')
            ? 'https://portal.jofotara.gov.jo/api/v1/invoices'
            : 'https://sandbox.jofotara.gov.jo/api/v1/invoices';

        try {
            $response = Http::withHeaders([
                'Client-Id' => $clientId,
                'Secret-Key' => $secretKey,
                'Accept' => 'application/json',
            ])->withoutRedirecting()->timeout(10)->get($base . '/' . rawurlencode((string) $invoice->jofotara_uuid));

            if ($response->successful()) {
                $data = $response->json();
                $status = $data['EINV_STATUS'] ?? 'SUBMITTED';
                $uuid = $data['EINV_INV_UUID'] ?? $invoice->jofotara_uuid;
                $rawQr = trim((string) ($data['EINV_QR'] ?? ''));
                $qr = $rawQr !== ''
                    ? $this->normalizeQrDataUri($rawQr)
                    : $invoice->jofotara_qr;

                DB::table('invoices')->where('id', $invoiceId)->update([
                    'jofotara_uuid' => $uuid,
                    'jofotara_status' => $status,
                    'jofotara_qr' => $qr,
                    'jofotara_submitted_at' => $invoice->jofotara_submitted_at ?? now(),
                    'updated_at' => now(),
                ]);

                return [
                    'success' => true,
                    'outcome' => 'accepted',
                    'status' => $status,
                    'uuid' => $uuid,
                    'qr' => $qr,
                    'message' => t('الفاتورة موجودة ومعتمدة لدى نظام الفوترة الوطني (JoFotara).'),
                ];
            }

            if ($response->status() === 404) {
                // Confirmed absent upstream: resending cannot duplicate a filing.
                return [
                    'success' => true,
                    'outcome' => 'not_found',
                    'message' => t('لا يوجد سجل للفاتورة لدى بوابة الفوترة، ويمكن إعادة إرسالها بأمان.'),
                ];
            }

            return [
                'success' => false,
                'outcome' => 'unknown',
                'message' => t('تعذر تأكيد حالة الفاتورة لدى البوابة (رمز :code). لا تجري إعادة الإرسال قبل المطابقة.', ['code' => $response->status()]),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'outcome' => 'unknown',
                'message' => t('تعذر الوصول إلى بوابة الفوترة لمطابقة الفاتورة: :error', [
                    'error' => ErrorSanitizer::message($e, 'jofotara.reconcile'),
                ]),
            ];
        }
    }

    /**
     * Build UBL 2.1 XML schema matching Jordanian ISTD JoFotara specifications
     */
    public function buildUbl21Xml($invoice, $tenant, $items, string $uuid): string
    {
        $issueDate = date('Y-m-d', strtotime($invoice->date));
        $issueTime = date('H:i:s', strtotime($invoice->created_at ?? now()));
        $typeCode = ($invoice->type === 'sale_return') ? '381' : '388'; // 388: Commercial Invoice, 381: Credit Note
        $paymentCode = ($invoice->payment_method === 'cash') ? '10' : (($invoice->payment_method === 'credit') ? '30' : '42');

        $currency = $tenant->currency ?? 'JOD';
        $sellerTaxNo = htmlspecialchars($tenant->tax_number ?? '1004829103');
        $sellerName = htmlspecialchars($tenant->name ?? 'وثيق لإدارة الأعمال');
        $sellerAddress = htmlspecialchars($tenant->address ?? 'عمان - المملكة الأردنية الهاشمية');

        $buyerName = htmlspecialchars($invoice->contact_name ?? 'عميل نقدي');

        $subtotal = number_format((float)$invoice->subtotal, 3, '.', '');
        $taxTotal = number_format((float)$invoice->tax_total, 3, '.', '');
        $grandTotal = number_format((float)$invoice->grand_total, 3, '.', '');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"' . "\n";
        $xml .= '         xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"' . "\n";
        $xml .= '         xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">' . "\n";
        $xml .= '    <cbc:UBLVersionID>2.1</cbc:UBLVersionID>' . "\n";
        $xml .= '    <cbc:CustomizationID>urn:cen.eu:en16931:2017#compliant#urn:jo:istd:ubl:v1.5</cbc:CustomizationID>' . "\n";
        $xml .= '    <cbc:ProfileID>reporting:1.0</cbc:ProfileID>' . "\n";
        $xml .= '    <cbc:ID>' . htmlspecialchars($invoice->invoice_no) . '</cbc:ID>' . "\n";
        $xml .= '    <cbc:UUID>' . $uuid . '</cbc:UUID>' . "\n";
        $xml .= '    <cbc:IssueDate>' . $issueDate . '</cbc:IssueDate>' . "\n";
        $xml .= '    <cbc:IssueTime>' . $issueTime . '</cbc:IssueTime>' . "\n";
        $xml .= '    <cbc:InvoiceTypeCode>' . $typeCode . '</cbc:InvoiceTypeCode>' . "\n";
        $xml .= '    <cbc:DocumentCurrencyCode>' . $currency . '</cbc:DocumentCurrencyCode>' . "\n";

        // Accounting Supplier (البائع / المكلف)
        $xml .= '    <cac:AccountingSupplierParty>' . "\n";
        $xml .= '        <cac:Party>' . "\n";
        $xml .= '            <cac:PartyIdentification>' . "\n";
        $xml .= '                <cbc:ID schemeID="JO:TIN">' . $sellerTaxNo . '</cbc:ID>' . "\n";
        $xml .= '            </cac:PartyIdentification>' . "\n";
        $xml .= '            <cac:PartyName>' . "\n";
        $xml .= '                <cbc:Name>' . $sellerName . '</cbc:Name>' . "\n";
        $xml .= '            </cac:PartyName>' . "\n";
        $xml .= '            <cac:PostalAddress>' . "\n";
        $xml .= '                <cbc:StreetName>' . $sellerAddress . '</cbc:StreetName>' . "\n";
        $xml .= '                <cac:Country>' . "\n";
        $xml .= '                    <cbc:IdentificationCode>JO</cbc:IdentificationCode>' . "\n";
        $xml .= '                </cac:Country>' . "\n";
        $xml .= '            </cac:PostalAddress>' . "\n";
        $xml .= '            <cac:PartyTaxScheme>' . "\n";
        $xml .= '                <cbc:CompanyID>' . $sellerTaxNo . '</cbc:CompanyID>' . "\n";
        $xml .= '                <cac:TaxScheme>' . "\n";
        $xml .= '                    <cbc:ID>VAT</cbc:ID>' . "\n";
        $xml .= '                </cac:TaxScheme>' . "\n";
        $xml .= '            </cac:PartyTaxScheme>' . "\n";
        $xml .= '        </cac:Party>' . "\n";
        $xml .= '    </cac:AccountingSupplierParty>' . "\n";

        // Accounting Customer (المشتري / العميل)
        $xml .= '    <cac:AccountingCustomerParty>' . "\n";
        $xml .= '        <cac:Party>' . "\n";
        $xml .= '            <cac:PartyName>' . "\n";
        $xml .= '                <cbc:Name>' . $buyerName . '</cbc:Name>' . "\n";
        $xml .= '            </cac:PartyName>' . "\n";
        $xml .= '        </cac:Party>' . "\n";
        $xml .= '    </cac:AccountingCustomerParty>' . "\n";

        // Payment Means (طريقة الدفع)
        $xml .= '    <cac:PaymentMeans>' . "\n";
        $xml .= '        <cbc:PaymentMeansCode>' . $paymentCode . '</cbc:PaymentMeansCode>' . "\n";
        $xml .= '    </cac:PaymentMeans>' . "\n";

        // Tax Total (إجمالي الضرائب والوعاء الضريبي)
        // Tax Total – one TaxSubtotal per (category, rate) using the rate STORED on each line (FIX-07)
        $groups = [];
        foreach ($items as $it) {
            $rate = isset($it->tax_rate) && $it->tax_rate !== null ? (float) $it->tax_rate : (float) ($tenant->tax_rate ?? 16);
            $key = number_format($rate, 2, '.', '');
            $lineTax = (float) ($it->tax ?? 0);
            $lineNet = (float) ($it->total ?? 0) - $lineTax;
            $groups[$key] ??= ['rate' => $rate, 'taxable' => 0.0, 'tax' => 0.0];
            $groups[$key]['taxable'] += $lineNet;
            $groups[$key]['tax'] += $lineTax;
        }
        $xml .= '    <cac:TaxTotal>' . "\n";
        $xml .= '        <cbc:TaxAmount currencyID="' . $currency . '">' . $taxTotal . '</cbc:TaxAmount>' . "\n";
        foreach ($groups as $g) {
            $cat = $g['rate'] > 0 ? 'S' : 'Z'; // standard / zero-rated
            $xml .= '        <cac:TaxSubtotal>' . "\n";
            $xml .= '            <cbc:TaxableAmount currencyID="' . $currency . '">' . number_format($g['taxable'], 3, '.', '') . '</cbc:TaxableAmount>' . "\n";
            $xml .= '            <cbc:TaxAmount currencyID="' . $currency . '">' . number_format($g['tax'], 3, '.', '') . '</cbc:TaxAmount>' . "\n";
            $xml .= '            <cac:TaxCategory>' . "\n";
            $xml .= '                <cbc:ID>' . $cat . '</cbc:ID>' . "\n";
            $xml .= '                <cbc:Percent>' . number_format($g['rate'], 2, '.', '') . '</cbc:Percent>' . "\n";
            $xml .= '                <cac:TaxScheme>' . "\n";
            $xml .= '                    <cbc:ID>VAT</cbc:ID>' . "\n";
            $xml .= '                </cac:TaxScheme>' . "\n";
            $xml .= '            </cac:TaxCategory>' . "\n";
            $xml .= '        </cac:TaxSubtotal>' . "\n";
        }
        $xml .= '    </cac:TaxTotal>' . "\n";

        // Legal Monetary Total (الإجماليات القانونية)
        $xml .= '    <cac:LegalMonetaryTotal>' . "\n";
        $xml .= '        <cbc:LineExtensionAmount currencyID="' . $currency . '">' . $subtotal . '</cbc:LineExtensionAmount>' . "\n";
        $xml .= '        <cbc:TaxExclusiveAmount currencyID="' . $currency . '">' . $subtotal . '</cbc:TaxExclusiveAmount>' . "\n";
        $xml .= '        <cbc:TaxInclusiveAmount currencyID="' . $currency . '">' . $grandTotal . '</cbc:TaxInclusiveAmount>' . "\n";
        $xml .= '        <cbc:PayableAmount currencyID="' . $currency . '">' . $grandTotal . '</cbc:PayableAmount>' . "\n";
        $xml .= '    </cac:LegalMonetaryTotal>' . "\n";

        // Lines (بنود الفاتورة)
        $lineIndex = 1;
        foreach ($items as $item) {
            $qtyVal = (float)($item->quantity ?? 1);
            $priceVal = (float)($item->unit_price ?? 0);
            // Use the ledger's stored amounts (net after discount, tax at the line's own rate) – never recompute.
            $taxVal = (float)($item->tax ?? 0);
            $subtotalVal = isset($item->total) ? ((float)$item->total - $taxVal) : ($qtyVal * $priceVal);
            $lineRate = isset($item->tax_rate) && $item->tax_rate !== null ? (float)$item->tax_rate : (float)($tenant->tax_rate ?? 16);
            $lineCat = $lineRate > 0 ? 'S' : 'Z';

            $qty = number_format($qtyVal, 2, '.', '');
            $unitPrice = number_format($priceVal, 3, '.', '');
            $itemSubtotal = number_format($subtotalVal, 3, '.', '');
            $itemTax = number_format($taxVal, 3, '.', '');
            $itemName = htmlspecialchars($item->item_name ?? $item->product_name ?? 'بضاعة عامة');
            $unit = htmlspecialchars($item->unit ?? 'PCE');

            $xml .= '    <cac:InvoiceLine>' . "\n";
            $xml .= '        <cbc:ID>' . $lineIndex . '</cbc:ID>' . "\n";
            $xml .= '        <cbc:InvoicedQuantity unitCode="' . $unit . '">' . $qty . '</cbc:InvoicedQuantity>' . "\n";
            $xml .= '        <cbc:LineExtensionAmount currencyID="' . $currency . '">' . $itemSubtotal . '</cbc:LineExtensionAmount>' . "\n";
            $xml .= '        <cac:TaxTotal>' . "\n";
            $xml .= '            <cbc:TaxAmount currencyID="' . $currency . '">' . $itemTax . '</cbc:TaxAmount>' . "\n";
            $xml .= '        </cac:TaxTotal>' . "\n";
            $xml .= '        <cac:Item>' . "\n";
            $xml .= '            <cbc:Name>' . $itemName . '</cbc:Name>' . "\n";
            $xml .= '            <cac:ClassifiedTaxCategory>' . "\n";
            $xml .= '                <cbc:ID>' . $lineCat . '</cbc:ID>' . "\n";
            $xml .= '                <cbc:Percent>' . number_format($lineRate, 2, '.', '') . '</cbc:Percent>' . "\n";
            $xml .= '                <cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme>' . "\n";
            $xml .= '            </cac:ClassifiedTaxCategory>' . "\n";
            $xml .= '        </cac:Item>' . "\n";
            $xml .= '        <cac:Price>' . "\n";
            $xml .= '            <cbc:PriceAmount currencyID="' . $currency . '">' . $unitPrice . '</cbc:PriceAmount>' . "\n";
            $xml .= '        </cac:Price>' . "\n";
            $xml .= '    </cac:InvoiceLine>' . "\n";

            $lineIndex++;
        }

        $xml .= '</Invoice>';

        return $xml;
    }

    /**
     * Generate Jordanian Sanad / JoFotara compliant Base64 TLV QR Code Data URI (3-decimal precision)
     */
    public function generateQrDataUri($tenant, $invoice, string $uuid): string
    {
        $tlvBase64 = $this->buildTlvBase64($tenant, $invoice, $uuid);

        return $this->normalizeQrDataUri($tlvBase64);
    }
}
