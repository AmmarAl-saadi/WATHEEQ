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

    public function openapi(): JsonResponse
    {
        return response()->json([
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'WATHEEQ ERP REST API v1',
                'version' => '1.0.0',
                'description' => 'Versioned JSON API for WATHEEQ Jordan ERP (Accounts, Invoices, Products, Customers).',
            ],
            'servers' => [
                ['url' => url('/api/v1')],
            ],
            'paths' => [
                '/health' => ['get' => ['summary' => 'API Health Check', 'responses' => ['200' => ['description' => 'OK']]]],
                '/accounts' => ['get' => ['summary' => 'List Chart of Accounts', 'responses' => ['200' => ['description' => 'Account list']]]],
                '/invoices' => ['get' => ['summary' => 'List Invoices', 'responses' => ['200' => ['description' => 'Invoice list']]]],
                '/products' => ['get' => ['summary' => 'List Products', 'responses' => ['200' => ['description' => 'Product list']]]],
                '/customers' => ['get' => ['summary' => 'List Customers', 'responses' => ['200' => ['description' => 'Customer list']]]],
                '/quotations' => ['get' => ['summary' => 'List Quotations', 'responses' => ['200' => ['description' => 'Quotation list']]]],
                '/sales-orders' => ['get' => ['summary' => 'List Sales Orders', 'responses' => ['200' => ['description' => 'Sales Order list']]]],
                '/bank-transactions' => ['get' => ['summary' => 'List Bank Transactions', 'responses' => ['200' => ['description' => 'Bank Transaction list']]]],
            ],
        ]);
    }

    public function quotations(): JsonResponse
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $rows = DB::table('quotations')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        return response()->json(['tenant_id' => $tenantId, 'count' => $rows->count(), 'data' => $rows]);
    }

    public function salesOrders(): JsonResponse
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $rows = DB::table('sales_orders')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        return response()->json(['tenant_id' => $tenantId, 'count' => $rows->count(), 'data' => $rows]);
    }

    public function bankTransactions(): JsonResponse
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $rows = DB::table('bank_transactions')->where('tenant_id', $tenantId)->orderByDesc('id')->limit(100)->get();
        return response()->json(['tenant_id' => $tenantId, 'count' => $rows->count(), 'data' => $rows]);
    }
}
