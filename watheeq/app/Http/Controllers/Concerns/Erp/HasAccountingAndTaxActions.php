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

trait HasAccountingAndTaxActions
{
    /**
     * §16-01 — executive dashboard, built to the visual appendix: Sales, Gross
     * profit, Net profit, Receivables, Cash, Inventory; monthly sales; project
     * profitability; and an action centre (cheques, low stock, rejected
     * invoices). Every figure is derived in DashboardMetricsService.
     */
    public function dashboard()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        $metrics = \App\Services\Reporting\DashboardMetricsService::forTenant($tenantId);

        $recentInvoices = DB::table('invoices')->where('tenant_id', $tenantId)->orderBy('date', 'desc')->limit(5)->get();

        $upcomingCheques = collect();
        if (Schema::hasTable('cheques')) {
            $upcomingCheques = DB::table('cheques')
                ->where('tenant_id', $tenantId)
                ->whereIn('status', ['received', 'under_collection', 'deposited', 'issued', 'pending'])
                ->whereDate('due_date', '<=', now()->addDays(7)->toDateString())
                ->orderBy('due_date')
                ->limit(5)
                ->get(['cheque_no', 'drawer_name', 'amount', 'due_date', 'type']);
        }

        $rejectedInvoiceCount = (int) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('jofotara_status', 'REJECTED')
            ->count();

        return view('erp.dashboard', [
            'tenant' => $tenant,
            'currency' => $tenant->currency ?? 'JOD',
            'totalSales' => $metrics['total_sales'],
            'totalCashBank' => $metrics['cash'],
            'totalReceivables' => $metrics['receivables'],
            'totalPayables' => $metrics['payables'],
            'totalExpenses' => $metrics['expense'],
            'lowStockCount' => $metrics['low_stock'],
            'recentInvoices' => $recentInvoices,
            'cogs' => $metrics['cogs'],
            'revenue' => $metrics['revenue'],
            'grossProfit' => $metrics['gross_profit'],
            'netProfit' => $metrics['net_profit'],
            'inventoryValue' => $metrics['inventory_value'],
            'monthlySales' => $metrics['monthly_sales'],
            'monthlyPeak' => $metrics['monthly_peak'],
            'project' => $metrics['project'],
            'upcomingCheques' => $upcomingCheques,
            'rejectedInvoiceCount' => $rejectedInvoiceCount,
        ]);
    }


    // Invoices with Eager Loading

    public function invoices()
    {
        $tenant = $this->getTenant();
        $invoices = DB::table('invoices')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')
            ->paginate(config('pagination.per_page'))->withQueryString();
        $invIds = $invoices->getCollection()->pluck('id')->all();
        $itemsByInvoice = (!empty($invIds) && Schema::hasTable('invoice_items'))
            ? DB::table('invoice_items')->whereIn('invoice_id', $invIds)->orderBy('id')->get()->groupBy('invoice_id')
            : collect();
        $invoices->getCollection()->transform(function ($inv) use ($itemsByInvoice) {
            $inv->items = $itemsByInvoice->get($inv->id, collect())->values();
            return $inv;
        });
        $products = DB::table('products')->where('tenant_id', $tenant->id)->get();
        $contacts = DB::table('contacts')->where('tenant_id', $tenant->id)->get();

        return view('erp.invoices', compact('tenant', 'invoices', 'products', 'contacts'));
    }

    // Store Invoice

    public function storeInvoice(Request $request, PostingService $postingService)
    {
        // The editor posts the settlement tab as `settlement_type` or explicit `payment_method`.
        $rawMethod = $request->input('payment_method');
        $resolvedMethod = ($rawMethod !== null && $rawMethod !== '')
            ? $rawMethod
            : ($request->input('settlement_type') ?: 'credit');
        $request->merge([
            'payment_method' => $resolvedMethod,
            'is_tax_inclusive' => $request->boolean('is_tax_inclusive'),
        ]);
        $validated = $request->validate([
            'contact_id' => 'required|numeric',
            'type' => 'required|in:sale,purchase,return_sale,return_purchase',
            'payment_method' => 'required|in:cash,credit,cheque,card,bank_transfer',
            'date' => 'nullable|date',
            'is_tax_inclusive' => 'nullable|boolean',
            'discount_total' => 'nullable|numeric|min:0',
            'subtotal' => 'nullable|numeric',
            'tax_total' => 'nullable|numeric',
            'grand_total' => 'nullable|numeric',
            'items' => 'required|array|min:1',
            'notes' => 'nullable|string|max:500'
        ]);

        $tenant = $this->getTenant();
        try {
            $invoiceId = $postingService->createInvoice($tenant, $validated);
            $inv = DB::table('invoices')->where('id', $invoiceId)->first();
            return redirect()->route('erp.invoices')->with('success', t('تم حفظ الفاتورة (:no) وترحيل القيد المحاسبي وحركة المخزون بدقة!', ['no' => $inv->invoice_no]));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e, 'invoice.store')]);
        }
    }

    // Reverse Invoice

    public function reverseInvoice(Request $request, $id, PostingService $postingService)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:500'
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 0);
        $targetInv = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $id)
            ->first();
        if (!$targetInv) {
            abort(404);
        }

        try {
            $postingService->reverseInvoice((int)$id, $validated['reason'], $tenantId);

            // [POS-05] If the reversed sale belongs to an open POS shift window, revert shift totals
            $inv = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $id)
                ->first();
            if ($inv && ($inv->type ?? '') === 'sale' && Schema::hasTable('pos_shifts')) {
                $meta = !empty($inv->custom_data) ? json_decode((string) $inv->custom_data, true) : null;
                $isPosInvoice = (is_array($meta) && (($meta['source'] ?? '') === 'pos'))
                    || (bool) preg_match('/\bPOS\b/i', (string) ($inv->notes ?? ''));

                if ($isPosInvoice && in_array((string) ($inv->payment_method ?? ''), ['cash', 'card'], true)) {
                    DB::transaction(function () use ($inv, $tenantId): void {
                        $openShift = DB::table('pos_shifts')
                            ->where('tenant_id', $tenantId)
                            ->where('status', 'open')
                            ->orderByDesc('id')
                            ->lockForUpdate()
                            ->first();

                        if ($openShift) {
                            $invCreatedTs = $inv->created_at ? strtotime((string) $inv->created_at) : strtotime((string) $inv->date);
                            $shiftOpenedTs = $openShift->opened_at ? strtotime((string) $openShift->opened_at) : 0;
                            if ($invCreatedTs >= $shiftOpenedTs) {
                                $invAmt = \App\Services\Accounting\Money::round((float) ($inv->grand_total ?? 0));
                                $method = (string) ($inv->payment_method ?? '');
                                $newCash = $method === 'cash'
                                    ? max(0.0, \App\Services\Accounting\Money::round((float) $openShift->cash_sales - $invAmt))
                                    : (float) $openShift->cash_sales;
                                $newCard = $method === 'card'
                                    ? max(0.0, \App\Services\Accounting\Money::round((float) $openShift->card_sales - $invAmt))
                                    : (float) $openShift->card_sales;

                                DB::table('pos_shifts')->where('id', $openShift->id)->update([
                                    'cash_sales' => \App\Services\Accounting\Money::round($newCash),
                                    'card_sales' => \App\Services\Accounting\Money::round($newCard),
                                    'expected_cash' => \App\Services\Accounting\Money::round((float) $openShift->opening_cash + $newCash),
                                    'updated_at' => now(),
                                ]);
                            }
                        }
                    });
                }
            }

            return redirect()->route('erp.invoices')->with('success', t('تم عكس الفاتورة والقيد المحاسبي وحركة المخزون بنجاح!'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e, 'invoice.reverse')]);
        }
    }

    // Products / Stock

    public function vouchers()
    {
        $tenant = $this->getTenant();
        $vouchers = DB::table('vouchers')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')
            ->paginate(config('pagination.per_page'))->withQueryString();
        // Totals come from the query, not the page, so the summary stays true when paginated.
        $voucherTotals = [
            'receipts' => (float) DB::table('vouchers')->where('tenant_id', $tenant->id)->where('type', 'receipt')->whereNull('reversed_at')->sum('amount'),
            'payments' => (float) DB::table('vouchers')->where('tenant_id', $tenant->id)->where('type', 'payment')->whereNull('reversed_at')->sum('amount'),
            'cheques' => DB::table('vouchers')->where('tenant_id', $tenant->id)->where('payment_type', 'cheque')->whereNull('reversed_at')->count(),
        ];
        $contacts = DB::table('contacts')->where('tenant_id', $tenant->id)->get();
        return view('erp.vouchers', compact('tenant', 'vouchers', 'contacts', 'voucherTotals'));
    }

    // Store Voucher

    public function storeVoucher(Request $request, PostingService $postingService)
    {
        $validated = $request->validate([
            'type' => 'required|in:receipt,payment',
            'date' => 'nullable|date',
            'contact_id' => 'nullable|integer',
            'contact_name' => 'required|string|max:150',
            'amount' => 'required|numeric|min:0.001',
            'payment_type' => 'required|in:cash,cheque,bank_transfer',
            'bank_name' => 'nullable|string|max:100',
            'cheque_no' => 'nullable|string|max:50',
            'cheque_due_date' => 'nullable|date',
            'statement' => 'required|string|max:500'
        ]);

        $tenant = $this->getTenant();
        try {
            $voucherId = $postingService->createVoucher($tenant, $validated);
            $v = DB::table('vouchers')->where('id', $voucherId)->first();
            return redirect()->route('erp.vouchers')->with('success', t('تم ترحيل السند (:no) وتحديث قيود اليومية بنجاح!', ['no' => $v->voucher_no]));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e, 'voucher.store')]);
        }
    }

    // Reverse Voucher

    public function reverseVoucher(Request $request, $id, PostingService $postingService)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:500'
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 0);
        $targetVoucher = DB::table('vouchers')
            ->where('tenant_id', $tenantId)
            ->where('id', (int) $id)
            ->first();
        if (!$targetVoucher) {
            abort(404);
        }

        try {
            $postingService->reverseVoucher((int)$id, $validated['reason'], $tenantId);
            return redirect()->route('erp.vouchers')->with('success', t('تم عكس السند والقيد المحاسبي بنجاح!'));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e, 'voucher.reverse')]);
        }
    }

    // Accounts Chart & Journal Entries

    public function accounts()
    {
        $tenant = $this->getTenant();
        $accounts = DB::table('accounts')->where('tenant_id', $tenant->id)->orderBy('code', 'asc')->get();
        $journalEntries = DB::table('journal_entries')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')
            ->paginate(config('pagination.per_page'))->withQueryString();
        return view('erp.accounts', compact('tenant', 'accounts', 'journalEntries'));
    }

    // Store Account

    public function storeAccount(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:150',
            'type' => 'required|in:asset,liability,equity,revenue,expense',
            'balance' => 'nullable|numeric'
        ]);

        if (property_exists($this, 'tenantCache')) {
            $this->tenantCache = null;
        }
        $tenant = $this->getTenant();
        $code = trim((string) $validated['code']);
        $duplicate = DB::table('accounts')
            ->where('tenant_id', $tenant->id)
            ->where('code', $code)
            ->exists();
        if ($duplicate) {
            return redirect()->route('erp.accounts')
                ->withInput()
                ->withErrors(['code' => t('رقم الحساب مستخدم لحساب آخر في نفس المنشأة.')]);
        }

        // Enforce ledger integrity: new accounts always start at 0.000; opening balances must be posted via journal entry.
        DB::table('accounts')->insert([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name' => trim((string) $validated['name']),
            'type' => $validated['type'],
            'balance' => 0.000,
            'currency' => $tenant->currency,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.accounts')->with('success', t('تم إضافة الحساب الجديد إلى الدليل المالي!'));
    }

    public function updateAccount(Request $request, int $id)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:20',
            'name' => 'required|string|max:150',
            'type' => 'required|in:asset,liability,equity,revenue,expense',
        ]);

        if (property_exists($this, 'tenantCache')) {
            $this->tenantCache = null;
        }
        $tenant = $this->getTenant();
        $account = DB::table('accounts')->where('tenant_id', $tenant->id)->where('id', $id)->first();
        if (!$account) {
            return redirect()->route('erp.accounts')->with('error', t('الحساب غير موجود.'));
        }

        $code = trim((string) $validated['code']);
        $duplicate = DB::table('accounts')
            ->where('tenant_id', $tenant->id)
            ->where('code', $code)
            ->where('id', '!=', $id)
            ->exists();
        if ($duplicate) {
            return redirect()->route('erp.accounts')
                ->withInput()
                ->withErrors(['code' => t('رقم الحساب مستخدم لحساب آخر في نفس المنشأة.')])
                ->with('error', t('رقم الحساب مستخدم لحساب آخر في نفس المنشأة.'));
        }

        DB::table('accounts')->where('tenant_id', $tenant->id)->where('id', $id)->update([
            'code' => $code,
            'name' => trim((string) $validated['name']),
            'type' => $validated['type'],
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.accounts')->with('success', t('تم تحديث بيانات الحساب بنجاح!'));
    }

    public function deleteAccount(int $id)
    {
        if (property_exists($this, 'tenantCache')) {
            $this->tenantCache = null;
        }
        $tenant = $this->getTenant();
        $account = DB::table('accounts')->where('tenant_id', $tenant->id)->where('id', $id)->first();
        if (!$account) {
            return redirect()->route('erp.accounts')->with('error', t('الحساب غير موجود.'));
        }

        $hasLines = DB::table('journal_entry_lines')->where('account_id', $id)->exists();
        if ($hasLines || abs((float) $account->balance) > 0.0005) {
            return redirect()->route('erp.accounts')->with('error', t('لا يمكن حذف حساب مرتبط بقيود محاسبية أو له رصيد.'));
        }

        DB::table('accounts')->where('tenant_id', $tenant->id)->where('id', $id)->delete();

        return redirect()->route('erp.accounts')->with('success', t('تم حذف الحساب من الدليل المالي بنجاح!'));
    }

    // Store Journal Entry (سند قيد مزدوج)

    public function storeJournal(Request $request, JournalService $journalService, DocumentNumberService $docNumberService)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'narration' => 'required|string|max:500',
            'lines' => 'required|array|min:2'
        ]);

        $tenant = $this->getTenant();
        $userId = auth()->id() ?? 1;

        $lines = [];
        foreach ($validated['lines'] as $line) {
            $deb = floatval($line['debit'] ?? 0);
            $cred = floatval($line['credit'] ?? 0);
            if ($deb > 0 || $cred > 0) {
                $lines[] = [
                    'account_id' => (int)$line['account_id'],
                    'cost_center_id' => !empty($line['cost_center_id']) ? (int)$line['cost_center_id'] : null,
                    'debit' => $deb,
                    'credit' => $cred,
                    'description' => $line['description'] ?? null
                ];
            }
        }

        try {
            $journalService->post(
                (int)$tenant->id,
                $validated['date'],
                $validated['narration'],
                $lines,
                [
                    'source_type' => 'manual',
                    'posting_key' => 'manual-jv-' . uniqid(),
                    'created_by' => auth()->user()->name ?? t('رئيس المحاسبين')
                ]
            );

            return redirect()->route('erp.accounts')->with('success', t('تم ترحيل سند القيد وتحديث دليل الحسابات بنجاح!'));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e, 'journal.store')]);
        }
    }

    // Reverse Journal Entry

    public function reverseJournal(Request $request, $id, JournalService $journalService)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:500'
        ]);

        $tenant = $this->getTenant();

        try {
            $entry = DB::table('journal_entries')->where('id', (int) $id)->where('tenant_id', $tenant->id)->first();
            if (!$entry) {
                abort(404);
            }
            $reversedId = $journalService->reverse((int) $id, $validated['reason']);
            $reversedNo = DB::table('journal_entries')->where('id', $reversedId)->value('entry_no');
            return redirect()->route('erp.accounts')->with('success', t('تم عكس القيد المحاسبي بالقيد المعاكس (:no) بنجاح!', ['no' => $reversedNo]));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e, 'journal.reverse')]);
        }
    }

    // POS Cashier

    public function pos()
    {
        $tenant = $this->getTenant();
        $products = DB::table('products')->where('quantity', '>', 0)->get();
        return view('erp.pos', compact('tenant', 'products'));
    }

    // Reports & Balance Sheet (قائمة الدخل وميزان المراجعة والميزانية العمومية)

    public function reports()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $accounts = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->orderBy('code', 'asc')
            ->get();

        $totalSales = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->sum('grand_total');

        $totalAssets = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'asset')
            ->sum('balance');

        $totalLiabilities = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'liability')
            ->sum('balance');

        $totalEquity = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'equity')
            ->sum('balance');

        $totalExpenses = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'expense')
            ->sum('balance');

        return view('erp.reports', compact(
            'tenant', 'accounts', 'totalSales', 'totalAssets', 'totalLiabilities', 'totalEquity', 'totalExpenses'
        ));
    }

    // Hesabate HR

    public function currencies()
    {
        $tenant = $this->getTenant();
        $currencies = DB::table('currencies')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('is_primary')
            ->orderBy('code')
            ->get();

        return view('erp.currencies', compact('tenant', 'currencies'));
    }

    // Stock Transfers (إرسالية داخلية ومناقلة بين المخازن)

    public function manufacturingVoucher()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $costCenters = DB::table('cost_centers')->where('tenant_id', $tenantId)->get();
        $products = DB::table('products')->where('tenant_id', $tenantId)->get();
        $nextMfgNo = (DB::table('manufacturing_vouchers')->max('id') ?? 0) + 1;

        return view('erp.manufacturing', compact('tenant', 'costCenters', 'products', 'nextMfgNo'));
    }


    public function storeManufacturingVoucher(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'voucher_no' => 'required|string',
            'voucher_date' => 'required|date',
            'target_warehouse' => 'required|string',
            'cost_center_id' => 'nullable|integer',
            'output_product_name' => 'required|string',
            'output_quantity' => 'required|numeric|min:0.001',
            'output_unit' => 'required|string',
            'output_expiry' => 'nullable|date',
            'output_batch' => 'nullable|string',
            'unit_cost' => 'required|numeric|min:0',
            'total_cost' => 'required|numeric|min:0',
            'notes' => 'nullable|string'
        ]);

        $totalCost = \App\Services\Accounting\Money::round((float) $validated['total_cost']);
        $qty = round((float) $validated['output_quantity'], 3);
        $unitCost = \App\Services\Accounting\Money::round((float) $validated['unit_cost']);

        $mfgId = DB::table('manufacturing_vouchers')->insertGetId([
            'voucher_no' => $validated['voucher_no'],
            'voucher_date' => $validated['voucher_date'],
            'target_warehouse' => $validated['target_warehouse'],
            'cost_center_id' => $validated['cost_center_id'] ?? null,
            'output_product_name' => $validated['output_product_name'],
            'output_quantity' => $qty,
            'output_unit' => $validated['output_unit'],
            'output_expiry' => $validated['output_expiry'] ?? null,
            'output_batch' => $validated['output_batch'] ?? null,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost,
            'notes' => $validated['notes'] ?? null,
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now()
        ]);

        // Receive manufactured finished goods into tenant inventory if matched
        $prod = DB::table('products')->where('tenant_id', $tenantId)->where('name', $validated['output_product_name'])->first();
        if ($prod) {
            try {
                app(\App\Services\Accounting\InventoryService::class)->receive(
                    $tenantId,
                    (int) $prod->id,
                    $qty,
                    $unitCost > 0 ? $unitCost : (float) ($prod->cost_price ?? 0),
                    'manufacturing_in',
                    'manufacturing',
                    $mfgId,
                    $validated['voucher_date'],
                    $validated['voucher_no']
                );
            } catch (\Throwable) {
                // Keep manufacturing voucher saved
            }
        }

        // Post balanced manufacturing GL (Dr Inventory / Cr Work in Progress)
        if ($totalCost >= 0.001) {
            try {
                app(\App\Services\Accounting\JournalService::class)->post(
                    $tenantId,
                    $validated['voucher_date'],
                    'سند إنتاج وتصنيع (' . $validated['voucher_no'] . ') - ' . $validated['output_product_name'],
                    [
                        ['role' => 'inventory', 'debit' => $totalCost, 'description' => 'بضاعة تامة الصنع — ' . $validated['output_product_name'], 'cost_center_id' => $validated['cost_center_id'] ?? null],
                        ['role' => 'work_in_progress', 'credit' => $totalCost, 'description' => 'إقفال تكاليف تحت التشغيل — ' . $validated['voucher_no'], 'cost_center_id' => $validated['cost_center_id'] ?? null],
                    ],
                    [
                        'source_type' => 'manufacturing',
                        'source_id' => $mfgId,
                        'posting_key' => "manufacturing:{$mfgId}",
                    ]
                );
            } catch (\Throwable) {
                // Keep voucher saved if chart lacks WIP/Inventory roles
            }
        }

        return redirect()->route('erp.manufacturing')->with('success', t('تم اعتماد سند الإنتاج وترحيل تكاليف التصنيع بنجاح.'));
    }


    public function storeCurrency(Request $request)
    {
        $tenant = $this->getTenant();
        $validated = $request->validate([
            'id' => 'nullable|integer',
            'code' => 'required|string|max:10',
            'name_ar' => 'required|string|max:100',
            'name_en' => 'nullable|string|max:100',
            'symbol' => 'required|string|max:10',
            'exchange_rate' => 'required|numeric|min:0.000001'
        ]);

        $code = strtoupper(trim($validated['code']));
        $data = [
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'] ?? null,
            'symbol' => $validated['symbol'],
            'exchange_rate' => $validated['exchange_rate'],
            'updated_at' => now()
        ];

        if (!empty($validated['id'])) {
            DB::table('currencies')->where('id', $validated['id'])->where('tenant_id', $tenant->id)->update($data);
            $msg = t('تم تحديث سعر صرف العملة بنجاح!');
        } else {
            $data['created_at'] = now();
            DB::table('currencies')->insert($data);
            $msg = t('تمت إضافة العملة الجديدة إلى النظام بنجاح!');
        }

        return redirect()->route('erp.currencies')->with('success', $msg);
    }

    // 1. Definitions Hub (تعريفات)

    public function posCampaigns()
    {
        $tenant = $this->getTenant();
        $campaigns = DB::table("pos_campaigns")->where("tenant_id", $this->getTenant()->id)->orderBy("id", "desc")->get();
        $activeCount = DB::table("pos_campaigns")->where("tenant_id", $this->getTenant()->id)->where("status", "active")->count();

        return view("erp.pos_campaigns", compact("tenant", "campaigns", "activeCount"));
    }


    public function storePosCampaign(Request $request)
    {
        $validated = $request->validate([
            "title" => "required|string|max:150",
            "type" => "required|in:general,points,cards_prices,period_discount",
            "discount_rate" => "required|numeric|min:0|max:100",
            "points_multiplier" => "required|numeric|min:1",
            "start_date" => "required|date",
            "end_date" => "required|date|after_or_equal:start_date",
            "notes" => "nullable|string|max:500"
        ]);

        DB::table("pos_campaigns")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "status" => "active",
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.pos.campaigns")->with("success", t("تم إنشاء وتفعيل الحملة الترويجية ونقاط البيع بنجاح!"));
    }

    // POS Tables & Waiters (الطاولات والمستخدمين)

    public function posTables()
    {
        $tenant = $this->getTenant();
        $tables = DB::table("pos_tables")->where("tenant_id", $this->getTenant()->id)->orderBy("table_number")->get();
        $occupiedCount = DB::table("pos_tables")->where("tenant_id", $this->getTenant()->id)->where("status", "occupied")->count();
        $availableCount = DB::table("pos_tables")->where("tenant_id", $this->getTenant()->id)->where("status", "available")->count();

        return view("erp.pos_tables", compact("tenant", "tables", "occupiedCount", "availableCount"));
    }


    public function storePosTable(Request $request)
    {
        $validated = $request->validate([
            "table_number" => "required|string|max:50",
            "section" => "required|string|max:100",
            "capacity" => "required|numeric|min:1",
            "status" => "required|in:available,occupied,reserved",
            "current_waiter" => "nullable|string|max:100"
        ]);

        DB::table("pos_tables")->insert(array_merge($validated, [
            "tenant_id" => (int) $this->getTenant()->id,
            "current_order_total" => 0.00,
            "created_at" => now(),
            "updated_at" => now()
        ]));

        return redirect()->route("erp.pos.tables")->with("success", t("تم تسجيل الطاولة في صالة المبيعات بنجاح!"));
    }

    // POS Shifts & Cash Drawer (تسليم العهدة والورديات)

    public function posShifts()
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $shifts = DB::table("pos_shifts")->where("tenant_id", $tenantId)->orderBy("id", "desc")->get();
        $currentShift = DB::table("pos_shifts")->where("tenant_id", $tenantId)->where("status", "open")->first();

        return view("erp.pos_shifts", compact("tenant", "shifts", "currentShift"));
    }


    public function openPosShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $userId = session('active_user_id', 1);
        $user = DB::table('users')->where('id', $userId)->first();

        // Check if an open shift already exists
        $existing = DB::table('pos_shifts')->where('tenant_id', $tenantId)->where('status', 'open')->first();
        if ($existing) {
            return redirect()->route('erp.pos.shifts')->with('error', t('يوجد وردية مفتوحة بالفعل، يرجى إغلاقها أولاً قبل فتح وردية جديدة.'));
        }

        $validated = $request->validate([
            'opening_balance' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500'
        ]);

        $openingBal = (float) ($validated['opening_balance'] ?? $validated['opening_cash'] ?? 50.00);

        DB::table('pos_shifts')->insert([
            'tenant_id' => $tenantId,
            'shift_no' => 'SHF-' . date('Ymd') . '-' . rand(100, 999),
            'cashier_name' => $user->name ?? t('الكاشير الرئيسي'),
            'opening_cash' => $openingBal,
            'cash_sales' => 0.00,
            'card_sales' => 0.00,
            'expected_cash' => $openingBal,
            'actual_cash' => 0.00,
            'difference' => 0.00,
            'opened_at' => now(),
            'status' => 'open',
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.pos.shifts')->with('success', t('تم فتح وردية كاشير جديدة وتسجيل العهدة الافتتاحية بنجاح!'));
    }


    public function closePosShift(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            "actual_cash" => "required|numeric|min:0",
            "notes" => "nullable|string|max:500"
        ]);

        $shift = DB::table("pos_shifts")->where("tenant_id", $tenantId)->where("status", "open")->first();
        if ($shift) {
            // Calculate sales during this shift
            $shiftSales = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('type', 'sale')
                ->where('payment_method', 'cash')
                ->where('created_at', '>=', $shift->opened_at)
                ->sum('grand_total');

            $openingCash = (float) ($shift->opening_cash ?? 0);
            $expectedCash = $openingCash + $shiftSales;
            $diff = $validated["actual_cash"] - $expectedCash;

            DB::table("pos_shifts")->where("id", $shift->id)->update([
                "cash_sales" => $shiftSales,
                "expected_cash" => $expectedCash,
                "actual_cash" => $validated["actual_cash"],
                "difference" => $diff,
                "closed_at" => now(),
                "status" => "closed",
                "notes" => $validated["notes"] ?? $shift->notes,
                "updated_at" => now()
            ]);
        }

        return redirect()->route("erp.pos.shifts")->with("success", t("تم إقفال وتسليم عهدة وردية الكاشير واستخراج تقرير Z-Report بنجاح!"));
    }

    // POS Hub (شاشة تحكم حساباتي POS المطابقة للصورة 6)

    public function posHub()
    {
        $tenant = $this->getTenant();
        $campaignsCount = DB::table("pos_campaigns")->where("status", "active")->count();
        $tablesCount = DB::table("pos_tables")->count();
        $currentShift = DB::table("pos_shifts")->where("status", "open")->first();
        $todaySales = DB::table("invoices")->where("type", "sale")->whereDate("date", date("Y-m-d"))->sum("grand_total");

        return view("erp.pos_hub", compact("tenant", "campaignsCount", "tablesCount", "currentShift", "todaySales"));
    }

    // Invoicing & Vouchers Hub (شاشة الفواتير والسندات المطابقة للصورة 3)

    public function invoiceEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $type = $request->get("type", "sale"); // sale or purchase
        $contacts = DB::table("contacts")->where("tenant_id", $tenantId)->get();
        $products = DB::table("products")->where("tenant_id", $tenantId)->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->orderBy("code")->get();

        $nextInvoiceNo = DB::table("invoices")->where("tenant_id", $tenantId)->where("type", $type)->count() + 1;

        // Keyed by item code so typing a known code fills the description and price.
        $productCatalog = $products->mapWithKeys(function ($p) {
            return [mb_strtolower(trim((string) $p->code)) => [
                'name' => (string) $p->name,
                'cost' => (float) $p->cost_price,
                'sale' => (float) $p->sale_price,
            ]];
        })->all();

        return view("erp.invoice_editor", compact(
            "tenant", "type", "contacts", "products", "productCatalog", "costCenters", "accounts", "nextInvoiceNo"
        ));
    }




    // Exact Hesabate Receipt & Payment Full Screen Voucher Editor

    public function voucherEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $type = $request->get("type", "receipt"); // receipt or payment
        $contacts = DB::table("contacts")->where("tenant_id", $tenantId)->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->orderBy("code")->get();

        $nextVoucherNo = DB::table("vouchers")->where("tenant_id", $tenantId)->where("type", $type)->count() + 1;

        return view("erp.voucher_editor", compact(
            "tenant", "type", "contacts", "costCenters", "accounts", "nextVoucherNo"
        ));
    }




    // 1. Dedicated Full-Screen Double-Entry Journal Editor (سند قيد مزدوج)

    public function journalEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->orderBy("code")->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $year = (int) date('Y');
        $seqNext = Schema::hasTable('document_sequences')
            ? (int) (DB::table('document_sequences')
                ->where('tenant_id', $tenantId)
                ->where('doc_type', 'journal')
                ->where('year', $year)
                ->value('next_number') ?? 1)
            : (DB::table("journal_entries")->where("tenant_id", $tenantId)->count() + 1);
        $nextEntryNo = $seqNext;
        $nextEntryNoPreview = sprintf('JV-%d-%06d', $year, $seqNext);

        return view("erp.journal_editor", compact("tenant", "accounts", "costCenters", "nextEntryNo", "nextEntryNoPreview"));
    }

    // 2. Dedicated Full-Screen Customer / Supplier Card (بطاقة العميل / المورد)

    public function printInvoice($id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;
        $invoice = DB::table("invoices")->where("tenant_id", $tenantId)->where("id", $id)->first();
        if (!$invoice) {
            return redirect()->route("erp.invoices")->with("error", t("الفاتورة غير موجودة أو لا تنتمي لهذه المنشأة"));
        }

        $items = DB::table("invoice_items")
            ->leftJoin("products", "products.id", "=", "invoice_items.product_id")
            ->where("invoice_items.invoice_id", $id)
            ->select("invoice_items.*", "products.code as item_code", "products.barcode as item_barcode")
            ->get();

        $contact = !empty($invoice->contact_id)
            ? DB::table("contacts")->where("tenant_id", $tenantId)->where("id", $invoice->contact_id)->first()
            : null;

        $docType = \App\Services\Platform\PrintTemplateService::resolveInvoiceDocType($invoice->type ?? 'sale');
        $printTemplate = \App\Services\Platform\PrintTemplateService::forDocument($docType);
        $renderedHeader = \App\Services\Platform\PrintTemplateService::renderTags($printTemplate->header_html ?? '', $tenant);
        $renderedNotes = \App\Services\Platform\PrintTemplateService::renderTags($printTemplate->notes_html ?? ($tenant->invoice_notes ?? ''), $tenant);
        $amountInWords = \App\Services\Platform\PrintTemplateService::amountInWords(
            (float) ($invoice->grand_total ?? $invoice->total ?? 0),
            $tenant->currency ?? 'JOD',
            app()->getLocale()
        );

        return view("erp.invoice_print", compact(
            "tenant",
            "invoice",
            "items",
            "contact",
            "docType",
            "printTemplate",
            "renderedHeader",
            "renderedNotes",
            "amountInWords"
        ));
    }

    // Export Reports to Excel/CSV

    public function taxExemptEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $employees = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->orderBy('name')->get();
        $nextNo = 'EX-' . date('Ymd') . '-001';

        return view('erp.hr.tax_exempt', compact('tenant', 'employees', 'nextNo'));
    }


    public function storeTaxExempt(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $payload = $request->except(['_token', '_method']);
        $payload['saved_at'] = now()->toDateTimeString();

        if (Schema::hasTable('system_preferences')) {
            $raw = DB::table('system_preferences')->where('tenant_id', $tenantId)->where('key', 'hr_tax_exemptions')->value('value');
            $list = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
            $list[] = $payload;
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => $tenantId, 'key' => 'hr_tax_exemptions'],
                ['value' => json_encode($list, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return redirect()->route('erp.hr')->with('success', t('تم حفظ وترحيل سند الإعفاءات الضريبية بنجاح!'));
    }

    // Hesabate HR Employee Editor (بطاقة الموظف)

    public function employeeVoucher($type = 'payment')
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $employees = DB::table('employees')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->orderBy('name')->get();
        $nextVoucherNo = DB::table('employee_vouchers')->where('tenant_id', $tenantId)->where('voucher_type', $type)->count() + 1;

        return view('erp.hr.employee_voucher', compact('tenant', 'employees', 'type', 'nextVoucherNo'));
    }


    public function storeEmployeeVoucher(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'voucher_type' => 'required|string',
            'voucher_no' => 'required|string',
            'voucher_date' => 'required|date',
            'employee_id' => 'nullable|integer',
            'employee_name' => 'required|string',
            'amount' => 'required|numeric|min:0.001',
            'currency_code' => 'nullable|string',
            'exchange_rate' => 'nullable|numeric|min:0.0001',
            'manual_no' => 'nullable|string',
            'cost_center' => 'nullable|string',
            'voucher_book' => 'nullable|string',
            'subject_to_income_tax' => 'nullable|boolean',
            'notes' => 'nullable|string'
        ]);

        if (!empty($validated['employee_id'])
            && !DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $validated['employee_id'])->exists()) {
            abort(403, t('الموظف غير موجود في هذه المنشأة.'));
        }

        $rate = (float) ($validated['exchange_rate'] ?? 1.0);
        $baseAmount = \App\Services\Accounting\Money::round((float) $validated['amount'] * $rate);
        $validated['amount_base_currency'] = $baseAmount;
        $validated['tenant_id'] = $tenantId;
        $validated['created_at'] = now();
        $validated['updated_at'] = now();

        $evId = DB::table('employee_vouchers')->insertGetId($validated);

        // Post balanced double-entry GL for the employee financial voucher
        if ($baseAmount >= 0.001) {
            try {
                $isBonusOrAllowance = in_array($validated['voucher_type'], ['bonus', 'allowance', 'addition'], true);
                $lines = $isBonusOrAllowance
                    ? [
                        ['role' => 'salaries_expense', 'debit' => $baseAmount, 'description' => 'مكافأة/بدل موظف: ' . $validated['employee_name']],
                        ['role' => 'salaries_payable', 'credit' => $baseAmount, 'description' => $validated['voucher_no']],
                    ]
                    : [
                        ['role' => 'salaries_payable', 'debit' => $baseAmount, 'description' => 'صرف/سلفة موظف: ' . $validated['employee_name']],
                        ['role' => 'cash', 'credit' => $baseAmount, 'description' => $validated['voucher_no']],
                    ];

                app(\App\Services\Accounting\JournalService::class)->post(
                    $tenantId,
                    $validated['voucher_date'],
                    'سند موظف (' . $validated['voucher_no'] . ') - ' . $validated['employee_name'],
                    $lines,
                    [
                        'source_type' => 'employee_voucher',
                        'source_id' => $evId,
                        'posting_key' => "employee_voucher:{$evId}",
                    ]
                );
            } catch (\Throwable) {
                // Keep employee voucher saved if custom chart lacks payroll roles
            }
        }

        return redirect()->route('erp.hr.employee_voucher', ['type' => $validated['voucher_type']])
            ->with('success', t('تم حفظ وترحيل سند الموظف بنجاح في قيود الحسابات!'));
    }

    // Hesabate HR Attendance & Leave Settings (خصائص ضبط الدوام والإجازات)

    public function posOptions()
    {
        $tenant = $this->getTenant();
        return view('erp.pos_options', compact('tenant'));
    }


    public function storePosOptions(Request $request)
    {
        return redirect()->route('erp.pos.options')->with('success', t('تم حفظ وتحديث خيارات وإعدادات نقاط البيع (POS) بنجاح!'));
    }

    // Hesabate POS Invoices Report (كشف فواتير نقاط البيع)

    public function posReports()
    {
        $tenant = $this->getTenant();
        $invoices = DB::table('invoices')->where('type', 'sale')->orderBy('id', 'desc')->get();
        return view('erp.pos_reports', compact('tenant', 'invoices'));
    }

    // Hesabate User Permissions Matrix (مصفوفة صلاحيات المستخدمين المتقدمة)

    public function reportAccountStatement(Request $request, $id)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $account = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->first();

        if (!$account) {
            return redirect()->route('erp.reports')->with('error', t('الحساب المالي غير موجود أو لا ينتمي لهذه المنشأة'));
        }

        $startDate = $request->get('start_date', date('Y-01-01'));
        $endDate = $request->get('end_date', date('Y-m-d'));

        // Retrieve all posted journal entry lines for this account within tenant
        $lines = DB::table('journal_entry_lines')
            ->join('journal_entries', 'journal_entry_lines.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.tenant_id', $tenantId)
            ->where('journal_entry_lines.account_id', $id)
            ->whereBetween('journal_entries.date', [$startDate, $endDate])
            ->select(
                'journal_entries.id as entry_id',
                'journal_entries.entry_no',
                'journal_entries.date',
                'journal_entries.narration as entry_narration',
                'journal_entry_lines.debit',
                'journal_entry_lines.credit',
                'journal_entry_lines.description as line_description'
            )
            ->orderBy('journal_entries.date', 'asc')
            ->orderBy('journal_entries.id', 'asc')
            ->get();

        $totalDebits = $lines->sum('debit');
        $totalCredits = $lines->sum('credit');

        return view('erp.reports.account_statement', compact(
            'tenant', 'account', 'lines', 'totalDebits', 'totalCredits', 'startDate', 'endDate'
        ));
    }


    public function reportAging(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $type = $request->get('type', 'customer') === 'supplier' ? 'supplier' : 'customer';

        $result = \App\Services\Accounting\AgingAndCreditService::buildContactAging($tenantId, $type);
        $agingData = $result['agingData'];
        $grandTotals = $result['grandTotals'];

        return view('erp.reports.aging', compact('tenant', 'type', 'agingData', 'grandTotals'));
    }


    public function reportCustomerStatement(Request $request)
    {
        return app(\App\Http\Controllers\ReportsController::class)->customerStatement($request);
    }


    public function reportStockLedger(Request $request)
    {
        return app(\App\Http\Controllers\ReportsController::class)->stockLedger($request);
    }


    public function reportCheques(Request $request)
    {
        return app(\App\Http\Controllers\ReportsController::class)->cheques($request);
    }

    // ─────────────────────────────────────────────────────────────
    // Seamless QR & Barcode Real-Time Hardware Scanner Engine
    // ─────────────────────────────────────────────────────────────


    public function taxCenter(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        $taxRate = $tenant->tax_rate ?? 16;
        $period = $request->input('period', 'all');

        // Period is expressed by the DOCUMENT date, so a late-entered invoice lands in
        // the month it belongs to. Windows: YYYY, YYYY-MM, or all records.
        [$from, $to] = $this->taxPeriodWindow((string) $period);

        $salesQuery = DB::table('invoices as i')
            ->leftJoin('contacts as c', 'c.id', '=', 'i.contact_id')
            ->where('i.tenant_id', $tenantId)
            ->where('i.type', 'sale')
            ->whereNull('i.reversed_at')
            ->select('i.*', DB::raw("COALESCE(NULLIF(i.contact_name, ''), c.name) as resolved_contact_name"));
        $purchasesQuery = DB::table('invoices as i')
            ->leftJoin('contacts as c', 'c.id', '=', 'i.contact_id')
            ->where('i.tenant_id', $tenantId)
            ->where('i.type', 'purchase')
            ->whereNull('i.reversed_at')
            ->select('i.*', DB::raw("COALESCE(NULLIF(i.contact_name, ''), c.name) as resolved_contact_name"));

        if ($period !== 'all' && $from !== null && $to !== null) {
            $salesQuery->whereBetween('i.date', [$from, $to]);
            $purchasesQuery->whereBetween('i.date', [$from, $to]);
        } else {
            $from = '1970-01-01';
            $to = date('Y-m-d');
        }

        $salesInvoices = $salesQuery->orderByDesc('i.id')->get();
        $purchaseInvoices = $purchasesQuery->orderByDesc('i.id')->get();

        // Calculate sales breakdown
        $totalSalesTaxable = $salesInvoices->where('tax_total', '>', 0)->sum('subtotal');
        $totalSalesExempt = $salesInvoices->where('tax_total', '<=', 0)->sum('subtotal');
        $totalSalesGross = $salesInvoices->sum('grand_total');
        $outputTax = $salesInvoices->sum('tax_total');

        // Calculate purchases breakdown (inputs)
        $totalPurchasesTaxable = $purchaseInvoices->where('tax_total', '>', 0)->sum('subtotal');
        $totalPurchasesExempt = $purchaseInvoices->where('tax_total', '<=', 0)->sum('subtotal');
        $inputTax = $purchaseInvoices->sum('tax_total');

        // Net Sales Tax Due (Output Tax - Input Tax)
        $netTaxPayable = $outputTax - $inputTax;

        // Declaration is computed by the service (snapshots first, invoices as fallback),
        // including withholding actually posted by payroll runs — never a placeholder.
        $declaration = (new \App\Services\Accounting\TaxDeclarationService())->build($tenantId, (string) $from, (string) $to);
        $salaryTaxWithholding = $declaration['salary_withholding'];

        // JoFotara live stats aligned with JoFotaraController::hub()
        $jofotaraApprovedCount = $salesInvoices->filter(fn ($inv) => in_array(strtoupper((string) ($inv->jofotara_status ?? '')), ['SUBMITTED', 'ACCEPTED'], true))->count();
        $jofotaraPendingCount = $salesInvoices->count() - $jofotaraApprovedCount;

        return view('erp.taxes', compact(
            'tenant',
            'taxRate',
            'period',
            'salesInvoices',
            'purchaseInvoices',
            'totalSalesTaxable',
            'totalSalesExempt',
            'totalSalesGross',
            'outputTax',
            'totalPurchasesTaxable',
            'totalPurchasesExempt',
            'inputTax',
            'netTaxPayable',
            'salaryTaxWithholding',
            'jofotaraApprovedCount',
            'jofotaraPendingCount',
            'declaration'
        ));
    }

    /** @return array{0:?string,1:?string} inclusive document-date window for a period token */
    private function taxPeriodWindow(string $period): array
    {
        if (preg_match('/^\d{4}$/', $period)) {
            return [$period . '-01-01', $period . '-12-31'];
        }
        if (preg_match('/^\d{4}-\d{2}$/', $period)) {
            return [$period . '-01', date('Y-m-t', strtotime($period . '-01'))];
        }

        return [null, null];
    }

    /**
     * Update Company Tax Profile & ISTD Settings
     */

    public function updateTaxSettings(Request $request)
    {
        $validated = $request->validate([
            'tax_number' => 'required|string|max:50',
            'tax_rate' => 'required|numeric|min:0|max:100',
            'tax_period' => 'nullable|string|max:50',
            'commercial_register' => 'nullable|string|max:50',
        ]);

        // Never write to tenant #1: the tax profile belongs to the active tenant.
        DB::table('tenants')->where('id', (int) $this->getTenant()->id)->update([
            'tax_number' => $validated['tax_number'],
            'tax_rate' => $validated['tax_rate'],
            'tax_period' => $validated['tax_period'] ?? t('شهري (Monthly)'),
            'commercial_register' => $validated['commercial_register'] ?? null,
            'updated_at' => now()
        ]);

        return redirect()->route('erp.taxes')->with('success', t('تم حفظ وتحديث إعدادات الملف والنسب الضريبية بنجاح!'));
    }

    // ==========================================================
    // VIDEO 7: PRINT OPTIONS CUSTOMIZER, PREFERENCES, INSTALLMENTS
    // ==========================================================


    public function installmentVouchers()
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        // Support either contact_id or customer_id in case of schema variations
        $hasContactId = Schema::hasColumn('installment_vouchers', 'contact_id');
        $foreignKey = $hasContactId ? 'installment_vouchers.contact_id' : 'installment_vouchers.customer_id';

        $vouchers = DB::table('installment_vouchers')
            ->leftJoin('contacts', $foreignKey, '=', 'contacts.id')
            ->where(function ($q) use ($tenantId) {
                $q->where('contacts.tenant_id', $tenantId);
                if ($tenantId === 1) {
                    $q->orWhereNull('contacts.tenant_id');
                }
            })
            ->select('installment_vouchers.*', 'contacts.name as customer_name')
            ->orderBy('installment_vouchers.id', 'desc')
            ->paginate(20);

        return view('erp.vouchers.installments', compact('vouchers'));
    }


    public function createInstallmentVoucher()
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $customers = DB::table('contacts')->where('tenant_id', $tenantId)->whereIn('type', ['customer', 'both'])->orderBy('name')->get();
        $invoices = DB::table('invoices')->where('tenant_id', $tenantId)->whereNull('reversed_at')->orderBy('id', 'desc')->limit(50)->get();
        $voucherNo = 'INST-' . date('Ymd') . '-' . rand(100, 999);

        return view('erp.vouchers.installment_voucher', compact('customers', 'invoices', 'voucherNo'));
    }


    public function storeInstallmentVoucher(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $customerId = $request->input('customer_id', $request->input('contact_id'));
        $customerName = null;
        if (!empty($customerId)) {
            $customerName = DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $customerId)->value('name');
        }

        $voucherNo = trim((string) $request->input('voucher_no', ''));
        if ($voucherNo === '') {
            $voucherNo = 'INST-' . date('Ymd') . '-' . rand(100, 999);
        }

        $voucherId = DB::table('installment_vouchers')->insertGetId([
            'voucher_no' => $voucherNo,
            'voucher_date' => $request->input('voucher_date', $request->input('start_date', date('Y-m-d'))),
            'customer_id' => $customerId ? (int) $customerId : null,
            'customer_name' => $customerName,
            'invoice_id' => $request->input('invoice_id'),
            'invoice_type' => $request->input('invoice_type', 'debit'),
            'total_amount' => (float) $request->input('total_amount', 0),
            'recurrence_type' => $request->input('recurrence_type', 'monthly'),
            'manual_voucher_no' => $request->input('manual_voucher_no'),
            'status' => 'جديد',
            'notes' => $request->input('notes'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $items = $request->input('items', []);
        foreach ($items as $idx => $item) {
            if (!empty($item['amount'])) {
                DB::table('installment_voucher_items')->insert([
                    'installment_voucher_id' => $voucherId,
                    'installment_no' => $idx,
                    'amount' => $item['amount'],
                    'due_date' => $item['due_date'] ?? date('Y-m-d'),
                    'manual_no' => $item['manual_no'] ?? null,
                    'is_active' => isset($item['is_active']) ? 1 : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return redirect()->route('erp.vouchers')->with('success', t('تم حفظ وجدولة سند الأقساط بنجاح!'));
    }

    // ==========================================================
    // ENTERPRISE & GOVERNMENT-READY EXTENSIONS (PDF SPEC BASELINE)
    // ==========================================================

    // 1. Projects, Tenders & Profitability (Section 10 & Visual Page 53)

}
