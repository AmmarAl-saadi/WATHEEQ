<?php

namespace App\Services\Platform;

use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Universal data importer supporting CSV, Excel (.xlsx), Word (.docx), PDF (text), and JSON.
 * Hardened against XXE (LIBXML_NONET), XLSX sparse-column shift, rich-text shared strings,
 * silent PDF failures, and inventory-to-GL drift (QA-021, QA-078).
 */
class DataImportService
{
    public const TARGETS = ['products', 'customers', 'suppliers', 'accounts', 'employees', 'sales_invoices', 'item_movements'];

    /**
     * Parse an uploaded file into rows (associative arrays keyed by header).
     *
     * @return array<int, array<string, string>>
     */
    public function parseFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        return match ($ext) {
            'csv', 'txt' => $this->parseCsv($path),
            'xls' => $this->parseXls($path),
            'xlsx' => $this->parseXlsx($path),
            'docx' => $this->parseDocx($path),
            'json' => $this->parseJson($path),
            'pdf' => $this->parsePdfText($path),
            default => throw new \InvalidArgumentException("Unsupported file type: .{$ext}"),
        };
    }

    /**
     * Auto-detect the target entity type from parsed row headers (supports Arabic & English exports,
     * including Hesabate HTML-as-Excel `.xls` reports).
     *
     * @param  array<int, array<string, string>>  $rows
     */
    public function detectTarget(array $rows): string
    {
        if (empty($rows)) {
            return 'products';
        }
        $headers = array_keys($rows[0]);
        $has = static function (array $candidates) use ($headers): bool {
            foreach ($candidates as $needle) {
                if (in_array(strtolower(trim($needle)), $headers, true)) {
                    return true;
                }
            }
            return false;
        };

        if ($has(['اسم الصنف']) && ($has(['داخل']) || $has(['خارج']))) {
            return 'item_movements';
        }
        if ($has(['رقم العميل', 'العملاء']) && $has(['المبلغ', 'الرقم'])) {
            return 'sales_invoices';
        }
        if ($has(['basic_salary', 'salary', 'الراتب', 'employee_name'])) {
            return 'employees';
        }
        if ($has(['supplier_name', 'المورد', 'اسم المورد'])) {
            return 'suppliers';
        }
        if ($has(['customer_name', 'العميل', 'اسم العميل'])) {
            return 'customers';
        }
        if ($has(['account_type', 'رقم الحساب', 'نوع الحساب']) || ($has(['code', 'الرمز']) && $has(['type', 'النوع']) && ! $has(['price', 'السعر', 'sale_price']))) {
            return 'accounts';
        }
        return 'products';
    }

    public function import(int $tenantId, string $target, UploadedFile $file): array
    {
        $rows = $this->parseFile($file);
        if ($target === 'auto') {
            $target = $this->detectTarget($rows);
        }
        if (! in_array($target, self::TARGETS, true)) {
            throw new \InvalidArgumentException("Unknown import target: {$target}");
        }

        if ($target === 'item_movements') {
            $res = $this->importItemMovements($tenantId, $rows);
            $res['detected_target'] = $target;
            return $res;
        }

        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($tenantId, $target, $rows, &$imported, &$skipped): void {
            foreach ($rows as $row) {
                $ok = match ($target) {
                    'products' => $this->importProduct($tenantId, $row),
                    'customers' => $this->importCustomer($tenantId, $row),
                    'suppliers' => $this->importSupplier($tenantId, $row),
                    'accounts' => $this->importAccount($tenantId, $row),
                    'employees' => $this->importEmployee($tenantId, $row),
                    'sales_invoices' => $this->importSalesInvoice($tenantId, $row),
                };
                if ($ok) {
                    $imported++;
                } else {
                    $skipped++;
                }
            }
        });

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'total' => count($rows),
            'detected_target' => $target,
        ];
    }

    private function importProduct(int $tenantId, array $row): bool
    {
        $name = mb_substr(trim((string) ($row['name'] ?? $row['product_name'] ?? $row['الاسم'] ?? $row['اسم الصنف'] ?? '')), 0, 250, 'UTF-8');
        if ($name === '') {
            return false;
        }
        $sku = mb_substr(trim((string) ($row['sku'] ?? $row['code'] ?? $row['الرمز'] ?? $row['كود الصنف'] ?? '')), 0, 100, 'UTF-8');
        if ($sku === '') {
            $sku = 'SKU-' . Str::upper(Str::random(6));
        }

        $barcode = mb_substr(trim((string) ($row['barcode'] ?? $row['الباركود'] ?? '')), 0, 100, 'UTF-8');
        $category = mb_substr(trim((string) ($row['category'] ?? $row['التصنيف'] ?? 'عام')) ?: 'عام', 0, 100, 'UTF-8');
        $unit = mb_substr(trim((string) ($row['unit'] ?? $row['الوحدة'] ?? 'قطعة')) ?: 'قطعة', 0, 60, 'UTF-8');
        $brand = mb_substr(trim((string) ($row['brand'] ?? $row['العلامة التجارية'] ?? '')), 0, 100, 'UTF-8');
        $nameEn = mb_substr(trim((string) ($row['name_en'] ?? '')), 0, 250, 'UTF-8');
        $warehouse = mb_substr(trim((string) ($row['warehouse'] ?? $row['المستودع'] ?? 'المستودع الرئيسي')) ?: 'المستودع الرئيسي', 0, 100, 'UTF-8');

        $price = Money::round(max(0.0, (float) ($row['price'] ?? $row['sale_price'] ?? $row['السعر'] ?? $row['سعر البيع'] ?? 0)));
        $cost = Money::round(max(0.0, (float) ($row['cost'] ?? $row['cost_price'] ?? $row['التكلفة'] ?? $row['سعر التكلفة'] ?? 0)));
        $hasQtyInput = array_key_exists('quantity', $row) || array_key_exists('qty', $row) || array_key_exists('الكمية', $row);
        $qty = $hasQtyInput
            ? round(max(0.0, (float) ($row['quantity'] ?? $row['qty'] ?? $row['الكمية'] ?? 0)), 3)
            : 0.0;
        $minQty = round(max(0.0, (float) ($row['min_quantity'] ?? $row['min_qty'] ?? $row['حد الطلب'] ?? 5)), 3);

        $existing = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($sku, $barcode) {
                $q->where('code', $sku);
                if ($barcode !== '') {
                    $q->orWhere('barcode', $barcode);
                }
            })
            ->first();

        $now = now();
        $hasBrand = Schema::hasColumn('products', 'brand');
        $hasNameEn = Schema::hasColumn('products', 'name_en');
        $hasMovements = Schema::hasTable('stock_movements');

        if ($existing) {
            $oldQty = round((float) ($existing->quantity ?? 0), 3);
            $newQty = $hasQtyInput ? $qty : $oldQty;
            $update = [
                'name' => $name,
                'barcode' => $barcode !== '' ? $barcode : $existing->barcode,
                'category' => $category,
                'unit' => $unit,
                'sale_price' => $price,
                'cost_price' => $cost,
                'quantity' => $newQty,
                'min_quantity' => $minQty,
                'updated_at' => $now,
            ];
            if ($hasBrand && $brand !== '') {
                $update['brand'] = $brand;
            }
            if ($hasNameEn && $nameEn !== '') {
                $update['name_en'] = $nameEn;
            }
            DB::table('products')->where('tenant_id', $tenantId)->where('id', $existing->id)->update($update);

            $delta = round($newQty - $oldQty, 3);
            if ($hasQtyInput && abs($delta) >= 0.001 && $hasMovements) {
                $totalVal = Money::round(abs($delta) * $cost);
                DB::table('stock_movements')->insert([
                    'tenant_id' => $tenantId,
                    'product_id' => $existing->id,
                    'movement_type' => $delta > 0 ? 'adjustment_in' : 'adjustment_out',
                    'quantity' => $delta,
                    'unit_cost' => $cost,
                    'total_cost' => $totalVal,
                    'balance_after' => $newQty,
                    'warehouse' => $existing->warehouse ?? $warehouse,
                    'source_type' => 'data_import',
                    'source_id' => $existing->id,
                    'movement_date' => date('Y-m-d'),
                    'notes' => 'استيراد بيانات المخزون: ' . $name,
                    'created_at' => $now,
                ]);
                if ($totalVal >= 0.001) {
                    $this->postOpeningOrAdjustmentGl($tenantId, (int) $existing->id, $name, $sku, $delta, $totalVal, false);
                }
            }
        } else {
            $insert = [
                'tenant_id' => $tenantId,
                'code' => $sku,
                'barcode' => $barcode !== '' ? $barcode : null,
                'name' => $name,
                'category' => $category,
                'unit' => $unit,
                'warehouse' => $warehouse,
                'sale_price' => $price,
                'cost_price' => $cost,
                'quantity' => $qty,
                'min_quantity' => $minQty,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasBrand && $brand !== '') {
                $insert['brand'] = $brand;
            }
            if ($hasNameEn && $nameEn !== '') {
                $insert['name_en'] = $nameEn;
            }
            $productId = DB::table('products')->insertGetId($insert);

            if ($qty > 0 && $hasMovements) {
                $totalVal = Money::round($qty * $cost);
                DB::table('stock_movements')->insert([
                    'tenant_id' => $tenantId,
                    'product_id' => $productId,
                    'movement_type' => 'opening_stock',
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'total_cost' => $totalVal,
                    'balance_after' => $qty,
                    'warehouse' => $warehouse,
                    'source_type' => 'data_import',
                    'source_id' => $productId,
                    'movement_date' => date('Y-m-d'),
                    'notes' => 'رصيد افتتاحي عبر استيراد البيانات: ' . $name,
                    'created_at' => $now,
                ]);
                if ($totalVal >= 0.001) {
                    $this->postOpeningOrAdjustmentGl($tenantId, $productId, $name, $sku, $qty, $totalVal, true);
                }
            }
        }

        return true;
    }

    private function postOpeningOrAdjustmentGl(
        int $tenantId,
        int $productId,
        string $name,
        string $code,
        float $delta,
        float $totalVal,
        bool $isOpening
    ): void {
        $lines = $delta > 0
            ? [
                ['role' => 'inventory', 'debit' => $totalVal, 'description' => $name],
                ['role' => 'retained_earnings', 'credit' => $totalVal, 'description' => $isOpening ? 'رصيد افتتاحي مخزون (استيراد)' : 'مقابل تسوية استيراد مخزون'],
            ]
            : [
                ['role' => 'retained_earnings', 'debit' => $totalVal, 'description' => 'مقابل نقص استيراد مخزون'],
                ['role' => 'inventory', 'credit' => $totalVal, 'description' => $name],
            ];

        app(JournalService::class)->post(
            $tenantId,
            date('Y-m-d'),
            ($isOpening ? 'إثبات رصيد افتتاحي للمخزون (استيراد): ' : 'تسوية مخزون (استيراد): ') . "{$name} ({$code})",
            $lines,
            [
                'source_type' => $isOpening ? 'opening_stock' : 'data_import',
                'source_id' => $productId,
                'posting_key' => $isOpening ? "opening_stock:{$productId}" : ('data_import:' . $productId . ':' . uniqid('', true)),
                'skip_period_check' => true,
            ]
        );
    }

    private function importCustomer(int $tenantId, array $row): bool
    {
        $name = mb_substr(trim($row['name'] ?? $row['customer_name'] ?? $row['الاسم'] ?? ''), 0, 250, 'UTF-8');
        if ($name === '') {
            return false;
        }
        DB::table('contacts')->insert([
            'tenant_id' => $tenantId,
            'type' => 'customer',
            'code' => $row['code'] ?? Str::upper(Str::random(6)),
            'name' => $name,
            'phone' => $row['phone'] ?? $row['الهاتف'] ?? null,
            'email' => $row['email'] ?? $row['البريد'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return true;
    }

    private function importSupplier(int $tenantId, array $row): bool
    {
        $name = mb_substr(trim($row['name'] ?? $row['supplier_name'] ?? $row['الاسم'] ?? ''), 0, 250, 'UTF-8');
        if ($name === '') {
            return false;
        }
        DB::table('contacts')->insert([
            'tenant_id' => $tenantId,
            'type' => 'supplier',
            'code' => $row['code'] ?? Str::upper(Str::random(6)),
            'name' => $name,
            'phone' => $row['phone'] ?? $row['الهاتف'] ?? null,
            'email' => $row['email'] ?? $row['البريد'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return true;
    }

    private function importAccount(int $tenantId, array $row): bool
    {
        $code = trim($row['code'] ?? $row['الرمز'] ?? '');
        $name = trim($row['name'] ?? $row['الاسم'] ?? '');
        if ($code === '' || $name === '') {
            return false;
        }
        DB::table('accounts')->updateOrInsert(
            ['tenant_id' => $tenantId, 'code' => $code],
            [
                'name' => $name,
                'type' => $row['type'] ?? $row['النوع'] ?? 'asset',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
        return true;
    }

    private function importEmployee(int $tenantId, array $row): bool
    {
        $name = trim($row['name'] ?? $row['employee_name'] ?? $row['الاسم'] ?? '');
        if ($name === '') {
            return false;
        }
        DB::table('employees')->insert([
            'tenant_id' => $tenantId,
            'name' => $name,
            'basic_salary' => Money::round((float) ($row['salary'] ?? $row['basic_salary'] ?? $row['الراتب'] ?? 0)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return true;
    }

    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            return [];
        }
        $headers = fgetcsv($handle);
        if (! $headers) {
            fclose($handle);
            return [];
        }
        $headers = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $h))), $headers);
        $rows = [];
        while (($data = fgetcsv($handle)) !== false) {
            if (count($data) === 1 && trim((string) $data[0]) === '') {
                continue;
            }
            $row = [];
            foreach ($headers as $i => $h) {
                $row[$h] = isset($data[$i]) ? trim((string) $data[$i]) : '';
            }
            $rows[] = $row;
        }
        fclose($handle);
        return $rows;
    }

    private function safeLoadXml(string $xmlString): \SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if ($xml === false) {
                throw new \RuntimeException('Invalid or malformed XML inside uploaded archive.');
            }
            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    private function colLettersToIndex(string $cellRef): ?int
    {
        if (! preg_match('/^([A-Za-z]+)/', trim($cellRef), $m)) {
            return null;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function parseXlsx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Unable to open .xlsx archive.');
        }

        try {
            $shared = [];
            if (($ssXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                $xml = $this->safeLoadXml($ssXml);
                $siNodes = $xml->xpath('//*[local-name()="si"]') ?: [];
                foreach ($siNodes as $si) {
                    $tNodes = $si->xpath('.//*[local-name()="t"]') ?: [];
                    $text = '';
                    foreach ($tNodes as $tNode) {
                        $text .= (string) $tNode;
                    }
                    $shared[] = $text;
                }
            }

            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                return [];
            }

            $xml = $this->safeLoadXml($sheetXml);
            $matrix = [];
            $rowNodes = $xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];
            foreach ($rowNodes as $row) {
                $cellsByCol = [];
                $fallbackCol = 0;
                $maxCol = -1;
                $cNodes = $row->xpath('./*[local-name()="c"]') ?: [];
                foreach ($cNodes as $c) {
                    $ref = (string) ($c['r'] ?? '');
                    $colIdx = $this->colLettersToIndex($ref);
                    if ($colIdx === null) {
                        $colIdx = $fallbackCol;
                    }
                    $fallbackCol = $colIdx + 1;
                    if ($colIdx > $maxCol) {
                        $maxCol = $colIdx;
                    }

                    $cellType = (string) ($c['t'] ?? '');
                    if ($cellType === 'inlineStr') {
                        $tNodes = $c->xpath('.//*[local-name()="t"]') ?: [];
                        $val = '';
                        foreach ($tNodes as $tNode) {
                            $val .= (string) $tNode;
                        }
                    } else {
                        $vNodes = $c->xpath('./*[local-name()="v"]') ?: [];
                        $val = isset($vNodes[0]) ? (string) $vNodes[0] : '';
                        if ($cellType === 's' && $val !== '' && isset($shared[(int) $val])) {
                            $val = $shared[(int) $val];
                        }
                    }
                    $cellsByCol[$colIdx] = trim($val);
                }

                if ($maxCol >= 0) {
                    $r = [];
                    for ($i = 0; $i <= $maxCol; $i++) {
                        $r[] = $cellsByCol[$i] ?? '';
                    }
                    if (array_filter($r, fn ($v) => $v !== '')) {
                        $matrix[] = $r;
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return $this->matrixToAssoc($matrix);
    }

    private function parseDocx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Unable to open .docx archive.');
        }
        try {
            $docXml = $zip->getFromName('word/document.xml');
            if ($docXml === false) {
                return [];
            }

            $xml = $this->safeLoadXml($docXml);
            $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $matrix = [];
            $rows = $xml->xpath('//w:tbl/w:tr') ?: [];
            foreach ($rows as $tr) {
                $r = [];
                $cells = $tr->xpath('./w:tc') ?: [];
                foreach ($cells as $tc) {
                    $texts = $tc->xpath('.//w:t') ?: [];
                    $r[] = trim(implode('', array_map('strval', $texts)));
                }
                if (array_filter($r, fn ($v) => $v !== '')) {
                    $matrix[] = $r;
                }
            }
        } finally {
            $zip->close();
        }

        return $this->matrixToAssoc($matrix);
    }

    private function parseJson(string $path): array
    {
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
    }

    private function parsePdfText(string $path): array
    {
        $content = (string) file_get_contents($path);
        // Extract simple CSV/tab-delimited lines if present in uncompressed PDF text
        if (preg_match_all('/\(([^()]+)\)/', $content, $matches)) {
            $lines = array_values(array_filter(array_map('trim', $matches[1])));
            $matrix = array_map(fn ($l) => str_getcsv($l), $lines);
            $assoc = $this->matrixToAssoc($matrix);
            if (! empty($assoc)) {
                return $assoc;
            }
        }

        throw new \InvalidArgumentException(
            function_exists('t')
                ? t('تعذر استخراج جدول بيانات قابل للقراءة من ملف الـ PDF (قد يكون الملف مضغوطاً أو مصوراً). يرجى تصدير البيانات بصيغة Excel (.xlsx) أو CSV وإعادة المحاولة.')
                : 'Unable to extract tabular text from this PDF (compressed or image-only PDF). Please upload an .xlsx or .csv file instead.'
        );
    }

    /**
     * Aggregate Hesabate "حركات الاصناف" rows into unique products with net stock (IN - OUT),
     * latest price, category, unit, and warehouse, then upsert idempotently into products.
     *
     * @param  array<int, array<string, string>>  $rows
     */
    private function importItemMovements(int $tenantId, array $rows): array
    {
        $items = [];
        $skipped = 0;
        foreach ($rows as $row) {
            $name = trim((string) ($row['اسم الصنف'] ?? $row['name'] ?? $row['product_name'] ?? ''));
            if ($name === '' || str_contains($name, 'المجموع') || str_contains($name, 'الاجمالي')) {
                $skipped++;
                continue;
            }
            $inQty = $this->toNumber($row['داخل'] ?? '0');
            $outQty = $this->toNumber($row['خارج'] ?? '0');
            $price = $this->toNumber($row['السعر'] ?? '0');
            $unit = trim((string) ($row['الوحدة'] ?? 'قطعة')) ?: 'قطعة';
            $cat = trim((string) ($row['التصنيف'] ?? 'عام')) ?: 'عام';
            $wh = trim((string) ($row['المخزن'] ?? 'المستودع الرئيسي')) ?: 'المستودع الرئيسي';
            $docType = trim((string) ($row['نوع السند'] ?? ''));

            $key = mb_strtolower($name, 'UTF-8');
            if (! isset($items[$key])) {
                $items[$key] = [
                    'name' => $name,
                    'category' => $cat,
                    'unit' => $unit,
                    'warehouse' => $wh,
                    'net_qty' => 0.0,
                    'sale_price' => 0.0,
                    'cost_price' => 0.0,
                ];
            }
            $items[$key]['net_qty'] += ($inQty - $outQty);
            if ($price > 0) {
                if (str_contains($docType, 'مشتريات') || str_contains($docType, 'بداية')) {
                    $items[$key]['cost_price'] = $price;
                } else {
                    $items[$key]['sale_price'] = $price;
                }
            }
        }

        $imported = 0;
        $productIdsByKey = [];
        DB::transaction(function () use ($tenantId, $items, $rows, &$imported, &$productIdsByKey): void {
            foreach ($items as $key => $item) {
                $sku = 'H-' . strtoupper(substr(md5($item['name']), 0, 8));
                $row = [
                    'code' => $sku,
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'unit' => $item['unit'],
                    'warehouse' => $item['warehouse'],
                    'sale_price' => (string) ($item['sale_price'] > 0 ? $item['sale_price'] : $item['cost_price']),
                    'cost_price' => (string) ($item['cost_price'] > 0 ? $item['cost_price'] : 0),
                    'quantity' => (string) max(0.0, round($item['net_qty'], 3)),
                ];
                if ($this->importProduct($tenantId, $row)) {
                    $imported++;
                    $pid = DB::table('products')->where('tenant_id', $tenantId)->where('code', $sku)->value('id');
                    if ($pid) {
                        $productIdsByKey[$key] = (int) $pid;
                    }
                }
            }

            // Link real sales line items from movement rows into existing summary invoices (idempotent)
            if (Schema::hasTable('invoices') && Schema::hasTable('invoice_items')) {
                $existingInvoices = DB::table('invoices')
                    ->where('tenant_id', $tenantId)
                    ->where('type', 'sale')
                    ->get(['id', 'invoice_no']);

                $invByNo = [];
                $invByDigits = [];
                foreach ($existingInvoices as $inv) {
                    $no = trim((string) $inv->invoice_no);
                    $invByNo[$no] = (int) $inv->id;
                    $digits = ltrim((string) preg_replace('/\D+/', '', $no), '0');
                    if ($digits !== '') {
                        $invByDigits[$digits] = (int) $inv->id;
                    }
                }

                $linesByInvoice = [];
                foreach ($rows as $r) {
                    $docType = trim((string) ($r['نوع السند'] ?? ''));
                    if (! str_contains($docType, 'مبيعات') || str_contains($docType, 'مردود') || str_contains($docType, 'مرتجع')) {
                        continue;
                    }
                    $docNo = trim((string) ($r['الرقم'] ?? ''));
                    $digits = ltrim((string) preg_replace('/\D+/', '', $docNo), '0');
                    $invId = $invByNo[$docNo] ?? ($digits !== '' ? ($invByDigits[$digits] ?? null) : null);
                    if (! $invId) {
                        continue;
                    }
                    $itemName = mb_substr(trim((string) ($r['اسم الصنف'] ?? '')), 0, 250, 'UTF-8');
                    if ($itemName === '') {
                        continue;
                    }
                    $qty = $this->toNumber($r['خارج'] ?? '0');
                    if ($qty <= 0) {
                        $qty = max(1.0, $this->toNumber($r['داخل'] ?? '1'));
                    }
                    $price = Money::round(max(0.0, $this->toNumber($r['السعر'] ?? '0')));
                    $disc = Money::round(max(0.0, $this->toNumber($r['الخصم'] ?? '0')));
                    $lineTotal = Money::round(max(0.0, $this->toNumber($r['المجموع'] ?? ($qty * $price - $disc))));
                    $grossLine = $lineTotal > 0 ? $lineTotal : Money::round(max(0.0, ($qty * $price) - $disc));
                    $tenantTaxRate = (float) (DB::table('tenants')->where('id', $tenantId)->value('tax_rate') ?? 16.0);
                    if ($tenantTaxRate <= 0) {
                        $tenantTaxRate = 16.0;
                    }
                    $lineNet = Money::round($grossLine / (1.0 + ($tenantTaxRate / 100.0)));
                    $lineTax = Money::round($grossLine - $lineNet);
                    $unit = mb_substr(trim((string) ($r['الوحدة'] ?? 'قطعة')) ?: 'قطعة', 0, 60, 'UTF-8');
                    $key = mb_strtolower(trim((string) ($r['اسم الصنف'] ?? '')), 'UTF-8');

                    $linesByInvoice[$invId][] = [
                        'invoice_id' => $invId,
                        'product_id' => $productIdsByKey[$key] ?? null,
                        'item_name' => $itemName,
                        'unit' => $unit,
                        'quantity' => max(1, (int) round($qty)),
                        'unit_price' => $price,
                        'discount' => $disc,
                        'tax' => $lineTax,
                        'total' => $grossLine,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                foreach ($linesByInvoice as $invId => $lines) {
                    $alreadyHas = DB::table('invoice_items')->where('invoice_id', $invId)->exists();
                    if (! $alreadyHas) {
                        DB::table('invoice_items')->insert($lines);
                    }
                }
            }
        });

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'total' => count($rows),
        ];
    }

    /**
     * Import a single sales invoice summary row (e.g. Hesabate "كشف فواتير المبيعات") idempotently.
     */
    private function importSalesInvoice(int $tenantId, array $row): bool
    {
        $invoiceNo = mb_substr(trim((string) ($row['الرقم'] ?? $row['invoice_no'] ?? $row['number'] ?? '')), 0, 100, 'UTF-8');
        $customerName = mb_substr(trim((string) ($row['العملاء'] ?? $row['العميل'] ?? $row['customer_name'] ?? $row['name'] ?? '')), 0, 250, 'UTF-8');
        if ($invoiceNo === '' || $customerName === '' || str_contains($invoiceNo, 'المجموع') || str_contains($customerName, 'المجموع')) {
            return false;
        }

        $exists = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('invoice_no', $invoiceNo)
            ->exists();
        if ($exists) {
            return false;
        }

        $custCode = trim((string) ($row['رقم العميل'] ?? $row['customer_code'] ?? ''));
        $contact = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($custCode, $customerName): void {
                if ($custCode !== '') {
                    $q->where('code', $custCode)->orWhere('name', $customerName);
                } else {
                    $q->where('name', $customerName);
                }
            })
            ->first();

        $contactId = $contact?->id;
        if (! $contactId) {
            $contactId = DB::table('contacts')->insertGetId([
                'tenant_id' => $tenantId,
                'type' => 'customer',
                'code' => $custCode !== '' ? $custCode : ('C-' . strtoupper(substr(md5($customerName), 0, 6))),
                'name' => $customerName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $gross = Money::round(max(0.0, $this->toNumber($row['المبلغ'] ?? $row['grand_total'] ?? $row['amount'] ?? '0')));
        $discount = Money::round(max(0.0, $this->toNumber($row['الخصم'] ?? $row['discount'] ?? '0')));
        $tenantTaxRate = (float) (DB::table('tenants')->where('id', $tenantId)->value('tax_rate') ?? 16.0);
        if ($tenantTaxRate <= 0) {
            $tenantTaxRate = 16.0;
        }
        $subtotal = Money::round($gross / (1.0 + ($tenantTaxRate / 100.0)));
        $taxTotal = Money::round($gross - $subtotal);
        $rawDate = trim((string) ($row['التاريخ'] ?? $row['date'] ?? ''));
        $date = preg_match('/^\d{4}-\d{1,2}-\d{1,2}/', $rawDate, $dm)
            ? date('Y-m-d', strtotime($dm[0]))
            : date('Y-m-d');

        $rawStatus = trim((string) ($row['الحالة'] ?? $row['status'] ?? ''));
        $isCredit = str_contains($rawStatus, 'ذمم') || str_contains(strtolower($rawStatus), 'credit') || str_contains($rawStatus, 'غير');
        $status = $isCredit ? 'unpaid' : 'paid';
        $paymentMethod = $isCredit ? 'credit' : 'cash';

        $notes = trim((string) ($row['ملاحظات'] ?? $row['notes'] ?? ''));
        $salesperson = trim((string) ($row['المندوب'] ?? $row['salesperson'] ?? ''));

        DB::table('invoices')->insert([
            'tenant_id' => $tenantId,
            'invoice_no' => $invoiceNo,
            'type' => 'sale',
            'contact_id' => $contactId,
            'contact_name' => $customerName,
            'date' => $date,
            'due_date' => $date,
            'status' => $status,
            'payment_method' => $paymentMethod,
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'discount_total' => $discount,
            'grand_total' => $gross,
            'notes' => $notes !== '' ? $notes : null,
            'custom_data' => json_encode([
                'source' => 'universal_import',
                'salesperson' => $salesperson,
                'original_status' => $rawStatus,
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return true;
    }

    private function toNumber(mixed $val): float
    {
        $clean = str_replace([',', ' ', "\xC2\xA0"], '', trim((string) $val));
        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    /**
     * Parse `.xls` files (supports HTML-as-Excel UTF-8 exports from Hesabate, renamed `.xlsx`,
     * and tab/comma-delimited text exports).
     */
    private function parseXls(string $path): array
    {
        $head = (string) file_get_contents($path, false, null, 0, 2048);
        $trimmed = ltrim($head);
        // ZIP magic bytes ("PK") -> renamed .xlsx
        if (str_starts_with($trimmed, "PK\x03\x04")) {
            return $this->parseXlsx($path);
        }
        // HTML-as-Excel table (Hesabate / ERP reports)
        if (preg_match('/<(html|table|thead|tbody)\b/i', $head)) {
            return $this->parseHtmlTableXls($path);
        }
        return $this->parseCsv($path);
    }

    private function parseHtmlTableXls(string $path): array
    {
        $html = (string) file_get_contents($path);
        if (trim($html) === '') {
            return [];
        }

        // Hesabate sometimes escapes quotes inside HTML tags (e.g., class=\"header\"), clean safely
        $html = str_replace('\"', '"', $html);
        if (! str_contains(strtolower($html), 'charset=utf-8')) {
            $html = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html;
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $doc = new \DOMDocument('1.0', 'UTF-8');
            $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }

        // Pick the table with the largest number of data rows (> 1 row and >= 3 columns)
        $bestTable = null;
        $bestScore = 0;
        foreach ($doc->getElementsByTagName('table') as $table) {
            $rowCount = 0;
            $maxCols = 0;
            foreach ($table->childNodes as $child) {
                $tag = strtolower($child->nodeName);
                if ($tag === 'thead' || $tag === 'tbody' || $tag === 'tfoot') {
                    foreach ($child->childNodes as $tr) {
                        if (strtolower($tr->nodeName) === 'tr') {
                            $rowCount++;
                            $cols = 0;
                            foreach ($tr->childNodes as $cell) {
                                $ct = strtolower($cell->nodeName);
                                if ($ct === 'td' || $ct === 'th') {
                                    $cols++;
                                }
                            }
                            if ($cols > $maxCols) {
                                $maxCols = $cols;
                            }
                        }
                    }
                } elseif ($tag === 'tr') {
                    $rowCount++;
                }
            }
            if ($maxCols >= 3 && $rowCount > $bestScore) {
                $bestScore = $rowCount;
                $bestTable = $table;
            }
        }

        if (! $bestTable) {
            return [];
        }

        $matrix = [];
        foreach ($bestTable->childNodes as $child) {
            $tag = strtolower($child->nodeName);
            $trList = [];
            if ($tag === 'thead' || $tag === 'tbody' || $tag === 'tfoot') {
                foreach ($child->childNodes as $tr) {
                    if (strtolower($tr->nodeName) === 'tr') {
                        $trList[] = $tr;
                    }
                }
            } elseif ($tag === 'tr') {
                $trList[] = $child;
            }
            foreach ($trList as $tr) {
                $rowVals = [];
                foreach ($tr->childNodes as $cell) {
                    $ct = strtolower($cell->nodeName);
                    if ($ct === 'td' || $ct === 'th') {
                        $text = (string) preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', $cell->textContent));
                        $rowVals[] = trim($text);
                    }
                }
                if (! empty($rowVals)) {
                    $matrix[] = $rowVals;
                }
            }
        }

        return $this->matrixToAssoc($matrix);
    }

    private function matrixToAssoc(array $matrix): array
    {
        if (count($matrix) < 2) {
            return [];
        }
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($matrix));
        $rows = [];
        foreach ($matrix as $r) {
            $row = [];
            foreach ($headers as $i => $h) {
                if ($h !== '') {
                    $row[$h] = isset($r[$i]) ? trim((string) $r[$i]) : '';
                }
            }
            if (array_filter($row, fn ($v) => $v !== '')) {
                $rows[] = $row;
            }
        }
        return $rows;
    }
}
