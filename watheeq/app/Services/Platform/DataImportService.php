<?php

namespace App\Services\Platform;

use App\Services\Accounting\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Universal data importer supporting CSV, Excel (.xlsx), Word (.docx), PDF (text), and JSON.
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
        $name = trim($row['name'] ?? $row['product_name'] ?? $row['الاسم'] ?? '');
        if ($name === '') {
            return false;
        }
        $sku = trim($row['sku'] ?? $row['code'] ?? $row['الرمز'] ?? Str::upper(Str::random(8)));
        $price = Money::round((float) ($row['price'] ?? $row['sale_price'] ?? $row['السعر'] ?? 0));
        $cost = Money::round((float) ($row['cost'] ?? $row['cost_price'] ?? $row['التكلفة'] ?? 0));

        DB::table('products')->updateOrInsert(
            ['tenant_id' => $tenantId, 'code' => $sku],
            [
                'name' => $name,
                'sale_price' => $price,
                'cost_price' => $cost,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
        return true;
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
                $row[$h] = $data[$i] ?? '';
            }
            $rows[] = $row;
        }
        fclose($handle);
        return $rows;
    }

    private function parseXlsx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Unable to open .xlsx archive.');
        }

        $shared = [];
        if (($ssXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $xml = simplexml_load_string($ssXml);
            foreach ($xml->si as $si) {
                $shared[] = (string) ($si->t ?? '');
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml === false) {
            return [];
        }

        $xml = simplexml_load_string($sheetXml);
        $matrix = [];
        foreach ($xml->sheetData->row as $row) {
            $r = [];
            foreach ($row->c as $c) {
                $val = (string) $c->v;
                if ((string) $c['t'] === 's' && isset($shared[(int) $val])) {
                    $val = $shared[(int) $val];
                }
                $r[] = $val;
            }
            $matrix[] = $r;
        }

        return $this->matrixToAssoc($matrix);
    }

    private function parseDocx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Unable to open .docx archive.');
        }
        $docXml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($docXml === false) {
            return [];
        }

        $xml = simplexml_load_string($docXml);
        $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $matrix = [];
        foreach ($xml->xpath('//w:tbl/w:tr') as $tr) {
            $r = [];
            foreach ($tr->xpath('./w:tc') as $tc) {
                $texts = $tc->xpath('.//w:t');
                $r[] = implode('', array_map('strval', $texts));
            }
            $matrix[] = $r;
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
            return $this->matrixToAssoc($matrix);
        }
        return [];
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
                $row[$h] = $r[$i] ?? '';
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
