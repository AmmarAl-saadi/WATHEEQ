<?php

use App\Http\Controllers\ApiV1Controller;
use App\Http\Middleware\ApiTokenMiddleware;
use App\Http\Middleware\EnforcePermission;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Watheeq ERP Versioned REST API (v1)
|--------------------------------------------------------------------------
| Registered under `/api` (bootstrap/app.php) with NO web CSRF middleware
| and NO web session `WatheeqAuthMiddleware` (QA-023).
|
| - `/api/v1/health` & `/api/v1/openapi.json` are public JSON endpoints.
| - All protected endpoints authenticate via `ApiTokenMiddleware` (Bearer
|   token or `X-Api-Key`), returning 401 JSON when unauthenticated and
|   enforcing token abilities + tenant isolation.
*/
$can = static fn (string $permission): string => EnforcePermission::class . ':' . $permission;

Route::prefix('v1')->group(function () use ($can) {
    Route::get('/openapi.json', [ApiV1Controller::class, 'openapi'])->name('api.v1.openapi');
    Route::get('/health', [ApiV1Controller::class, 'health'])->name('api.v1.health');

    Route::middleware([ApiTokenMiddleware::class])->group(function () use ($can) {
        // Read endpoints (require bearer token with `read` ability)
        Route::get('/accounts', [ApiV1Controller::class, 'accounts'])->middleware($can('accounting.view'))->name('api.v1.accounts');
        Route::get('/invoices', [ApiV1Controller::class, 'invoices'])->middleware($can('invoicing.view'))->name('api.v1.invoices');
        Route::get('/products', [ApiV1Controller::class, 'products'])->middleware($can('inventory.view'))->name('api.v1.products');
        Route::get('/customers', [ApiV1Controller::class, 'customers'])->middleware($can('contacts.view'))->name('api.v1.customers');
        Route::get('/quotations', [ApiV1Controller::class, 'quotations'])->middleware($can('invoicing.view'))->name('api.v1.quotations');
        Route::get('/sales-orders', [ApiV1Controller::class, 'salesOrders'])->middleware($can('invoicing.view'))->name('api.v1.sales_orders');
        Route::get('/bank-transactions', [ApiV1Controller::class, 'bankTransactions'])->middleware($can('banking.view'))->name('api.v1.bank_transactions');
        Route::get('/journals', [ApiV1Controller::class, 'journals'])->middleware($can('accounting.view'))->name('api.v1.journals');
        Route::get('/tax-declarations', [ApiV1Controller::class, 'taxDeclarations'])->middleware($can('taxes.view'))->name('api.v1.tax_declarations');
        Route::get('/payroll-runs', [ApiV1Controller::class, 'payrollRuns'])->middleware($can('hr.view'))->name('api.v1.payroll_runs');
        Route::get('/projects', [ApiV1Controller::class, 'projects'])->middleware($can('projects.view'))->name('api.v1.projects');
        Route::get('/fiscal-periods', [ApiV1Controller::class, 'fiscalPeriods'])->middleware($can('accounting.view'))->name('api.v1.fiscal_periods');
        Route::get('/jofotara-submissions', [ApiV1Controller::class, 'jofotaraSubmissions'])->middleware($can('jofotara.view'))->name('api.v1.jofotara_submissions');

        // FR-E1 write endpoints (require bearer token with `write` ability)
        Route::post('/customers', [ApiV1Controller::class, 'storeCustomer'])->name('api.v1.customers.store');
        Route::post('/journal-entries', [ApiV1Controller::class, 'storeJournal'])->name('api.v1.journals.store');
    });
});
