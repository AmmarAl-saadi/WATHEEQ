<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ErpController;
use App\Http\Controllers\AuthController;

// Authentication & Initial Setup Wizard
Route::get('/setup', [AuthController::class, 'showSetup'])->name('setup');
Route::post('/setup', [AuthController::class, 'saveSetup'])->middleware('throttle:5,1')->name('setup.save');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
Route::get('/login/mfa', [AuthController::class, 'showMfa'])->name('login.mfa');
Route::post('/login/mfa', [AuthController::class, 'verifyMfa'])->middleware('throttle:5,1')->name('login.mfa.verify');
Route::match(['get', 'post'], '/logout', [AuthController::class, 'logout'])->name('logout');

// Page 0: Dashboard
Route::get('/', [ErpController::class, 'dashboard'])->name('erp.dashboard');

// Definitions Hub & Sub-Screens
Route::get('/definitions', [ErpController::class, 'definitions'])->name('erp.definitions');
Route::get('/currencies', [ErpController::class, 'currencies'])->name('erp.currencies');
Route::post('/currencies', [ErpController::class, 'storeCurrency'])->name('erp.currencies.store');
Route::get('/price-lists', [ErpController::class, 'priceLists'])->name('erp.price_lists');
Route::post('/price-lists', [ErpController::class, 'updatePriceLists'])->name('erp.price_lists.update');
Route::get('/inventory/price-adjustment', [ErpController::class, 'priceAdjustmentEditor'])->name('erp.price_adjustment.editor');
Route::post('/inventory/price-adjustment', [ErpController::class, 'storePriceAdjustment'])->name('erp.price_adjustment.store');

// Page 2: Invoicing Hub & Operations
Route::get('/invoicing-hub', [ErpController::class, 'invoicingHub'])->name('erp.invoicing.hub');
Route::get('/invoices', [ErpController::class, 'invoices'])->name('erp.invoices');
Route::post('/invoices', [ErpController::class, 'storeInvoice'])->name('erp.invoices.store');
Route::post('/invoices/{id}/reverse', [ErpController::class, 'reverseInvoice'])->name('erp.invoices.reverse');
Route::get('/invoices/create-editor', [ErpController::class, 'invoiceEditor'])->name('erp.invoices.editor');
Route::get('/invoices/{id}/print', [ErpController::class, 'printInvoice'])->name('erp.invoices.print');

// Vouchers & Checks
Route::get('/vouchers', [ErpController::class, 'vouchers'])->name('erp.vouchers');
Route::post('/vouchers', [ErpController::class, 'storeVoucher'])->name('erp.vouchers.store');
Route::post('/vouchers/{id}/reverse', [ErpController::class, 'reverseVoucher'])->name('erp.vouchers.reverse');
Route::get('/vouchers/create-editor', [ErpController::class, 'voucherEditor'])->name('erp.vouchers.editor');
Route::get('/vouchers/payment-editor', [ErpController::class, 'paymentEditor'])->name('erp.vouchers.payment_editor');
Route::post('/vouchers/payment-editor', [ErpController::class, 'storePaymentEditor'])->name('erp.vouchers.payment_editor.store');

// Journals
Route::get('/accounts', [ErpController::class, 'accounts'])->name('erp.accounts');
Route::post('/accounts', [ErpController::class, 'storeAccount'])->name('erp.accounts.store');
Route::get('/journals/create-editor', [ErpController::class, 'journalEditor'])->name('erp.journals.editor');
Route::post('/journals', [ErpController::class, 'storeJournal'])->name('erp.journals.store');
Route::post('/journals/{id}/reverse', [ErpController::class, 'reverseJournal'])->name('erp.journals.reverse');

// Stock Movements, Count & Transfers
Route::get('/products', [ErpController::class, 'products'])->name('erp.products');
Route::post('/products', [ErpController::class, 'storeProduct'])->name('erp.products.store');
Route::get('/products/create-editor', [ErpController::class, 'productEditor'])->name('erp.products.editor');
Route::get('/stock-count', [ErpController::class, 'stockCount'])->name('erp.stock_count');
Route::post('/stock-count', [ErpController::class, 'reconcileStockCount'])->name('erp.stock_count.reconcile');
Route::get('/dispatches', [ErpController::class, 'dispatches'])->name('erp.dispatches');
Route::post('/dispatches', [ErpController::class, 'storeDispatch'])->name('erp.dispatches.store');
Route::get('/transfers', [ErpController::class, 'stockTransfer'])->name('erp.transfers');
Route::post('/transfers', [ErpController::class, 'storeStockTransfer'])->name('erp.transfers.store');
Route::get('/manufacturing', [ErpController::class, 'manufacturingVoucher'])->name('erp.manufacturing');
Route::post('/manufacturing', [ErpController::class, 'storeManufacturingVoucher'])->name('erp.manufacturing.store');

// Contacts & Statement
Route::get('/contacts', [ErpController::class, 'contacts'])->name('erp.contacts');
Route::post('/contacts', [ErpController::class, 'storeContact'])->name('erp.contacts.store');
Route::get('/contacts/create-editor', [ErpController::class, 'contactEditor'])->name('erp.contacts.editor');
Route::get('/contacts/{id}/statement', [ErpController::class, 'customerStatement'])->name('erp.contacts.statement');

// Cheques Portfolio
Route::get('/cheques', [ErpController::class, 'cheques'])->name('erp.cheques');
Route::post('/cheques', [ErpController::class, 'storeCheque'])->name('erp.cheques.store');
Route::post('/cheques/{id}/transition', [ErpController::class, 'transitionCheque'])->name('erp.cheques.transition');

// Expenses
Route::get('/expenses', [ErpController::class, 'expenses'])->name('erp.expenses');
Route::post('/expenses', [ErpController::class, 'storeExpense'])->name('erp.expenses.store');

// Fixed Assets
Route::get('/fixed-assets', [ErpController::class, 'fixedAssets'])->name('erp.fixed_assets');
Route::post('/fixed-assets', [ErpController::class, 'storeFixedAsset'])->name('erp.fixed_assets.store');

// Page 3: Hesabate HR & Sub-Screens
Route::get('/hr', [ErpController::class, 'hr'])->name('erp.hr');
Route::post('/hr/employees', [ErpController::class, 'storeEmployee'])->name('erp.hr.store');
Route::post('/hr/run-payroll', [ErpController::class, 'runPayrollExecution'])->name('erp.hr.run_payroll');
Route::get('/hr/payroll', [ErpController::class, 'payroll'])->name('erp.hr.payroll');
Route::post('/hr/payroll/rates', [ErpController::class, 'savePayrollRates'])->name('erp.hr.payroll.rates');
Route::get('/hr/employee-editor/{id?}', [ErpController::class, 'employeeEditor'])->name('erp.hr.employee_editor');
Route::post('/hr/employee-editor', [ErpController::class, 'storeEmployeeEditor'])->name('erp.hr.employee_editor.store');
Route::get('/hr/vouchers/{type?}', [ErpController::class, 'employeeVoucher'])->name('erp.hr.employee_voucher');
Route::post('/hr/vouchers', [ErpController::class, 'storeEmployeeVoucher'])->name('erp.hr.employee_voucher.store');
Route::get('/hr/settings', [ErpController::class, 'hrSettings'])->name('erp.hr.settings');
Route::post('/hr/settings', [ErpController::class, 'storeHrSettings'])->name('erp.hr.settings.store');
Route::get('/hr/termination', [ErpController::class, 'employeeTermination'])->name('erp.hr.termination');
Route::post('/hr/termination', [ErpController::class, 'storeEmployeeTermination'])->name('erp.hr.termination.store');
Route::get('/hr/salary-editor', [ErpController::class, 'salaryEditor'])->name('erp.hr.salary_editor');
Route::post('/hr/salary-editor', [ErpController::class, 'storeSalaryEditor'])->name('erp.hr.salary_editor.store');
Route::get('/hr/tax-exempt', [ErpController::class, 'taxExemptEditor'])->name('erp.hr.tax_exempt');
Route::post('/hr/tax-exempt', [ErpController::class, 'storeTaxExempt'])->name('erp.hr.tax_exempt.store');

// Page 4: Hotels & Sub-Screens
Route::get('/hotels', [ErpController::class, 'hotels'])->name('erp.hotels');
Route::post('/hotels/bookings', [ErpController::class, 'storeBooking'])->name('erp.hotels.store');
Route::get('/hotels/guests', [ErpController::class, 'hotelGuests'])->name('erp.hotels.guests');
Route::post('/hotels/guests', [ErpController::class, 'storeHotelGuest'])->name('erp.hotels.guests.store');

// Page 5: POS & Sub-Screens
Route::get('/pos', [\App\Http\Controllers\PosController::class, 'index'])->name('erp.pos');
Route::get('/pos/hub', [\App\Http\Controllers\PosController::class, 'hub'])->name('erp.pos.hub');
Route::get('/pos/campaigns', [\App\Http\Controllers\PosController::class, 'campaigns'])->name('erp.pos.campaigns');
Route::post('/pos/campaigns', [\App\Http\Controllers\PosController::class, 'storeCampaign'])->name('erp.pos.campaigns.store');
Route::get('/pos/tables', [\App\Http\Controllers\PosController::class, 'tables'])->name('erp.pos.tables');
Route::post('/pos/tables', [\App\Http\Controllers\PosController::class, 'storeTable'])->name('erp.pos.tables.store');
Route::get('/pos/shifts', [\App\Http\Controllers\PosController::class, 'shifts'])->name('erp.pos.shifts');
Route::post('/pos/shifts/open', [\App\Http\Controllers\PosController::class, 'openShift'])->name('erp.pos.shifts.open');
Route::post('/pos/shifts/close', [\App\Http\Controllers\PosController::class, 'closeShift'])->name('erp.pos.shifts.close');
Route::get('/pos/options', [\App\Http\Controllers\PosController::class, 'options'])->name('erp.pos.options');
Route::post('/pos/options', [\App\Http\Controllers\PosController::class, 'storeOptions'])->name('erp.pos.options.store');
Route::get('/pos/reports', [\App\Http\Controllers\PosController::class, 'reports'])->name('erp.pos.reports');
Route::get('/admin/permissions', [\App\Http\Controllers\AdminController::class, 'permissions'])->name('erp.admin.permissions');
Route::post('/admin/permissions', [\App\Http\Controllers\AdminController::class, 'storePermissions'])->name('erp.admin.permissions.store');

// Page 6: Reports
Route::get('/reports', [\App\Http\Controllers\ReportsController::class, 'index'])->name('erp.reports');
Route::get('/reports/account-statement/{id}', [\App\Http\Controllers\ReportsController::class, 'accountStatement'])->name('erp.reports.account_statement');
Route::get('/reports/aging', [\App\Http\Controllers\ReportsController::class, 'aging'])->name('erp.reports.aging');
Route::get('/reports/customer-statement', [\App\Http\Controllers\ReportsController::class, 'customerStatement'])->name('erp.reports.customer_statement');
Route::get('/reports/stock-ledger', [\App\Http\Controllers\ReportsController::class, 'stockLedger'])->name('erp.reports.stock_ledger');
Route::get('/reports/cheques', [\App\Http\Controllers\ReportsController::class, 'cheques'])->name('erp.reports.cheques');
Route::get('/reports/export-excel', [\App\Http\Controllers\ReportsController::class, 'exportExcel'])->name('erp.reports.excel');

// Utilities: Notepad, Phonebook, Customizer
Route::get('/phonebook', [ErpController::class, 'phonebook'])->name('erp.phonebook');
Route::post('/phonebook', [ErpController::class, 'storePhonebook'])->name('erp.phonebook.store');
Route::get('/notepad', [ErpController::class, 'notepad'])->name('erp.notepad');
Route::post('/notepad', [ErpController::class, 'storeNotepad'])->name('erp.notepad.store');
Route::post('/notepad/{id}/toggle', [ErpController::class, 'toggleNotepad'])->name('erp.notepad.toggle');
Route::get('/customizer', [\App\Http\Controllers\AdminController::class, 'index'])->name('erp.customizer');
Route::post('/customizer', [\App\Http\Controllers\AdminController::class, 'updateCustomizer'])->name('erp.customizer.update');
Route::get('/stream', [ErpController::class, 'stream'])->name('erp.stream');

// Jordan National E-Invoicing System (JoFotara / ISTD)
Route::get('/jofotara', [\App\Http\Controllers\JoFotaraController::class, 'hub'])->name('erp.jofotara.hub');
Route::post('/jofotara/settings', [\App\Http\Controllers\JoFotaraController::class, 'updateSettings'])->name('erp.jofotara.settings.update');
Route::post('/invoices/{id}/jofotara-submit', [\App\Http\Controllers\JoFotaraController::class, 'submitInvoice'])->name('erp.invoices.jofotara.submit');
Route::post('/jofotara/batch-submit', [\App\Http\Controllers\JoFotaraController::class, 'batchSubmit'])->name('erp.jofotara.batch.submit');
Route::post('/jofotara/retry-failed', [\App\Http\Controllers\JoFotaraController::class, 'retryFailed'])->name('erp.jofotara.retry_failed');
Route::get('/invoices/{id}/ubl-xml', [\App\Http\Controllers\JoFotaraController::class, 'previewUblXml'])->name('erp.invoices.ubl.xml');

// Tax Center & ISTD Sales Tax Declarations Hub
Route::get('/taxes', [ErpController::class, 'taxCenter'])->name('erp.taxes');
Route::post('/taxes/settings', [ErpController::class, 'updateTaxSettings'])->name('erp.taxes.settings');

// Watheeq Admin Panel & User Interface Customization Engine
Route::get('/admin', [\App\Http\Controllers\AdminController::class, 'index'])->name('erp.admin');
Route::get('/users/switch/{id}', [\App\Http\Controllers\AdminController::class, 'switchUser'])->name('erp.users.switch');
Route::get('/tenants/switch/{id}', [\App\Http\Controllers\AdminController::class, 'switchTenant'])->name('erp.tenants.switch');
Route::post('/admin/users', [\App\Http\Controllers\AdminController::class, 'storeUser'])->name('erp.admin.users.store');
Route::post('/admin/users/{id}', [\App\Http\Controllers\AdminController::class, 'updateUser'])->name('erp.admin.users.update');
Route::delete('/admin/users/{id}', [\App\Http\Controllers\AdminController::class, 'deleteUser'])->name('erp.admin.users.delete');

// Seamless Hardware Barcode & QR Code Real-Time Lookup Engine
Route::get('/api/products/lookup', [ErpController::class, 'lookupProductByBarcode'])->name('erp.products.lookup');

// Video 7: Print Options Customizer (14_6i.php), System Preferences (14_3i.php), and Installments (6_5_1i.php)
Route::get('/settings/print-options', [ErpController::class, 'printOptions'])->name('erp.settings.print_options');
Route::post('/settings/print-options', [ErpController::class, 'savePrintOptions'])->name('erp.settings.print_options.save');
Route::get('/settings/preferences', [ErpController::class, 'preferences'])->name('erp.settings.preferences');
Route::post('/settings/preferences', [ErpController::class, 'savePreferences'])->name('erp.settings.preferences.save');
Route::get('/vouchers/installments', [ErpController::class, 'installmentVouchers'])->name('erp.vouchers.installments');
Route::get('/vouchers/installments/create', [ErpController::class, 'createInstallmentVoucher'])->name('erp.vouchers.installments.create');
Route::post('/vouchers/installments', [ErpController::class, 'storeInstallmentVoucher'])->name('erp.vouchers.installments.store');

// Enterprise & Government-Grade Extensions (PDF Specification Baseline)
Route::get('/projects', [ErpController::class, 'projects'])->name('erp.projects');
Route::post('/projects', [ErpController::class, 'storeProject'])->name('erp.projects.store');
Route::get('/procurement/matching', [ErpController::class, 'threeWayMatching'])->name('erp.procurement.matching');
Route::post('/procurement/po', [ErpController::class, 'storePo'])->name('erp.procurement.po.store');
Route::post('/procurement/grn', [ErpController::class, 'storeGrn'])->name('erp.procurement.grn.store');
Route::get('/banking/reconciliation', [\App\Http\Controllers\BankingController::class, 'reconciliation'])->name('erp.banking.reconciliation');
Route::post('/banking/reconciliation', [\App\Http\Controllers\BankingController::class, 'storeReconciliation'])->name('erp.banking.reconciliation.store');
Route::get('/assets', [ErpController::class, 'fixedAssetsHub'])->name('erp.assets.hub');
Route::post('/assets/depreciate', [ErpController::class, 'runAssetDepreciation'])->name('erp.assets.depreciate.run');
// Route::get('/hr/biometric', [ErpController::class, 'biometricAttendance'])->name('erp.hr.biometric');
// Route::post('/hr/biometric/import', [ErpController::class, 'importBiometricPunch'])->name('erp.hr.biometric.import');
Route::get('/ai/assistant', [ErpController::class, 'aiAssistant'])->name('erp.ai.assistant');

// CRM Pipeline & Manufacturing BOM (P1/P2 Enterprise Modules)
Route::get('/crm', [\App\Http\Controllers\CrmController::class, 'index'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':crm.view')->name('erp.crm.index');
Route::post('/crm', [\App\Http\Controllers\CrmController::class, 'store'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':crm.create')->name('erp.crm.store');
Route::get('/manufacturing/bom', [\App\Http\Controllers\ManufacturingController::class, 'index'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':manufacturing.view')->name('erp.manufacturing');
Route::post('/manufacturing/bom', [\App\Http\Controllers\ManufacturingController::class, 'store'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':manufacturing.create')->name('erp.manufacturing.store');
Route::get('/landed-costs', [\App\Http\Controllers\LandedCostController::class, 'index'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':purchasing.view')->name('erp.landed_costs');
Route::post('/landed-costs', [\App\Http\Controllers\LandedCostController::class, 'store'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':purchasing.create')->name('erp.landed_costs.store');
Route::get('/field-service', [\App\Http\Controllers\FieldServiceController::class, 'index'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':field_service.view')->name('erp.field_service');
Route::post('/field-service', [\App\Http\Controllers\FieldServiceController::class, 'store'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':field_service.create')->name('erp.field_service.store');
Route::post('/field-service/{id}/status', [\App\Http\Controllers\FieldServiceController::class, 'updateStatus'])->middleware(\App\Http\Middleware\EnforcePermission::class . ':field_service.update')->name('erp.field_service.status');

// Versioned REST API v1 (Tenant-Scoped)
Route::prefix('api/v1')->group(function () {
    Route::get('/openapi.json', [\App\Http\Controllers\ApiV1Controller::class, 'openapi'])->name('api.v1.openapi');
    Route::get('/health', [\App\Http\Controllers\ApiV1Controller::class, 'health'])->name('api.v1.health');
    Route::middleware([\App\Http\Middleware\WatheeqAuthMiddleware::class])->group(function () {
        Route::get('/accounts', [\App\Http\Controllers\ApiV1Controller::class, 'accounts'])->name('api.v1.accounts');
        Route::get('/invoices', [\App\Http\Controllers\ApiV1Controller::class, 'invoices'])->name('api.v1.invoices');
        Route::get('/products', [\App\Http\Controllers\ApiV1Controller::class, 'products'])->name('api.v1.products');
        Route::get('/customers', [\App\Http\Controllers\ApiV1Controller::class, 'customers'])->name('api.v1.customers');
        Route::get('/quotations', [\App\Http\Controllers\ApiV1Controller::class, 'quotations'])->name('api.v1.quotations');
        Route::get('/sales-orders', [\App\Http\Controllers\ApiV1Controller::class, 'salesOrders'])->name('api.v1.sales_orders');
        Route::get('/bank-transactions', [\App\Http\Controllers\ApiV1Controller::class, 'bankTransactions'])->name('api.v1.bank_transactions');
    });
});


