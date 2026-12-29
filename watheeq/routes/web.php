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
Route::get('/register', [\App\Http\Controllers\SaasPlatformController::class, 'showRegister'])->name('register');
Route::post('/register', [\App\Http\Controllers\SaasPlatformController::class, 'register'])->middleware('throttle:10,1')->name('register.submit');
Route::get('/login/mfa', [AuthController::class, 'showMfa'])->name('login.mfa');
Route::post('/login/mfa', [AuthController::class, 'verifyMfa'])->middleware('throttle:5,1')->name('login.mfa.verify');
Route::get('/locale/{locale}', [\App\Http\Controllers\LocaleController::class, 'switch'])->name('locale.public');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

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
Route::get('/vouchers/receipt-editor', [ErpController::class, 'voucherEditor'])->middleware($can('invoicing.create'))->name('erp.vouchers.receipt_editor');
Route::get('/vouchers/payment-editor', [ErpController::class, 'paymentEditor'])->middleware($can('invoicing.create'))->name('erp.vouchers.payment_editor');
Route::post('/vouchers/payment-editor', [ErpController::class, 'storePaymentEditor'])->middleware($can('invoicing.create'))->name('erp.vouchers.payment_editor.store');

// Journals
Route::get('/accounts', [ErpController::class, 'accounts'])->middleware($can('accounting.view'))->name('erp.accounts');
Route::post('/accounts', [ErpController::class, 'storeAccount'])->middleware($can('accounting.manage'))->name('erp.accounts.store');
Route::put('/accounts/{id}', [ErpController::class, 'updateAccount'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.accounts.update');
Route::delete('/accounts/{id}', [ErpController::class, 'deleteAccount'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.accounts.delete');
Route::get('/journals/create-editor', [ErpController::class, 'journalEditor'])->middleware($can('accounting.create'))->name('erp.journals.editor');
Route::post('/journals', [ErpController::class, 'storeJournal'])->middleware($can('accounting.create'))->name('erp.journals.store');
Route::post('/journals/{id}/reverse', [ErpController::class, 'reverseJournal'])->middleware($can('accounting.reverse'))->name('erp.journals.reverse');

// Stock Movements, Count & Transfers
Route::get('/products', [ErpController::class, 'products'])->middleware($can('inventory.view'))->name('erp.products');
Route::post('/products', [ErpController::class, 'storeProduct'])->middleware($can('inventory.manage'))->name('erp.products.store');
Route::post('/products/import', [ErpController::class, 'importProducts'])->middleware($can('inventory.manage'))->name('erp.products.import');
Route::put('/products/{id}', [ErpController::class, 'updateProduct'])->whereNumber('id')->middleware($can('inventory.manage'))->name('erp.products.update');
Route::delete('/products/{id}', [ErpController::class, 'deleteProduct'])->whereNumber('id')->middleware($can('inventory.manage'))->name('erp.products.delete');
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
Route::put('/contacts/{id}', [\App\Http\Controllers\ContactsController::class, 'update'])->whereNumber('id')->middleware($can('contacts.manage'))->name('erp.contacts.update');
Route::delete('/contacts/{id}', [\App\Http\Controllers\ContactsController::class, 'destroy'])->whereNumber('id')->middleware($can('contacts.manage'))->name('erp.contacts.delete');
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
Route::post('/hr/employees/{id}/deactivate', [ErpController::class, 'deactivateEmployee'])->whereNumber('id')->middleware($can('hr.manage'))->name('erp.hr.employees.deactivate');
Route::post('/hr/run-payroll', [ErpController::class, 'runPayrollExecution'])->middleware($can('hr.manage'))->name('erp.hr.run_payroll');
Route::get('/hr/payroll', [ErpController::class, 'payroll'])->middleware($can('hr.view'))->name('erp.hr.payroll');
Route::post('/hr/payroll/{id}/reverse', [\App\Http\Controllers\HrWorkplaceController::class, 'reversePayroll'])->whereNumber('id')->middleware($can('hr.manage'))->name('erp.hr.payroll.reverse');
Route::post('/hr/payroll/rates', [ErpController::class, 'savePayrollRates'])->middleware($can('hr.manage'))->name('erp.hr.payroll.rates');
Route::post('/hr/payroll/rules', [ErpController::class, 'storePayrollRule'])->middleware($can('hr.manage'))->name('erp.hr.payroll.rules.store');
Route::post('/hr/payroll/rules/{id}/close', [\App\Http\Controllers\HrWorkplaceController::class, 'closeRule'])->whereNumber('id')->middleware($can('hr.manage'))->name('erp.hr.payroll.rules.close');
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
Route::get('/hr/tax-exempt', [\App\Http\Controllers\HrWorkplaceController::class, 'taxExemptEditor'])->middleware($can('hr.view'))->name('erp.hr.tax_exempt');
Route::post('/hr/tax-exempt', [\App\Http\Controllers\HrWorkplaceController::class, 'storeTaxExempt'])->middleware($can('hr.manage'))->name('erp.hr.tax_exempt.store');
Route::delete('/hr/tax-exempt/{id}', [ErpController::class, 'deleteHrTaxExempt'])->middleware($can('hr.manage'))->name('erp.hr.tax_exempt.delete');
Route::get('/hr/biometric', [\App\Http\Controllers\HrWorkplaceController::class, 'biometric'])->middleware($can('hr.view'))->name('erp.hr.biometric');
Route::post('/hr/biometric/import', [\App\Http\Controllers\HrWorkplaceController::class, 'importBiometricPunch'])->middleware($can('hr.manage'))->name('erp.hr.biometric.import');

// Page 4: Hotels & Sub-Screens
Route::get('/hotels', [ErpController::class, 'hotels'])->middleware($can('hotels.view'))->name('erp.hotels');
Route::post('/hotels/rooms', [ErpController::class, 'storeHotelRoom'])->middleware($can('hotels.manage'))->name('erp.hotels.rooms.store');
Route::post('/hotels/bookings', [ErpController::class, 'storeBooking'])->middleware($can('hotels.manage'))->name('erp.hotels.store');
Route::get('/hotels/bookings/{id}/folio', [\App\Http\Controllers\HotelFolioController::class, 'folio'])->whereNumber('id')->middleware($can('hotels.view'))->name('erp.hotels.bookings.folio');
Route::post('/hotels/bookings/{id}/charges', [\App\Http\Controllers\HotelFolioController::class, 'storeCharge'])->whereNumber('id')->middleware($can('hotels.manage'))->name('erp.hotels.bookings.charges.store');
Route::post('/hotels/bookings/{id}/partial-payment', [\App\Http\Controllers\HotelFolioController::class, 'recordPartialPayment'])->whereNumber('id')->middleware($can('hotels.manage'))->name('erp.hotels.bookings.partial_payment');
Route::post('/hotels/bookings/{id}/checkout', [\App\Http\Controllers\HotelFolioController::class, 'checkout'])->whereNumber('id')->middleware($can('hotels.manage'))->name('erp.hotels.bookings.checkout');
Route::post('/hotels/folio-charges/{id}/reverse', [\App\Http\Controllers\HotelFolioController::class, 'reverseCharge'])->whereNumber('id')->middleware($can('hotels.manage'))->name('erp.hotels.folio_charges.reverse');
Route::get('/hotels/guests', [ErpController::class, 'hotelGuests'])->middleware($can('hotels.view'))->name('erp.hotels.guests');
Route::post('/hotels/guests', [ErpController::class, 'storeHotelGuest'])->middleware($can('hotels.manage'))->name('erp.hotels.guests.store');
Route::post('/hotels/guests/{id}/blacklist', [ErpController::class, 'toggleHotelGuestBlacklist'])->whereNumber('id')->middleware($can('hotels.manage'))->name('erp.hotels.guests.blacklist');
Route::delete('/hotels/guests/{id}', [ErpController::class, 'deleteHotelGuest'])->whereNumber('id')->middleware($can('hotels.manage'))->name('erp.hotels.guests.delete');

// Page 5: POS & Sub-Screens
Route::get('/pos', [\App\Http\Controllers\PosController::class, 'index'])->middleware($can('pos.view'))->name('erp.pos');
Route::post('/pos/checkout', [\App\Http\Controllers\PosController::class, 'checkout'])->middleware($can('pos.view'))->name('erp.pos.checkout');
Route::post('/pos/invoices/{id}/reverse', [\App\Http\Controllers\PosController::class, 'reverseInvoice'])->whereNumber('id')->middleware($can('pos.manage'))->name('erp.pos.invoices.reverse');
Route::get('/pos/hub', [\App\Http\Controllers\PosController::class, 'hub'])->middleware($can('pos.view'))->name('erp.pos.hub');
Route::get('/pos/campaigns', [\App\Http\Controllers\PosController::class, 'campaigns'])->middleware($can('pos.view'))->name('erp.pos.campaigns');
Route::post('/pos/campaigns', [\App\Http\Controllers\PosController::class, 'storeCampaign'])->middleware($can('pos.manage'))->name('erp.pos.campaigns.store');
Route::post('/pos/campaigns/{id}/toggle', [\App\Http\Controllers\PosController::class, 'toggleCampaign'])->whereNumber('id')->middleware($can('pos.manage'))->name('erp.pos.campaigns.toggle');
Route::delete('/pos/campaigns/{id}', [\App\Http\Controllers\PosController::class, 'deleteCampaign'])->whereNumber('id')->middleware($can('pos.manage'))->name('erp.pos.campaigns.delete');
Route::get('/pos/shifts', [\App\Http\Controllers\PosController::class, 'shifts'])->middleware($can('pos.view'))->name('erp.pos.shifts');
Route::get('/pos/shifts/{id}/zreport', [\App\Http\Controllers\PosController::class, 'zReport'])->whereNumber('id')->middleware($can('pos.view'))->name('erp.pos.shifts.zreport');
Route::post('/pos/shifts/open', [\App\Http\Controllers\PosController::class, 'openShift'])->middleware($can('pos.manage'))->name('erp.pos.shifts.open');
Route::post('/pos/shifts/close', [\App\Http\Controllers\PosController::class, 'closeShift'])->middleware($can('pos.manage'))->name('erp.pos.shifts.close');
Route::get('/pos/options', [\App\Http\Controllers\PosController::class, 'options'])->middleware($can('pos.view'))->name('erp.pos.options');
Route::post('/pos/options', [\App\Http\Controllers\PosController::class, 'storeOptions'])->middleware($can('pos.manage'))->name('erp.pos.options.store');
Route::get('/pos/reports', [\App\Http\Controllers\PosController::class, 'reports'])->middleware($can('pos.view'))->name('erp.pos.reports');
Route::get('/admin/permissions', [\App\Http\Controllers\AdminController::class, 'permissions'])->middleware($can('admin.manage'))->name('erp.admin.permissions');
Route::post('/admin/permissions', [\App\Http\Controllers\AdminController::class, 'storePermissions'])->middleware($can('admin.manage'))->name('erp.admin.permissions.store');
Route::post('/admin/users/{id}/reset-2fa', [\App\Http\Controllers\TwoFactorController::class, 'adminReset'])->middleware($can('admin.manage'))->name('erp.admin.users.reset_2fa');

// Self-Service TOTP 2FA / MFA Security (§15-02)
Route::get('/security/2fa', [\App\Http\Controllers\TwoFactorController::class, 'index'])->middleware($can('dashboard.view'))->name('erp.security.2fa');
Route::post('/security/2fa/confirm', [\App\Http\Controllers\TwoFactorController::class, 'confirm'])->middleware($can('dashboard.view'))->name('erp.security.2fa.confirm');
Route::post('/security/2fa/disable', [\App\Http\Controllers\TwoFactorController::class, 'disable'])->middleware($can('dashboard.view'))->name('erp.security.2fa.disable');

// Multi-Tenant SaaS Platform Super Admin Approvals, User Controls & SMTP Test (v12.0)
Route::get('/platform/approvals', [\App\Http\Controllers\SaasPlatformController::class, 'approvalsIndex'])->middleware($can('admin.manage'))->name('erp.platform.approvals');
Route::post('/platform/tenants/{id}/approve', [\App\Http\Controllers\SaasPlatformController::class, 'approveTenant'])->middleware($can('admin.manage'))->name('erp.platform.tenants.approve');
Route::post('/platform/tenants/{id}/reject', [\App\Http\Controllers\SaasPlatformController::class, 'rejectTenant'])->middleware($can('admin.manage'))->name('erp.platform.tenants.reject');
Route::post('/platform/tenants/{id}/modules', [\App\Http\Controllers\SaasPlatformController::class, 'updateTenantModules'])->middleware($can('admin.manage'))->name('erp.platform.tenants.modules');
Route::post('/platform/tenants/{id}/toggle-active', [\App\Http\Controllers\SaasPlatformController::class, 'toggleTenantActive'])->whereNumber('id')->middleware($can('admin.manage'))->name('erp.platform.tenants.toggle_active');
Route::post('/platform/tenants/{id}/reset-password', [\App\Http\Controllers\SaasPlatformController::class, 'resetTenantPassword'])->whereNumber('id')->middleware($can('admin.manage'))->name('erp.platform.tenants.reset_password');
Route::delete('/platform/tenants/{id}', [\App\Http\Controllers\SaasPlatformController::class, 'deleteTenant'])->whereNumber('id')->middleware($can('admin.manage'))->name('erp.platform.tenants.delete');
Route::post('/platform/users/{id}/toggle-active', [\App\Http\Controllers\SaasPlatformController::class, 'toggleUserActive'])->middleware($can('admin.manage'))->name('erp.platform.users.toggle_active');
Route::post('/platform/users/{id}/reset-password', [\App\Http\Controllers\SaasPlatformController::class, 'resetUserPassword'])->middleware($can('admin.manage'))->name('erp.platform.users.reset_password');
Route::delete('/platform/users/{id}', [\App\Http\Controllers\SaasPlatformController::class, 'deleteUser'])->middleware($can('admin.manage'))->name('erp.platform.users.delete');
Route::post('/platform/test-email', [\App\Http\Controllers\SaasPlatformController::class, 'sendTestEmail'])->middleware($can('admin.manage'))->name('erp.platform.test_email');

// Tenant-Isolated Portable Backup Export & 1-Click Cross-Laptop Restore (v12.0)
Route::get('/company/backup', [\App\Http\Controllers\TenantBackupController::class, 'index'])->middleware($can('admin.view'))->name('erp.company.backup');
Route::get('/company/backup/export', [\App\Http\Controllers\TenantBackupController::class, 'export'])->middleware($can('admin.view'))->name('erp.company.backup.export');
Route::post('/company/backup/restore', [\App\Http\Controllers\TenantBackupController::class, 'restore'])->middleware($can('admin.manage'))->name('erp.company.backup.restore');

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
Route::post('/jofotara/test-connection', [\App\Http\Controllers\JoFotaraController::class, 'testConnection'])->middleware($can('jofotara.manage'))->name('erp.jofotara.test_connection');
Route::post('/invoices/{id}/jofotara-submit', [\App\Http\Controllers\JoFotaraController::class, 'submitInvoice'])->middleware($can('jofotara.submit'))->name('erp.invoices.jofotara.submit');
Route::post('/jofotara/batch-submit', [\App\Http\Controllers\JoFotaraController::class, 'batchSubmit'])->middleware($can('jofotara.submit'))->name('erp.jofotara.batch.submit');
Route::post('/jofotara/retry-failed', [\App\Http\Controllers\JoFotaraController::class, 'retryFailed'])->middleware($can('jofotara.submit'))->name('erp.jofotara.retry_failed');
// §04-05 reconciliation: confirm the upstream state before any resend (W-24).
Route::post('/jofotara/{id}/reconcile', [\App\Http\Controllers\JoFotaraController::class, 'reconcile'])->middleware($can('jofotara.submit'))->name('erp.jofotara.reconcile');
Route::get('/invoices/{id}/ubl-xml', [\App\Http\Controllers\JoFotaraController::class, 'previewUblXml'])->middleware($can('jofotara.view'))->name('erp.invoices.ubl.xml');

// §02-04 Fiscal calendar: periods, period close/reopen and year-end close
Route::get('/fiscal-calendar', [\App\Http\Controllers\FiscalCalendarController::class, 'index'])->middleware($can('accounting.view'))->name('erp.fiscal.index');
Route::post('/fiscal-calendar/years', [\App\Http\Controllers\FiscalCalendarController::class, 'storeYear'])->middleware($can('accounting.manage'))->name('erp.fiscal.years.store');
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
Route::post('/admin/users', [\App\Http\Controllers\AdminController::class, 'storeUser'])->middleware([$can('admin.manage'), 'throttle:30,1'])->name('erp.admin.users.store');
Route::post('/admin/users/{id}', [\App\Http\Controllers\AdminController::class, 'updateUser'])->whereNumber('id')->middleware([$can('admin.manage'), 'throttle:30,1'])->name('erp.admin.users.update');
Route::delete('/admin/users/{id}', [\App\Http\Controllers\AdminController::class, 'deleteUser'])->whereNumber('id')->middleware([$can('admin.manage'), 'throttle:30,1'])->name('erp.admin.users.delete');

// Seamless Hardware Barcode & QR Code Real-Time Lookup Engine
Route::get('/api/products/lookup', [ErpController::class, 'lookupProductByBarcode'])->middleware($can('inventory.view'))->name('erp.products.lookup');

// Video 7: Print Options Customizer (14_6i.php), System Preferences (14_3i.php), and Installments (6_5_1i.php)
Route::get('/settings/print-options', [ErpController::class, 'printOptions'])->middleware($can('settings.view'))->name('erp.settings.print_options');
Route::post('/settings/print-options', [ErpController::class, 'savePrintOptions'])->middleware([$can('settings.manage'), 'throttle:30,1'])->name('erp.settings.print_options.save');
Route::post('/settings/print-options/preview', [ErpController::class, 'previewPrintOptions'])->middleware([$can('settings.view'), 'throttle:60,1'])->name('erp.settings.print_options.preview');
Route::get('/settings/preferences', [ErpController::class, 'preferences'])->middleware($can('settings.view'))->name('erp.settings.preferences');
Route::post('/settings/preferences', [ErpController::class, 'savePreferences'])->middleware($can('settings.manage'))->name('erp.settings.preferences.save');
Route::get('/vouchers/installments', [ErpController::class, 'installmentVouchers'])->middleware($can('invoicing.view'))->name('erp.vouchers.installments');
Route::get('/vouchers/installments/create', [ErpController::class, 'createInstallmentVoucher'])->middleware($can('invoicing.create'))->name('erp.vouchers.installments.create');
Route::post('/vouchers/installments', [ErpController::class, 'storeInstallmentVoucher'])->middleware($can('invoicing.create'))->name('erp.vouchers.installments.store');

// Enterprise & Government-Grade Extensions (PDF Specification Baseline)
Route::get('/projects', [ErpController::class, 'projects'])->middleware($can('projects.view'))->name('erp.projects');
Route::post('/projects', [ErpController::class, 'storeProject'])->middleware($can('projects.manage'))->name('erp.projects.store');
Route::post('/projects/{id}/update', [\App\Http\Controllers\ProjectBoqController::class, 'updateProject'])->whereNumber('id')->middleware($can('projects.manage'))->name('erp.projects.update');
Route::delete('/projects/{id}', [\App\Http\Controllers\ProjectBoqController::class, 'deleteProject'])->whereNumber('id')->middleware($can('projects.manage'))->name('erp.projects.delete');
Route::post('/projects/{id}/costs', [ErpController::class, 'storeProjectCost'])->whereNumber('id')->middleware($can('projects.manage'))->name('erp.projects.costs.store');
Route::post('/projects/{id}/boq', [\App\Http\Controllers\ProjectBoqController::class, 'storeBoq'])->whereNumber('id')->middleware($can('projects.manage'))->name('erp.projects.boq.store');
Route::post('/projects/{id}/boq/{boqId}/update', [\App\Http\Controllers\ProjectBoqController::class, 'updateBoqItem'])->whereNumber(['id', 'boqId'])->middleware($can('projects.manage'))->name('erp.projects.boq.update');
Route::delete('/projects/{id}/boq/{boqId}', [\App\Http\Controllers\ProjectBoqController::class, 'deleteBoqItem'])->whereNumber(['id', 'boqId'])->middleware($can('projects.manage'))->name('erp.projects.boq.delete');
Route::get('/projects/{id}/print', [\App\Http\Controllers\ProjectBoqController::class, 'printProject'])->whereNumber('id')->middleware($can('projects.view'))->name('erp.projects.print');
Route::get('/procurement/matching', [\App\Http\Controllers\ThreeWayMatchingController::class, 'index'])->middleware($can('purchasing.view'))->name('erp.procurement.matching');
Route::redirect('/procurement/three-way-matching', '/procurement/matching')->middleware($can('purchasing.view'))->name('erp.procurement.three_way_matching');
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
Route::get('/ai/assistant', [ErpController::class, 'aiAssistant'])->middleware($can('ai.view'))->name('erp.ai.assistant');

// CRM Pipeline & Manufacturing BOM (P1/P2 Enterprise Modules)
Route::get('/crm', [\App\Http\Controllers\CrmController::class, 'index'])->middleware($can('crm.view'))->name('erp.crm.index');
Route::post('/crm', [\App\Http\Controllers\CrmController::class, 'store'])->middleware($can('crm.create'))->name('erp.crm.store');
Route::post('/crm/leads/{id}/update', [\App\Http\Controllers\CrmController::class, 'update'])->whereNumber('id')->middleware($can('crm.create'))->name('erp.crm.leads.update');
Route::delete('/crm/leads/{id}', [\App\Http\Controllers\CrmController::class, 'destroy'])->whereNumber('id')->middleware($can('crm.create'))->name('erp.crm.leads.delete');
Route::post('/crm/leads/{id}/convert', [\App\Http\Controllers\CrmController::class, 'convertToCustomer'])->whereNumber('id')->middleware($can('crm.create'))->name('erp.crm.leads.convert');
Route::get('/manufacturing/bom', [\App\Http\Controllers\ManufacturingController::class, 'index'])->middleware($can('manufacturing.view'))->name('erp.manufacturing.bom');
Route::post('/manufacturing/bom', [\App\Http\Controllers\ManufacturingController::class, 'store'])->middleware($can('manufacturing.create'))->name('erp.manufacturing.bom.store');
Route::get('/manufacturing/bom/{id}/print', [\App\Http\Controllers\ProjectBoqController::class, 'printBom'])->whereNumber('id')->middleware($can('manufacturing.view'))->name('erp.manufacturing.bom.print');
Route::get('/landed-costs', [\App\Http\Controllers\LandedCostController::class, 'index'])->middleware($can('purchasing.view'))->name('erp.landed_costs');
Route::post('/landed-costs', [\App\Http\Controllers\LandedCostController::class, 'store'])->middleware($can('purchasing.create'))->name('erp.landed_costs.store');
Route::get('/field-service', [\App\Http\Controllers\FieldServiceController::class, 'index'])->middleware($can('field_service.view'))->name('erp.field_service');
Route::post('/field-service', [\App\Http\Controllers\FieldServiceController::class, 'store'])->middleware($can('field_service.create'))->name('erp.field_service.store');
Route::post('/field-service/{id}/status', [\App\Http\Controllers\FieldServiceController::class, 'updateStatus'])->middleware($can('field_service.update'))->name('erp.field_service.status');
Route::get('/field-service/{id}/print', [\App\Http\Controllers\ProjectBoqController::class, 'printFieldService'])->whereNumber('id')->middleware($can('field_service.view'))->name('erp.field_service.print');

// Phase 1: close cycle, budgets, write-offs, consolidation and tax classification
Route::get('/recurring-journals', [ErpController::class, 'recurringJournals'])->middleware($can('accounting.view'))->name('erp.recurring');
Route::post('/recurring-journals', [ErpController::class, 'storeRecurringTemplate'])->middleware($can('accounting.create'))->name('erp.recurring.store');
Route::post('/recurring-journals/run', [ErpController::class, 'runRecurring'])->middleware($can('accounting.manage'))->name('erp.recurring.run');
Route::post('/recurring-journals/{id}/toggle', [ErpController::class, 'toggleRecurringTemplate'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.recurring.toggle');

Route::get('/amortisation', [ErpController::class, 'amortisationSchedules'])->middleware($can('accounting.view'))->name('erp.amortisation');
Route::post('/amortisation', [ErpController::class, 'storeAmortisationSchedule'])->middleware($can('accounting.create'))->name('erp.amortisation.store');
Route::post('/amortisation/post', [ErpController::class, 'postAmortisation'])->middleware($can('accounting.manage'))->name('erp.amortisation.post');
Route::post('/amortisation/{id}/terminate', [ErpController::class, 'terminateAmortisation'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.amortisation.terminate');

Route::get('/budgets', [ErpController::class, 'budgets'])->middleware($can('accounting.view'))->name('erp.budgets');
Route::post('/budgets', [ErpController::class, 'storeBudget'])->middleware($can('accounting.create'))->name('erp.budgets.store');
Route::post('/budgets/{id}/lines', [ErpController::class, 'storeBudgetLine'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.budgets.lines');
Route::post('/budgets/{id}/approve', [ErpController::class, 'approveBudget'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.budgets.approve');
Route::post('/budgets/{id}/lock', [ErpController::class, 'lockBudget'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.budgets.lock');

Route::get('/write-offs', [ErpController::class, 'writeOffs'])->middleware($can('accounting.view'))->name('erp.write_offs');
Route::post('/write-offs', [ErpController::class, 'storeWriteOff'])->middleware($can('accounting.create'))->name('erp.write_offs.store');
Route::post('/write-offs/{id}/approve', [ErpController::class, 'approveWriteOff'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.write_offs.approve');

Route::get('/consolidation', [ErpController::class, 'consolidation'])->middleware($can('accounting.view'))->name('erp.consolidation');
Route::post('/consolidation/groups', [ErpController::class, 'storeConsolidationGroup'])->middleware($can('accounting.manage'))->name('erp.consolidation.groups.store');
Route::post('/consolidation/groups/{id}/members', [ErpController::class, 'storeConsolidationMember'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.consolidation.members.store');
Route::post('/consolidation/groups/{id}/run', [ErpController::class, 'runConsolidation'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.consolidation.run');
Route::post('/consolidation/runs/{id}/approve', [ErpController::class, 'approveConsolidation'])->whereNumber('id')->middleware($can('accounting.manage'))->name('erp.consolidation.approve');

Route::get('/tax-classification', [ErpController::class, 'taxClassification'])->middleware($can('taxes.view'))->name('erp.tax_classification');
Route::post('/tax-classification/codes/{id}', [ErpController::class, 'storeTaxClassification'])->whereNumber('id')->middleware($can('taxes.manage'))->name('erp.tax_classification.codes.update');
Route::post('/tax-classification/reasons', [ErpController::class, 'storeTaxExemptionReason'])->middleware($can('taxes.manage'))->name('erp.tax_classification.reasons.store');

// Phase 2: CRM pipeline, commercial cycle and the customer portal
Route::get('/crm/pipeline', [ErpController::class, 'crmPipeline'])->middleware($can('crm.view'))->name('erp.crm.pipeline');
Route::post('/crm/pipelines', [ErpController::class, 'storeCrmPipeline'])->middleware($can('crm.create'))->name('erp.crm.pipelines.store');
Route::post('/crm/opportunities', [ErpController::class, 'storeCrmOpportunity'])->middleware($can('crm.create'))->name('erp.crm.opportunities.store');
Route::post('/crm/opportunities/{id}/stage', [ErpController::class, 'moveCrmStage'])->whereNumber('id')->middleware($can('crm.create'))->name('erp.crm.opportunities.stage');

Route::get('/commercial', [ErpController::class, 'salesCommercial'])->middleware($can('invoicing.view'))->name('erp.sales.commercial');
Route::post('/commercial/quotations', [\App\Http\Controllers\SalesOrderController::class, 'storeQuotation'])->middleware($can('invoicing.create'))->name('erp.sales.quotations.store');
Route::post('/commercial/quotations/{id}/convert', [\App\Http\Controllers\SalesOrderController::class, 'convertToOrder'])->whereNumber('id')->middleware($can('invoicing.create'))->name('erp.sales.quotations.convert');
Route::get('/commercial/quotations/{id}/print', [\App\Http\Controllers\SalesOrderController::class, 'printQuotation'])->whereNumber('id')->middleware($can('invoicing.view'))->name('erp.sales.quotations.print');
Route::post('/commercial/quotations/{id}/versions', [ErpController::class, 'storeQuotationVersion'])->whereNumber('id')->middleware($can('invoicing.create'))->name('erp.sales.quotations.versions.store');
Route::post('/commercial/reservations', [ErpController::class, 'storeReservation'])->middleware($can('invoicing.create'))->name('erp.sales.reservations.store');
Route::post('/commercial/reservations/release', [ErpController::class, 'releaseReservation'])->middleware($can('invoicing.create'))->name('erp.sales.reservations.release');
Route::post('/commercial/debit-notes', [ErpController::class, 'storeDebitNote'])->middleware($can('invoicing.create'))->name('erp.sales.debit_notes.store');

Route::get('/customer-portal', [ErpController::class, 'customerPortal'])->middleware($can('contacts.view'))->name('erp.customer_portal');
Route::post('/customer-portal/tokens', [ErpController::class, 'issuePortalToken'])->middleware($can('contacts.manage'))->name('erp.customer_portal.tokens.store');
Route::post('/customer-portal/deliveries', [ErpController::class, 'storeMessageDelivery'])->middleware($can('contacts.manage'))->name('erp.customer_portal.deliveries.store');

// FR-B5: the only public ERP route. A single-use, expiring token is the credential (QA-070, QA-107).
Route::get('/portal/{token}', [ErpController::class, 'customerPortalView'])->middleware('throttle:30,1')->name('erp.portal.view');
Route::post('/portal/{token}/confirm', [ErpController::class, 'customerPortalConfirm'])->middleware('throttle:30,1')->name('erp.portal.confirm');

// Phase 3: operations desk (attendance, disposals, work orders, billing, replenishment, offline POS)
Route::get('/operations', [ErpController::class, 'operationsDesk'])->middleware($can('accounting.view'))->name('erp.operations');
Route::post('/operations/shifts', [ErpController::class, 'storeAttendanceShift'])->middleware($can('hr.manage'))->name('erp.operations.shifts.store');
Route::post('/operations/shift-minutes', [ErpController::class, 'computeShift'])->middleware($can('hr.view'))->name('erp.operations.shift_minutes');
Route::post('/operations/attendance-import', [ErpController::class, 'importAttendance'])->middleware($can('hr.manage'))->name('erp.operations.attendance.import');
Route::post('/operations/asset-disposals', [ErpController::class, 'storeAssetDisposal'])->middleware($can('assets.manage'))->name('erp.operations.disposals.store');
Route::post('/operations/work-orders', [ErpController::class, 'storeWorkOrder'])->middleware($can('manufacturing.create'))->name('erp.operations.work_orders.store');
Route::post('/operations/progress-billings', [ErpController::class, 'storeProgressBilling'])->middleware($can('projects.manage'))->name('erp.operations.progress_billing.store');
Route::post('/operations/replenishment', [ErpController::class, 'storeReplenishment'])->middleware($can('inventory.manage'))->name('erp.operations.replenishment.store');
Route::post('/operations/replenishment/calc', [ErpController::class, 'calculateReplenishment'])->middleware($can('inventory.view'))->name('erp.operations.replenishment.calc');
Route::post('/operations/pos-offline', [ErpController::class, 'storeOfflineSale'])->middleware($can('pos.manage'))->name('erp.operations.pos_offline.store');
Route::post('/operations/pos-offline/{id}/replay', [ErpController::class, 'replayPosOffline'])->whereNumber('id')->middleware($can('pos.manage'))->name('erp.operations.pos_offline.replay');

// Phase 2 remainder (FR-D1/D2) and Phase 4 (FR-E/F/G): collections, dunning,
// platform evidence and the insight dashboard.
Route::get('/collections', [ErpController::class, 'collections'])->middleware($can('accounting.view'))->name('erp.collections');
Route::post('/collections/refresh', [ErpController::class, 'refreshCollections'])->middleware($can('accounting.manage'))->name('erp.collections.refresh');
Route::post('/collections/assign', [ErpController::class, 'assignCollection'])->middleware($can('accounting.manage'))->name('erp.collections.assign');
Route::post('/collections/actions', [ErpController::class, 'storeCollectionAction'])->middleware($can('accounting.manage'))->name('erp.collections.actions.store');
Route::post('/collections/dunning-levels', [ErpController::class, 'storeDunningLevel'])->middleware($can('accounting.manage'))->name('erp.dunning.levels.store');
Route::post('/collections/dunning/run', [ErpController::class, 'runDunning'])->middleware($can('accounting.manage'))->name('erp.dunning.run');

Route::get('/platform', [ErpController::class, 'platform'])->middleware($can('settings.view'))->name('erp.platform');
Route::post('/platform/api-tokens', [ErpController::class, 'storeApiToken'])->middleware($can('settings.manage'))->name('erp.platform.tokens.store');
Route::post('/platform/api-tokens/{id}/revoke', [ErpController::class, 'revokeApiToken'])->whereNumber('id')->middleware($can('settings.manage'))->name('erp.platform.tokens.revoke');
Route::post('/platform/backup-drill', [ErpController::class, 'runBackupDrill'])->middleware($can('settings.manage'))->name('erp.platform.drill');
Route::post('/platform/performance', [ErpController::class, 'runPerformance'])->middleware($can('settings.manage'))->name('erp.platform.performance');

Route::get('/import', [\App\Http\Controllers\DataImportController::class, 'index'])->middleware($can('settings.view'))->name('erp.import');
Route::post('/import', [\App\Http\Controllers\DataImportController::class, 'store'])->middleware($can('settings.manage'))->name('erp.import.store');

// v10.0 Hesabate-Parity Accountant Workflows
Route::get('/accounting/source-entry/{sourceType}/{sourceId}', [\App\Http\Controllers\HesabateWorkflowController::class, 'sourceEntry'])
    ->whereNumber('sourceId')
    ->middleware($can('accounting.view'))
    ->name('erp.accounting.source_entry');
Route::get('/invoices/lookup', [\App\Http\Controllers\HesabateWorkflowController::class, 'lookupInvoice'])
    ->middleware($can('invoicing.view'))
    ->name('erp.invoices.lookup');
Route::get('/vouchers/lookup', [\App\Http\Controllers\HesabateWorkflowController::class, 'lookupVoucher'])
    ->middleware($can('invoicing.view'))
    ->name('erp.vouchers.lookup');
Route::post('/contacts/quick-store', [\App\Http\Controllers\HesabateWorkflowController::class, 'quickStoreContact'])
    ->middleware($can('contacts.manage'))
    ->name('erp.contacts.quick_store');
Route::get('/reports/export-csv', [\App\Http\Controllers\HesabateWorkflowController::class, 'exportStatementCsv'])
    ->middleware($can('reports.view'))
    ->name('erp.reports.export_csv');
Route::post('/treasury/transfer', [\App\Http\Controllers\HesabateWorkflowController::class, 'storeTreasuryTransfer'])
    ->middleware($can('accounting.create'))
    ->name('erp.treasury.transfer');
Route::get('/admin/backup-download', [\App\Http\Controllers\HesabateWorkflowController::class, 'downloadBackup'])
    ->middleware($can('admin.manage'))
    ->name('erp.admin.backup_download');
Route::get('/reports/sales-profit', [\App\Http\Controllers\HesabateWorkflowController::class, 'salesProfitReport'])
    ->middleware($can('reports.view'))
    ->name('erp.reports.sales_profit');

// v11.0 Enterprise Workplace Suite (Restaurant POS, Expiry & Stocktake, Hotel Housekeeping, Cost Centers, Industry Profile)
Route::get('/pos/tables', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'posTables'])
    ->middleware($can('pos.view'))
    ->name('erp.pos.tables');
Route::post('/pos/tables', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'storePosTable'])
    ->middleware($can('pos.manage'))
    ->name('erp.pos.tables.store');
Route::post('/pos/tables/{id}/status', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'updatePosTableStatus'])
    ->whereNumber('id')
    ->middleware($can('pos.manage'))
    ->name('erp.pos.tables.status');
Route::get('/reports/expiry', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'expiryReport'])
    ->middleware($can('inventory.view'))
    ->name('erp.reports.expiry');
Route::post('/reports/expiry/update', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'updateProductBatch'])
    ->middleware($can('inventory.manage'))
    ->name('erp.reports.expiry.update');
Route::get('/inventory/stocktake', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'stocktakeIndex'])
    ->middleware($can('inventory.view'))
    ->name('erp.inventory.stocktake');
Route::post('/inventory/stocktake', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'storeStocktake'])
    ->middleware($can('inventory.manage'))
    ->name('erp.inventory.stocktake.store');
Route::post('/hotels/rooms/{id}/status', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'updateHotelRoomStatus'])
    ->whereNumber('id')
    ->middleware($can('hotels.manage'))
    ->name('erp.hotels.rooms.status');
Route::get('/reports/cost-centers', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'costCenterReport'])
    ->middleware($can('reports.view'))
    ->name('erp.reports.cost_centers');
Route::post('/admin/industry-profile', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'updateIndustryProfile'])
    ->middleware($can('admin.manage'))
    ->name('erp.admin.industry_profile');

// v11.1 HR Leaves, Official Payslip, 6-Col Trial Balance & Audit Log
Route::get('/hr/leaves', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'hrLeaves'])
    ->middleware($can('hr.view'))
    ->name('erp.hr.leaves');
Route::post('/hr/leaves', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'storeHrLeave'])
    ->middleware($can('hr.manage'))
    ->name('erp.hr.leaves.store');
Route::post('/hr/leaves/{id}/status', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'updateHrLeaveStatus'])
    ->whereNumber('id')
    ->middleware($can('hr.manage'))
    ->name('erp.hr.leaves.status');
Route::get('/hr/payslip/{id}', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'hrPayslip'])
    ->whereNumber('id')
    ->middleware($can('hr.view'))
    ->name('erp.hr.payslip');
Route::get('/reports/trial-balance-6col', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'trialBalanceSixCol'])
    ->middleware($can('reports.view'))
    ->name('erp.reports.trial_balance_6col');
Route::get('/reports/audit-log', [\App\Http\Controllers\EnterpriseWorkplaceController::class, 'auditLogReport'])
    ->middleware($can('reports.view'))
    ->name('erp.reports.audit_log');

// Convenience URL aliases for direct navigation (GET-only so POST /journals is NEVER shadowed!)
Route::get('/users/switch-back', [\App\Http\Controllers\AdminController::class, 'switchBackToAdmin'])->middleware($can('dashboard.view'))->name('erp.users.switch_back');
Route::get('/journals', fn () => redirect()->route('erp.journals.editor'))->middleware($can('accounting.create'))->name('erp.journals.redirect');
Route::get('/fiscal-years', fn () => redirect()->route('erp.fiscal.index'))->middleware($can('accounting.view'))->name('erp.fiscal_years.redirect');
Route::get('/installments', fn () => redirect()->route('erp.vouchers.installments'))->middleware($can('invoicing.view'))->name('erp.installments.redirect');
Route::get('/warehouses', fn () => redirect()->route('erp.products'))->middleware($can('inventory.view'))->name('erp.warehouses.redirect');

Route::get('/insights', [ErpController::class, 'insights'])->middleware($can('reports.view'))->name('erp.insights');
Route::get('/reports/budget-drilldown', [ErpController::class, 'budgetDrilldown'])->middleware($can('reports.view'))->name('erp.reports.budget_drilldown');
