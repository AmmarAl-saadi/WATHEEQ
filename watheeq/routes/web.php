<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ErpController;
use App\Http\Controllers\AuthController;
use App\Http\Middleware\EnforcePermission;

/*
|--------------------------------------------------------------------------
| Route permission gate (B-05 / CT-13, §15-01)
|--------------------------------------------------------------------------
| Every `erp.*` route carries exactly one explicit permission name from
| App\Services\Security\PermissionCatalogue. The public allowlist is limited to
| the setup wizard, the login flow and the versioned API health/OpenAPI pair;
| RoutePermissionAuditTest fails the build if a route is added without a gate.
*/
$can = static fn (string $permission): string => EnforcePermission::class . ':' . $permission;

// Authentication & Initial Setup Wizard (public allowlist)
Route::get('/setup', [AuthController::class, 'showSetup'])->name('setup');
Route::post('/setup', [AuthController::class, 'saveSetup'])->middleware('throttle:5,1')->name('setup.save');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.submit');
Route::get('/login/mfa', [AuthController::class, 'showMfa'])->name('login.mfa');
Route::post('/login/mfa', [AuthController::class, 'verifyMfa'])->middleware('throttle:5,1')->name('login.mfa.verify');
Route::match(['get', 'post'], '/logout', [AuthController::class, 'logout'])->name('logout');

// Page 0: Dashboard
Route::get('/', [ErpController::class, 'dashboard'])->middleware($can('dashboard.view'))->name('erp.dashboard');

// Definitions Hub & Sub-Screens
Route::get('/definitions', [ErpController::class, 'definitions'])->middleware($can('definitions.view'))->name('erp.definitions');
Route::get('/currencies', [ErpController::class, 'currencies'])->middleware($can('definitions.view'))->name('erp.currencies');
Route::post('/currencies', [ErpController::class, 'storeCurrency'])->middleware($can('definitions.manage'))->name('erp.currencies.store');
Route::get('/price-lists', [ErpController::class, 'priceLists'])->middleware($can('definitions.view'))->name('erp.price_lists');
Route::post('/price-lists', [ErpController::class, 'updatePriceLists'])->middleware($can('definitions.manage'))->name('erp.price_lists.update');
Route::get('/inventory/price-adjustment', [ErpController::class, 'priceAdjustmentEditor'])->middleware($can('inventory.view'))->name('erp.price_adjustment.editor');
Route::post('/inventory/price-adjustment', [ErpController::class, 'storePriceAdjustment'])->middleware($can('inventory.manage'))->name('erp.price_adjustment.store');

// Page 2: Invoicing Hub & Operations
Route::get('/invoicing-hub', [ErpController::class, 'invoicingHub'])->middleware($can('invoicing.view'))->name('erp.invoicing.hub');
Route::get('/invoices', [ErpController::class, 'invoices'])->middleware($can('invoicing.view'))->name('erp.invoices');
Route::post('/invoices', [ErpController::class, 'storeInvoice'])->middleware($can('invoicing.create'))->name('erp.invoices.store');
Route::post('/invoices/{id}/reverse', [ErpController::class, 'reverseInvoice'])->middleware($can('invoicing.reverse'))->name('erp.invoices.reverse');
Route::get('/invoices/create-editor', [ErpController::class, 'invoiceEditor'])->middleware($can('invoicing.view'))->name('erp.invoices.editor');
Route::get('/invoices/{id}/print', [ErpController::class, 'printInvoice'])->middleware($can('invoicing.view'))->name('erp.invoices.print');

// Vouchers & Checks
Route::get('/vouchers', [ErpController::class, 'vouchers'])->middleware($can('invoicing.view'))->name('erp.vouchers');
Route::post('/vouchers', [ErpController::class, 'storeVoucher'])->middleware($can('invoicing.create'))->name('erp.vouchers.store');
Route::post('/vouchers/{id}/reverse', [ErpController::class, 'reverseVoucher'])->middleware($can('invoicing.reverse'))->name('erp.vouchers.reverse');
Route::get('/vouchers/create-editor', [ErpController::class, 'voucherEditor'])->middleware($can('invoicing.create'))->name('erp.vouchers.editor');
Route::get('/vouchers/payment-editor', [ErpController::class, 'paymentEditor'])->middleware($can('invoicing.create'))->name('erp.vouchers.payment_editor');
Route::post('/vouchers/payment-editor', [ErpController::class, 'storePaymentEditor'])->middleware($can('invoicing.create'))->name('erp.vouchers.payment_editor.store');

// Journals
Route::get('/accounts', [ErpController::class, 'accounts'])->middleware($can('accounting.view'))->name('erp.accounts');
Route::post('/accounts', [ErpController::class, 'storeAccount'])->middleware($can('accounting.manage'))->name('erp.accounts.store');
Route::get('/journals/create-editor', [ErpController::class, 'journalEditor'])->middleware($can('accounting.create'))->name('erp.journals.editor');
Route::post('/journals', [ErpController::class, 'storeJournal'])->middleware($can('accounting.create'))->name('erp.journals.store');
Route::post('/journals/{id}/reverse', [ErpController::class, 'reverseJournal'])->middleware($can('accounting.reverse'))->name('erp.journals.reverse');

// Stock Movements, Count & Transfers
Route::get('/products', [ErpController::class, 'products'])->middleware($can('inventory.view'))->name('erp.products');
Route::post('/products', [ErpController::class, 'storeProduct'])->middleware($can('inventory.manage'))->name('erp.products.store');
Route::get('/products/create-editor', [ErpController::class, 'productEditor'])->middleware($can('inventory.view'))->name('erp.products.editor');
Route::get('/stock-count', [ErpController::class, 'stockCount'])->middleware($can('inventory.view'))->name('erp.stock_count');
Route::post('/stock-count', [ErpController::class, 'reconcileStockCount'])->middleware($can('inventory.manage'))->name('erp.stock_count.reconcile');
Route::get('/dispatches', [ErpController::class, 'dispatches'])->middleware($can('inventory.view'))->name('erp.dispatches');
Route::post('/dispatches', [ErpController::class, 'storeDispatch'])->middleware($can('inventory.manage'))->name('erp.dispatches.store');
Route::get('/transfers', [ErpController::class, 'stockTransfer'])->middleware($can('inventory.view'))->name('erp.transfers');
Route::post('/transfers', [ErpController::class, 'storeStockTransfer'])->middleware($can('inventory.manage'))->name('erp.transfers.store');
Route::get('/manufacturing', [ErpController::class, 'manufacturingVoucher'])->middleware($can('manufacturing.view'))->name('erp.manufacturing');
Route::post('/manufacturing', [ErpController::class, 'storeManufacturingVoucher'])->middleware($can('manufacturing.create'))->name('erp.manufacturing.store');

// Contacts & Statement
Route::get('/contacts', [ErpController::class, 'contacts'])->middleware($can('contacts.view'))->name('erp.contacts');
Route::post('/contacts', [ErpController::class, 'storeContact'])->middleware($can('contacts.manage'))->name('erp.contacts.store');
Route::get('/contacts/create-editor', [ErpController::class, 'contactEditor'])->middleware($can('contacts.view'))->name('erp.contacts.editor');
Route::get('/contacts/{id}/statement', [ErpController::class, 'customerStatement'])->middleware($can('contacts.view'))->name('erp.contacts.statement');

// Cheques Portfolio
Route::get('/cheques', [ErpController::class, 'cheques'])->middleware($can('cheques.view'))->name('erp.cheques');
Route::post('/cheques', [ErpController::class, 'storeCheque'])->middleware($can('cheques.manage'))->name('erp.cheques.store');
Route::post('/cheques/{id}/transition', [ErpController::class, 'transitionCheque'])->middleware($can('cheques.manage'))->name('erp.cheques.transition');

// Expenses
Route::get('/expenses', [ErpController::class, 'expenses'])->middleware($can('expenses.view'))->name('erp.expenses');
Route::post('/expenses', [ErpController::class, 'storeExpense'])->middleware($can('expenses.create'))->name('erp.expenses.store');

// Fixed Assets
Route::get('/fixed-assets', [ErpController::class, 'fixedAssets'])->middleware($can('assets.view'))->name('erp.fixed_assets');
Route::post('/fixed-assets', [ErpController::class, 'storeFixedAsset'])->middleware($can('assets.manage'))->name('erp.fixed_assets.store');

// Page 3: Hesabate HR & Sub-Screens
Route::get('/hr', [ErpController::class, 'hr'])->middleware($can('hr.view'))->name('erp.hr');
Route::post('/hr/employees', [ErpController::class, 'storeEmployee'])->middleware($can('hr.manage'))->name('erp.hr.store');
Route::post('/hr/run-payroll', [ErpController::class, 'runPayrollExecution'])->middleware($can('hr.manage'))->name('erp.hr.run_payroll');
Route::get('/hr/payroll', [ErpController::class, 'payroll'])->middleware($can('hr.view'))->name('erp.hr.payroll');
Route::post('/hr/payroll/rates', [ErpController::class, 'savePayrollRates'])->middleware($can('hr.manage'))->name('erp.hr.payroll.rates');
Route::post('/hr/payroll/rules', [ErpController::class, 'storePayrollRule'])->middleware($can('hr.manage'))->name('erp.hr.payroll.rules.store');
Route::get('/hr/employee-editor/{id?}', [ErpController::class, 'employeeEditor'])->middleware($can('hr.view'))->name('erp.hr.employee_editor');
Route::post('/hr/employee-editor', [ErpController::class, 'storeEmployeeEditor'])->middleware($can('hr.manage'))->name('erp.hr.employee_editor.store');
Route::get('/hr/vouchers/{type?}', [ErpController::class, 'employeeVoucher'])->middleware($can('hr.view'))->name('erp.hr.employee_voucher');
Route::post('/hr/vouchers', [ErpController::class, 'storeEmployeeVoucher'])->middleware($can('hr.manage'))->name('erp.hr.employee_voucher.store');
Route::get('/hr/settings', [ErpController::class, 'hrSettings'])->middleware($can('hr.view'))->name('erp.hr.settings');
Route::post('/hr/settings', [ErpController::class, 'storeHrSettings'])->middleware($can('hr.manage'))->name('erp.hr.settings.store');
Route::get('/hr/termination', [ErpController::class, 'employeeTermination'])->middleware($can('hr.view'))->name('erp.hr.termination');
Route::post('/hr/termination', [ErpController::class, 'storeEmployeeTermination'])->middleware($can('hr.manage'))->name('erp.hr.termination.store');
Route::get('/hr/salary-editor', [ErpController::class, 'salaryEditor'])->middleware($can('hr.view'))->name('erp.hr.salary_editor');
Route::post('/hr/salary-editor', [ErpController::class, 'storeSalaryEditor'])->middleware($can('hr.manage'))->name('erp.hr.salary_editor.store');
Route::get('/hr/tax-exempt', [ErpController::class, 'taxExemptEditor'])->middleware($can('hr.view'))->name('erp.hr.tax_exempt');
Route::post('/hr/tax-exempt', [ErpController::class, 'storeTaxExempt'])->middleware($can('hr.manage'))->name('erp.hr.tax_exempt.store');

// Page 4: Hotels & Sub-Screens
Route::get('/hotels', [ErpController::class, 'hotels'])->middleware($can('hotels.view'))->name('erp.hotels');
Route::post('/hotels/bookings', [ErpController::class, 'storeBooking'])->middleware($can('hotels.manage'))->name('erp.hotels.store');
Route::get('/hotels/guests', [ErpController::class, 'hotelGuests'])->middleware($can('hotels.view'))->name('erp.hotels.guests');
Route::post('/hotels/guests', [ErpController::class, 'storeHotelGuest'])->middleware($can('hotels.manage'))->name('erp.hotels.guests.store');

// Page 5: POS & Sub-Screens
Route::get('/pos', [\App\Http\Controllers\PosController::class, 'index'])->middleware($can('pos.view'))->name('erp.pos');
Route::get('/pos/hub', [\App\Http\Controllers\PosController::class, 'hub'])->middleware($can('pos.view'))->name('erp.pos.hub');
Route::get('/pos/campaigns', [\App\Http\Controllers\PosController::class, 'campaigns'])->middleware($can('pos.view'))->name('erp.pos.campaigns');
Route::post('/pos/campaigns', [\App\Http\Controllers\PosController::class, 'storeCampaign'])->middleware($can('pos.manage'))->name('erp.pos.campaigns.store');
Route::get('/pos/tables', [\App\Http\Controllers\PosController::class, 'tables'])->middleware($can('pos.view'))->name('erp.pos.tables');
Route::post('/pos/tables', [\App\Http\Controllers\PosController::class, 'storeTable'])->middleware($can('pos.manage'))->name('erp.pos.tables.store');
Route::get('/pos/shifts', [\App\Http\Controllers\PosController::class, 'shifts'])->middleware($can('pos.view'))->name('erp.pos.shifts');
Route::post('/pos/shifts/open', [\App\Http\Controllers\PosController::class, 'openShift'])->middleware($can('pos.manage'))->name('erp.pos.shifts.open');
Route::post('/pos/shifts/close', [\App\Http\Controllers\PosController::class, 'closeShift'])->middleware($can('pos.manage'))->name('erp.pos.shifts.close');
Route::get('/pos/options', [\App\Http\Controllers\PosController::class, 'options'])->middleware($can('pos.view'))->name('erp.pos.options');
Route::post('/pos/options', [\App\Http\Controllers\PosController::class, 'storeOptions'])->middleware($can('pos.manage'))->name('erp.pos.options.store');
Route::get('/pos/reports', [\App\Http\Controllers\PosController::class, 'reports'])->middleware($can('pos.view'))->name('erp.pos.reports');
Route::get('/admin/permissions', [\App\Http\Controllers\AdminController::class, 'permissions'])->middleware($can('admin.manage'))->name('erp.admin.permissions');
Route::post('/admin/permissions', [\App\Http\Controllers\AdminController::class, 'storePermissions'])->middleware($can('admin.manage'))->name('erp.admin.permissions.store');

// Page 6: Reports
Route::get('/reports', [\App\Http\Controllers\ReportsController::class, 'index'])->middleware($can('reports.view'))->name('erp.reports');
Route::get('/reports/account-statement/{id}', [\App\Http\Controllers\ReportsController::class, 'accountStatement'])->middleware($can('reports.view'))->name('erp.reports.account_statement');
Route::get('/reports/aging', [\App\Http\Controllers\ReportsController::class, 'aging'])->middleware($can('reports.view'))->name('erp.reports.aging');
Route::get('/reports/customer-statement', [\App\Http\Controllers\ReportsController::class, 'customerStatement'])->middleware($can('reports.view'))->name('erp.reports.customer_statement');
Route::get('/reports/stock-ledger', [\App\Http\Controllers\ReportsController::class, 'stockLedger'])->middleware($can('reports.view'))->name('erp.reports.stock_ledger');
Route::get('/reports/cheques', [\App\Http\Controllers\ReportsController::class, 'cheques'])->middleware($can('reports.view'))->name('erp.reports.cheques');
Route::get('/reports/export-excel', [\App\Http\Controllers\ReportsController::class, 'exportExcel'])->middleware($can('reports.export'))->name('erp.reports.excel');

// Utilities: Notepad, Phonebook, Customizer
Route::get('/phonebook', [ErpController::class, 'phonebook'])->middleware($can('utilities.view'))->name('erp.phonebook');
Route::post('/phonebook', [ErpController::class, 'storePhonebook'])->middleware($can('utilities.manage'))->name('erp.phonebook.store');
Route::get('/notepad', [ErpController::class, 'notepad'])->middleware($can('utilities.view'))->name('erp.notepad');
Route::post('/notepad', [ErpController::class, 'storeNotepad'])->middleware($can('utilities.manage'))->name('erp.notepad.store');
Route::post('/notepad/{id}/toggle', [ErpController::class, 'toggleNotepad'])->middleware($can('utilities.manage'))->name('erp.notepad.toggle');
Route::get('/customizer', [\App\Http\Controllers\AdminController::class, 'index'])->middleware($can('admin.manage'))->name('erp.customizer');
Route::post('/customizer', [\App\Http\Controllers\AdminController::class, 'updateCustomizer'])->middleware($can('admin.manage'))->name('erp.customizer.update');
Route::get('/stream', [ErpController::class, 'stream'])->middleware($can('dashboard.view'))->name('erp.stream');

// §16-02 Bilingual UI: the locale is a server-side decision, not a browser-only swap.
Route::get('/language/{locale}', [\App\Http\Controllers\LocaleController::class, 'switch'])->middleware($can('dashboard.view'))->name('erp.language.switch');

// Jordan National E-Invoicing System (JoFotara / ISTD)
Route::get('/jofotara', [\App\Http\Controllers\JoFotaraController::class, 'hub'])->middleware($can('jofotara.view'))->name('erp.jofotara.hub');
Route::post('/jofotara/settings', [\App\Http\Controllers\JoFotaraController::class, 'updateSettings'])->middleware($can('jofotara.manage'))->name('erp.jofotara.settings.update');
Route::post('/invoices/{id}/jofotara-submit', [\App\Http\Controllers\JoFotaraController::class, 'submitInvoice'])->middleware($can('jofotara.submit'))->name('erp.invoices.jofotara.submit');
Route::post('/jofotara/batch-submit', [\App\Http\Controllers\JoFotaraController::class, 'batchSubmit'])->middleware($can('jofotara.submit'))->name('erp.jofotara.batch.submit');
Route::post('/jofotara/retry-failed', [\App\Http\Controllers\JoFotaraController::class, 'retryFailed'])->middleware($can('jofotara.submit'))->name('erp.jofotara.retry_failed');
// §04-05 reconciliation: confirm the upstream state before any resend (W-24).
Route::post('/jofotara/{id}/reconcile', [\App\Http\Controllers\JoFotaraController::class, 'reconcile'])->middleware($can('jofotara.submit'))->name('erp.jofotara.reconcile');
Route::get('/invoices/{id}/ubl-xml', [\App\Http\Controllers\JoFotaraController::class, 'previewUblXml'])->middleware($can('jofotara.view'))->name('erp.invoices.ubl.xml');

// §02-04 Fiscal calendar: periods, period close/reopen and year-end close
Route::get('/fiscal-calendar', [\App\Http\Controllers\FiscalCalendarController::class, 'index'])->middleware($can('accounting.view'))->name('erp.fiscal.index');
Route::post('/fiscal-calendar/periods', [\App\Http\Controllers\FiscalCalendarController::class, 'storePeriod'])->middleware($can('accounting.manage'))->name('erp.fiscal.periods.store');
Route::post('/fiscal-calendar/periods/{id}/close', [\App\Http\Controllers\FiscalCalendarController::class, 'closePeriod'])->middleware($can('accounting.manage'))->name('erp.fiscal.periods.close');
Route::post('/fiscal-calendar/periods/{id}/reopen', [\App\Http\Controllers\FiscalCalendarController::class, 'reopenPeriod'])->middleware($can('accounting.manage'))->name('erp.fiscal.periods.reopen');
Route::post('/fiscal-calendar/years/{id}/close', [\App\Http\Controllers\FiscalCalendarController::class, 'closeYear'])->middleware($can('accounting.manage'))->name('erp.fiscal.year.close');

// Tax Center & ISTD Sales Tax Declarations Hub
Route::get('/taxes', [ErpController::class, 'taxCenter'])->middleware($can('taxes.view'))->name('erp.taxes');
Route::post('/taxes/settings', [ErpController::class, 'updateTaxSettings'])->middleware($can('taxes.manage'))->name('erp.taxes.settings');

// Watheeq Admin Panel & User Interface Customization Engine
Route::get('/admin', [\App\Http\Controllers\AdminController::class, 'index'])->middleware($can('admin.view'))->name('erp.admin');
Route::get('/users/switch/{id}', [\App\Http\Controllers\AdminController::class, 'switchUser'])->middleware($can('admin.manage'))->name('erp.users.switch');
Route::get('/tenants/switch/{id}', [\App\Http\Controllers\AdminController::class, 'switchTenant'])->middleware($can('admin.manage'))->name('erp.tenants.switch');
Route::post('/admin/users', [\App\Http\Controllers\AdminController::class, 'storeUser'])->middleware($can('admin.manage'))->name('erp.admin.users.store');
Route::post('/admin/users/{id}', [\App\Http\Controllers\AdminController::class, 'updateUser'])->middleware($can('admin.manage'))->name('erp.admin.users.update');
Route::delete('/admin/users/{id}', [\App\Http\Controllers\AdminController::class, 'deleteUser'])->middleware($can('admin.manage'))->name('erp.admin.users.delete');

// Seamless Hardware Barcode & QR Code Real-Time Lookup Engine
Route::get('/api/products/lookup', [ErpController::class, 'lookupProductByBarcode'])->middleware($can('inventory.view'))->name('erp.products.lookup');

// Video 7: Print Options Customizer (14_6i.php), System Preferences (14_3i.php), and Installments (6_5_1i.php)
Route::get('/settings/print-options', [ErpController::class, 'printOptions'])->middleware($can('settings.view'))->name('erp.settings.print_options');
Route::post('/settings/print-options', [ErpController::class, 'savePrintOptions'])->middleware($can('settings.manage'))->name('erp.settings.print_options.save');
Route::get('/settings/preferences', [ErpController::class, 'preferences'])->middleware($can('settings.view'))->name('erp.settings.preferences');
Route::post('/settings/preferences', [ErpController::class, 'savePreferences'])->middleware($can('settings.manage'))->name('erp.settings.preferences.save');
Route::get('/vouchers/installments', [ErpController::class, 'installmentVouchers'])->middleware($can('invoicing.view'))->name('erp.vouchers.installments');
Route::get('/vouchers/installments/create', [ErpController::class, 'createInstallmentVoucher'])->middleware($can('invoicing.create'))->name('erp.vouchers.installments.create');
Route::post('/vouchers/installments', [ErpController::class, 'storeInstallmentVoucher'])->middleware($can('invoicing.create'))->name('erp.vouchers.installments.store');

// Enterprise & Government-Grade Extensions (PDF Specification Baseline)
Route::get('/projects', [ErpController::class, 'projects'])->middleware($can('projects.view'))->name('erp.projects');
Route::post('/projects', [ErpController::class, 'storeProject'])->middleware($can('projects.manage'))->name('erp.projects.store');
Route::post('/projects/{id}/costs', [ErpController::class, 'storeProjectCost'])->whereNumber('id')->middleware($can('projects.manage'))->name('erp.projects.costs.store');
Route::get('/procurement/matching', [ErpController::class, 'threeWayMatching'])->middleware($can('purchasing.view'))->name('erp.procurement.matching');
Route::post('/procurement/po', [ErpController::class, 'storePo'])->middleware($can('purchasing.create'))->name('erp.procurement.po.store');
Route::post('/procurement/grn', [ErpController::class, 'storeGrn'])->middleware($can('purchasing.create'))->name('erp.procurement.grn.store');

    // §11-05 document attachments (private disk)
    Route::get('/documents/attachments', [ErpController::class, 'attachments'])->middleware($can('accounting.view'))->name('erp.attachments');
    Route::post('/documents/attachments', [ErpController::class, 'storeAttachment'])->middleware($can('accounting.create'))->name('erp.attachments.store');
    Route::get('/documents/attachments/{id}/download', [ErpController::class, 'downloadAttachment'])->middleware($can('accounting.view'))->name('erp.attachments.download');
    Route::post('/documents/attachments/{id}/delete', [ErpController::class, 'destroyAttachment'])->middleware($can('accounting.manage'))->name('erp.attachments.destroy');

    // §06-01 sourcing chain: requisition → RFQ → quote → award → PO
    Route::get('/procurement/chain', [ErpController::class, 'procurementChain'])->middleware($can('purchasing.view'))->name('erp.procurement.chain');
    Route::post('/procurement/requisition', [ErpController::class, 'storeRequisition'])->middleware($can('purchasing.create'))->name('erp.procurement.requisition.store');
    Route::post('/procurement/requisition/{id}/approve', [ErpController::class, 'approveRequisition'])->middleware($can('purchasing.approve'))->name('erp.procurement.requisition.approve');
    Route::post('/procurement/rfq', [ErpController::class, 'storeRfq'])->middleware($can('purchasing.create'))->name('erp.procurement.rfq.store');
    Route::post('/procurement/quote', [ErpController::class, 'storeSupplierQuote'])->middleware($can('purchasing.create'))->name('erp.procurement.quote.store');
    Route::post('/procurement/quote/{id}/award', [ErpController::class, 'awardSupplierQuote'])->middleware($can('purchasing.approve'))->name('erp.procurement.quote.award');
    Route::post('/procurement/quote/{id}/po', [ErpController::class, 'quoteToPurchaseOrder'])->middleware($can('purchasing.approve'))->name('erp.procurement.quote.po');

    // v7.9 — §02-05 statements, §07-01 serial stock, §13-01 corporate/FX, §14-04 webhooks
    Route::get('/reports/balance-sheet', [ErpController::class, 'balanceSheet'])->middleware($can('reports.view'))->name('erp.reports.balance_sheet');
    Route::get('/reports/cash-flow', [ErpController::class, 'cashFlow'])->middleware($can('reports.view'))->name('erp.reports.cash_flow');
    Route::get('/reports/income-statement', [ErpController::class, 'incomeStatement'])->middleware($can('reports.view'))->name('erp.reports.income_statement');
    Route::get('/serials', [ErpController::class, 'serials'])->middleware($can('inventory.view'))->name('erp.serials');
    Route::post('/serials', [ErpController::class, 'storeSerial'])->middleware($can('inventory.manage'))->name('erp.serials.store');
    Route::get('/companies', [ErpController::class, 'companies'])->middleware($can('definitions.view'))->name('erp.companies');
    Route::post('/companies', [ErpController::class, 'storeCompany'])->middleware($can('definitions.manage'))->name('erp.companies.store');
    Route::post('/branches', [ErpController::class, 'storeBranch'])->middleware($can('definitions.manage'))->name('erp.branches.store');
    Route::post('/exchange-rates', [ErpController::class, 'storeExchangeRate'])->middleware($can('definitions.manage'))->name('erp.exchange_rates.store');
    Route::get('/webhooks', [ErpController::class, 'webhooks'])->middleware($can('settings.view'))->name('erp.webhooks');
    Route::post('/webhooks', [ErpController::class, 'storeWebhook'])->middleware($can('settings.manage'))->name('erp.webhooks.store');
    Route::post('/webhooks/{id}/test', [ErpController::class, 'testWebhook'])->whereNumber('id')->middleware($can('settings.manage'))->name('erp.webhooks.test');
    Route::post('/webhooks/{id}/toggle', [ErpController::class, 'toggleWebhook'])->whereNumber('id')->middleware($can('settings.manage'))->name('erp.webhooks.toggle');
Route::get('/banking/reconciliation', [\App\Http\Controllers\BankingController::class, 'reconciliation'])->middleware($can('banking.view'))->name('erp.banking.reconciliation');
Route::post('/banking/reconciliation', [\App\Http\Controllers\BankingController::class, 'storeReconciliation'])->middleware($can('banking.manage'))->name('erp.banking.reconciliation.store');
Route::get('/assets', [ErpController::class, 'fixedAssetsHub'])->middleware($can('assets.view'))->name('erp.assets.hub');
Route::post('/assets/depreciate', [ErpController::class, 'runAssetDepreciation'])->middleware($can('assets.manage'))->name('erp.assets.depreciate.run');
// Route::get('/hr/biometric', [ErpController::class, 'biometricAttendance'])->name('erp.hr.biometric');
// Route::post('/hr/biometric/import', [ErpController::class, 'importBiometricPunch'])->name('erp.hr.biometric.import');
Route::get('/ai/assistant', [ErpController::class, 'aiAssistant'])->middleware($can('ai.view'))->name('erp.ai.assistant');

// CRM Pipeline & Manufacturing BOM (P1/P2 Enterprise Modules)
Route::get('/crm', [\App\Http\Controllers\CrmController::class, 'index'])->middleware($can('crm.view'))->name('erp.crm.index');
Route::post('/crm', [\App\Http\Controllers\CrmController::class, 'store'])->middleware($can('crm.create'))->name('erp.crm.store');
Route::get('/manufacturing/bom', [\App\Http\Controllers\ManufacturingController::class, 'index'])->middleware($can('manufacturing.view'))->name('erp.manufacturing.bom');
Route::post('/manufacturing/bom', [\App\Http\Controllers\ManufacturingController::class, 'store'])->middleware($can('manufacturing.create'))->name('erp.manufacturing.bom.store');
Route::get('/landed-costs', [\App\Http\Controllers\LandedCostController::class, 'index'])->middleware($can('purchasing.view'))->name('erp.landed_costs');
Route::post('/landed-costs', [\App\Http\Controllers\LandedCostController::class, 'store'])->middleware($can('purchasing.create'))->name('erp.landed_costs.store');
Route::get('/field-service', [\App\Http\Controllers\FieldServiceController::class, 'index'])->middleware($can('field_service.view'))->name('erp.field_service');
Route::post('/field-service', [\App\Http\Controllers\FieldServiceController::class, 'store'])->middleware($can('field_service.create'))->name('erp.field_service.store');
Route::post('/field-service/{id}/status', [\App\Http\Controllers\FieldServiceController::class, 'updateStatus'])->middleware($can('field_service.update'))->name('erp.field_service.status');

// Versioned REST API v1 (Tenant-Scoped)
Route::prefix('api/v1')->group(function () use ($can) {
    Route::get('/openapi.json', [\App\Http\Controllers\ApiV1Controller::class, 'openapi'])->name('api.v1.openapi');
    Route::get('/health', [\App\Http\Controllers\ApiV1Controller::class, 'health'])->name('api.v1.health');
    Route::middleware([\App\Http\Middleware\WatheeqAuthMiddleware::class])->group(function () use ($can) {
        Route::get('/accounts', [\App\Http\Controllers\ApiV1Controller::class, 'accounts'])->middleware($can('accounting.view'))->name('api.v1.accounts');
        Route::get('/invoices', [\App\Http\Controllers\ApiV1Controller::class, 'invoices'])->middleware($can('invoicing.view'))->name('api.v1.invoices');
        Route::get('/products', [\App\Http\Controllers\ApiV1Controller::class, 'products'])->middleware($can('inventory.view'))->name('api.v1.products');
        Route::get('/customers', [\App\Http\Controllers\ApiV1Controller::class, 'customers'])->middleware($can('contacts.view'))->name('api.v1.customers');
        Route::get('/quotations', [\App\Http\Controllers\ApiV1Controller::class, 'quotations'])->middleware($can('invoicing.view'))->name('api.v1.quotations');
        Route::get('/sales-orders', [\App\Http\Controllers\ApiV1Controller::class, 'salesOrders'])->middleware($can('invoicing.view'))->name('api.v1.sales_orders');
        Route::get('/bank-transactions', [\App\Http\Controllers\ApiV1Controller::class, 'bankTransactions'])->middleware($can('banking.view'))->name('api.v1.bank_transactions');
        Route::get('/journals', [\App\Http\Controllers\ApiV1Controller::class, 'journals'])->middleware($can('accounting.view'))->name('api.v1.journals');
        Route::get('/tax-declarations', [\App\Http\Controllers\ApiV1Controller::class, 'taxDeclarations'])->middleware($can('taxes.view'))->name('api.v1.tax_declarations');
        Route::get('/payroll-runs', [\App\Http\Controllers\ApiV1Controller::class, 'payrollRuns'])->middleware($can('hr.view'))->name('api.v1.payroll_runs');
        Route::get('/projects', [\App\Http\Controllers\ApiV1Controller::class, 'projects'])->middleware($can('projects.view'))->name('api.v1.projects');
        Route::get('/fiscal-periods', [\App\Http\Controllers\ApiV1Controller::class, 'fiscalPeriods'])->middleware($can('accounting.view'))->name('api.v1.fiscal_periods');
        Route::get('/jofotara-submissions', [\App\Http\Controllers\ApiV1Controller::class, 'jofotaraSubmissions'])->middleware($can('jofotara.view'))->name('api.v1.jofotara_submissions');
    });
});
