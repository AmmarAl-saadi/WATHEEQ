<?php

namespace App\Http\Controllers\Concerns\Erp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\JoFotaraService;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\DocumentNumberService;
use App\Services\Accounting\AccountingException;
use App\Support\ErrorSanitizer;

trait HasInventoryAndManufacturingActions
{
    public function products()
    {
        $tenant = $this->getTenant();
        $products = DB::table('products')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')
            ->paginate(config('pagination.per_page'))->withQueryString();
        // Summary cards are query aggregates, so they describe the whole warehouse.
        $productStats = [
            'count' => DB::table('products')->where('tenant_id', $tenant->id)->count(),
            'cost_value' => (float) DB::table('products')->where('tenant_id', $tenant->id)->sum(DB::raw('cost_price * quantity')),
            'sale_value' => (float) DB::table('products')->where('tenant_id', $tenant->id)->sum(DB::raw('sale_price * quantity')),
            'low_stock' => DB::table('products')->where('tenant_id', $tenant->id)->whereColumn('quantity', '<=', 'min_quantity')->count(),
        ];
        return view('erp.products', compact('tenant', 'products', 'productStats'));
    }

    // Store Product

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
            $zip = new \ZipArchive();
            if ($zip->open($file->getRealPath()) === true) {
                $shared = [];
                if (($ssXml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                    $sx = @simplexml_load_string($ssXml);
                    if ($sx && isset($sx->si)) {
                        foreach ($sx->si as $si) {
                            $shared[] = (string) ($si->t ?? '');
                        }
                    }
                }
                $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
                if ($sheetXml !== false) {
                    $sx = @simplexml_load_string($sheetXml);
                    if ($sx && isset($sx->sheetData->row)) {
                        foreach ($sx->sheetData->row as $rowNode) {
                            $r = [];
                            foreach ($rowNode->c as $c) {
                                $val = (string) ($c->v ?? '');
                                if ((string) ($c['t'] ?? '') === 's' && isset($shared[(int) $val])) {
                                    $val = $shared[(int) $val];
                                }
                                $r[] = trim($val);
                            }
                            if (array_filter($r, fn ($v) => $v !== '')) {
                                $rows[] = $r;
                            }
                        }
                    }
                }
                $zip->close();
            }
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
        foreach ($rows as $r) {
            $code = trim((string) ($r[0] ?? ''));
            $barcode = trim((string) ($r[1] ?? ''));
            $name = trim((string) ($r[2] ?? ''));
            if ($name === '') {
                continue;
            }
            $category = trim((string) ($r[3] ?? 'عام')) ?: 'عام';
            $unit = trim((string) ($r[4] ?? 'حبة')) ?: 'حبة';
            $costPrice = max(0, (float) ($r[5] ?? 0));
            $salePrice = max(0, (float) ($r[6] ?? 0));
            $qty = max(0, (float) ($r[7] ?? 0));
            $minQty = max(0, (float) ($r[8] ?? 5));

            if ($code === '') {
                $code = 'PRD-' . rand(10000, 99999);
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
                DB::table('products')->where('id', $existing->id)->update([
                    'name' => $name,
                    'barcode' => $barcode !== '' ? $barcode : $existing->barcode,
                    'category' => $category,
                    'unit' => $unit,
                    'cost_price' => $costPrice,
                    'sale_price' => $salePrice,
                    'quantity' => $qty,
                    'min_quantity' => $minQty,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('products')->insert([
                    'tenant_id' => $tenantId,
                    'code' => $code,
                    'barcode' => $barcode !== '' ? $barcode : null,
                    'name' => $name,
                    'category' => $category,
                    'unit' => $unit,
                    'warehouse' => 'المستودع الرئيسي',
                    'cost_price' => $costPrice,
                    'sale_price' => $salePrice,
                    'quantity' => $qty,
                    'min_quantity' => $minQty,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $imported++;
        }

        return redirect()->route('erp.products')->with('success', t('تم استيراد :count صنف بنجاح!', ['count' => $imported]));
    }

    public function updateProduct(Request $request, int $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'barcode' => 'nullable|string|max:80',
            'category' => 'nullable|string|max:80',
            'unit' => 'nullable|string|max:40',
            'cost_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'quantity' => 'required|numeric|min:0',
            'min_quantity' => 'nullable|numeric|min:0',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $product = DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->first();
        if (!$product) {
            return redirect()->route('erp.products')->with('error', t('الصنف غير موجود.'));
        }

        $oldQty = round((float) ($product->quantity ?? 0), 3);
        $newQty = round((float) $validated['quantity'], 3);
        $cost = \App\Services\Accounting\Money::round((float) $validated['cost_price']);

        DB::transaction(function () use ($tenantId, $id, $product, $validated, $oldQty, $newQty, $cost): void {
            DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->update([
                'name' => $validated['name'],
                'barcode' => $validated['barcode'] ?? $product->barcode,
                'category' => $validated['category'] ?? $product->category,
                'unit' => $validated['unit'] ?? $product->unit,
                'cost_price' => $cost,
                'sale_price' => \App\Services\Accounting\Money::round((float) $validated['sale_price']),
                'quantity' => $newQty,
                'min_quantity' => $validated['min_quantity'] ?? $product->min_quantity,
                'updated_at' => now(),
            ]);

            $delta = round($newQty - $oldQty, 3);
            if (abs($delta) >= 0.001 && Schema::hasTable('stock_movements')) {
                $totalVal = \App\Services\Accounting\Money::round(abs($delta) * $cost);
                DB::table('stock_movements')->insert([
                    'tenant_id' => $tenantId,
                    'product_id' => $id,
                    'movement_type' => $delta > 0 ? 'adjustment_in' : 'adjustment_out',
                    'quantity' => $delta,
                    'unit_cost' => $cost,
                    'total_cost' => $totalVal,
                    'balance_after' => $newQty,
                    'warehouse' => $product->warehouse ?? 'المستودع الرئيسي',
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
                    app(\App\Services\Accounting\JournalService::class)->post(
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

        DB::table('products')->where('tenant_id', $tenantId)->where('id', $id)->delete();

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
            'barcode' => 'nullable|string|max:50',
            'category' => 'required|string|max:50',
            'unit' => 'required|string|max:30',
            'warehouse' => 'required|string|max:100',
            'cost_price' => 'required|numeric|min:0',
            'sale_price' => 'required|numeric|min:0',
            'quantity' => 'required|numeric|min:0',
            'min_quantity' => 'required|numeric|min:0',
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
        $cost = \App\Services\Accounting\Money::round((float) $validated['cost_price']);

        DB::transaction(function () use ($tenantId, $code, $barcode, $validated, $qty, $cost): void {
            $insert = [
                'tenant_id' => $tenantId,
                'code' => $code,
                'barcode' => $barcode,
                'name' => $validated['name'],
                'category' => $validated['category'],
                'unit' => $validated['unit'],
                'warehouse' => $validated['warehouse'],
                'cost_price' => $cost,
                'sale_price' => \App\Services\Accounting\Money::round((float) $validated['sale_price']),
                'quantity' => $qty,
                'min_quantity' => round((float) $validated['min_quantity'], 3),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (Schema::hasColumn('products', 'batch_no') && isset($validated['batch_no'])) {
                $insert['batch_no'] = $validated['batch_no'];
            }
            if (Schema::hasColumn('products', 'expiry_date') && isset($validated['expiry_date'])) {
                $insert['expiry_date'] = $validated['expiry_date'];
            }
            $productId = DB::table('products')->insertGetId($insert);

            if ($qty > 0 && Schema::hasTable('stock_movements')) {
                $totalVal = \App\Services\Accounting\Money::round($qty * $cost);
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
                        app(\App\Services\Accounting\JournalService::class)->post(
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
        $products = DB::table('products')->where('tenant_id', $tenantId)->get();
        $nextTransferNo = (DB::table('stock_transfers')->max('id') ?? 0) + 1;

        return view('erp.stock_transfer', compact('tenant', 'costCenters', 'products', 'nextTransferNo'));
    }


    public function storeStockTransfer(Request $request)
    {
        $validated = $request->validate([
            'transfer_no' => 'required|string',
            'transfer_date' => 'required|date',
            'from_warehouse' => 'required|string',
            'to_warehouse' => 'required|string|different:from_warehouse',
            'cost_center_id' => 'nullable|integer',
            'manual_ref' => 'nullable|string',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1'
        ], [
            'to_warehouse.different' => t('يجب أن يختلف المستودع المستلم عن المستودع المرسل.'),
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);

        $transferId = DB::table('stock_transfers')->insertGetId([
            'transfer_no' => $validated['transfer_no'],
            'transfer_date' => $validated['transfer_date'],
            'from_warehouse' => $validated['from_warehouse'],
            'to_warehouse' => $validated['to_warehouse'],
            'cost_center_id' => $validated['cost_center_id'] ?? null,
            'manual_ref' => $validated['manual_ref'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        foreach ($validated['items'] as $item) {
            $qty = max(0.001, (float) ($item['qty'] ?? 1));
            $itemName = trim((string) ($item['name'] ?? t('مادة منقولة')));
            DB::table('stock_transfer_items')->insert([
                'stock_transfer_id' => $transferId,
                'product_name' => $itemName,
                'quantity' => $qty,
                'unit_name' => $item['unit'] ?? t('قطعة'),
                'expiry_date' => $item['expiry_date'] ?? null,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            // Record paired stock_movements (transfer_out + transfer_in) for matched tenant product
            $prod = null;
            if (!empty($item['product_id'])) {
                $prod = DB::table('products')->where('tenant_id', $tenantId)->where('id', (int) $item['product_id'])->first();
            }
            if (!$prod && $itemName !== '') {
                $prod = DB::table('products')->where('tenant_id', $tenantId)->where('name', $itemName)->first();
            }
            if ($prod && Schema::hasTable('stock_movements')) {
                $unitCost = (float) ($prod->cost_price ?? 0);
                $totalCost = \App\Services\Accounting\Money::round($qty * $unitCost);
                $onHand = (float) ($prod->quantity ?? 0);
                DB::table('stock_movements')->insert([
                    [
                        'tenant_id' => $tenantId,
                        'product_id' => $prod->id,
                        'movement_type' => 'transfer_out',
                        'quantity' => -$qty,
                        'unit_cost' => $unitCost,
                        'total_cost' => $totalCost,
                        'balance_after' => $onHand,
                        'warehouse' => $validated['from_warehouse'],
                        'source_type' => 'stock_transfer',
                        'source_id' => $transferId,
                        'movement_date' => $validated['transfer_date'],
                        'notes' => $validated['transfer_no'] . ' → ' . $validated['to_warehouse'],
                        'created_at' => now(),
                    ],
                    [
                        'tenant_id' => $tenantId,
                        'product_id' => $prod->id,
                        'movement_type' => 'transfer_in',
                        'quantity' => $qty,
                        'unit_cost' => $unitCost,
                        'total_cost' => $totalCost,
                        'balance_after' => $onHand,
                        'warehouse' => $validated['to_warehouse'],
                        'source_type' => 'stock_transfer',
                        'source_id' => $transferId,
                        'movement_date' => $validated['transfer_date'],
                        'notes' => $validated['transfer_no'] . ' ← ' . $validated['from_warehouse'],
                        'created_at' => now(),
                    ],
                ]);
            }
        }

        return redirect()->route('erp.transfers')->with('success', t('تم حفظ وترحيل سند المناقلة الداخلية بنجاح.'));
    }

    // Manufacturing & Production (سند إنتاج وتصنيع)

    public function dispatches()
    {
        $tenant = $this->getTenant();
        $dispatches = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->orderBy("id", "desc")->get();
        $totalDeliveries = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->where("type", "delivery_out")->count();
        $totalReceipts = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->where("type", "receipt_in")->count();
        $inTransit = DB::table("dispatches")->where("tenant_id", $this->getTenant()->id)->where("status", "in_transit")->count();

        return view("erp.dispatches", compact("tenant", "dispatches", "totalDeliveries", "totalReceipts", "inTransit"));
    }


    public function storeDispatch(Request $request)
    {
        $validated = $request->validate([
            "type" => "required|in:delivery_out,receipt_in,branch_transfer,sales_order",
            "party_name" => "required|string|max:150",
            "date" => "required|date",
            "driver_name" => "nullable|string|max:100",
            "vehicle_no" => "nullable|string|max:50",
            "source_warehouse" => "required|string|max:100",
            "dest_warehouse" => "nullable|string|max:100",
            "total_qty" => "required|numeric|min:0.01",
            "notes" => "nullable|string|max:500"
        ]);

        $dispNo = "DSP-" . date("Ymd") . "-" . rand(100, 999);

        DB::table("dispatches")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "dispatch_no" => $dispNo,
            "status" => "delivered",
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.dispatches")->with("success", t("تم إصدار وتوثيق الإرسالية بنجاح!"));
    }

    // 5. Cheques Management (إدارة الشيكات)

    public function productEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $nextCode = "ITM-" . sprintf("%04d", DB::table("products")->where("tenant_id", $tenantId)->count() + 1);

        return view("erp.product_editor", compact("tenant", "nextCode"));
    }




    // Customer Detailed Account Statement (كشف حساب عميل تفصيلي)

    public function stockCount()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $products = DB::table("products")->where("tenant_id", $tenantId)->orderBy("code")->get();
        return view("erp.stock_count", compact("tenant", "products"));
    }


    public function reconcileStockCount(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $counts = $request->input("counts", []);
        $products = DB::table("products")->where("tenant_id", $tenantId)->get()->keyBy("id");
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
            $diffVal = \App\Services\Accounting\Money::round($diffQty * $unitCost);
            $totalVarValue = \App\Services\Accounting\Money::round($totalVarValue + $diffVal);
            $changed[] = ['product' => $prod, 'actual' => $actualQty, 'diff_qty' => $diffQty, 'diff_val' => $diffVal, 'unit_cost' => $unitCost];
        }

        DB::transaction(function () use ($tenantId, $changed, $totalVarValue): void {
            foreach ($changed as $c) {
                DB::table("products")->where("tenant_id", $tenantId)->where("id", $c['product']->id)->update([
                    "quantity" => $c['actual'],
                    "updated_at" => now()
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
                $absVal = \App\Services\Accounting\Money::round(abs($totalVarValue));
                $lines = $totalVarValue > 0
                    ? [
                        ['role' => 'inventory', 'debit' => $absVal, 'description' => 'فائض جرد مخزون'],
                        ['role' => 'cogs', 'credit' => $absVal, 'description' => 'تسوية فائض جرد مخزون'],
                    ]
                    : [
                        ['role' => 'cogs', 'debit' => $absVal, 'description' => 'عجز جرد مخزون'],
                        ['role' => 'inventory', 'credit' => $absVal, 'description' => 'تسوية عجز جرد مخزون'],
                    ];
                app(\App\Services\Accounting\JournalService::class)->post(
                    $tenantId,
                    date('Y-m-d'),
                    'تسوية مطابقة الجرد الفعلي للمستودع',
                    $lines,
                    ['source_type' => 'stock_count', 'posting_key' => 'stock_count:' . $tenantId . ':' . uniqid()]
                );
            }
        });

        return redirect()->route("erp.stock_count")->with("success", t("تمت مطابقة الجرد الفعلي للمستودع وتوليد سند التسوية آلياً!"));
    }

    // 3. Fixed Assets & Depreciation Card (بطاقة الأصول الثابتة واحتساب الإهلاك)

    public function lookupProductByBarcode(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $query = trim($request->get('q', ''));
        if (!$query) {
            return response()->json(['found' => false, 'message' => t('الباركود أو رمز QR فارغ')]);
        }

        // Clean query: in case QR code contains JSON payload
        if (str_starts_with($query, '{') && str_ends_with($query, '}')) {
            $decoded = json_decode($query, true);
            if ($decoded && isset($decoded['barcode'])) {
                $query = $decoded['barcode'];
            } elseif ($decoded && isset($decoded['code'])) {
                $query = $decoded['code'];
            } elseif ($decoded && isset($decoded['id'])) {
                $query = $decoded['id'];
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
                ->where('id', (int)$query)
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
            return response()->json([
                'found' => true,
                'product' => [
                    'id' => (int) $product->id,
                    'code' => $product->code,
                    'barcode' => $product->barcode,
                    'name' => $product->name,
                    'sale_price' => (float) $product->sale_price,
                    'cost_price' => (float) ($product->cost_price ?? 0),
                    'unit' => $product->unit ?? t('قطعة'),
                    'quantity' => (int) $product->quantity,
                    'warehouse' => $product->warehouse ?? t('المستودع الرئيسي')
                ]
            ]);
        }

        return response()->json([
            'found' => false,
            'scanned_code' => $query,
            'message' => t('لم يتم العثور على صنف مطابق بالباركود أو رمز الـ QR: :code', ['code' => $query])
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // Visual Admin Panel & User Interface Customization Engine
    // ─────────────────────────────────────────────────────────────


}
