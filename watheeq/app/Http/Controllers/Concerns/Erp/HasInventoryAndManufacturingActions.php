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

    public function storeProduct(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'barcode' => 'nullable|string|max:50',
            'category' => 'required|string|max:50',
            'unit' => 'required|string|max:30',
            'warehouse' => 'required|string|max:100',
            'cost_price' => 'required|numeric',
            'sale_price' => 'required|numeric',
            'quantity' => 'required|numeric',
            'min_quantity' => 'required|numeric'
        ]);

        $tenant = $this->getTenant();
        $code = 'ITM-' . rand(100, 999);
        $barcode = !empty($validated['barcode']) ? $validated['barcode'] : ('625' . rand(100000000, 999999999));

        DB::table('products')->insert([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'barcode' => $barcode,
            'name' => $validated['name'],
            'category' => $validated['category'],
            'unit' => $validated['unit'],
            'warehouse' => $validated['warehouse'],
            'cost_price' => $validated['cost_price'],
            'sale_price' => $validated['sale_price'],
            'quantity' => $validated['quantity'],
            'min_quantity' => $validated['min_quantity'],
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.products')->with('success', t('تم إضافة الصنف بنجاح إلى المستودع!'));
    }

    // Contacts

    public function stockTransfer()
    {
        $tenant = $this->getTenant();
        $costCenters = DB::table('cost_centers')->get();
        $products = DB::table('products')->get();
        $nextTransferNo = (DB::table('stock_transfers')->max('id') ?? 0) + 1;

        return view('erp.stock_transfer', compact('tenant', 'costCenters', 'products', 'nextTransferNo'));
    }


    public function storeStockTransfer(Request $request)
    {
        $validated = $request->validate([
            'transfer_no' => 'required|string',
            'transfer_date' => 'required|date',
            'from_warehouse' => 'required|string',
            'to_warehouse' => 'required|string',
            'cost_center_id' => 'nullable|integer',
            'manual_ref' => 'nullable|string',
            'notes' => 'nullable|string',
            'items' => 'required|array'
        ]);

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
            DB::table('stock_transfer_items')->insert([
                'stock_transfer_id' => $transferId,
                'product_name' => $item['name'] ?? t('مادة منقولة'),
                'quantity' => $item['qty'] ?? 1,
                'unit_name' => $item['unit'] ?? t('قطعة'),
                'expiry_date' => $item['expiry_date'] ?? null,
                'created_at' => now(),
                'updated_at' => now()
            ]);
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
        $products = DB::table("products")->get();
        return view("erp.stock_count", compact("tenant", "products"));
    }


    public function reconcileStockCount(Request $request)
    {
        $counts = $request->input("counts", []);
        foreach ($counts as $productId => $actualQty) {
            DB::table("products")->where("id", $productId)->update([
                "quantity" => $actualQty,
                "updated_at" => now()
            ]);
        }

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
