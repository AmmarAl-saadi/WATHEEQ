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
    public const TARGETS = ['products', 'customers', 'suppliers', 'accounts', 'employees'];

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
            'xlsx' => $this->parseXlsx($path),
            'docx' => $this->parseDocx($path),
            'json' => $this->parseJson($path),
            'pdf' => $this->parsePdfText($path),
            default => throw new \InvalidArgumentException("Unsupported file type: .{$ext}"),
        };
    }

    public function import(int $tenantId, string $target, UploadedFile $file): array
    {
        if (! in_array($target, self::TARGETS, true)) {
            throw new \InvalidArgumentException("Unknown import target: {$target}");
        }

        $rows = $this->parseFile($file);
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
                };
                if ($ok) {
                    $imported++;
                } else {
                    $skipped++;
                }
            }
        });

        return ['imported' => $imported, 'skipped' => $skipped, 'total' => count($rows)];
    }

    private function importProduct(int $tenantId, array $row): bool
    {
        $name = trim((string) ($row['name'] ?? $row['product_name'] ?? $row['الاسم'] ?? $row['اسم الصنف'] ?? ''));
        if ($name === '') {
            return false;
        }
        $sku = trim((string) ($row['sku'] ?? $row['code'] ?? $row['الرمز'] ?? $row['كود الصنف'] ?? ''));
        if ($sku === '') {
            $sku = 'SKU-' . Str::upper(Str::random(6));
        }

        $barcode = trim((string) ($row['barcode'] ?? $row['الباركود'] ?? ''));
        $category = trim((string) ($row['category'] ?? $row['التصنيف'] ?? 'عام')) ?: 'عام';
        $unit = trim((string) ($row['unit'] ?? $row['الوحدة'] ?? 'قطعة')) ?: 'قطعة';
        $brand = trim((string) ($row['brand'] ?? $row['العلامة التجارية'] ?? ''));
        $nameEn = trim((string) ($row['name_en'] ?? ''));
        $warehouse = trim((string) ($row['warehouse'] ?? $row['المستودع'] ?? 'المستودع الرئيسي')) ?: 'المستودع الرئيسي';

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
        $name = trim($row['name'] ?? $row['customer_name'] ?? $row['الاسم'] ?? '');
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
        $name = trim($row['name'] ?? $row['supplier_name'] ?? $row['الاسم'] ?? '');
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
