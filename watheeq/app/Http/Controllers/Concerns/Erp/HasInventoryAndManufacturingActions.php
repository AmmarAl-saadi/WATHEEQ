<?php

namespace App\Http\Controllers\Concerns\Erp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\JoFotaraService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\InventoryService;
use App\Services\Accounting\DocumentNumberService;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\Money;
use App\Support\ErrorSanitizer;

trait HasInventoryAndManufacturingActions
{
    public function products(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $q = trim((string) $request->query('q', ''));

        $query = DB::table('products')->where('tenant_id', $tenantId);
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('code', 'like', $like)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('category', 'like', $like);
                if (Schema::hasColumn('products', 'name_en')) {
                    $sub->orWhere('name_en', 'like', $like);
                }
                if (Schema::hasColumn('products', 'brand')) {
                    $sub->orWhere('brand', 'like', $like);
                }
            });
        }

        $products = $query->orderBy('id', 'desc')
            ->paginate(config('pagination.per_page'))->withQueryString();

        // Summary cards are query aggregates, so they describe the whole warehouse.
        $productStats = [
            'count' => DB::table('products')->where('tenant_id', $tenantId)->count(),
            'cost_value' => (float) DB::table('products')->where('tenant_id', $tenantId)->sum(DB::raw('cost_price * quantity')),
            'sale_value' => (float) DB::table('products')->where('tenant_id', $tenantId)->sum(DB::raw('sale_price * quantity')),
            'low_stock' => DB::table('products')->where('tenant_id', $tenantId)->whereColumn('quantity', '<=', 'min_quantity')->count(),
        ];

        $warehouses = $this->resolveTenantWarehouses($tenantId);
        $activeWarehouse = $warehouses[0] ?? t('المستودع الرئيسي');

        return view('erp.products', compact('tenant', 'products', 'productStats', 'q', 'warehouses', 'activeWarehouse'));
    }

    /**
     * Resolve distinct warehouse / branch names for the authenticated tenant.
     *
     * @return array<int, string>
     */
    private function resolveTenantWarehouses(int $tenantId): array
    {
        $names = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('warehouse')
            ->distinct()
            ->pluck('warehouse')
            ->map(fn ($w) => trim((string) $w))
            ->filter()
            ->values()
            ->all();

        if (Schema::hasTable('branches')) {
            $branchNames = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->where('is_active', 1)
                ->pluck('name')
                ->map(fn ($w) => trim((string) $w))
                ->filter()
                ->values()
                ->all();
            $names = array_values(array_unique(array_merge($names, $branchNames)));
        }

        if ($names === []) {
            $names = ['المستودع الرئيسي'];
        }

        return $names;
    }

    /**
     * Convert an Excel cell coordinate like "C2" or "AA15" into a 0-based column index.
     */
    private function xlsxCellColIndex(string $cellRef): ?int
    {
        if (!preg_match('/^([A-Za-z]+)/', trim($cellRef), $m)) {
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

    /**
     * Safely parse XML string with XXE / network protection enabled (QA-078).
     */
    private function safeLoadXml(string $xmlString): ?\SimpleXMLElement
    {
        if (trim($xmlString) === '') {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $el = simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            return $el === false ? null : $el;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    /**
     * Parse an .xlsx worksheet into coordinate-aligned rows (preserving blank cells & rich text).
     *
     * @return array<int, array<int, string>>
     */
    private function parseProductsXlsx(string $realPath): array
    {
        $rows = [];
        $zip = new \ZipArchive();
        if ($zip->open($realPath) !== true) {
            return [];
        }

        try {
            $shared = [];
            if (($ssXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                $sx = $this->safeLoadXml($ssXml);
                if ($sx !== null) {
                    $siNodes = $sx->xpath('//*[local-name()="si"]') ?: [];
                    foreach ($siNodes as $si) {
                        $tNodes = $si->xpath('.//*[local-name()="t"]') ?: [];
                        $text = '';
                        foreach ($tNodes as $tNode) {
                            $text .= (string) $tNode;
                        }
                        $shared[] = $text;
                    }
                }
            }

            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml !== false) {
                $sx = $this->safeLoadXml($sheetXml);
                if ($sx !== null) {
                    $rowNodes = $sx->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [];
                    foreach ($rowNodes as $rowNode) {
                        $cellsByCol = [];
                        $fallbackCol = 0;
                        $maxCol = -1;
                        $cNodes = $rowNode->xpath('./*[local-name()="c"]') ?: [];
                        foreach ($cNodes as $c) {
                            $ref = (string) ($c['r'] ?? '');
                            $colIdx = $this->xlsxCellColIndex($ref);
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
                                $rows[] = $r;
                            }
                        }
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return $rows;
    }

    public function importProducts(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx|max:5120',
        ]);

        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $file = $request->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension());

        $rows = [];
        if ($ext === 'xlsx') {
            $rows = $this->parseProductsXlsx($file->getRealPath());
        } else {
            if (($handle = fopen($file->getRealPath(), 'r')) !== false) {
                while (($data = fgetcsv($handle)) !== false) {
                    if ($data && array_filter($data, fn ($v) => trim((string) $v) !== '')) {
                        $rows[] = array_map(fn ($v) => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $v)), $data);
                    }
                }
                fclose($handle);
            }
        }

        if (empty($rows)) {
            return redirect()->route('erp.products')->with('error', t('الملف فارغ أو تعذر قراءته.'));
        }

        // Skip header row if first row contains header labels
        $first = strtolower(implode(' ', $rows[0] ?? []));
        if (str_contains($first, 'name') || str_contains($first, 'barcode') || str_contains($first, 'الاسم') || str_contains($first, 'الباركود')) {
            array_shift($rows);
        }

        $imported = 0;
        $now = now();
        $defaultWarehouse = $this->resolveTenantWarehouses($tenantId)[0] ?? 'المستودع الرئيسي';

        try {
            DB::transaction(function () use ($rows, $tenantId, $now, $defaultWarehouse, &$imported): void {
                $journalService = app(JournalService::class);
                $hasMovements = Schema::hasTable('stock_movements');
                $hasBrand = Schema::hasColumn('products', 'brand');
                $hasNameEn = Schema::hasColumn('products', 'name_en');
                $hasTaxRate = Schema::hasColumn('products', 'tax_rate');

                foreach ($rows as $r) {
                    $code = trim((string) ($r[0] ?? ''));
                    $barcode = trim((string) ($r[1] ?? ''));
                    $name = trim((string) ($r[2] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $category = trim((string) ($r[3] ?? 'عام')) ?: 'عام';
                    $unit = trim((string) ($r[4] ?? 'حبة')) ?: 'حبة';
                    $costPrice = Money::round(max(0.0, (float) ($r[5] ?? 0)));
                    $salePrice = Money::round(max(0.0, (float) ($r[6] ?? 0)));
                    $qty = round(max(0.0, (float) ($r[7] ?? 0)), 3);
                    $minQty = round(max(0.0, (float) ($r[8] ?? 5)), 3);
                    $brand = trim((string) ($r[9] ?? ''));
                    $nameEn = trim((string) ($r[10] ?? ''));
                    $taxRate = isset($r[11]) && is_numeric($r[11]) ? max(0.0, min(100.0, (float) $r[11])) : null;

                    if ($code === '') {
                        $code = 'PRD-' . rand(10000, 99999);
                        while (DB::table('products')->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
                            $code = 'PRD-' . rand(10000, 99999);
                        }
                    }

                    $existing = DB::table('products')
                        ->where('tenant_id', $tenantId)
                        ->where(function ($q) use ($code, $barcode) {
                            $q->where('code', $code);
                            if ($barcode !== '') {
                                $q->orWhere('barcode', $barcode);
                            }
                        })
                        ->first();

                    if ($existing) {
                        $oldQty = round((float) ($existing->quantity ?? 0), 3);
                        $updatePayload = [
                            'name' => $name,
                            'barcode' => $barcode !== '' ? $barcode : $existing->barcode,
                            'category' => $category,
                            'unit' => $unit,
                            'cost_price' => $costPrice,
                            'sale_price' => $salePrice,
                            'quantity' => $qty,
                            'min_quantity' => $minQty,
                            'updated_at' => $now,
                        ];
                        if ($hasBrand && $brand !== '') {
                            $updatePayload['brand'] = $brand;
                        }
                        if ($hasNameEn && $nameEn !== '') {
                            $updatePayload['name_en'] = $nameEn;
                        }
                        if ($hasTaxRate && $taxRate !== null) {
                            $updatePayload['tax_rate'] = $taxRate;
                        }
                        DB::table('products')->where('tenant_id', $tenantId)->where('id', $existing->id)->update($updatePayload);

                        $delta = round($qty - $oldQty, 3);
                        if (abs($delta) >= 0.001 && $hasMovements) {
                            $totalVal = Money::round(abs($delta) * $costPrice);
                            DB::table('stock_movements')->insert([
                                'tenant_id' => $tenantId,
                                'product_id' => $existing->id,
                                'movement_type' => $delta > 0 ? 'adjustment_in' : 'adjustment_out',
                                'quantity' => $delta,
                                'unit_cost' => $costPrice,
                                'total_cost' => $totalVal,
                                'balance_after' => $qty,
                                'warehouse' => $existing->warehouse ?? $defaultWarehouse,
                                'source_type' => 'product_import',
                                'source_id' => $existing->id,
                                'movement_date' => date('Y-m-d'),
                                'notes' => t('تسوية كمية عبر الاستيراد الجماعي: ') . $name,
                                'created_at' => $now,
                            ]);
                            if ($totalVal >= 0.001) {
                                $lines = $delta > 0
                                    ? [
                                        ['role' => 'inventory', 'debit' => $totalVal, 'description' => 'استيراد زيادة مخزون: ' . $name],
                                        ['role' => 'retained_earnings', 'credit' => $totalVal, 'description' => 'مقابل استيراد زيادة مخزون'],
                                    ]
                                    : [
                                        ['role' => 'retained_earnings', 'debit' => $totalVal, 'description' => 'مقابل استيراد نقص مخزون'],
                                        ['role' => 'inventory', 'credit' => $totalVal, 'description' => 'استيراد نقص مخزون: ' . $name],
                                    ];
                                $journalService->post(
                                    $tenantId,
                                    date('Y-m-d'),
                                    'تسوية استيراد مخزون: ' . $name . ' (' . $code . ')',
                                    $lines,
                                    [
                                        'source_type' => 'product_import',
                                        'source_id' => $existing->id,
                                        'posting_key' => 'product_import:' . $existing->id . ':' . uniqid('', true),
                                        'skip_period_check' => true,
                                    ]
                                );
                            }
                        }
                    } else {
                        $insertPayload = [
                            'tenant_id' => $tenantId,
                            'code' => $code,
                            'barcode' => $barcode !== '' ? $barcode : null,
                            'name' => $name,
                            'category' => $category,
                            'unit' => $unit,
                            'warehouse' => $defaultWarehouse,
                            'cost_price' => $costPrice,
                            'sale_price' => $salePrice,
                            'quantity' => $qty,
                            'min_quantity' => $minQty,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        if ($hasBrand && $brand !== '') {
                            $insertPayload['brand'] = $brand;
                        }
                        if ($hasNameEn && $nameEn !== '') {
                            $insertPayload['name_en'] = $nameEn;
                        }
                        if ($hasTaxRate && $taxRate !== null) {
                            $insertPayload['tax_rate'] = $taxRate;
                        }
                        $productId = DB::table('products')->insertGetId($insertPayload);

                        if ($qty > 0 && $hasMovements) {
                            $totalVal = Money::round($qty * $costPrice);
                            DB::table('stock_movements')->insert([
                                'tenant_id' => $tenantId,
                                'product_id' => $productId,
                                'movement_type' => 'opening_stock',
                                'quantity' => $qty,
                                'unit_cost' => $costPrice,
                                'total_cost' => $totalVal,
                                'balance_after' => $qty,
                                'warehouse' => $defaultWarehouse,
                                'source_type' => 'product_import',
                                'source_id' => $productId,
                                'movement_date' => date('Y-m-d'),
                                'notes' => t('رصيد افتتاحي عبر الاستيراد الجماعي: ') . $name,
                                'created_at' => $now,
                            ]);

                            if ($totalVal >= 0.001) {
                                $journalService->post(
                                    $tenantId,
                                    date('Y-m-d'),
                                    'إثبات رصيد افتتاحي للمخزون (استيراد): ' . $name . ' (' . $code . ')',
                                    [
                                        ['role' => 'inventory', 'debit' => $totalVal, 'description' => $name],
                                        ['role' => 'retained_earnings', 'credit' => $totalVal, 'description' => 'رصيد افتتاحي مخزون (استيراد)'],
                                    ],
                                    [
                                        'source_type' => 'opening_stock',
                                        'source_id' => $productId,
                                        'posting_key' => "opening_stock:{$productId}",
                                        'skip_period_check' => true,
                                    ]
                                );
                            }
                        }
                    }
                    $imported++;
                }
            });
        } catch (AccountingException $e) {
            return redirect()->route('erp.products')->with('error', ErrorSanitizer::message($e));
        } catch (\Throwable $e) {
            return redirect()->route('erp.products')->with('error', ErrorSanitizer::message($e, 'products.import'));
        }

        return redirect()->route('erp.products')->with('success', t('تم استيراد :count صنف بنجاح!', ['count' => $imported]));
    }

    /**
     * Apply the extended Item Master Card columns safely to insert/update payloads (QA-020 / BUG-03).
     */
    private function buildExtendedProductFields(Request $request, array $validated, ?object $existing = null): array
    {
        $fields = [];
        $hasCol = static fn (string $col): bool => Schema::hasColumn('products', $col);

        if ($hasCol('name_en') && ($request->has('name_en') || $existing === null)) {
            $fields['name_en'] = isset($validated['name_en']) && trim((string) $validated['name_en']) !== ''
                ? trim((string) $validated['name_en'])
                : ($existing ? ($request->has('name_en') ? null : $existing->name_en) : null);
        }
        if ($hasCol('print_name') && ($request->has('print_name') || $existing === null)) {
            $fields['print_name'] = isset($validated['print_name']) && trim((string) $validated['print_name']) !== ''
                ? trim((string) $validated['print_name'])
                : ($existing ? ($request->has('print_name') ? null : $existing->print_name) : null);
        }
        if ($hasCol('brand') && ($request->has('brand') || $existing === null)) {
            $fields['brand'] = isset($validated['brand']) && trim((string) $validated['brand']) !== ''
                ? trim((string) $validated['brand'])
                : ($existing ? ($request->has('brand') ? null : $existing->brand) : null);
        }
        if ($hasCol('wholesale_price') && ($request->has('wholesale_price') || $existing === null)) {
            $fields['wholesale_price'] = Money::round((float) ($validated['wholesale_price'] ?? ($existing->wholesale_price ?? 0)));
        }
        if ($hasCol('min_price') && ($request->has('min_price') || $existing === null)) {
            $fields['min_price'] = Money::round((float) ($validated['min_price'] ?? ($existing->min_price ?? 0)));
        }
        if ($hasCol('max_price') && ($request->has('max_price') || $existing === null)) {
            $fields['max_price'] = Money::round((float) ($validated['max_price'] ?? ($existing->max_price ?? 0)));
        }
        if ($hasCol('has_serial') && ($request->has('has_serial') || $existing === null)) {
            $fields['has_serial'] = !empty($validated['has_serial']) ? 1 : 0;
        }
        if ($hasCol('tax_rate') && ($request->has('tax_rate') || $existing === null)) {
            $defaultTax = (float) ($this->getTenant()->tax_rate ?? 16.0);
            $fields['tax_rate'] = isset($validated['tax_rate'])
                ? round((float) $validated['tax_rate'], 2)
                : round((float) ($existing->tax_rate ?? $defaultTax), 2);
        }
        if ($hasCol('is_tax_exempt') && ($request->has('is_tax_exempt') || $existing === null)) {
            $fields['is_tax_exempt'] = !empty($validated['is_tax_exempt']) ? 1 : 0;
        }
        if ($hasCol('commission_rate') && ($request->has('commission_rate') || $existing === null)) {
            $fields['commission_rate'] = round((float) ($validated['commission_rate'] ?? ($existing->commission_rate ?? 0)), 2);
        }
        if ($hasCol('max_quantity') && ($request->has('max_quantity') || $existing === null)) {
            $fields['max_quantity'] = array_key_exists('max_quantity', $validated) && $validated['max_quantity'] !== null && $validated['max_quantity'] !== ''
                ? round((float) $validated['max_quantity'], 3)
                : ($existing ? ($request->has('max_quantity') ? null : $existing->max_quantity) : null);
        }
        if ($hasCol('profit_factor') && ($request->has('profit_factor') || $existing === null)) {
            $fields['profit_factor'] = round((float) ($validated['profit_factor'] ?? ($existing->profit_factor ?? 0)), 3);
        }
        if ($hasCol('unit_name') && isset($validated['unit'])) {
            $fields['unit_name'] = $validated['unit'];
        }
        if ($hasCol('batch_no') && ($request->has('batch_no') || $existing === null)) {
            $fields['batch_no'] = isset($validated['batch_no']) && trim((string) $validated['batch_no']) !== ''
                ? trim((string) $validated['batch_no'])
                : ($existing ? ($request->has('batch_no') ? null : $existing->batch_no) : null);
        }
        if ($hasCol('expiry_date') && ($request->has('expiry_date') || $existing === null)) {
            $fields['expiry_date'] = !empty($validated['expiry_date'])
                ? $validated['expiry_date']
                : ($existing ? ($request->has('expiry_date') ? null : $existing->expiry_date) : null);
        }

        // Persist optional multi-unit conversion rows inside custom_data JSON
        if ($hasCol('custom_data') && $request->has('units')) {
            $meta = [];
            if ($existing && !empty($existing->custom_data)) {
                $decoded = json_decode((string) $existing->custom_data, true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
            $cleanUnits = [];
            foreach ((array) $request->input('units', []) as $uRow) {
                $uName = trim((string) ($uRow['name'] ?? ''));
                if ($uName === '') {
                    continue;
                }
                $cleanUnits[] = [
                    'name' => $uName,
                    'factor' => max(0.001, round((float) ($uRow['factor'] ?? 1), 3)),
                    'barcode' => trim((string) ($uRow['barcode'] ?? '')),
                    'price' => Money::round(max(0.0, (float) ($uRow['price'] ?? 0))),
                ];
            }
            $meta['units'] = $cleanUnits;
            $fields['custom_data'] = json_encode($meta, JSON_UNESCAPED_UNICODE);
        }

        return $fields;
    }

    public function updateProduct(Request $request, int $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'name_en' => 'nullable|string|max:150',
            'print_name' => 'nullable|string|max:150',
            'brand' => 'nullable|string|max:120',
            'barcode' => 'nullable|string|max:80',
            'category' => 'nullable|string|max:80',
            'unit' => 'nullable|string|max:40',
            'warehouse' => 'nullable|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'has_serial' => 'nullable|boolean',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'is_tax_exempt' => 'nullable|boolean',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'quantity' => 'required|numeric|min:0',
            'min_quantity' => 'nullable|numeric|min:0',
            'max_quantity' => 'nullable|numeric|min:0',
            'profit_factor' => 'nullable|numeric|min:0|max:1000',
            'batch_no' => 'nullable|string|max:60',
            'expiry_date' => 'nullable|date',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$product) {
            return redirect()->route('erp.products')->with('error', t('الصنف غير موجود.'));
        }

        $oldQty = round((float) ($product->quantity ?? 0), 3);
        $newQty = round((float) $validated['quantity'], 3);
        $cost = Money::round((float) $validated['cost_price']);
        $extended = $this->buildExtendedProductFields($request, $validated, $product);

        DB::transaction(function () use ($tenantId, $id, $product, $validated, $extended, $oldQty, $newQty, $cost): void {
            $update = array_merge([
                'name' => $validated['name'],
                'barcode' => $validated['barcode'] ?? $product->barcode,
                'category' => $validated['category'] ?? $product->category,
                'unit' => $validated['unit'] ?? $product->unit,
                'warehouse' => $validated['warehouse'] ?? $product->warehouse,
                'cost_price' => $cost,
                'sale_price' => Money::round((float) $validated['sale_price']),
                'quantity' => $newQty,
                'min_quantity' => $validated['min_quantity'] ?? $product->min_quantity,
                'updated_at' => now(),
            ], $extended);

            DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->update($update);

            $delta = round($newQty - $oldQty, 3);
            if (abs($delta) >= 0.001 && Schema::hasTable('stock_movements')) {
                $totalVal = Money::round(abs($delta) * $cost);
                DB::table('stock_movements')->insert([
                    'tenant_id' => $tenantId,
                    'product_id' => $id,
                    'movement_type' => $delta > 0 ? 'adjustment_in' : 'adjustment_out',
                    'quantity' => $delta,
                    'unit_cost' => $cost,
                    'total_cost' => $totalVal,
                    'balance_after' => $newQty,
                    'warehouse' => $update['warehouse'] ?? 'المستودع الرئيسي',
                    'source_type' => 'product_edit',
                    'source_id' => $id,
                    'movement_date' => date('Y-m-d'),
                    'notes' => t('تسوية كمية من بطاقة الصنف: ') . $validated['name'],
                    'created_at' => now(),
                ]);

                if ($totalVal >= 0.001) {
                    $lines = $delta > 0
                        ? [
                            ['role' => 'inventory', 'debit' => $totalVal, 'description' => 'زيادة كمية من بطاقة الصنف: ' . $validated['name']],
                            ['role' => 'retained_earnings', 'credit' => $totalVal, 'description' => 'مقابل تسوية كمية من بطاقة الصنف'],
                        ]
                        : [
                            ['role' => 'retained_earnings', 'debit' => $totalVal, 'description' => 'مقابل نقص كمية من بطاقة الصنف'],
                            ['role' => 'inventory', 'credit' => $totalVal, 'description' => 'نقص كمية من بطاقة الصنف: ' . $validated['name']],
                        ];
                    app(JournalService::class)->post(
                        $tenantId,
                        date('Y-m-d'),
                        'تسوية مخزون من بطاقة الصنف: ' . $validated['name'] . ' (' . ($product->code ?? $id) . ')',
                        $lines,
                        [
                            'source_type' => 'product_edit',
                            'source_id' => $id,
                            'posting_key' => 'product_edit:' . $id . ':' . uniqid('', true),
                        ]
                    );
                }
            }
        });

        if ($request->input('_redirect') === 'editor') {
            return redirect()->route('erp.products.editor', ['id' => $id])->with('success', t('تم تحديث بيانات الصنف بنجاح!'));
        }

        return redirect()->route('erp.products')->with('success', t('تم تحديث بيانات الصنف بنجاح!'));
    }

    public function deleteProduct(int $id)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$product) {
            return redirect()->route('erp.products')->with('error', t('الصنف غير موجود.'));
        }

        $hasInvoiceItems = Schema::hasTable('invoice_items')
            && DB::table('invoice_items')->where('product_id', $id)->exists();
        $hasMovements = Schema::hasTable('stock_movements')
            && DB::table('stock_movements')
                ->where('tenant_id', $tenantId)
                ->where('product_id', $id)
                ->whereNotIn('movement_type', ['opening_stock'])
                ->exists();

        if ($hasInvoiceItems || $hasMovements) {
            return redirect()->route('erp.products')->with('error', t('لا يمكن حذف صنف مرتبط بفواتير أو حركات مخزنية.'));
        }

        // QA-046: Never orphan an opening_stock GL journal or delete non-zero stock without reversing GL
        $openingJournal = Schema::hasTable('journal_entries')
            ? DB::table('journal_entries')
                ->where('tenant_id', $tenantId)
                ->where('source_posting_key', "opening_stock:{$id}")
                ->where('status', 'posted')
                ->first()
            : null;

        $qtyOnHand = round((float) ($product->quantity ?? 0), 3);
        if ($qtyOnHand > 0.0005 && !$openingJournal) {
            return redirect()->route('erp.products')->with(
                'error',
                t('لا يمكن حذف صنف برصيد مخزني غير صفري (:qty). يرجى تصفير الرصيد أولاً عبر مطابقة الجرد لضمان تطابق الأستاذ العام.', ['qty' => number_format($qtyOnHand, 3)])
            );
        }

        try {
            DB::transaction(function () use ($tenantId, $id, $product, $openingJournal): void {
                if ($openingJournal) {
                    app(JournalService::class)->reverse(
                        (int) $openingJournal->id,
                        'عكس الرصيد الافتتاحي عند حذف الصنف: ' . ($product->code ?? $id) . ' - ' . $product->name,
                        date('Y-m-d'),
                        true
                    );
                }

                if (Schema::hasTable('stock_movements')) {
                    DB::table('stock_movements')
                        ->where('tenant_id', $tenantId)
                        ->where('product_id', $id)
                        ->where('movement_type', 'opening_stock')
                        ->delete();
                }

                DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->delete();
            });
        } catch (AccountingException $e) {
            return redirect()->route('erp.products')->with('error', ErrorSanitizer::message($e));
        } catch (\Throwable $e) {
            return redirect()->route('erp.products')->with('error', ErrorSanitizer::message($e, 'products.delete'));
        }

        return redirect()->route('erp.products')->with('success', t('تم حذف الصنف بنجاح!'));
    }

    public function storeProduct(Request $request)
    {
        // Support alternate field names from the Item Master Card editor
        if (!$request->has('quantity') && $request->has('stock_qty')) {
            $request->merge(['quantity' => $request->input('stock_qty')]);
        }
        if (!$request->has('min_quantity') && $request->has('min_alert_qty')) {
            $request->merge(['min_quantity' => $request->input('min_alert_qty')]);
        }
        if (!$request->filled('category')) {
            $request->merge(['category' => 'عام']);
        }
        if (!$request->filled('unit')) {
            $request->merge(['unit' => 'قطعة']);
        }
        if (!$request->filled('warehouse')) {
            $request->merge(['warehouse' => 'المستودع الرئيسي']);
        }

        $validated = $request->validate([
            'code' => 'nullable|string|max:50',
            'name' => 'required|string|max:150',
            'name_en' => 'nullable|string|max:150',
            'print_name' => 'nullable|string|max:150',
            'brand' => 'nullable|string|max:120',
            'barcode' => 'nullable|string|max:80',
            'category' => 'required|string|max:80',
            'unit' => 'required|string|max:40',
            'warehouse' => 'required|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            'has_serial' => 'nullable|boolean',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'is_tax_exempt' => 'nullable|boolean',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'quantity' => 'required|numeric|min:0',
            'min_quantity' => 'required|numeric|min:0',
            'max_quantity' => 'nullable|numeric|min:0',
            'profit_factor' => 'nullable|numeric|min:0|max:1000',
            'batch_no' => 'nullable|string|max:60',
            'expiry_date' => 'nullable|date',
        ]);

        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;

        $code = trim((string) ($validated['code'] ?? ''));
        if ($code === '') {
            $seq = DB::table('products')->where('tenant_id', $tenantId)->count() + 1;
            $code = 'ITM-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            while (DB::table('products')->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
                $seq++;
                $code = 'ITM-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            }
        } elseif (DB::table('products')->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            return back()->withInput()->withErrors(['code' => t('رمز الصنف مستخدم مسبقاً في هذه المنشأة.')]);
        }

        $barcode = !empty($validated['barcode']) ? $validated['barcode'] : ('625' . rand(100000000, 999999999));
        $qty = round((float) $validated['quantity'], 3);
        $cost = Money::round((float) $validated['cost_price']);
        $extended = $this->buildExtendedProductFields($request, $validated, null);

        DB::transaction(function () use ($tenantId, $code, $barcode, $validated, $extended, $qty, $cost): void {
            $insert = array_merge([
                'tenant_id' => $tenantId,
                'code' => $code,
                'barcode' => $barcode,
                'name' => $validated['name'],
                'category' => $validated['category'],
                'unit' => $validated['unit'],
                'warehouse' => $validated['warehouse'],
                'cost_price' => $cost,
                'sale_price' => Money::round((float) $validated['sale_price']),
                'quantity' => $qty,
                'min_quantity' => round((float) $validated['min_quantity'], 3),
                'created_at' => now(),
                'updated_at' => now(),
            ], $extended);

            $productId = DB::table('products')->insertGetId($insert);

            if ($qty > 0 && Schema::hasTable('stock_movements')) {
                $totalVal = Money::round($qty * $cost);
                DB::table('stock_movements')->insert([
                    'tenant_id' => $tenantId,
                    'product_id' => $productId,
                    'movement_type' => 'opening_stock',
                    'quantity' => $qty,
                    'unit_cost' => $cost,
                    'total_cost' => $totalVal,
                    'balance_after' => $qty,
                    'warehouse' => $validated['warehouse'],
                    'source_type' => 'product',
                    'source_id' => $productId,
                    'movement_date' => date('Y-m-d'),
                    'notes' => t('رصيد افتتاحي للصنف: ') . $validated['name'],
                    'created_at' => now(),
                ]);

                if ($totalVal >= 0.001) {
                    try {
                        app(JournalService::class)->post(
                            $tenantId,
                            date('Y-m-d'),
                            'إثبات رصيد افتتاحي للمخزون: ' . $validated['name'] . ' (' . $code . ')',
                            [
                                ['role' => 'inventory', 'debit' => $totalVal, 'description' => $validated['name']],
                                ['role' => 'retained_earnings', 'credit' => $totalVal, 'description' => 'رصيد افتتاحي مخزون'],
                            ],
                            [
                                'source_type' => 'opening_stock',
                                'source_id' => $productId,
                                'posting_key' => "opening_stock:{$productId}",
                                'skip_period_check' => true,
                            ]
                        );
                    } catch (\Throwable) {
                        // Do not block product creation if custom chart lacks inventory/equity roles
                    }
                }
            }
        });

        return redirect()->route('erp.products')->with('success', t('تم إضافة الصنف بنجاح إلى المستودع!'));
    }

    // Contacts

    public function stockTransfer()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $costCenters = DB::table('cost_centers')->where('tenant_id', $tenantId)->get();
        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $warehouses = $this->resolveTenantWarehouses($tenantId);

        $transfersQuery = DB::table('stock_transfers');
        if (Schema::hasColumn('stock_transfers', 'tenant_id')) {
            $transfersQuery->where('tenant_id', $tenantId);
        }
        $nextTransferNo = ((int) $transfersQuery->count()) + 1;
        $recentTransfers = (clone $transfersQuery)->orderByDesc('id')->limit(15)->get();

        return view('erp.stock_transfer', compact('tenant', 'costCenters', 'products', 'nextTransferNo', 'warehouses', 'recentTransfers'));
    }

    public function storeStockTransfer(Request $request)
    {
        $validated = $request->validate([
            'transfer_no' => 'required|string|max:60',
            'transfer_date' => 'required|date',
            'from_warehouse' => 'required|string|max:120',
            'to_warehouse' => 'required|string|max:120|different:from_warehouse',
            'cost_center_id' => 'nullable|integer',
            'manual_ref' => 'nullable|string|max:100',
            'driver_name' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.code' => 'nullable|string|max:80',
            'items.*.name' => 'nullable|string|max:150',
            'items.*.unit' => 'nullable|string|max:40',
            'items.*.qty' => 'required|numeric|min:0.001',
            'items.*.expiry_date' => 'nullable|date',
        ], [
            'to_warehouse.different' => t('يجب أن يختلف المستودع المستلم عن المستودع المرسل.'),
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $allowNegative = InventoryService::pref('allow_negative_stock', '0', $tenantId) === '1';

        // Resolve and validate every item strictly inside this tenant before writing
        $resolvedItems = [];
        $requestedPerProduct = [];
        foreach ($validated['items'] as $idx => $item) {
            $qty = round(max(0.001, (float) ($item['qty'] ?? 1)), 3);
            $itemCode = trim((string) ($item['code'] ?? ''));
            $itemName = trim((string) ($item['name'] ?? ''));

            $prod = null;
            if (!empty($item['product_id'])) {
                $prod = DB::table('products')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $item['product_id'])
                    ->first();
            }
            if (!$prod && $itemCode !== '') {
                $prod = DB::table('products')
                    ->where('tenant_id', $tenantId)
                    ->where(function ($sub) use ($itemCode) {
                        $sub->where('code', $itemCode)->orWhere('barcode', $itemCode);
                    })
                    ->first();
            }
            if (!$prod && $itemName !== '') {
                $prod = DB::table('products')
                    ->where('tenant_id', $tenantId)
                    ->where('name', $itemName)
                    ->first();
            }

            if ($prod) {
                $requestedPerProduct[$prod->id] = ($requestedPerProduct[$prod->id] ?? 0.0) + $qty;
                if (!$allowNegative && $requestedPerProduct[$prod->id] > ((float) $prod->quantity) + 0.0005) {
                    return back()->withInput()->with('error', t('الرصيد المتاح للصنف (:name) غير كافٍ للمناقلة. المتاح: :avail، المطلوب: :req.', [
                        'name' => $prod->name,
                        'avail' => number_format((float) $prod->quantity, 3),
                        'req' => number_format($requestedPerProduct[$prod->id], 3),
                    ]));
                }
            }

            $finalName = $prod ? (string) $prod->name : ($itemName !== '' ? $itemName : t('مادة منقولة'));
            $resolvedItems[] = [
                'prod' => $prod,
                'name' => $finalName,
                'qty' => $qty,
                'unit' => trim((string) ($item['unit'] ?? ($prod->unit ?? t('قطعة')))) ?: t('قطعة'),
                'expiry_date' => !empty($item['expiry_date']) ? $item['expiry_date'] : null,
            ];
        }

        $transferNo = trim((string) $validated['transfer_no']);
        $hasTransferTenant = Schema::hasColumn('stock_transfers', 'tenant_id');
        $hasItemTenant = Schema::hasColumn('stock_transfer_items', 'tenant_id');
        $hasDriverName = Schema::hasColumn('stock_transfers', 'driver_name');

        // Ensure per-tenant transfer_no uniqueness (avoid composite unique collision)
        $existsQuery = DB::table('stock_transfers')->where('transfer_no', $transferNo);
        if ($hasTransferTenant) {
            $existsQuery->where('tenant_id', $tenantId);
        }
        if ($existsQuery->exists()) {
            $transferNo .= '-' . substr((string) time(), -4);
        }

        // Verify cost_center_id belongs to this tenant if provided
        $costCenterId = null;
        if (!empty($validated['cost_center_id'])) {
            $ccOk = DB::table('cost_centers')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['cost_center_id'])
                ->exists();
            if ($ccOk) {
                $costCenterId = (int) $validated['cost_center_id'];
            }
        }

        DB::transaction(function () use (
            $tenantId,
            $transferNo,
            $validated,
            $costCenterId,
            $resolvedItems,
            $hasTransferTenant,
            $hasItemTenant,
            $hasDriverName
        ): void {
            $header = [
                'transfer_no' => $transferNo,
                'transfer_date' => $validated['transfer_date'],
                'from_warehouse' => $validated['from_warehouse'],
                'to_warehouse' => $validated['to_warehouse'],
                'cost_center_id' => $costCenterId,
                'manual_ref' => $validated['manual_ref'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => 'completed',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if ($hasTransferTenant) {
                $header['tenant_id'] = $tenantId;
            }
            if ($hasDriverName) {
                $header['driver_name'] = isset($validated['driver_name']) && trim((string) $validated['driver_name']) !== ''
                    ? trim((string) $validated['driver_name'])
                    : null;
            }

            $transferId = DB::table('stock_transfers')->insertGetId($header);

            foreach ($resolvedItems as $row) {
                $prod = $row['prod'];
                $itemInsert = [
                    'stock_transfer_id' => $transferId,
                    'product_id' => $prod ? (int) $prod->id : null,
                    'product_name' => $row['name'],
                    'quantity' => $row['qty'],
                    'unit_name' => $row['unit'],
                    'expiry_date' => $row['expiry_date'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($hasItemTenant) {
                    $itemInsert['tenant_id'] = $tenantId;
                }
                DB::table('stock_transfer_items')->insert($itemInsert);

                if ($prod && Schema::hasTable('stock_movements')) {
                    $unitCost = (float) ($prod->cost_price ?? 0);
                    $totalCost = Money::round($row['qty'] * $unitCost);
                    $onHand = (float) ($prod->quantity ?? 0);
                    DB::table('stock_movements')->insert([
                        [
                            'tenant_id' => $tenantId,
                            'product_id' => $prod->id,
                            'movement_type' => 'transfer_out',
                            'quantity' => -$row['qty'],
                            'unit_cost' => $unitCost,
                            'total_cost' => $totalCost,
                            'balance_after' => $onHand,
                            'warehouse' => $validated['from_warehouse'],
                            'source_type' => 'stock_transfer',
                            'source_id' => $transferId,
                            'movement_date' => $validated['transfer_date'],
                            'notes' => $transferNo . ' → ' . $validated['to_warehouse'],
                            'created_at' => now(),
                        ],
                        [
                            'tenant_id' => $tenantId,
                            'product_id' => $prod->id,
                            'movement_type' => 'transfer_in',
                            'quantity' => $row['qty'],
                            'unit_cost' => $unitCost,
                            'total_cost' => $totalCost,
                            'balance_after' => $onHand,
                            'warehouse' => $validated['to_warehouse'],
                            'source_type' => 'stock_transfer',
                            'source_id' => $transferId,
                            'movement_date' => $validated['transfer_date'],
                            'notes' => $transferNo . ' ← ' . $validated['from_warehouse'],
                            'created_at' => now(),
                        ],
                    ]);
                }
            }
        });

        return redirect()->route('erp.transfers')->with('success', t('تم حفظ وترحيل سند المناقلة الداخلية بنجاح.'));
    }

    // Manufacturing & Production (سند إنتاج وتصنيع)

    public function dispatches()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        $dispatches = DB::table('dispatches')->where('tenant_id', $tenantId)->orderBy('id', 'desc')->get();
        $totalDeliveries = DB::table('dispatches')->where('tenant_id', $tenantId)->where('type', 'delivery_out')->count();
        $totalReceipts = DB::table('dispatches')->where('tenant_id', $tenantId)->where('type', 'receipt_in')->count();
        $inTransit = DB::table('dispatches')->where('tenant_id', $tenantId)->where('status', 'in_transit')->count();
        $warehouses = $this->resolveTenantWarehouses($tenantId);

        return view('erp.dispatches', compact('tenant', 'dispatches', 'totalDeliveries', 'totalReceipts', 'inTransit', 'warehouses'));
    }

    public function storeDispatch(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:delivery_out,receipt_in,branch_transfer,sales_order',
            'party_name' => 'required|string|max:150',
            'date' => 'required|date',
            'driver_name' => 'nullable|string|max:100',
            'vehicle_no' => 'nullable|string|max:50',
            'source_warehouse' => 'required|string|max:100',
            'dest_warehouse' => 'nullable|string|max:100',
            'total_qty' => 'required|numeric|min:0.001',
            'notes' => 'nullable|string|max:500',
        ]);

        $dispNo = 'DSP-' . date('Ymd') . '-' . rand(100, 999);

        DB::table('dispatches')->insert(array_merge($validated, [
            'tenant_id' => (int) $this->getTenant()->id,
            'dispatch_no' => $dispNo,
            'status' => 'delivered',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return redirect()->route('erp.dispatches')->with('success', t('تم إصدار وتوثيق الإرسالية بنجاح!'));
    }

    // 5. Cheques Management (إدارة الشيكات)

    public function productEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $allProducts = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'barcode', 'unit', 'warehouse', 'quantity', 'sale_price']);

        $editId = (int) $request->query('id', 0);
        $editProduct = $editId > 0
            ? DB::table('products')->where('tenant_id', $tenantId)->where('id', $editId)->first()
            : null;

        $nextCode = 'ITM-' . sprintf('%04d', $allProducts->count() + 1);
        while (DB::table('products')->where('tenant_id', $tenantId)->where('code', $nextCode)->exists()) {
            $nextNum = (int) substr($nextCode, 4) + 1;
            $nextCode = 'ITM-' . sprintf('%04d', $nextNum);
        }

        $warehouses = $this->resolveTenantWarehouses($tenantId);

        // Build live DB-backed prev/next/first/last navigation IDs
        $orderedIds = $allProducts->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
        $navIds = [
            'first' => $orderedIds[0] ?? null,
            'last' => $orderedIds ? $orderedIds[count($orderedIds) - 1] : null,
            'prev' => null,
            'next' => null,
        ];
        if ($editProduct && $orderedIds) {
            $pos = array_search((int) $editProduct->id, $orderedIds, true);
            if ($pos !== false) {
                $navIds['prev'] = $pos > 0 ? $orderedIds[$pos - 1] : null;
                $navIds['next'] = $pos < count($orderedIds) - 1 ? $orderedIds[$pos + 1] : null;
            }
        }

        // Live Tab 2 (Units): base unit + any persisted conversion units from custom_data
        $productUnits = [];
        if ($editProduct) {
            $productUnits[] = [
                'name' => (string) ($editProduct->unit ?: t('قطعة')),
                'factor' => 1.0,
                'barcode' => (string) ($editProduct->barcode ?? ''),
                'price' => (float) ($editProduct->sale_price ?? 0),
                'is_base' => true,
            ];
            if (!empty($editProduct->custom_data)) {
                $decoded = json_decode((string) $editProduct->custom_data, true);
                if (is_array($decoded) && !empty($decoded['units']) && is_array($decoded['units'])) {
                    foreach ($decoded['units'] as $u) {
                        if (!empty($u['name'])) {
                            $productUnits[] = [
                                'name' => (string) $u['name'],
                                'factor' => (float) ($u['factor'] ?? 1),
                                'barcode' => (string) ($u['barcode'] ?? ''),
                                'price' => (float) ($u['price'] ?? 0),
                                'is_base' => false,
                            ];
                        }
                    }
                }
            }
        }

        // Live Tab 3 (Warehouse Availability): real DB movements + active stock_reservations (ZERO mock rows!)
        $warehouseAvailability = [];
        if ($editProduct) {
            $reservedTotal = Schema::hasTable('stock_reservations')
                ? (float) DB::table('stock_reservations')
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $editProduct->id)
                    ->where('status', 'active')
                    ->sum('qty')
                : 0.0;

            $byWh = Schema::hasTable('stock_movements')
                ? DB::table('stock_movements')
                    ->where('tenant_id', $tenantId)
                    ->where('product_id', $editProduct->id)
                    ->select('warehouse', DB::raw('ROUND(SUM(quantity), 3) as qty'))
                    ->groupBy('warehouse')
                    ->get()
                : collect();

            if ($byWh->isNotEmpty()) {
                foreach ($byWh as $idx => $row) {
                    $whName = trim((string) ($row->warehouse ?? '')) ?: ($editProduct->warehouse ?? t('المستودع الرئيسي'));
                    $actual = round((float) $row->qty, 3);
                    $res = $idx === 0 ? round($reservedTotal, 3) : 0.0;
                    $warehouseAvailability[] = [
                        'warehouse' => $whName,
                        'actual' => $actual,
                        'reserved' => $res,
                        'available' => round(max(0.0, $actual - $res), 3),
                    ];
                }
            } else {
                $actual = round((float) ($editProduct->quantity ?? 0), 3);
                $warehouseAvailability[] = [
                    'warehouse' => (string) ($editProduct->warehouse ?? t('المستودع الرئيسي')),
                    'actual' => $actual,
                    'reserved' => round($reservedTotal, 3),
                    'available' => round(max(0.0, $actual - $reservedTotal), 3),
                ];
            }
        } else {
            // New product view: show tenant's real warehouses summary (0 rows if no products yet)
            $whSummary = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->select('warehouse', DB::raw('COUNT(*) as items_count'), DB::raw('ROUND(SUM(quantity), 3) as total_qty'))
                ->groupBy('warehouse')
                ->get();
            foreach ($whSummary as $row) {
                $whName = trim((string) ($row->warehouse ?? '')) ?: t('المستودع الرئيسي');
                $actual = round((float) $row->total_qty, 3);
                $warehouseAvailability[] = [
                    'warehouse' => $whName,
                    'actual' => $actual,
                    'reserved' => 0.0,
                    'available' => $actual,
                    'items_count' => (int) $row->items_count,
                ];
            }
        }

        return view('erp.product_editor', compact(
            'tenant',
            'nextCode',
            'editProduct',
            'allProducts',
            'warehouses',
            'navIds',
            'productUnits',
            'warehouseAvailability'
        ));
    }

    // Customer Detailed Account Statement (كشف حساب عميل تفصيلي)

    public function stockCount()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('code')->get();
        $warehouses = $this->resolveTenantWarehouses($tenantId);
        $activeWarehouse = $warehouses[0] ?? t('المستودع الرئيسي');

        return view('erp.stock_count', compact('tenant', 'products', 'warehouses', 'activeWarehouse'));
    }

    public function reconcileStockCount(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $counts = $request->input('counts', []);
        $products = DB::table('products')->where('tenant_id', $tenantId)->get()->keyBy('id');
        $totalVarValue = 0.0;
        $changed = [];

        foreach ($counts as $productId => $actualQtyRaw) {
            $pid = (int) $productId;
            if (!$products->has($pid) || $actualQtyRaw === '' || $actualQtyRaw === null) {
                continue;
            }
            $prod = $products->get($pid);
            $actualQty = max(0.0, round((float) $actualQtyRaw, 3));
            $diffQty = round($actualQty - (float) $prod->quantity, 3);
            if (abs($diffQty) < 0.0005) {
                continue;
            }
            $unitCost = (float) ($prod->cost_price ?? 0);
            $diffVal = Money::round($diffQty * $unitCost);
            $totalVarValue = Money::round($totalVarValue + $diffVal);
            $changed[] = ['product' => $prod, 'actual' => $actualQty, 'diff_qty' => $diffQty, 'diff_val' => $diffVal, 'unit_cost' => $unitCost];
        }

        DB::transaction(function () use ($tenantId, $changed, $totalVarValue): void {
            foreach ($changed as $c) {
                DB::table('products')->where('tenant_id', $tenantId)->where('id', $c['product']->id)->update([
                    'quantity' => $c['actual'],
                    'updated_at' => now(),
                ]);
                if (Schema::hasTable('stock_movements')) {
                    DB::table('stock_movements')->insert([
                        'tenant_id' => $tenantId,
                        'product_id' => $c['product']->id,
                        'movement_type' => $c['diff_qty'] > 0 ? 'adjustment_in' : 'adjustment_out',
                        'quantity' => $c['diff_qty'],
                        'unit_cost' => $c['unit_cost'],
                        'total_cost' => abs($c['diff_val']),
                        'balance_after' => $c['actual'],
                        'warehouse' => $c['product']->warehouse ?? 'المستودع الرئيسي',
                        'source_type' => 'stock_count',
                        'source_id' => null,
                        'movement_date' => date('Y-m-d'),
                        'notes' => 'تسوية جرد فعلي',
                        'created_at' => now(),
                    ]);
                }
            }

            if (abs($totalVarValue) >= 0.001) {
                $absVal = Money::round(abs($totalVarValue));
                $lines = $totalVarValue > 0
                    ? [
                        ['role' => 'inventory', 'debit' => $absVal, 'description' => 'فائض جرد مخزون'],
                        ['role' => 'cogs', 'credit' => $absVal, 'description' => 'تسوية فائض جرد مخزون'],
                    ]
                    : [
                        ['role' => 'cogs', 'debit' => $absVal, 'description' => 'عجز جرد مخزون'],
                        ['role' => 'inventory', 'credit' => $absVal, 'description' => 'تسوية عجز جرد مخزون'],
                    ];
                app(JournalService::class)->post(
                    $tenantId,
                    date('Y-m-d'),
                    'تسوية مطابقة الجرد الفعلي للمستودع',
                    $lines,
                    ['source_type' => 'stock_count', 'posting_key' => 'stock_count:' . $tenantId . ':' . uniqid()]
                );
            }
        });

        return redirect()->route('erp.stock_count')->with('success', t('تمت مطابقة الجرد الفعلي للمستودع وتوليد سند التسوية آلياً!'));
    }

    // 3. Fixed Assets & Depreciation Card (بطاقة الأصول الثابتة واحتساب الإهلاك)

    public function lookupProductByBarcode(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);

        $query = trim((string) $request->get('q', ''));
        if (!$query) {
            return response()->json(['found' => false, 'message' => t('الباركود أو رمز QR فارغ')]);
        }

        // Clean query: in case QR code contains JSON payload
        if (str_starts_with($query, '{') && str_ends_with($query, '}')) {
            $decoded = json_decode($query, true);
            if ($decoded && isset($decoded['barcode'])) {
                $query = (string) $decoded['barcode'];
            } elseif ($decoded && isset($decoded['code'])) {
                $query = (string) $decoded['code'];
            } elseif ($decoded && isset($decoded['id'])) {
                $query = (string) $decoded['id'];
            }
        }

        // Primary Exact Match scoped strictly to the authenticated tenant
        $product = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->where(function ($sub) use ($query) {
                $sub->where('barcode', $query)
                    ->orWhere('code', $query);
            })
            ->first();

        // Secondary Match: If query is numeric and matches ID
        if (!$product && is_numeric($query)) {
            $product = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $query)
                ->first();
        }

        // Tertiary Match: Substring or normalized match within tenant
        if (!$product) {
            $product = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where(function ($sub) use ($query) {
                    $sub->where('barcode', 'like', "%{$query}%")
                        ->orWhere('code', 'like', "%{$query}%")
                        ->orWhere('name', 'like', "%{$query}%");
                })
                ->first();
        }

        if ($product) {
            $defaultTax = (float) ($tenant->tax_rate ?? 16.0);
            $isExempt = !empty($product->is_tax_exempt);
            $itemTaxRate = $isExempt
                ? 0.0
                : (isset($product->tax_rate) && $product->tax_rate !== null ? (float) $product->tax_rate : $defaultTax);

            return response()->json([
                'found' => true,
                'product' => [
                    'id' => (int) $product->id,
                    'code' => $product->code,
                    'barcode' => $product->barcode,
                    'name' => $product->name,
                    'name_en' => $product->name_en ?? null,
                    'sale_price' => (float) $product->sale_price,
                    'cost_price' => (float) ($product->cost_price ?? 0),
                    'unit' => $product->unit ?? t('قطعة'),
                    'quantity' => (float) $product->quantity,
                    'warehouse' => $product->warehouse ?? t('المستودع الرئيسي'),
                    'tax_rate' => $itemTaxRate,
                    'is_tax_exempt' => $isExempt,
                    'expiry_date' => $product->expiry_date ?? null,
                ],
            ]);
        }

        return response()->json([
            'found' => false,
            'scanned_code' => $query,
            'message' => t('لم يتم العثور على صنف مطابق بالباركود أو رمز الـ QR: :code', ['code' => $query]),
        ]);
    }
}
