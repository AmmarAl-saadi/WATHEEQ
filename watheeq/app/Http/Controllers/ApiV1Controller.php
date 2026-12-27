<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\AuditService;
use App\Services\Platform\ApiWriteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versioned read API (§14-01 / §14-02).
 *
 * Every response carries the tenant scope, paging metadata and the correlation
 * id used by the audit log, so a failed integration call can be traced back to
 * one server-side audit row.
 */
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

    public function accounts(Request $request): JsonResponse
    {
        return $this->paginated($request, 'accounts', ['id', 'code', 'name', 'type', 'balance', 'currency']);
    }

    public function invoices(Request $request): JsonResponse
    {
        return $this->paginated($request, 'invoices', ['id', 'invoice_no', 'type', 'date', 'grand_total', 'status', 'jofotara_status']);
    }

    public function products(Request $request): JsonResponse
    {
        return $this->paginated($request, 'products', ['id', 'code', 'barcode', 'name', 'sale_price', 'cost_price', 'quantity']);
    }

    public function customers(Request $request): JsonResponse
    {
        return $this->paginated($request, 'contacts', ['id', 'code', 'name', 'phone', 'balance'], ['type' => ['customer', 'both']]);
    }

    public function quotations(Request $request): JsonResponse
    {
        return $this->paginated($request, 'quotations');
    }

    public function salesOrders(Request $request): JsonResponse
    {
        return $this->paginated($request, 'sales_orders');
    }

    public function bankTransactions(Request $request): JsonResponse
    {
        return $this->paginated($request, 'bank_transactions');
    }

    /** §14-01 — journal entries with their lines. */
    public function journals(Request $request): JsonResponse
    {
        $tenantId = $this->tenantId();

        if (!Schema::hasTable('journal_entries')) {
            return $this->emptyResponse($tenantId);
        }

        $query = DB::table('journal_entries')->where('tenant_id', $tenantId);
        if ($request->filled('from')) {
            $query->whereDate('date', '>=', (string) $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('date', '<=', (string) $request->query('to'));
        }

        $rows = $query->orderByDesc('date')->orderByDesc('id')
            ->forPage($this->page($request), $this->perPage($request))
            ->get();

        if (Schema::hasTable('journal_entry_lines') && $rows->isNotEmpty()) {
            $lines = DB::table('journal_entry_lines')
                ->whereIn('journal_entry_id', $rows->pluck('id'))
                ->get(['journal_entry_id', 'account_id', 'debit', 'credit', 'description']);
            $rows->each(function ($entry) use ($lines) {
                $entry->lines = $lines->where('journal_entry_id', $entry->id)->values();
            });
        }

        return $this->respond($tenantId, $rows, $query->count());
    }

    /** §03-04 — sales-tax declarations filed with ISTD. */
    public function taxDeclarations(Request $request): JsonResponse
    {
        return $this->paginated($request, 'tax_declarations');
    }

    /** §09-03 — payroll runs. */
    public function payrollRuns(Request $request): JsonResponse
    {
        return $this->paginated($request, 'payroll_runs');
    }

    /** §10-03 — projects. */
    public function projects(Request $request): JsonResponse
    {
        return $this->paginated($request, 'projects');
    }

    /** §02-04 — fiscal periods, the calendar the accounting guard reads. */
    public function fiscalPeriods(Request $request): JsonResponse
    {
        return $this->paginated($request, 'fiscal_periods');
    }

    /** §04-05 — e-invoicing submission queue with its reconciliation state. */
    public function jofotaraSubmissions(Request $request): JsonResponse
    {
        return $this->paginated($request, 'jofotara_outbox');
    }

    /** FR-E1 — create a customer with a bearer token (idempotent by code). */
    public function storeCustomer(Request $request, ApiWriteService $writes): JsonResponse
    {
        return $writes->createCustomer($request);
    }

    /** FR-E1 — post a balanced journal with an Idempotency-Key. */
    public function storeJournal(Request $request, ApiWriteService $writes): JsonResponse
    {
        return $writes->postJournal($request);
    }

    public function openapi(): JsonResponse
    {
        $list = static fn (string $summary): array => [
            'get' => [
                'summary' => $summary,
                'parameters' => [
                    ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer']],
                    ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'maximum' => 200]],
                ],
                'responses' => ['200' => ['description' => 'Paged result set']],
            ],
        ];

        return response()->json([
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'WATHEEQ ERP REST API v1',
                'version' => '1.1.0',
                'description' => 'Tenant-scoped, versioned JSON API for WATHEEQ Jordan ERP. Every response carries tenant_id, correlation_id and paging metadata.',
            ],
            'servers' => [
                ['url' => url('/api/v1')],
            ],
            'paths' => [
                '/health' => ['get' => ['summary' => 'API Health Check', 'responses' => ['200' => ['description' => 'OK']]]],
                '/accounts' => $list('List Chart of Accounts'),
                '/invoices' => $list('List Invoices'),
                '/products' => $list('List Products'),
                '/customers' => $list('List Customers'),
                '/quotations' => $list('List Quotations'),
                '/sales-orders' => $list('List Sales Orders'),
                '/bank-transactions' => $list('List Bank Transactions'),
                '/journals' => $list('List Journal Entries with Lines'),
                '/tax-declarations' => $list('List Tax Declarations'),
                '/payroll-runs' => $list('List Payroll Runs'),
                '/projects' => $list('List Projects'),
                '/fiscal-periods' => $list('List Fiscal Periods'),
                '/jofotara-submissions' => $list('List JoFotara Submission Queue'),
            ],
        ]);
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $fixed
     * @param array<int,string>|null $columns
     */
    private function paginated(Request $request, string $table, ?array $columns = null, array $fixed = []): JsonResponse
    {
        $tenantId = $this->tenantId();

        if (!Schema::hasTable($table)) {
            return $this->emptyResponse($tenantId);
        }

        $query = DB::table($table)->where('tenant_id', $tenantId);
        foreach ($fixed as $column => $values) {
            $query->whereIn($column, $values);
        }

        $total = $query->count();
        $rows = (clone $query)
            ->orderByDesc('id')
            ->forPage($this->page($request), $this->perPage($request))
            ->get($columns ?? ['*']);

        return $this->respond($tenantId, $rows, $total);
    }

    private function respond(int $tenantId, $rows, int $total): JsonResponse
    {
        $page = max(1, (int) request()->query('page', 1));
        $perPage = $this->perPage(request());

        return response()->json([
            'tenant_id' => $tenantId,
            'count' => $rows->count(),
            'data' => $rows,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 0,
            ],
            'correlation_id' => $this->correlationId(),
        ])->header('X-Correlation-Id', $this->correlationId());
    }

    private function emptyResponse(int $tenantId): JsonResponse
    {
        return $this->respond($tenantId, collect(), 0);
    }

    private function tenantId(): int
    {
        $token = request()->attributes->get(\App\Http\Middleware\ApiTokenMiddleware::ATTRIBUTE);
        if ($token && !empty($token->tenant_id)) {
            return (int) $token->tenant_id;
        }

        $tenant = $this->getTenant();

        return $tenant ? (int) $tenant->id : 1;
    }

    private function page(Request $request): int
    {
        return max(1, (int) $request->query('page', 1));
    }

    private function perPage(Request $request): int
    {
        return min(200, max(1, (int) $request->query('per_page', 50)));
    }

    private function correlationId(): string
    {
        try {
            return AuditService::correlationId();
        } catch (\Throwable $e) {
            return (string) (request()->header('X-Correlation-Id') ?: '');
        }
    }
}
