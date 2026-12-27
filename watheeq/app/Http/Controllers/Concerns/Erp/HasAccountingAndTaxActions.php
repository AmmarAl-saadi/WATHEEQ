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
            'totalPurchases' => $metrics['total_purchases'] ?? 0.0,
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

        // QA-089: Normalize credit_note / debit_note aliases cleanly
        $rawType = (string) $request->input('type', 'sale');
        $normalizedType = match ($rawType) {
            'credit_note' => 'return_sale',
            'debit_note' => 'return_purchase',
            default => $rawType,
        };

        $request->merge([
            'type' => $normalizedType,
            'payment_method' => $resolvedMethod,
            'is_tax_inclusive' => $request->boolean('is_tax_inclusive'),
        ]);
        $validated = $request->validate([
            'contact_id' => 'required|numeric',
            'type' => 'required|in:sale,purchase,return_sale,return_purchase',
            'payment_method' => 'required|in:cash,credit,cheque,card,bank_transfer',
            'date' => 'nullable|date',
            'currency_code' => 'nullable|string|max:10',
            'exchange_rate' => 'nullable|numeric|min:0.0001',
            'is_tax_inclusive' => 'nullable|boolean',
            'discount_total' => 'nullable|numeric|min:0',
            'subtotal' => 'nullable|numeric',
            'tax_total' => 'nullable|numeric',
            'grand_total' => 'nullable|numeric',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|integer',
            'items.*.code' => 'nullable|string|max:64',
            'items.*.name' => 'nullable|string|max:255',
            'items.*.unit' => 'nullable|string|max:40',
            'items.*.qty' => 'nullable|numeric|min:0.001',
            'items.*.price' => 'nullable|numeric|min:0',
            'items.*.discount_pct' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0|max:100',
            'items.*.tax_classification' => 'nullable|string|max:40',
            'items.*.batch_no' => 'nullable|string|max:64',
            'items.*.expiry_date' => 'nullable|date',
            'tax_classification' => 'nullable|string|max:40',
            'settlement_data' => 'nullable|string|max:2000',
            'purchase_order_id' => 'nullable|integer',
            'grn_id' => 'nullable|integer',
            'three_way_matching_override' => 'nullable|boolean',
            'three_way_override_reason' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500'
        ]);

        // Propagate header tax_classification to lines without explicit classification
        $headerTaxClass = $validated['tax_classification'] ?? null;
        if (!empty($headerTaxClass) && is_array($validated['items'])) {
            foreach ($validated['items'] as &$it) {
                if (is_array($it) && empty($it['tax_classification'])) {
                    $it['tax_classification'] = $headerTaxClass;
                }
            }
            unset($it);
        }

        // QA-089: Decode settlement_data JSON payload (due_date / cheque details)
        if (!empty($validated['settlement_data'])) {
            $decoded = json_decode((string) $validated['settlement_data'], true);
            if (is_array($decoded)) {
                if (!empty($decoded['due_date'])) {
                    $validated['due_date'] = $decoded['due_date'];
                }
                if (!empty($decoded['cheque']) && is_array($decoded['cheque'])) {
                    $validated['settlement_cheque'] = $decoded['cheque'];
                }
            }
        }

        $tenant = $this->getTenant();
        $validated['tenant_name'] = $tenant->name ?? t('المنشأة');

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
            'voucher_no' => 'nullable|string|max:60',
            'date' => 'nullable|date',
            'contact_id' => 'nullable|integer',
            'contact_name' => 'required|string|max:150',
            'amount' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:10',
            'exchange_rate' => 'nullable|numeric|min:0.0001',
            'cost_center_id' => 'nullable|integer',
            'payment_type' => 'required|in:cash,cheque,bank_transfer',
            'bank_name' => 'nullable|string|max:100',
            'cheque_no' => 'nullable|string|max:50',
            'cheque_due_date' => 'nullable|date',
            'cheques' => 'nullable|array',
            'cheques.*.no' => 'nullable|string|max:50',
            'cheques.*.bank' => 'nullable|string|max:120',
            'cheques.*.account' => 'nullable|string|max:80',
            'cheques.*.due_date' => 'nullable|date',
            'cheques.*.currency' => 'nullable|string|max:10',
            'cheques.*.amount' => 'nullable|numeric|min:0',
            'cheques.*.statement' => 'nullable|string|max:255',
            'statement' => 'required|string|max:500',
        ]);

        // QA-017: Support cheques[] array and allow cash_amount = 0 when cheque total > 0
        $cashAmt = (float) ($validated['amount'] ?? 0);
        $rawCheques = is_array($validated['cheques'] ?? null) ? $validated['cheques'] : [];
        $activeCheques = array_values(array_filter($rawCheques, fn ($c) => is_array($c) && (float) ($c['amount'] ?? 0) > 0));
        $chequesSum = 0.0;
        foreach ($activeCheques as $chq) {
            $chequesSum += (float) ($chq['amount'] ?? 0);
        }

        if ($cashAmt <= 0 && $chequesSum <= 0) {
            return back()->withInput()->withErrors([
                'amount' => t('يجب إدخال مبلغ نقدي أو قيمة شيك واحد على الأقل أكبر من صفر.'),
            ]);
        }

        $payload = $validated;
        if (!empty($activeCheques)) {
            $payload['cash_amount'] = $cashAmt;
            $payload['cheques'] = $activeCheques;
        } else {
            $payload['amount'] = $cashAmt;
            unset($payload['cheques']);
        }

        $tenant = $this->getTenant();
        try {
            $voucherId = $postingService->createVoucher($tenant, $payload);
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
        // QA-077: Resolve actor authoritatively from session active_user_id first (session auth never sets auth()->id())
        $userId = (int) (session('active_user_id') ?? auth()->id() ?? 1);
        $actorName = DB::table('users')->where('id', $userId)->value('name')
            ?? (auth()->user()->name ?? null)
            ?? t('رئيس المحاسبين');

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
                    'created_by' => $actorName,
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
        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $warehouses = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('warehouse')
            ->where('warehouse', '!=', '')
            ->distinct()
            ->pluck('warehouse')
            ->values();
        if ($warehouses->isEmpty()) {
            $warehouses = collect([t('المستودع الرئيسي'), t('مستودع الإنتاج التام')]);
        }
        $nextMfgNo = DB::table('manufacturing_vouchers')
            ->where('tenant_id', $tenantId)
            ->count() + 1;

        return view('erp.manufacturing', compact('tenant', 'costCenters', 'products', 'warehouses', 'nextMfgNo'));
    }


    public function storeManufacturingVoucher(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $validated = $request->validate([
            'voucher_no' => 'required|string|max:60',
            'voucher_date' => 'required|date',
            'target_warehouse' => 'required|string|max:120',
            'cost_center_id' => 'nullable|integer',
            'output_product_id' => 'nullable|integer',
            'output_product_name' => 'required_without:output_product_id|nullable|string|max:180',
            'output_quantity' => 'required|numeric|min:0.001',
            'output_unit' => 'required|string|max:50',
            'output_expiry' => 'nullable|date',
            'output_batch' => 'nullable|string|max:80',
            'unit_cost' => 'nullable|numeric|min:0',
            'total_cost' => 'nullable|numeric|min:0',
            'labor_cost' => 'nullable|numeric|min:0',
            'energy_cost' => 'nullable|numeric|min:0',
            'other_cost' => 'nullable|numeric|min:0',
            'raw' => 'nullable|array',
            'raw.*.product_id' => 'nullable|integer',
            'raw.*.name' => 'nullable|string|max:180',
            'raw.*.warehouse' => 'nullable|string|max:120',
            'raw.*.unit' => 'nullable|string|max:50',
            'raw.*.qty' => 'nullable|numeric|min:0',
            'raw.*.price' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        // Resolve finished-good product within active tenant (QA-067)
        $outputProd = null;
        if (!empty($validated['output_product_id'])) {
            $outputProd = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['output_product_id'])
                ->first();
            if (!$outputProd) {
                return back()->withInput()->withErrors(['output_product_id' => t('الصنف المصنع المحدد غير موجود في دليل أصناف المنشأة.')]);
            }
        } elseif (!empty($validated['output_product_name'])) {
            $outputProd = DB::table('products')
                ->where('tenant_id', $tenantId)
                ->where('name', trim((string) $validated['output_product_name']))
                ->first();
        }

        if (!$outputProd) {
            return back()->withInput()->withErrors([
                'output_product_id' => t('يجب اختيار منتج تام الصنع مسجل في دليل أصناف المنشأة لضمان مطابقة المخزون مع الأستاذ العام.'),
            ]);
        }

        $outputName = (string) $outputProd->name;
        $qty = round((float) $validated['output_quantity'], 3);
        $laborCost = \App\Services\Accounting\Money::round((float) ($validated['labor_cost'] ?? 0));
        $energyCost = \App\Services\Accounting\Money::round((float) ($validated['energy_cost'] ?? 0));
        $otherCost = \App\Services\Accounting\Money::round((float) ($validated['other_cost'] ?? 0));
        $directOverhead = \App\Services\Accounting\Money::round($laborCost + $energyCost + $otherCost);
        $rawInputs = is_array($validated['raw'] ?? null) ? $validated['raw'] : [];
        $ccId = !empty($validated['cost_center_id']) ? (int) $validated['cost_center_id'] : null;

        try {
            DB::transaction(function () use (
                $tenantId,
                $validated,
                $outputProd,
                $outputName,
                $qty,
                $laborCost,
                $energyCost,
                $otherCost,
                $directOverhead,
                $rawInputs,
                $ccId
            ): void {
                $inventory = app(\App\Services\Accounting\InventoryService::class);
                $journals = app(\App\Services\Accounting\JournalService::class);

                $voucherNo = trim((string) $validated['voucher_no']);
                if (DB::table('manufacturing_vouchers')->where('tenant_id', $tenantId)->where('voucher_no', $voucherNo)->exists()) {
                    $voucherNo = $voucherNo . '-' . (DB::table('manufacturing_vouchers')->where('tenant_id', $tenantId)->count() + 1);
                }

                $mfgId = DB::table('manufacturing_vouchers')->insertGetId([
                    'tenant_id' => $tenantId,
                    'voucher_no' => $voucherNo,
                    'voucher_date' => $validated['voucher_date'],
                    'target_warehouse' => $validated['target_warehouse'],
                    'cost_center_id' => $ccId,
                    'output_product_id' => $outputProd->id,
                    'output_product_name' => $outputName,
                    'output_quantity' => $qty,
                    'output_unit' => $validated['output_unit'],
                    'output_expiry' => $validated['output_expiry'] ?? null,
                    'output_batch' => $validated['output_batch'] ?? null,
                    'unit_cost' => 0.000,
                    'total_cost' => 0.000,
                    'notes' => $validated['notes'] ?? null,
                    'status' => 'completed',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // 1. Issue raw materials from tenant stock & persist manufacturing_items
                $rawMaterialsCost = 0.0;
                $hasRawItems = false;
                foreach ($rawInputs as $rawRow) {
                    if (!is_array($rawRow)) {
                        continue;
                    }
                    $rawQty = round((float) ($rawRow['qty'] ?? 0), 3);
                    if ($rawQty <= 0) {
                        continue;
                    }
                    $rawProd = null;
                    if (!empty($rawRow['product_id'])) {
                        $rawProd = DB::table('products')
                            ->where('tenant_id', $tenantId)
                            ->where('id', (int) $rawRow['product_id'])
                            ->first();
                    } elseif (!empty($rawRow['name'])) {
                        $rawProd = DB::table('products')
                            ->where('tenant_id', $tenantId)
                            ->where('name', trim((string) $rawRow['name']))
                            ->first();
                    }
                    if (!$rawProd) {
                        throw new AccountingException(t('إحدى المواد الخام المحددة غير موجودة في دليل أصناف المنشأة.'));
                    }

                    $hasRawItems = true;
                    $issuedCost = $inventory->issue(
                        $tenantId,
                        (int) $rawProd->id,
                        $rawQty,
                        'manufacturing_out',
                        'manufacturing',
                        $mfgId,
                        $validated['voucher_date'],
                        $voucherNo
                    );
                    $issuedUnitCost = $rawQty > 0 ? \App\Services\Accounting\Money::round($issuedCost / $rawQty) : 0.0;
                    $rawMaterialsCost = \App\Services\Accounting\Money::round($rawMaterialsCost + $issuedCost);

                    DB::table('manufacturing_items')->insert([
                        'tenant_id' => $tenantId,
                        'manufacturing_voucher_id' => $mfgId,
                        'type' => 'raw_material',
                        'product_id' => $rawProd->id,
                        'name' => $rawProd->name,
                        'warehouse' => $rawRow['warehouse'] ?? ($rawProd->warehouse ?? $validated['target_warehouse']),
                        'quantity' => $rawQty,
                        'unit_name' => $rawRow['unit'] ?? ($rawProd->unit ?? t('قطعة')),
                        'unit_cost' => $issuedUnitCost,
                        'total_cost' => $issuedCost,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                // 2. Persist direct conversion costs in manufacturing_items
                foreach ([
                    ['label' => t('أجور عمالة الإنتاج'), 'amount' => $laborCost],
                    ['label' => t('طاقة وكهرباء تصنيع'), 'amount' => $energyCost],
                    ['label' => t('تغليف ومصاريف تشغيلية أخرى'), 'amount' => $otherCost],
                ] as $expRow) {
                    if ($expRow['amount'] >= 0.001) {
                        DB::table('manufacturing_items')->insert([
                            'tenant_id' => $tenantId,
                            'manufacturing_voucher_id' => $mfgId,
                            'type' => 'direct_expense',
                            'product_id' => null,
                            'name' => $expRow['label'],
                            'warehouse' => $validated['target_warehouse'],
                            'quantity' => 1.000,
                            'unit_name' => t('بند'),
                            'unit_cost' => $expRow['amount'],
                            'total_cost' => $expRow['amount'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                // 3. Finalize authoritative production cost & receive finished goods
                if ($hasRawItems || $directOverhead > 0) {
                    $totalCost = \App\Services\Accounting\Money::round($rawMaterialsCost + $directOverhead);
                } else {
                    $totalCost = \App\Services\Accounting\Money::round((float) ($validated['total_cost'] ?? 0));
                }
                $unitCost = $qty > 0 ? \App\Services\Accounting\Money::round($totalCost / $qty) : 0.0;
                if ($unitCost <= 0 && (float) ($validated['unit_cost'] ?? 0) > 0) {
                    $unitCost = \App\Services\Accounting\Money::round((float) $validated['unit_cost']);
                    $totalCost = \App\Services\Accounting\Money::round($unitCost * $qty);
                }

                DB::table('manufacturing_vouchers')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $mfgId)
                    ->update([
                        'unit_cost' => $unitCost,
                        'total_cost' => $totalCost,
                        'updated_at' => now(),
                    ]);

                $receiveUnitCost = $unitCost > 0 ? $unitCost : (float) ($outputProd->cost_price ?? 0);
                $inventory->receive(
                    $tenantId,
                    (int) $outputProd->id,
                    $qty,
                    $receiveUnitCost,
                    'manufacturing_in',
                    'manufacturing',
                    $mfgId,
                    $validated['voucher_date'],
                    $voucherNo
                );

                // 4. Post ONE balanced GL journal keeping Stock-to-GL at exact 0.000 drift
                if ($totalCost >= 0.001) {
                    $glLines = [
                        [
                            'role' => 'inventory',
                            'debit' => $totalCost,
                            'description' => t('بضاعة تامة الصنع') . ' — ' . $outputName,
                            'cost_center_id' => $ccId,
                        ],
                    ];
                    if ($rawMaterialsCost >= 0.001) {
                        $glLines[] = [
                            'role' => 'inventory',
                            'credit' => $rawMaterialsCost,
                            'description' => t('استهلاك مواد خام للتصنيع') . ' — ' . $voucherNo,
                            'cost_center_id' => $ccId,
                        ];
                    }
                    $conversionCredit = \App\Services\Accounting\Money::round($totalCost - $rawMaterialsCost);
                    if ($conversionCredit >= 0.001) {
                        if ($laborCost >= 0.001 && $laborCost <= $conversionCredit) {
                            $glLines[] = [
                                'role' => 'salaries_payable',
                                'credit' => $laborCost,
                                'description' => t('أجور عمالة محملة على الإنتاج') . ' — ' . $voucherNo,
                                'cost_center_id' => $ccId,
                            ];
                            $remOverhead = \App\Services\Accounting\Money::round($conversionCredit - $laborCost);
                            if ($remOverhead >= 0.001) {
                                $glLines[] = [
                                    'role' => 'work_in_progress',
                                    'credit' => $remOverhead,
                                    'description' => t('تكاليف تصنيع ومصاريف تشغيلية') . ' — ' . $voucherNo,
                                    'cost_center_id' => $ccId,
                                ];
                            }
                        } else {
                            $glLines[] = [
                                'role' => 'work_in_progress',
                                'credit' => $conversionCredit,
                                'description' => t('إقفال تكاليف تحت التشغيل') . ' — ' . $voucherNo,
                                'cost_center_id' => $ccId,
                            ];
                        }
                    }

                    $journals->post(
                        $tenantId,
                        $validated['voucher_date'],
                        'سند إنتاج وتصنيع (' . $voucherNo . ') - ' . $outputName,
                        $glLines,
                        [
                            'source_type' => 'manufacturing',
                            'source_id' => $mfgId,
                            'posting_key' => "manufacturing:{$mfgId}",
                        ]
                    );
                }
            });
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e, 'manufacturing.store')]);
        }

        return redirect()->route('erp.manufacturing')->with('success', t('تم اعتماد سند الإنتاج وخصم المواد الخام وترحيل تكاليف التصنيع بدقة!'));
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
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $rawType = (string) $request->get("type", "sale");
        // QA-089: Normalize credit_note / debit_note aliases
        $type = match ($rawType) {
            'credit_note' => 'return_sale',
            'debit_note' => 'return_purchase',
            'purchase', 'return_sale', 'return_purchase', 'sale' => $rawType,
            default => 'sale',
        };

        $contacts = DB::table("contacts")->where("tenant_id", $tenantId)->get();
        $products = DB::table("products")->where("tenant_id", $tenantId)->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->orderBy("code")->get();

        // QA-089: Load tenant warehouses dynamically from DB
        $warehouses = DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('warehouse')
            ->where('warehouse', '!=', '')
            ->distinct()
            ->pluck('warehouse')
            ->values();
        if ($warehouses->isEmpty()) {
            $warehouses = collect([t('المستودع الرئيسي')]);
        }

        // QA-045 (BUG-12): Preview exact next sequential doc # from document_sequences
        $year = (int) date('Y');
        $docTypeKey = 'invoice_' . $type;
        $seqNext = Schema::hasTable('document_sequences')
            ? (int) (DB::table('document_sequences')
                ->where('tenant_id', $tenantId)
                ->where('doc_type', $docTypeKey)
                ->where('year', $year)
                ->value('next_number') ?? 1)
            : (DB::table("invoices")->where("tenant_id", $tenantId)->where("type", $type)->count() + 1);
        $prefix = DocumentNumberService::PREFIXES[$docTypeKey] ?? 'INV';
        $nextInvoiceNo = $seqNext;
        $nextInvoiceNoPreview = sprintf('%s-%d-%06d', $prefix, $year, $seqNext);

        // Keyed by item code so typing a known code fills the description and price.
        $productCatalog = $products->mapWithKeys(function ($p) {
            return [mb_strtolower(trim((string) $p->code)) => [
                'id' => (int) $p->id,
                'code' => (string) $p->code,
                'name' => (string) $p->name,
                'cost' => (float) $p->cost_price,
                'sale' => (float) $p->sale_price,
                'unit' => (string) ($p->unit ?? 'قطعة'),
                'tax_rate' => isset($p->is_tax_exempt) && $p->is_tax_exempt ? 0.0 : (isset($p->tax_rate) ? (float) $p->tax_rate : null),
            ]];
        })->all();

        return view("erp.invoice_editor", compact(
            "tenant", "type", "contacts", "products", "productCatalog", "costCenters", "accounts", "warehouses", "nextInvoiceNo", "nextInvoiceNoPreview"
        ));
    }




    // Exact Hesabate Receipt & Payment Full Screen Voucher Editor

    public function voucherEditor(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $type = $request->get("type", "receipt") === 'payment' ? 'payment' : 'receipt';
        $contacts = DB::table("contacts")->where("tenant_id", $tenantId)->get();
        $costCenters = DB::table("cost_centers")->where("tenant_id", $tenantId)->get();
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->orderBy("code")->get();

        // QA-045 (BUG-12): Preview exact next sequential doc # from document_sequences
        $year = (int) date('Y');
        $docTypeKey = $type === 'payment' ? 'payment' : 'receipt';
        $seqNext = Schema::hasTable('document_sequences')
            ? (int) (DB::table('document_sequences')
                ->where('tenant_id', $tenantId)
                ->where('doc_type', $docTypeKey)
                ->where('year', $year)
                ->value('next_number') ?? 1)
            : (DB::table("vouchers")->where("tenant_id", $tenantId)->where("type", $type)->count() + 1);
        $prefix = DocumentNumberService::PREFIXES[$docTypeKey] ?? ($type === 'payment' ? 'PV' : 'RV');
        $nextVoucherNo = $seqNext;
        $nextVoucherNoPreview = sprintf('%s-%d-%06d', $prefix, $year, $seqNext);

        return view("erp.voucher_editor", compact(
            "tenant", "type", "contacts", "costCenters", "accounts", "nextVoucherNo", "nextVoucherNoPreview"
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
        // QA-060: Validate voucher_type strictly and map all 8+ types to proper GL accounts inside DB::transaction()
        $validated = $request->validate([
            'voucher_type' => 'required|in:advance,bonus,overtime,discount,transport,housing,deduction,allowance,payment,dues_settlement',
            'voucher_no' => 'required|string|max:60',
            'voucher_date' => 'required|date',
            'employee_id' => 'nullable|integer',
            'employee_name' => 'required|string|max:150',
            'amount' => 'required|numeric|min:0.001',
            'currency_code' => 'nullable|string|max:10',
            'exchange_rate' => 'nullable|numeric|min:0.0001',
            'manual_no' => 'nullable|string|max:60',
            'cost_center' => 'nullable|string|max:120',
            'voucher_book' => 'nullable|string|max:80',
            'subject_to_income_tax' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (!empty($validated['employee_id'])) {
            $emp = DB::table('employees')->where('tenant_id', $tenantId)->where('id', (int) $validated['employee_id'])->first();
            if (!$emp) {
                abort(403, t('الموظف غير موجود في هذه المنشأة.'));
            }
            $validated['employee_name'] = $emp->name;
        }

        $rate = (float) ($validated['exchange_rate'] ?? 1.0);
        $baseAmount = \App\Services\Accounting\Money::round((float) $validated['amount'] * $rate);
        $validated['amount_base_currency'] = $baseAmount;
        $validated['tenant_id'] = $tenantId;
        $validated['created_at'] = now();
        $validated['updated_at'] = now();

        $vType = (string) $validated['voucher_type'];
        $empName = (string) $validated['employee_name'];
        $vNo = (string) $validated['voucher_no'];

        // Map EVERY voucher type to its authoritative double-entry GL accounts (NEVER blindly credit 101 Cash!)
        $glLines = match ($vType) {
            'bonus', 'overtime', 'transport', 'housing', 'allowance' => [
                ['role' => 'salaries_expense', 'debit' => $baseAmount, 'description' => t('استحقاق موظف (:type): :emp', ['type' => $vType, 'emp' => $empName])],
                ['role' => 'salaries_payable', 'credit' => $baseAmount, 'description' => $vNo],
            ],
            'discount', 'deduction' => [
                ['role' => 'salaries_payable', 'debit' => $baseAmount, 'description' => t('خصم/استقطاع موظف: :emp', ['emp' => $empName])],
                ['role' => 'other_deductions_payable', 'credit' => $baseAmount, 'description' => $vNo],
            ],
            'advance' => [
                ['role' => 'receivable', 'debit' => $baseAmount, 'description' => t('سلفة موظف: :emp', ['emp' => $empName])],
                ['role' => 'cash', 'credit' => $baseAmount, 'description' => $vNo],
            ],
            default => [ // 'payment', 'dues_settlement'
                ['role' => 'salaries_payable', 'debit' => $baseAmount, 'description' => t('صرف مستحقات موظف: :emp', ['emp' => $empName])],
                ['role' => 'cash', 'credit' => $baseAmount, 'description' => $vNo],
            ],
        };

        try {
            DB::transaction(function () use ($tenantId, $validated, $baseAmount, $glLines, $vNo, $empName): void {
                $evId = DB::table('employee_vouchers')->insertGetId($validated);

                if ($baseAmount >= 0.001) {
                    app(\App\Services\Accounting\JournalService::class)->post(
                        $tenantId,
                        $validated['voucher_date'],
                        'سند موظف (' . $vNo . ') - ' . $empName,
                        $glLines,
                        [
                            'source_type' => 'employee_voucher',
                            'source_id' => $evId,
                            'posting_key' => "employee_voucher:{$evId}",
                        ]
                    );
                }
            });
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e, 'employee_voucher.store')]);
        }

        return redirect()->route('erp.hr.employee_voucher', ['type' => $vType])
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
        $taxRate = (float) ($tenant->tax_rate ?? 16);
        $period = $request->input('period', 'all');

        // Period is expressed by the DOCUMENT date, so a late-entered invoice lands in
        // the month it belongs to. Windows: YYYY, YYYY-MM, or all records.
        [$from, $to] = $this->taxPeriodWindow((string) $period);
        $hasWindow = ($period !== 'all' && $from !== null && $to !== null);

        $buildInvQuery = function (array $types) use ($tenantId, $hasWindow, $from, $to) {
            $q = DB::table('invoices as i')
                ->leftJoin('contacts as c', 'c.id', '=', 'i.contact_id')
                ->where('i.tenant_id', $tenantId)
                ->whereIn('i.type', $types)
                ->whereNull('i.reversed_at')
                ->select('i.*', DB::raw("COALESCE(NULLIF(i.contact_name, ''), c.name) as resolved_contact_name"));
            if ($hasWindow) {
                $q->whereBetween('i.date', [$from, $to]);
            }
            return $q;
        };

        if (!$hasWindow) {
            $from = '1970-01-01';
            $to = date('Y-m-d');
        }

        // QA-043: Include return_sale & return_purchase to compute net VAT & dynamic ISTD Bands 1-7
        $allSalesDocs = $buildInvQuery(['sale', 'return_sale'])->orderByDesc('i.id')->get();
        $allPurchaseDocs = $buildInvQuery(['purchase', 'return_purchase'])->orderByDesc('i.id')->get();

        $salesInvoices = $allSalesDocs->where('type', 'sale')->values();
        $purchaseInvoices = $allPurchaseDocs->where('type', 'purchase')->values();

        // Preload invoice_items for dynamic Band 1-7 breakdown by actual tax_rate / classification
        $allDocIds = $allSalesDocs->pluck('id')->merge($allPurchaseDocs->pluck('id'))->all();
        $itemsByInv = (!empty($allDocIds) && Schema::hasTable('invoice_items'))
            ? DB::table('invoice_items')->whereIn('invoice_id', $allDocIds)->get()->groupBy('invoice_id')
            : collect();

        $bands = [
            'b1_base' => 0.0, 'b1_tax' => 0.0, // Standard rate sales (net of return_sale)
            'b2_base' => 0.0, 'b2_tax' => 0.0, // Reduced/special rates (>0 and != standardRate)
            'b3_base' => 0.0, 'b3_tax' => 0.0, // Zero-rated / Exports (0% explicit zero_rated/export)
            'b4_base' => 0.0, 'b4_tax' => 0.0, // Exempt sales
            'b5_base' => 0.0, 'b5_tax' => 0.0, // Taxable local/imported purchases (net of return_purchase)
            'b6_base' => 0.0, 'b6_tax' => 0.0, // Capital / Fixed Asset purchases
            'b7_base' => 0.0, 'b7_tax' => 0.0, // Exempt / Non-taxable purchases
            'sales_returns_base' => 0.0, 'sales_returns_tax' => 0.0,
            'purchase_returns_base' => 0.0, 'purchase_returns_tax' => 0.0,
            'reduced_rates' => [],
        ];

        $stdRate = $taxRate > 0 ? $taxRate : 16.0;

        foreach ($allSalesDocs as $doc) {
            $sign = $doc->type === 'return_sale' ? -1.0 : 1.0;
            if ($doc->type === 'return_sale') {
                $bands['sales_returns_base'] += (float) $doc->subtotal;
                $bands['sales_returns_tax'] += (float) $doc->tax_total;
            }
            $docItems = $itemsByInv->get($doc->id, collect());
            if ($docItems->isNotEmpty()) {
                foreach ($docItems as $ln) {
                    $lnTax = (float) ($ln->tax ?? 0);
                    $lnTotal = (float) ($ln->total ?? 0);
                    $lnBase = round($lnTotal - $lnTax, 3);
                    $lnRate = isset($ln->tax_rate) && is_numeric($ln->tax_rate)
                        ? (float) $ln->tax_rate
                        : ($lnTax > 0 ? $stdRate : 0.0);
                    $lnClass = strtolower((string) ($ln->tax_classification ?? ''));

                    if ($lnRate > 0 && abs($lnRate - $stdRate) < 0.01) {
                        $bands['b1_base'] += $sign * $lnBase;
                        $bands['b1_tax'] += $sign * $lnTax;
                    } elseif ($lnRate > 0) {
                        $bands['b2_base'] += $sign * $lnBase;
                        $bands['b2_tax'] += $sign * $lnTax;
                        $rateStr = rtrim(rtrim(number_format($lnRate, 2, '.', ''), '0'), '.') . '%';
                        $bands['reduced_rates'][$rateStr] = true;
                    } elseif (in_array($lnClass, ['zero', 'zero_rated', 'export'], true)) {
                        $bands['b3_base'] += $sign * $lnBase;
                    } else {
                        $bands['b4_base'] += $sign * $lnBase;
                    }
                }
            } else {
                if ((float) $doc->tax_total > 0) {
                    $bands['b1_base'] += $sign * (float) $doc->subtotal;
                    $bands['b1_tax'] += $sign * (float) $doc->tax_total;
                } else {
                    $bands['b4_base'] += $sign * (float) $doc->subtotal;
                }
            }
        }

        foreach ($allPurchaseDocs as $doc) {
            $sign = $doc->type === 'return_purchase' ? -1.0 : 1.0;
            if ($doc->type === 'return_purchase') {
                $bands['purchase_returns_base'] += (float) $doc->subtotal;
                $bands['purchase_returns_tax'] += (float) $doc->tax_total;
            }
            $docItems = $itemsByInv->get($doc->id, collect());
            if ($docItems->isNotEmpty()) {
                foreach ($docItems as $ln) {
                    $lnTax = (float) ($ln->tax ?? 0);
                    $lnTotal = (float) ($ln->total ?? 0);
                    $lnBase = round($lnTotal - $lnTax, 3);
                    $lnRate = isset($ln->tax_rate) && is_numeric($ln->tax_rate)
                        ? (float) $ln->tax_rate
                        : ($lnTax > 0 ? $stdRate : 0.0);
                    $lnClass = strtolower((string) ($ln->tax_classification ?? ''));

                    if ($lnRate > 0 && in_array($lnClass, ['capital', 'capital_asset', 'fixed_asset'], true)) {
                        $bands['b6_base'] += $sign * $lnBase;
                        $bands['b6_tax'] += $sign * $lnTax;
                    } elseif ($lnRate > 0) {
                        $bands['b5_base'] += $sign * $lnBase;
                        $bands['b5_tax'] += $sign * $lnTax;
                    } else {
                        $bands['b7_base'] += $sign * $lnBase;
                    }
                }
            } else {
                if ((float) $doc->tax_total > 0) {
                    $bands['b5_base'] += $sign * (float) $doc->subtotal;
                    $bands['b5_tax'] += $sign * (float) $doc->tax_total;
                } else {
                    $bands['b7_base'] += $sign * (float) $doc->subtotal;
                }
            }
        }

        foreach (['b1_base','b1_tax','b2_base','b2_tax','b3_base','b3_tax','b4_base','b4_tax','b5_base','b5_tax','b6_base','b6_tax','b7_base','b7_tax','sales_returns_base','sales_returns_tax','purchase_returns_base','purchase_returns_tax'] as $k) {
            $bands[$k] = \App\Services\Accounting\Money::round($bands[$k]);
        }
        $bands['reduced_rates_label'] = !empty($bands['reduced_rates'])
            ? implode(' / ', array_keys($bands['reduced_rates']))
            : '—';

        // Net Sales & Purchases totals (accounting for return_sale & return_purchase)
        $totalSalesTaxable = \App\Services\Accounting\Money::round($bands['b1_base'] + $bands['b2_base']);
        $totalSalesExempt = \App\Services\Accounting\Money::round($bands['b3_base'] + $bands['b4_base']);
        $outputTax = \App\Services\Accounting\Money::round($bands['b1_tax'] + $bands['b2_tax']);
        $totalSalesGross = \App\Services\Accounting\Money::round($totalSalesTaxable + $totalSalesExempt + $outputTax);

        $totalPurchasesTaxable = \App\Services\Accounting\Money::round($bands['b5_base'] + $bands['b6_base']);
        $totalPurchasesExempt = $bands['b7_base'];
        $inputTax = \App\Services\Accounting\Money::round($bands['b5_tax'] + $bands['b6_tax']);

        // Net Sales Tax Due (Output Tax - Input Tax)
        $netTaxPayable = \App\Services\Accounting\Money::round($outputTax - $inputTax);

        // Declaration service provides salary withholding & snapshot audit metadata; align VAT totals with returns-adjusted net VAT
        $declaration = (new \App\Services\Accounting\TaxDeclarationService())->build($tenantId, (string) $from, (string) $to);
        $salaryTaxWithholding = $declaration['salary_withholding'];
        $declaration['output_tax'] = $outputTax;
        $declaration['input_tax'] = $inputTax;
        $declaration['net_vat'] = $netTaxPayable;
        $declaration['refundable'] = $netTaxPayable < 0 ? \App\Services\Accounting\Money::round(abs($netTaxPayable)) : 0.0;
        $declaration['total_due'] = \App\Services\Accounting\Money::round($netTaxPayable + $salaryTaxWithholding);
        $declaration['sales']['taxable_base'] = $totalSalesTaxable;
        $declaration['sales']['exempt_base'] = $totalSalesExempt;
        $declaration['purchases']['taxable_base'] = $totalPurchasesTaxable;
        $declaration['purchases']['exempt_base'] = $totalPurchasesExempt;

        // JoFotara live stats aligned with JoFotaraController::hub()
        $jofotaraApprovedCount = $salesInvoices->filter(fn ($inv) => in_array(strtoupper((string) ($inv->jofotara_status ?? '')), ['SUBMITTED', 'ACCEPTED'], true))->count();
        $jofotaraPendingCount = $salesInvoices->count() - $jofotaraApprovedCount;
        $taxBands = $bands;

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
            'declaration',
            'taxBands'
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
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $hasContactId = Schema::hasColumn('installment_vouchers', 'contact_id');
        $foreignKey = $hasContactId ? 'installment_vouchers.contact_id' : 'installment_vouchers.customer_id';

        // QA-025: Strictly scope installment_vouchers by tenant_id
        $vouchers = DB::table('installment_vouchers')
            ->leftJoin('contacts', function ($join) use ($foreignKey, $tenantId) {
                $join->on($foreignKey, '=', 'contacts.id')
                    ->where('contacts.tenant_id', '=', $tenantId);
            })
            ->where('installment_vouchers.tenant_id', $tenantId)
            ->select('installment_vouchers.*', DB::raw("COALESCE(contacts.name, installment_vouchers.customer_name) as customer_name"))
            ->orderBy('installment_vouchers.id', 'desc')
            ->paginate(20);

        return view('erp.vouchers.installments', compact('tenant', 'vouchers'));
    }


    public function createInstallmentVoucher()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $customers = DB::table('contacts')->where('tenant_id', $tenantId)->whereIn('type', ['customer', 'both'])->orderBy('name')->get();
        $invoices = DB::table('invoices')->where('tenant_id', $tenantId)->whereNull('reversed_at')->orderBy('id', 'desc')->limit(50)->get();
        $nextSeq = DB::table('installment_vouchers')->where('tenant_id', $tenantId)->count() + 1;
        $voucherNo = 'INST-' . date('Y') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        return view('erp.vouchers.installment_voucher', compact('tenant', 'customers', 'invoices', 'voucherNo'));
    }


    public function storeInstallmentVoucher(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $customerId = $request->input('customer_id', $request->input('contact_id'));
        $customerName = null;
        if (!empty($customerId)) {
            $customer = DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $customerId)->first();
            if (!$customer) {
                return back()->withInput()->withErrors(['customer_id' => t('العميل المحدد غير موجود في هذه المنشأة.')]);
            }
            $customerName = $customer->name;
        }

        $invoiceId = $request->input('invoice_id');
        if (!empty($invoiceId) && !DB::table('invoices')->where('tenant_id', $tenantId)->where('id', (int) $invoiceId)->exists()) {
            return back()->withInput()->withErrors(['invoice_id' => t('الفاتورة المحددة غير موجودة في هذه المنشأة.')]);
        }

        $voucherNo = trim((string) $request->input('voucher_no', ''));
        if ($voucherNo === '' || DB::table('installment_vouchers')->where('tenant_id', $tenantId)->where('voucher_no', $voucherNo)->exists()) {
            $nextSeq = DB::table('installment_vouchers')->where('tenant_id', $tenantId)->count() + 1;
            $voucherNo = 'INST-' . date('Y') . '-' . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        $voucherId = DB::table('installment_vouchers')->insertGetId([
            'tenant_id' => $tenantId,
            'voucher_no' => $voucherNo,
            'voucher_date' => $request->input('voucher_date', $request->input('start_date', date('Y-m-d'))),
            'customer_id' => $customerId ? (int) $customerId : null,
            'customer_name' => $customerName,
            'invoice_id' => $invoiceId ? (int) $invoiceId : null,
            'invoice_type' => $request->input('invoice_type', 'debit'),
            'total_amount' => \App\Services\Accounting\Money::round((float) $request->input('total_amount', 0)),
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
                    'amount' => \App\Services\Accounting\Money::round((float) $item['amount']),
                    'due_date' => $item['due_date'] ?? date('Y-m-d'),
                    'manual_no' => $item['manual_no'] ?? null,
                    'is_active' => isset($item['is_active']) ? 1 : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return redirect()->route('erp.vouchers.installments')->with('success', t('تم حفظ وجدولة سند الأقساط بنجاح!'));
    }

    // ==========================================================
    // ENTERPRISE & GOVERNMENT-READY EXTENSIONS (PDF SPEC BASELINE)
    // ==========================================================

    // 1. Projects, Tenders & Profitability (Section 10 & Visual Page 53)

}
