<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ApiV1Controller extends Controller
{
    use ResolvesTenant;

    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'Watheeq ERP API v1',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function accounts(): JsonResponse
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $accounts = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->orderBy('code', 'asc')
            ->get(['id', 'code', 'name', 'type', 'balance', 'currency']);

        return response()->json([
            'tenant_id' => $tenantId,
            'count' => $accounts->count(),
            'data' => $accounts,
        ]);
    }

    public function invoices(): JsonResponse
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $invoices = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->limit(100)
            ->get(['id', 'invoice_no', 'type', 'date', 'grand_total', 'status', 'jofotara_status']);

        return response()->json([
            'tenant_id' => $tenantId,
            'count' => $invoices->count(),
            'data' => $invoices,
        ]);
    }

    public function products(): JsonResponse
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $products = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->limit(100)
            ->get(['id', 'code', 'barcode', 'name', 'sale_price', 'cost_price', 'quantity']);

        return response()->json([
            'tenant_id' => $tenantId,
            'count' => $products->count(),
            'data' => $products,
        ]);
    }

    public function customers(): JsonResponse
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $customers = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['customer', 'both'])
            ->orderBy('id', 'desc')
            ->limit(100)
            ->get(['id', 'code', 'name', 'phone', 'balance']);

        return response()->json([
            'tenant_id' => $tenantId,
            'count' => $customers->count(),
            'data' => $customers,
        ]);
    }
}
