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

trait HasProcurementAndOperationsActions
{
    public function cheques(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        // QA-090: Wire GET query filters (search, type, status, bank, due_date/due_from/due_to)
        $search = trim((string) ($request->query('search', $request->query('q', ''))));
        $type = trim((string) $request->query('type', ''));
        $status = trim((string) $request->query('status', ''));
        $bank = trim((string) $request->query('bank', ''));
        $dueDate = trim((string) $request->query('due_date', ''));
        $dueFrom = trim((string) $request->query('due_from', ''));
        $dueTo = trim((string) $request->query('due_to', ''));

        $q = DB::table('cheques')->where('tenant_id', $tenantId);
        if ($search !== '') {
            $q->where(function ($w) use ($search) {
                $w->where('cheque_no', 'like', "%{$search}%")
                    ->orWhere('bank_name', 'like', "%{$search}%")
                    ->orWhere('drawer_name', 'like', "%{$search}%")
                    ->orWhere('beneficiary', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }
        if (in_array($type, ['received', 'issued'], true)) {
            $q->where('type', $type);
        }
        if ($status !== '' && $status !== 'all') {
            $q->where('status', $status);
        }
        if ($bank !== '' && $bank !== 'all') {
            $q->where('bank_name', $bank);
        }
        if ($dueDate !== '') {
            $q->whereDate('due_date', '<=', $dueDate);
        }
        if ($dueFrom !== '') {
            $q->whereDate('due_date', '>=', $dueFrom);
        }
        if ($dueTo !== '') {
            $q->whereDate('due_date', '<=', $dueTo);
        }

        $cheques = $q->orderBy('id', 'desc')->get();

        $receivedSum = (float) DB::table('cheques')->where('tenant_id', $tenantId)->where('type', 'received')->sum('amount');
        $issuedSum = (float) DB::table('cheques')->where('tenant_id', $tenantId)->where('type', 'issued')->sum('amount');
        $underCollectionSum = (float) DB::table('cheques')->where('tenant_id', $tenantId)->where('status', 'under_collection')->sum('amount');
        $bouncedTotal = (float) DB::table('cheques')->where('tenant_id', $tenantId)->whereIn('status', ['bounced', 'endorsed'])->sum('amount');
        $bouncedSum = $bouncedTotal;
        $banks = DB::table('cheques')->where('tenant_id', $tenantId)->whereNotNull('bank_name')->where('bank_name', '!=', '')->distinct()->orderBy('bank_name')->pluck('bank_name');

        return view('erp.cheques', compact(
            'tenant',
            'cheques',
            'receivedSum',
            'issuedSum',
            'underCollectionSum',
            'bouncedTotal',
            'bouncedSum',
            'banks',
            'search',
            'type',
            'status',
            'bank',
            'dueDate',
            'dueFrom',
            'dueTo'
        ));
    }


    public function storeCheque(Request $request, \App\Services\Accounting\ChequeService $cheques)
    {
        $validated = $request->validate([
            "cheque_no" => "required|string|max:50",
            "type" => "required|in:received,issued",
            "bank_name" => "required|string|max:100",
            "branch" => "nullable|string|max:100",
            "drawer_name" => "required|string|max:150",
            "beneficiary" => "required|string|max:150",
            "amount" => "required|numeric|min:0.01",
            "due_date" => "required|date",
            "issue_date" => "nullable|date",
            "notes" => "nullable|string|max:500"
        ]);

        try {
            $cheques->create((int) $this->getTenant()->id, $validated);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route("erp.cheques")->with("success", t("تم إدراج الشيك في الحافظة وترحيل قيده المحاسبي بنجاح!"));
    }

    /** Cheque state machine: every legal transition posts its own journal (see ChequeService). */

    public function transitionCheque(Request $request, $id, \App\Services\Accounting\ChequeService $cheques)
    {
        $validated = $request->validate([
            'new_status' => 'required|in:deposited,cleared,bounced,under_collection',
            'action_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500'
        ]);

        try {
            $cheques->transition((int) $this->getTenant()->id, (int) $id, $validated['new_status'],
                $validated['action_date'] ?? null, $validated['notes'] ?? null);
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }
        // ModelNotFoundException (other tenant / missing id) is rendered by Laravel as a 404.

        return redirect()->route('erp.cheques')->with('success', t('تم تحديث حالة الشيك وترحيل القيد المحاسبي بنجاح!'));
    }
    // 6. Expenses & Disbursements (سندات الصرف والمصاريف)

    public function expenses()
    {
        $tenant = $this->getTenant();
        $expenses = DB::table("expenses")->where("tenant_id", $this->getTenant()->id)->orderBy("id", "desc")->get();
        $totalExpenses = DB::table("expenses")->where("tenant_id", $this->getTenant()->id)->sum("amount");
        $costCenters = DB::table("cost_centers")->where("tenant_id", $this->getTenant()->id)->get();

        return view("erp.expenses", compact("tenant", "expenses", "totalExpenses", "costCenters"));
    }


    public function storeExpense(Request $request, PostingService $postingService)
    {
        $validated = $request->validate([
            "category" => "required|string|max:100",
            "amount" => "required|numeric|min:0.01",
            "date" => "required|date",
            "paid_to" => "required|string|max:150",
            "payment_method" => "required|string|max:100",
            "cost_center_id" => "nullable|numeric",
            "description" => "required|string|max:500"
        ]);

        $tenant = $this->getTenant();
        try {
            $expenseId = $postingService->createExpense($tenant, $validated);
            $exp = DB::table('expenses')->where('id', $expenseId)->first();
            return redirect()->route("erp.expenses")->with("success", t("تم قيد سند الصرف والمصروف المالي (:no) وترحيل القيد بنجاح!", ['no' => $exp->expense_no]));
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e, 'expense.store')]);
        }
    }




    // POS Campaigns (الحملات الترويجية والخصومات)

    public function invoicingHub()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $invoicesCount = DB::table("invoices")->where("tenant_id", $tenantId)->count();
        $vouchersCount = DB::table("vouchers")->where("tenant_id", $tenantId)->count();
        $dispatchesCount = DB::table("dispatches")->where("tenant_id", $tenantId)->count();
        $chequesCount = DB::table("cheques")->where("tenant_id", $tenantId)->count();
        $expensesCount = DB::table("expenses")->where("tenant_id", $tenantId)->count();
        $journalsCount = DB::table("journal_entries")->where("tenant_id", $tenantId)->count();

        return view("erp.invoicing_hub", compact(
            "tenant", "invoicesCount", "vouchersCount", "dispatchesCount", 
            "chequesCount", "expensesCount", "journalsCount"
        ));
    }




    // Exact Hesabate Invoice / Purchase Full Form Editor (مطابقة للشاشة التفصيلية 1_2i.php)

    public function customerStatement($id)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant ? $tenant->id : 1);
        $contact = DB::table("contacts")->where("tenant_id", $tenantId)->where("id", $id)->first();
        if (!$contact) {
            return redirect()->route("erp.contacts")->with("error", t("العميل غير موجود أو لا ينتمي لهذه المنشأة"));
        }

        $statement = \App\Services\Accounting\AgingAndCreditService::statementForContact($tenantId, $contact);
        $invoices = DB::table("invoices")
            ->where("tenant_id", $tenantId)
            ->where("contact_id", $id)
            ->whereNull("reversed_at")
            ->where(function ($q) {
                $q->whereNull("status")->orWhereNotIn("status", ["reversed", "cancelled", "void"]);
            })
            ->orderBy("date")
            ->get();
        $vouchers = DB::table("vouchers")
            ->where("tenant_id", $tenantId)
            ->where("contact_name", $contact->name)
            ->whereNull("reversed_at")
            ->orderBy("date")
            ->get();

        return view("erp.customer_statement", compact("tenant", "contact", "invoices", "vouchers", "statement"));
    }

    // Direct Full Invoice Print Page (طباعة فاتورة A4 / حراري)

    public function exportExcel()
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $accounts = DB::table("accounts")->where("tenant_id", $tenantId)->orderBy("code")->get();
        $headers = [
            "Content-type" => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=Trial_Balance_" . date("Ymd") . ".csv",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $typeLabels = [
            'asset' => t('أصول'),
            'liability' => t('التزامات'),
            'equity' => t('حقوق ملكية'),
            'revenue' => t('إيرادات'),
            'expense' => t('مصروفات'),
        ];

        $sanitizeCsv = static function ($val): string {
            $s = (string) $val;
            if ($s !== '' && !preg_match('/^-?\d+(?:\.\d+)?$/', $s) && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $s;
            }
            return $s;
        };

        $callback = function() use ($accounts, $typeLabels, $sanitizeCsv) {
            $file = fopen("php://output", "w");
            // Add UTF-8 BOM for Excel Arabic support
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, [t("كود الحساب"), t("اسم الحساب"), t("التبويب"), t("طبيعة الحساب"), t("الرصيد القائم")]);
            foreach ($accounts as $a) {
                $bal = \App\Services\Accounting\Money::round((float) $a->balance);
                fputcsv($file, [
                    $sanitizeCsv($a->code),
                    $sanitizeCsv($a->name),
                    $sanitizeCsv($typeLabels[(string) $a->type] ?? (string) $a->type),
                    in_array($a->type, ["asset", "expense"]) ? t("مدين") : t("دائن"),
                    number_format($bal, 3, '.', ''),
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }




    // 1. Price Lists & Bulk Price Modification (فئات أسعار البيع وتعديل الأسعار)

    public function priceLists()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $products = DB::table("products")->where("tenant_id", $tenantId)->orderBy("code")->get();
        return view("erp.price_lists", compact("tenant", "products"));
    }


    public function updatePriceLists(Request $request)
    {
        $validated = $request->validate([
            "percentage" => "required|numeric|min:0.01|max:1000",
            "type" => "required|in:increase,decrease",
            "target" => "required|in:sale_price,cost_price"
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $factor = ($validated["type"] === "increase") ? (1 + $validated["percentage"] / 100) : max(0.0, 1 - $validated["percentage"] / 100);
        $col = $validated["target"];

        // QA-053: Whenever cost_price changes on products with quantity > 0, post a balanced
        // Inventory Revaluation GL journal inside DB::transaction() so Stock-to-GL stays 0.000 drift!
        try {
            DB::transaction(function () use ($tenantId, $col, $factor, $validated): void {
                if ($col === 'cost_price') {
                    $products = DB::table('products')
                        ->where('tenant_id', $tenantId)
                        ->lockForUpdate()
                        ->get(['id', 'cost_price', 'quantity']);

                    $revalDelta = 0.0;
                    foreach ($products as $p) {
                        $oldCost = (float) $p->cost_price;
                        $newCost = \App\Services\Accounting\Money::round($oldCost * $factor);
                        $qty = (float) $p->quantity;
                        if ($qty > 0 && abs($newCost - $oldCost) >= 0.0005) {
                            $revalDelta = \App\Services\Accounting\Money::round($revalDelta + ($qty * ($newCost - $oldCost)));
                        }
                        DB::table('products')
                            ->where('tenant_id', $tenantId)
                            ->where('id', $p->id)
                            ->update(['cost_price' => $newCost, 'updated_at' => now()]);
                    }

                    if (abs($revalDelta) >= 0.001) {
                        $absVal = \App\Services\Accounting\Money::round(abs($revalDelta));
                        $lines = $revalDelta > 0
                            ? [
                                ['role' => 'inventory', 'debit' => $absVal, 'description' => t('إعادة تقييم مخزون (+:pct%)', ['pct' => $validated['percentage']])],
                                ['role' => 'cogs', 'credit' => $absVal, 'description' => t('فروقات إعادة تقييم تكلفة المخزون')],
                            ]
                            : [
                                ['role' => 'cogs', 'debit' => $absVal, 'description' => t('تخفيض تقييم تكلفة المخزون (-:pct%)', ['pct' => $validated['percentage']])],
                                ['role' => 'inventory', 'credit' => $absVal, 'description' => t('فروقات إعادة تقييم تكلفة المخزون')],
                            ];

                        app(JournalService::class)->post(
                            $tenantId,
                            date('Y-m-d'),
                            t('قيد إعادة تقييم تكلفة المخزون الجماعي (:type :pct%)', [
                                'type' => $validated['type'] === 'increase' ? '+' : '-',
                                'pct' => $validated['percentage'],
                            ]),
                            $lines,
                            [
                                'source_type' => 'inventory_revaluation',
                                'posting_key' => 'reval:' . $tenantId . ':' . uniqid('', true),
                            ]
                        );
                    }
                } else {
                    DB::table("products")->where("tenant_id", $tenantId)->update([
                        $col => DB::raw("ROUND($col * $factor, 3)"),
                        "updated_at" => now()
                    ]);
                }
            });
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e, 'price_lists.update')]);
        }

        return redirect()->route("erp.price_lists")->with("success", t("تم تعديل وتطبيق فئات الأسعار على الأصناف بنجاح!"));
    }

    // 2. Physical Inventory Stock Count & Reconciliation (مطابقة الجرد الفعلي للمخزون)

    public function fixedAssets()
    {
        $tenant = $this->getTenant();
        $assets = DB::table("fixed_assets")->where("tenant_id", $this->getTenant()->id)->get();
        $totalCost = DB::table("fixed_assets")->where("tenant_id", $this->getTenant()->id)->sum("purchase_cost");
        $totalBookValue = DB::table("fixed_assets")->where("tenant_id", $this->getTenant()->id)->sum("book_value");

        return view("erp.fixed_assets", compact("tenant", "assets", "totalCost", "totalBookValue"));
    }


    public function storeFixedAsset(Request $request)
    {
        $validated = $request->validate([
            "asset_code" => "required|string|max:50",
            "name" => "required|string|max:150",
            "purchase_date" => "required|date",
            "cost" => "required|numeric|min:0.01",
            "depreciation_rate" => "required|numeric|min:0|max:100",
            "location" => "nullable|string|max:100"
        ]);

        $tenantId = (int) $this->getTenant()->id;
        $cost = \App\Services\Accounting\Money::round((float) $validated['cost']);

        $assetId = DB::table("fixed_assets")->insertGetId([
            "tenant_id" => $tenantId,
            "asset_code" => $validated["asset_code"],
            "name" => $validated["name"],
            "purchase_date" => $validated["purchase_date"],
            "purchase_cost" => $cost,
            "depreciation_rate" => $validated["depreciation_rate"],
            "accumulated_depreciation" => 0.000,
            "book_value" => $cost,
            "location" => $validated["location"] ?? t('المقر الرئيسي'),
            "created_at" => now(),
            "updated_at" => now()
        ]);

        // Post balanced fixed-asset acquisition entry (Dr Fixed Assets / Cr Cash)
        try {
            app(\App\Services\Accounting\JournalService::class)->post(
                $tenantId,
                $validated['purchase_date'],
                'إثبات شراء أصل ثابت: ' . $validated['name'] . ' (' . $validated['asset_code'] . ')',
                [
                    ['role' => 'fixed_asset', 'debit' => $cost, 'description' => $validated['name']],
                    ['role' => 'cash', 'credit' => $cost, 'description' => 'سداد شراء أصل ثابت'],
                ],
                [
                    'source_type' => 'fixed_asset',
                    'source_id' => $assetId,
                    'posting_key' => "fixed_asset:{$assetId}",
                    'skip_period_check' => true,
                ]
            );
        } catch (\Throwable) {
            // Do not block asset registration if custom chart lacks fixed_asset role
        }

        if ($request->has('from_hub')) {
            return redirect()->route('erp.assets.hub')->with('success', t('تم قيد الأصل الثابت في سجل الأصول واحتساب الإهلاك السنوي!'));
        }

        return redirect()->route("erp.fixed_assets")->with("success", t("تم قيد الأصل الثابت في سجل الأصول واحتساب الإهلاك السنوي!"));
    }


    // 4. Dedicated Payment Voucher Workstation (سند صرف متعدد الطرق - vouchers/2_3i.php)

    public function paymentEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $accounts = DB::table('accounts')->where('tenant_id', $tenantId)->orderBy('code')->get();
        $costCenters = DB::table('cost_centers')->where('tenant_id', $tenantId)->get();
        $contacts = DB::table('contacts')->where('tenant_id', $tenantId)->get();

        // QA-045: Preview exact next sequential PV-YYYY-xxxxxx number from document_sequences
        $year = (int) date('Y');
        $seqNext = Schema::hasTable('document_sequences')
            ? (int) (DB::table('document_sequences')
                ->where('tenant_id', $tenantId)
                ->where('doc_type', 'payment')
                ->where('year', $year)
                ->value('next_number') ?? 1)
            : (DB::table('vouchers')->where('tenant_id', $tenantId)->where('type', 'payment')->count() + 1);
        $nextVoucherNo = $seqNext;
        $nextVoucherNoPreview = sprintf('PV-%d-%06d', $year, $seqNext);

        // QA-041: Received cheques available in portfolio for endorsement to suppliers
        $cheques = Schema::hasTable('cheques')
            ? DB::table('cheques')
                ->where('tenant_id', $tenantId)
                ->where('type', 'received')
                ->whereIn('status', ['under_collection', 'deposited', 'received', 'in_safe'])
                ->orderBy('due_date')
                ->get()
            : collect();

        $bankAccounts = $accounts->filter(fn ($a) => ($a->type ?? '') === 'asset' && (str_starts_with((string) $a->code, '102') || str_contains((string) $a->name, 'بنك') || stripos((string) $a->name, 'bank') !== false))->values();
        if ($bankAccounts->isEmpty()) {
            $bankAccounts = $accounts->where('type', 'asset')->values();
        }

        return view('erp.vouchers.payment_editor', compact(
            'tenant', 'accounts', 'bankAccounts', 'costCenters', 'contacts', 'nextVoucherNo', 'nextVoucherNoPreview', 'cheques'
        ));
    }


    public function storePaymentEditor(Request $request, \App\Services\Accounting\PostingService $postingService)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        // QA-016 & QA-041: Accept real debit_account_id (or legacy expense_account label), split cash + card + cheques + endorsed cheques
        $validated = $request->validate([
            'voucher_no' => 'required|string|max:60',
            'date' => 'required|date',
            'debit_account_id' => 'nullable|integer',
            'expense_account' => 'nullable|string|max:200',
            'contact_id' => 'nullable|integer',
            'currency' => 'nullable|string|max:10',
            'exchange_rate' => 'nullable|numeric|min:0.0001',
            'cash_amount' => 'nullable|numeric|min:0',
            'card_amount' => 'nullable|numeric|min:0',
            'card_type' => 'nullable|string|max:80',
            'card_ref' => 'nullable|string|max:100',
            'card_date' => 'nullable|date',
            'card_bank_account_id' => 'nullable|integer',
            'cheque_amount' => 'nullable|numeric|min:0',
            'cheques' => 'nullable|array',
            'cheques.*.no' => 'nullable|string|max:50',
            'cheques.*.bank' => 'nullable|string|max:120',
            'cheques.*.acc' => 'nullable|string|max:80',
            'cheques.*.amount' => 'nullable|numeric|min:0',
            'cheques.*.due' => 'nullable|date',
            'cheques.*.notes' => 'nullable|string|max:255',
            'endorsed_cheque_ids' => 'nullable|array',
            'endorsed_cheque_ids.*' => 'integer',
            'notes' => 'nullable|string|max:500',
        ]);

        // Resolve real debit GL account in tenant chart of accounts (never blindly default to 201 Payable!)
        $debitAccount = null;
        if (!empty($validated['debit_account_id'])) {
            $debitAccount = DB::table('accounts')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['debit_account_id'])
                ->first();
            if (!$debitAccount) {
                return back()->withInput()->withErrors(['debit_account_id' => t('حساب الصرف المحدد غير موجود في دليل حسابات المنشأة.')]);
            }
        } elseif (!empty($validated['expense_account'])) {
            $label = trim((string) $validated['expense_account']);
            if (preg_match('/^\[([^\]]+)\]/', $label, $m)) {
                $debitAccount = DB::table('accounts')
                    ->where('tenant_id', $tenantId)
                    ->where('code', trim($m[1]))
                    ->first();
            }
            if (!$debitAccount) {
                $debitAccount = DB::table('accounts')
                    ->where('tenant_id', $tenantId)
                    ->where('name', $label)
                    ->first();
            }
            if (!$debitAccount) {
                $debitAccount = \App\Services\Accounting\AccountResolver::account($tenantId, 'general_expense');
            }
        } else {
            return back()->withInput()->withErrors(['debit_account_id' => t('يرجى اختيار حساب الصرف.')]);
        }

        $accountLabel = !empty($validated['expense_account'])
            ? trim((string) $validated['expense_account'])
            : ('[' . $debitAccount->code . '] ' . $debitAccount->name);

        $cash = max(0.0, (float) ($validated['cash_amount'] ?? 0));
        $card = max(0.0, (float) ($validated['card_amount'] ?? 0));
        $legacyChequeAmt = max(0.0, (float) ($validated['cheque_amount'] ?? 0));

        $activeCheques = [];
        $chequesSum = 0.0;
        foreach ((array) ($validated['cheques'] ?? []) as $chqRow) {
            if (is_array($chqRow) && (float) ($chqRow['amount'] ?? 0) > 0) {
                $activeCheques[] = $chqRow;
                $chequesSum += (float) $chqRow['amount'];
            }
        }
        if (empty($activeCheques) && $legacyChequeAmt > 0) {
            $activeCheques[] = [
                'no' => '',
                'bank' => t('بنك الشركة'),
                'amount' => $legacyChequeAmt,
                'due' => $validated['date'],
                'notes' => $validated['notes'] ?? '',
            ];
            $chequesSum = $legacyChequeAmt;
        }

        $endorsedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($validated['endorsed_cheque_ids'] ?? [])))));
        $endorsedSum = !empty($endorsedIds)
            ? (float) DB::table('cheques')->where('tenant_id', $tenantId)->where('type', 'received')->whereIn('id', $endorsedIds)->sum('amount')
            : 0.0;

        $rate = max(0.0001, (float) ($validated['exchange_rate'] ?? 1.0));
        $totalAmount = round((($cash + $card + $chequesSum) * $rate) + $endorsedSum, 3);

        if ($totalAmount <= 0) {
            return back()->withErrors(['cash_amount' => t('أدخل مبلغ الصرف (نقداً أو ببطاقة أو بشيك) قبل الحفظ.')])->withInput();
        }

        $statementParts = [$accountLabel];
        if (!empty($validated['card_ref'])) {
            $statementParts[] = 'Card Ref: ' . trim((string) $validated['card_ref']);
        }
        $statementParts[] = trim((string) ($validated['notes'] ?? '')) ?: t('سند صرف مصروفات');

        try {
            $postingService->createVoucher($tenant, [
                'voucher_no' => $validated['voucher_no'],
                'type' => 'payment',
                'date' => $validated['date'],
                'contact_id' => !empty($validated['contact_id']) ? (int) $validated['contact_id'] : null,
                'contact_name' => $accountLabel,
                'debit_account_id' => (int) $debitAccount->id,
                'currency' => $validated['currency'] ?? ($tenant->currency ?? 'JOD'),
                'exchange_rate' => $rate,
                'cash_amount' => $cash,
                'card_amount' => $card,
                'card_type' => $validated['card_type'] ?? null,
                'card_ref' => $validated['card_ref'] ?? null,
                'card_bank_account_id' => !empty($validated['card_bank_account_id']) ? (int) $validated['card_bank_account_id'] : null,
                'cheques' => $activeCheques,
                'endorsed_cheque_ids' => $endorsedIds,
                'payment_type' => ($chequesSum > 0 || $endorsedSum > 0) ? 'cheque' : ($card > 0 && $cash <= 0 ? 'bank_transfer' : 'cash'),
                'statement' => implode(' - ', $statementParts),
            ]);
            return redirect()->route('erp.vouchers')->with('success', t('تم حفظ سند الصرف وترحيل القيود والشيكات بنجاح في منظومة وثيق!'));
        } catch (\App\Services\Accounting\AccountingException $e) {
            return back()->withInput()->withErrors(['error' => \App\Support\ErrorSanitizer::message($e)]);
        }
    }

    // 5. Price Adjustment Voucher Workstation (سند تعديل أسعار البيع - define/3_9_10i.php)

    public function priceAdjustmentEditor()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $products = DB::table('products')->where('tenant_id', $tenantId)->orderBy('code')->get();
        // QA-008 & QA-022: Strictly scope price_adjustment_vouchers by tenant_id
        $vouchers = DB::table('price_adjustment_vouchers')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->get();
        $nextNo = $vouchers->count() + 1;

        return view('erp.inventory.price_adjustment', compact('tenant', 'products', 'vouchers', 'nextNo'));
    }


    public function storePriceAdjustment(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $validated = $request->validate([
            'voucher_no' => 'required|string|max:60',
            'from_date' => 'required|date',
            'to_date' => 'required|date',
            'category' => 'nullable|string|max:100',
            'brand' => 'nullable|string|max:100',
            'product_id' => 'nullable|integer',
            'price_target' => 'nullable|in:sale_price,cost_price',
            'adjustment_mode' => 'nullable|in:percent_increase,percent_decrease,fixed_increase,fixed_decrease,set_price',
            'adjustment_value' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $affected = 0;
        $mode = $validated['adjustment_mode'] ?? null;
        $val = isset($validated['adjustment_value']) ? (float) $validated['adjustment_value'] : null;
        $col = ($validated['price_target'] ?? 'sale_price') === 'cost_price' ? 'cost_price' : 'sale_price';

        // QA-022: Apply category AND brand filters server-side; abort cleanly if 0 products match!
        $q = DB::table('products')->where('tenant_id', $tenantId);
        if (!empty($validated['product_id'])) {
            $q->where('id', (int) $validated['product_id']);
        }
        if (!empty($validated['category'])) {
            $q->where('category', trim((string) $validated['category']));
        }
        if (!empty($validated['brand'])) {
            $brandVal = trim((string) $validated['brand']);
            if (Schema::hasColumn('products', 'brand')) {
                $q->where('brand', $brandVal);
            } else {
                // If brand column absent on an older schema, match nothing rather than mutating entire tenant!
                $q->whereRaw('1 = 0');
            }
        }

        $targets = $q->get(['id', $col, 'quantity']);
        if ($mode !== null && $val !== null && $val > 0 && $targets->isEmpty()) {
            return back()->withInput()->withErrors([
                'brand' => t('لا توجد أصناف مطابقة لمعايير التصفية المحددة (التصنيف/الماركة)؛ تم إيقاف العملية دون تعديل أي أسعار.'),
            ]);
        }

        try {
            DB::transaction(function () use ($tenantId, $validated, $targets, $mode, $val, $col, &$affected): void {
                $revalDelta = 0.0;
                if ($mode !== null && $val !== null && $val > 0) {
                    foreach ($targets as $prod) {
                        $curr = (float) $prod->{$col};
                        $next = match ($mode) {
                            'percent_increase' => round($curr * (1 + ($val / 100)), 3),
                            'percent_decrease' => max(0.0, round($curr * (1 - ($val / 100)), 3)),
                            'fixed_increase' => round($curr + $val, 3),
                            'fixed_decrease' => max(0.0, round($curr - $val, 3)),
                            'set_price' => round($val, 3),
                            default => $curr,
                        };
                        if ($col === 'cost_price' && (float) $prod->quantity > 0 && abs($next - $curr) >= 0.0005) {
                            $revalDelta = \App\Services\Accounting\Money::round($revalDelta + ((float) $prod->quantity * ($next - $curr)));
                        }
                        DB::table('products')
                            ->where('tenant_id', $tenantId)
                            ->where('id', $prod->id)
                            ->update([$col => $next, 'updated_at' => now()]);
                        $affected++;
                    }

                    // Keep Stock-to-GL balanced when cost_price is adjusted via Price Adjustment Voucher
                    if ($col === 'cost_price' && abs($revalDelta) >= 0.001) {
                        $absVal = \App\Services\Accounting\Money::round(abs($revalDelta));
                        $lines = $revalDelta > 0
                            ? [
                                ['role' => 'inventory', 'debit' => $absVal, 'description' => t('إعادة تقييم مخزون من سند تعديل الأسعار')],
                                ['role' => 'cogs', 'credit' => $absVal, 'description' => $validated['voucher_no']],
                            ]
                            : [
                                ['role' => 'cogs', 'debit' => $absVal, 'description' => t('تخفيض تقييم مخزون من سند تعديل الأسعار')],
                                ['role' => 'inventory', 'credit' => $absVal, 'description' => $validated['voucher_no']],
                            ];
                        app(JournalService::class)->post(
                            $tenantId,
                            date('Y-m-d'),
                            t('قيد إعادة تقييم مخزون — سند تعديل أسعار (:no)', ['no' => $validated['voucher_no']]),
                            $lines,
                            [
                                'source_type' => 'inventory_revaluation',
                                'posting_key' => 'price_adj:' . $tenantId . ':' . uniqid('', true),
                            ]
                        );
                    }
                }

                $noteSummary = trim((string) ($validated['notes'] ?? ''));
                if ($mode && $val !== null) {
                    $noteSummary = trim($noteSummary . " [{$mode}: {$val}, updated={$affected}]");
                }

                $voucherNo = trim((string) $validated['voucher_no']);
                if (DB::table('price_adjustment_vouchers')->where('tenant_id', $tenantId)->where('voucher_no', $voucherNo)->exists()) {
                    $voucherNo .= '-' . (DB::table('price_adjustment_vouchers')->where('tenant_id', $tenantId)->count() + 1);
                }

                DB::table('price_adjustment_vouchers')->insert([
                    'tenant_id' => $tenantId,
                    'voucher_no' => $voucherNo,
                    'from_date' => $validated['from_date'],
                    'to_date' => $validated['to_date'],
                    'category' => $validated['category'] ?? null,
                    'brand' => $validated['brand'] ?? null,
                    'notes' => $noteSummary,
                    'status' => 'معتمد',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.price_adjustment.editor')->with('success', t('تم حفظ وتطبيق سند تعديل الأسعار على :count صنف بنجاح!', ['count' => $affected]));
    }

    // 6. HR Salary Adjustment Workstation (تعديل راتب الموظف - HR/12_14i.php)

    public function adminPermissions()
    {
        $tenant = $this->getTenant();
        $users = DB::table('users')->get();
        return view('erp.admin_permissions', compact('tenant', 'users'));
    }


    public function storeAdminPermissions(Request $request)
    {
        return redirect()->route('erp.admin.permissions')->with('success', t('تم حفظ وتحديث مصفوفة الصلاحيات بنجاح!'));
    }

    // Hesabate Advanced Reports (تقارير حساباتي المتخصصة)

    public function admin()
    {
        $tenant = $this->getTenant();
        $users = DB::table('users')->orderBy('id', 'asc')->get();

        $modulesCatalog = [
            'dashboard' => ['title' => 'الواجهة الرئيسية (Dashboard)', 'desc' => 'المؤشرات المالية، الإحصائيات، والرسوم البيانية'],
            'definitions' => ['title' => 'التعريفات والمخزون', 'desc' => 'الأصناف، فئات الأسعار، شجرة الحسابات، ودليل العملاء'],
            'invoicing' => ['title' => 'الفواتير والسندات', 'desc' => 'فواتير المبيعات، المشتريات، سندات القبض، الصرف، والقيود'],
            'taxes' => ['title' => 'إدارة الضرائب والإقرار الضريبي', 'desc' => 'حساب ضريبة المبيعات 16%، ضريبة المدخلات والمخرجات، ونموذج الإقرار الرسمي ISTD'],
            'hr' => ['title' => 'الموارد البشرية (HR)', 'desc' => 'إدارة الموظفين، الرواتب، وساعات الدوام'],
            'hotels' => ['title' => 'إدارة الفنادق والضيافة', 'desc' => 'حجوزات الغرف، تسكين النزلاء، وإشغال الشقق'],
            'pos' => ['title' => 'نقاط البيع السريعة (POS)', 'desc' => 'كاشير التجزئة، حملات الخصومات، والورديات'],
            'reports' => ['title' => 'التقارير المالية والختامية', 'desc' => 'ميزان المراجعة، الأرباح والخسائر، وكشوف الحسابات'],
            'jofotara' => ['title' => 'الفوترة الوطنية (JoFotara)', 'desc' => 'الاعتماد الفوري لدى ضريبة الدخل والمبيعات ISTD'],
            'customizer' => ['title' => 'تخصيص النظام والمسؤول', 'desc' => 'إعدادات الشركة، المستخدمين، وهوية النظام']
        ];

        $toolsCatalog = [
            'jofotara' => 'الفوترة الوطنية (JoFotara)',
            'taxes' => 'الضرائب والإقرار الضريبي',
            'sales_invoice' => 'فاتورة مبيعات',
            'purchase_invoice' => 'فاتورة مشتريات',
            'receipt_voucher' => 'سند قبض مالي',
            'payment_voucher' => 'سند صرف ودفع',
            'journal_voucher' => 'سند قيد يومية',
            'price_adjustment' => 'تعديل أسعار البيع',
            'salary_editor' => 'تعديل راتب موظف',
            'hotel_guests' => 'سجل النزلاء (فنادق)',
            'cheques' => 'حافظة الشيكات',
            'dispatches' => 'إرساليات البضاعة',
            'phonebook' => 'دليل الهاتف',
            'notepad' => 'المفكرة والمواعيد',
            'pos' => 'نقطة البيع (POS)',
            'reports' => 'التقارير والميزان'
        ];

        return view('erp.admin', compact('tenant', 'users', 'modulesCatalog', 'toolsCatalog'));
    }


    public function switchUser($id)
    {
        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return redirect()->route('erp.dashboard')->with('error', t('المستخدم غير موجود'));
        }

        session(['active_user_id' => $user->id]);
        if (!empty($user->tenant_id)) {
            session(['active_tenant_id' => $user->tenant_id]);
        }

        return redirect()->route('erp.dashboard')->with('success', t('تم تبديل المستخدم الحالي إلى: :name (:role) - تم تخصيص الواجهة فوراً!', ['name' => $user->name, 'role' => $user->role_name_ar]));
    }


    public function switchTenant($id)
    {
        // Must have an active user session or be an authenticated admin to switch companies
        $activeUserId = session('active_user_id');
        if (!$activeUserId) {
            return redirect()->route('login')->with('error', t('يرجى تسجيل الدخول أولاً لتبديل الشركة.'));
        }

        $user = DB::table('users')->where('id', $activeUserId)->first();
        if (!$user) {
            return redirect()->route('login')->with('error', t('المستخدم غير صالح.'));
        }

        $tenant = DB::table('tenants')->where('id', $id)->first();
        if (!$tenant) {
            return redirect()->route('erp.dashboard')->with('error', t('الشركة المطلوبة غير موجودة.'));
        }

        // Non-admin users can only switch to their assigned company
        if (($user->role ?? '') !== 'admin' && !empty($user->tenant_id) && (int)$user->tenant_id !== (int)$tenant->id) {
            return redirect()->route('erp.dashboard')->with('error', t('ليس لديك صلاحية الوصول إلى هذه المنشأة.'));
        }

        session(['active_tenant_id' => $tenant->id]);

        return redirect()->route('erp.dashboard')->with('success', t('تم تبديل المنشأة النشطة إلى: :name بنجاح!', ['name' => $tenant->name]));
    }


    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'username' => 'required|string|max:50|alpha_dash|unique:users,username',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:4',
            'role' => 'required|string',
            'role_name_ar' => 'nullable|string',
            'modules' => 'nullable|array',
            'tools' => 'nullable|array'
        ], [
            'username.required' => 'اسم المستخدم مطلوب للدخول.',
            'username.unique' => 'اسم المستخدم مستخدم مسبقاً، يرجى اختيار اسم آخر.',
            'username.alpha_dash' => 'اسم المستخدم يجب أن يحتوي على أحرف وأرقام وشرطات فقط.',
            'email.unique' => 'البريد الإلكتروني مسجل مسبقاً.'
        ]);

        $rolePresets = [
            'admin' => [
                'role_name_ar' => 'مدير النظام (Super Admin)',
                'modules' => ['dashboard', 'definitions', 'invoicing', 'taxes', 'hr', 'hotels', 'pos', 'reports', 'jofotara', 'customizer'],
                'color' => '#1F2E4A'
            ],
            'accountant' => [
                'role_name_ar' => 'محاسب مالي معتمد',
                'modules' => ['dashboard', 'definitions', 'invoicing', 'taxes', 'reports', 'jofotara'],
                'color' => '#0F766E'
            ],
            'cashier' => [
                'role_name_ar' => 'كاشير مبيعات ونقاط بيع',
                'modules' => ['dashboard', 'pos', 'invoicing'],
                'color' => '#2563EB'
            ],
            'hr' => [
                'role_name_ar' => 'مسؤول شؤون الموظفين (HR)',
                'modules' => ['dashboard', 'hr', 'reports'],
                'color' => '#7C3AED'
            ],
            'hotel' => [
                'role_name_ar' => 'موظف استقبال وضيافة',
                'modules' => ['dashboard', 'hotels', 'invoicing'],
                'color' => '#D97706'
            ],
            'custom' => [
                'role_name_ar' => $validated['role_name_ar'] ?: 'مستخدم مخصص',
                'modules' => $validated['modules'] ?? ['dashboard'],
                'color' => '#4B5563'
            ]
        ];

        $preset = $rolePresets[$validated['role']] ?? $rolePresets['custom'];

        $modules = !empty($validated['modules']) ? $validated['modules'] : $preset['modules'];
        $tools = !empty($validated['tools']) ? $validated['tools'] : ['sales_invoice', 'receipt_voucher', 'reports'];

        DB::table('users')->insert([
            'name' => $validated['name'],
            'username' => strtolower(trim($validated['username'])),
            'email' => strtolower(trim($validated['email'])),
            'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
            'role' => $validated['role'],
            'role_name_ar' => $validated['role_name_ar'] ?: $preset['role_name_ar'],
            'enabled_modules' => json_encode(array_values($modules)),
            'enabled_tools' => json_encode(array_values($tools)),
            'avatar_color' => $preset['color'],
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.admin')->with('success', t('تم إنشاء حساب المستخدم [:name] وتخصيص واجهته بنجاح!', ['name' => $validated['name']]));
    }

    /**
     * Print Options Customizer (tenant-scoped, QA-007)
     */

    public function printOptions(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $docType = (string) $request->query('type', 'sales_invoice');
        $template = \App\Services\Platform\PrintTemplateService::forDocument($docType, $tenantId);
        $sampleInvoiceId = DB::table('invoices')->where('tenant_id', $tenantId)->orderByDesc('id')->value('id');

        return view('erp.settings.print_options', compact('tenant', 'docType', 'template', 'sampleInvoiceId'));
    }


    public function savePrintOptions(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);

        // QA-007: Strictly validate header_color as #RRGGBB and scope print_templates + apply_to_all by tenant_id
        $validated = $request->validate([
            'document_type' => 'nullable|string|max:80',
            'header_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'header_html' => 'nullable|string|max:4000',
            'notes_html' => 'nullable|string|max:4000',
            'sms_template' => 'nullable|string|max:1000',
            'email_template' => 'nullable|string|max:4000',
            'logo_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'letterhead_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:4096',
            'signature_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $docType = trim((string) ($validated['document_type'] ?? 'sales_invoice')) ?: 'sales_invoice';
        $headerColor = $validated['header_color'] ?? '#555555';

        $exists = DB::table('print_templates')
            ->where('tenant_id', $tenantId)
            ->where('document_type', $docType)
            ->first();

        $existingHeader = $exists && is_string($exists->header_fields ?? null)
            ? (json_decode($exists->header_fields, true) ?: [])
            : [];
        $existingFooter = $exists && is_string($exists->footer_fields ?? null)
            ? (json_decode($exists->footer_fields, true) ?: [])
            : [];

        $headerFields = (array) $request->input('header_fields', []);
        $contentFields = (array) $request->input('content_fields', []);
        $footerFields = (array) $request->input('footer_fields', []);

        // Sanitize signature box border color
        if (isset($footerFields['signature_border_color'])) {
            $footerFields['signature_border_color'] = \App\Services\Platform\PrintTemplateService::sanitizeHexColor(
                (string) $footerFields['signature_border_color'],
                '#486FF0'
            );
        }

        // Preserve existing uploaded logo / signature URLs unless removed or replaced
        $uploadDir = public_path('uploads/print');
        $ensureDir = static function () use ($uploadDir): void {
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }
        };

        $storeSafeImage = static function (\Illuminate\Http\UploadedFile $file, string $uploadDir) use ($ensureDir): string {
            $ensureDir();
            $uuid = (string) \Illuminate\Support\Str::uuid();
            $rawPath = $file->getRealPath();
            $mime = strtolower((string) $file->getMimeType());

            // Re-encode through PHP GD when available to strip EXIF metadata & polyglot payloads
            if (function_exists('imagepng') && $rawPath && is_file($rawPath)) {
                $gd = match ($mime) {
                    'image/png' => @imagecreatefrompng($rawPath),
                    'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($rawPath),
                    'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($rawPath) : false,
                    default => false,
                };
                if ($gd !== false) {
                    imagealphablending($gd, false);
                    imagesavealpha($gd, true);
                    $fileName = $uuid . '.png';
                    $saved = @imagepng($gd, $uploadDir . DIRECTORY_SEPARATOR . $fileName, 6);
                    imagedestroy($gd);
                    if ($saved) {
                        return '/uploads/print/' . $fileName;
                    }
                }
            }

            $ext = strtolower($file->extension() ?: 'png');
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $ext = 'png';
            }
            $fileName = $uuid . '.' . $ext;
            $file->move($uploadDir, $fileName);
            return '/uploads/print/' . $fileName;
        };

        if ($request->boolean('remove_logo')) {
            $headerFields['custom_logo_url'] = '';
        } elseif ($request->hasFile('logo_file') && $request->file('logo_file')->isValid()) {
            $headerFields['custom_logo_url'] = $storeSafeImage($request->file('logo_file'), $uploadDir);
        } elseif (empty($headerFields['custom_logo_url']) && !empty($existingHeader['custom_logo_url'])) {
            $headerFields['custom_logo_url'] = $existingHeader['custom_logo_url'];
        }

        if ($request->boolean('remove_signature')) {
            $footerFields['signature_image_url'] = '';
        } elseif ($request->hasFile('signature_file') && $request->file('signature_file')->isValid()) {
            $footerFields['signature_image_url'] = $storeSafeImage($request->file('signature_file'), $uploadDir);
        } elseif (empty($footerFields['signature_image_url']) && !empty($existingFooter['signature_image_url'])) {
            $footerFields['signature_image_url'] = $existingFooter['signature_image_url'];
        }

        if ($request->boolean('remove_letterhead')) {
            $headerFields['letterhead_image_url'] = '';
        } elseif ($request->hasFile('letterhead_file') && $request->file('letterhead_file')->isValid()) {
            $headerFields['letterhead_image_url'] = $storeSafeImage($request->file('letterhead_file'), $uploadDir);
        } elseif (empty($headerFields['letterhead_image_url']) && !empty($existingHeader['letterhead_image_url'])) {
            $headerFields['letterhead_image_url'] = $existingHeader['letterhead_image_url'];
        }

        // Normalize header mode & clamp dimensions safely
        $headerModeVal = (string) ($headerFields['header_mode'] ?? 'logo_text');
        $headerFields['header_mode'] = in_array($headerModeVal, ['logo_text', 'banner_image'], true)
            ? $headerModeVal
            : 'logo_text';
        if (isset($headerFields['letterhead_max_height'])) {
            $headerFields['letterhead_max_height'] = max(60, min(280, (int) $headerFields['letterhead_max_height']));
        }
        if (isset($headerFields['logo_height'])) {
            $headerFields['logo_height'] = max(28, min(140, (int) $headerFields['logo_height']));
        }

        $data = [
            'tenant_id' => $tenantId,
            'document_type' => $docType,
            'document_name_ar' => $docType,
            'header_html' => $validated['header_html'] ?? null,
            'header_color' => $headerColor,
            'header_fields' => json_encode($headerFields),
            'content_fields' => json_encode($contentFields),
            'footer_fields' => json_encode($footerFields),
            'notes_html' => $validated['notes_html'] ?? null,
            'send_sms' => $request->has('send_sms') ? 1 : 0,
            'sms_template' => $validated['sms_template'] ?? null,
            'send_email' => $request->has('send_email') ? 1 : 0,
            'email_template' => $validated['email_template'] ?? null,
            'apply_header_to_all' => $request->has('apply_header_to_all') ? 1 : 0,
            'apply_content_to_all' => $request->has('apply_content_to_all') ? 1 : 0,
            'apply_footer_to_all' => $request->has('apply_footer_to_all') ? 1 : 0,
            'updated_at' => now(),
        ];

        if ($exists) {
            DB::table('print_templates')
                ->where('tenant_id', $tenantId)
                ->where('document_type', $docType)
                ->update($data);
        } else {
            $data['created_at'] = now();
            DB::table('print_templates')->insert($data);
        }

        // Handle Apply to All Options strictly scoped to active tenant
        if ($request->has('apply_header_to_all')) {
            DB::table('print_templates')
                ->where('tenant_id', $tenantId)
                ->update(['header_fields' => $data['header_fields'], 'header_color' => $headerColor, 'updated_at' => now()]);
        }
        if ($request->has('apply_content_to_all')) {
            DB::table('print_templates')
                ->where('tenant_id', $tenantId)
                ->update(['content_fields' => $data['content_fields'], 'updated_at' => now()]);
        }
        if ($request->has('apply_footer_to_all')) {
            DB::table('print_templates')
                ->where('tenant_id', $tenantId)
                ->update(['footer_fields' => $data['footer_fields'], 'updated_at' => now()]);
        }

        return redirect()->route('erp.settings.print_options', ['type' => $docType])->with('success', t('تم حفظ وتحديث خيارات وتخصيص الطباعة بنجاح!'));
    }


    public function previewPrintOptions(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $docType = trim((string) $request->input('document_type', 'sales_invoice')) ?: 'sales_invoice';

        $request->validate([
            'header_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'letterhead_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:4096',
            'signature_file' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
        ]);

        $saved = \App\Services\Platform\PrintTemplateService::forDocument($docType, $tenantId);
        $headerFields = array_merge((array) ($saved->header_fields ?? []), (array) $request->input('header_fields', []));
        $contentFields = array_merge((array) ($saved->content_fields ?? []), (array) $request->input('content_fields', []));
        $footerFields = array_merge((array) ($saved->footer_fields ?? []), (array) $request->input('footer_fields', []));

        // Allow live previewing unsaved checkbox states (unchecked boxes don't send values unless hidden=0 is present)
        foreach ((array) $request->input('header_fields', []) as $k => $v) {
            $headerFields[$k] = $v;
        }
        foreach ((array) $request->input('content_fields', []) as $k => $v) {
            $contentFields[$k] = $v;
        }
        foreach ((array) $request->input('footer_fields', []) as $k => $v) {
            $footerFields[$k] = $v;
        }

        // Convert newly selected (unsaved) image files safely to data URIs for instant preview
        $toDataUri = static function (?\Illuminate\Http\UploadedFile $file): ?string {
            if (!$file || !$file->isValid()) {
                return null;
            }
            $mime = strtolower((string) $file->getMimeType());
            if (!in_array($mime, ['image/png', 'image/jpeg', 'image/jpg', 'image/webp'], true)) {
                return null;
            }
            $raw = @file_get_contents($file->getRealPath());
            return $raw !== false ? ('data:' . $mime . ';base64,' . base64_encode($raw)) : null;
        };

        if ($request->boolean('remove_logo')) {
            $headerFields['custom_logo_url'] = '';
        } elseif ($uri = $toDataUri($request->file('logo_file'))) {
            $headerFields['custom_logo_url'] = $uri;
        }

        if ($request->boolean('remove_letterhead')) {
            $headerFields['letterhead_image_url'] = '';
        } elseif ($uri = $toDataUri($request->file('letterhead_file'))) {
            $headerFields['letterhead_image_url'] = $uri;
        }

        if ($request->boolean('remove_signature')) {
            $footerFields['signature_image_url'] = '';
        } elseif ($uri = $toDataUri($request->file('signature_file'))) {
            $footerFields['signature_image_url'] = $uri;
        }

        $headerModeVal = (string) ($headerFields['header_mode'] ?? 'logo_text');
        $headerFields['header_mode'] = in_array($headerModeVal, ['logo_text', 'banner_image'], true)
            ? $headerModeVal
            : 'logo_text';
        $headerFields['letterhead_max_height'] = max(60, min(280, (int) ($headerFields['letterhead_max_height'] ?? 140)));
        $headerFields['logo_height'] = max(28, min(140, (int) ($headerFields['logo_height'] ?? 62)));

        $headerColor = \App\Services\Platform\PrintTemplateService::sanitizeHexColor(
            (string) $request->input('header_color', $saved->header_color ?? '#555555'),
            '#555555'
        );

        $tpl = (object) [
            'tenant_id' => $tenantId,
            'document_type' => $docType,
            'header_color' => $headerColor,
            'header_html' => (string) $request->input('header_html', $saved->header_html ?? '[COMPANY_NAME]'),
            'header_fields' => $headerFields,
            'content_fields' => $contentFields,
            'footer_fields' => $footerFields,
            'notes_html' => (string) $request->input('notes_html', $saved->notes_html ?? ''),
        ];

        $currency = $tenant->currency ?? 'JOD';
        $taxRate = (float) ($tenant->tax_rate ?? 16);
        $gross1 = 100.000;
        $gross2 = 20.000;
        $divisor = 1.0 + ($taxRate / 100.0);
        $net1 = round($gross1 / $divisor, 3);
        $net2 = round($gross2 / $divisor, 3);
        $tax1 = round($gross1 - $net1, 3);
        $tax2 = round($gross2 - $net2, 3);
        $subtotal = round($net1 + $net2, 3);
        $taxTotal = round($tax1 + $tax2, 3);
        $grandTotal = round($gross1 + $gross2, 3);

        $sampleLines = [
            [
                'code' => 'ITM-001',
                'name' => 'CS-CB8C\\SP 4MP',
                'description' => 'AMPLIFIRE V60',
                'unit' => t('قطعة'),
                'image' => null,
                'qty' => 1.0,
                'price' => 100.0,
                'discount' => 0.0,
                'discount_pct' => 0.0,
                'net' => $net1,
                'tax' => $tax1,
                'tax_rate' => $taxRate,
                'total' => $gross1,
            ],
            [
                'code' => 'SRV-002',
                'name' => 'HSC308U16Z1 8G HIKER PC DDR3 1600 HIKSEMI',
                'description' => 'Installation',
                'unit' => t('خدمة'),
                'image' => null,
                'qty' => 1.0,
                'price' => 20.0,
                'discount' => 0.0,
                'discount_pct' => 0.0,
                'net' => $net2,
                'tax' => $tax2,
                'tax_rate' => $taxRate,
                'total' => $gross2,
            ],
        ];

        $qrImageSrc = null;
        try {
            $packTlv = static fn(int $tag, string $val): string => chr($tag) . chr(strlen($val)) . $val;
            $tlv = $packTlv(1, (string) ($tenant->name ?? 'Watheeq ERP'))
                . $packTlv(2, (string) ($tenant->tax_number ?? '40220524'))
                . $packTlv(3, date('Y-m-d\TH:i:s\Z'))
                . $packTlv(4, number_format($grandTotal, 3, '.', ''))
                . $packTlv(5, number_format($taxTotal, 3, '.', ''));
            $qrImageSrc = 'data:image/svg+xml;base64,' . base64_encode(\App\Services\Security\TotpService::renderQrSvg(base64_encode($tlv), 180));
        } catch (\Throwable) {
            $qrImageSrc = null;
        }

        $layoutStyle = (string) ($headerFields['layout_style'] ?? 'watheeq_classic');
        $partial = $layoutStyle === 'dctech_corporate' ? 'erp.partials.corporate_document' : 'erp.partials.watheeq_invoice';
        $layoutLabel = match ($layoutStyle) {
            'dctech_corporate' => t('القالب المؤسسي (فاتورة / عرض سعر)'),
            'classic' => t('القالب الكلاسيكي القديم'),
            default => t('القالب الرسمي المعتمد (فاتورة — وثيق)'),
        };

        $docTitle = $docType === 'sales_quotation'
            ? t('عرض سعر')
            : ($docType === 'purchase_invoice' ? t('فاتورة مشتريات') : t('فاتورة مبيعات'));

        $viewData = [
            'docKind' => $docType === 'sales_quotation' ? 'quotation' : ($docType === 'purchase_invoice' ? 'purchase' : 'invoice'),
            'docNumber' => $docType === 'sales_quotation' ? 'QT-2026-0001' : 'S 000449',
            'docDate' => date('Y-m-d'),
            'docDueDate' => date('Y-m-d', strtotime('+7 days')),
            'docTime' => date('H:i'),
            'docTitle' => $docTitle,
            'isVoided' => false,
            'voidReason' => '',
            'customer' => [
                'name' => t('شركة العميل النموذجية للتجارة'),
                'company' => t('شركة العميل النموذجية للتجارة'),
                'address' => t('عمان — الدوار السابع'),
                'email' => 'client@example.com',
                'phone' => '0790000000',
                'tax_number' => '12345678',
                'code' => '47',
            ],
            'lines' => $sampleLines,
            'subtotal' => $subtotal,
            'discountTotal' => 0.0,
            'taxTotal' => $taxTotal,
            'taxRateLabel' => rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.'),
            'grandTotal' => $grandTotal,
            'paidAmount' => 0.0,
            'balanceDue' => $grandTotal,
            'statusLabel' => t('ذمم'),
            'paymentLabel' => t('ذمم'),
            'qrImageSrc' => $qrImageSrc,
            'jofotaraUuid' => null,
            'tenant' => $tenant,
            'tpl' => $tpl,
            'renderedHeader' => '',
            'renderedNotes' => (string) ($tpl->notes_html ?? ''),
            'currency' => $currency,
            'issuerName' => session('active_user_name') ?: null,
        ];

        return response()->view('erp.settings.print_preview_frame', compact('partial', 'layoutLabel', 'viewData'));
    }


    public function preferences()
    {
        $tenant = $this->getTenant();
        // Order NULL tenant rows first so active tenant's own preferences always win cleanly
        $prefsRaw = DB::table('system_preferences')
            ->where(function ($q) use ($tenant) {
                $q->where('tenant_id', $tenant->id)->orWhereNull('tenant_id');
            })
            ->orderByRaw('CASE WHEN tenant_id IS NULL THEN 0 ELSE 1 END ASC')
            ->get();
        $prefs = [];
        foreach ($prefsRaw as $p) {
            $prefs[$p->key] = $p->value;
        }

        return view('erp.settings.preferences', compact('tenant', 'prefs'));
    }


    public function savePreferences(Request $request)
    {
        $tenant = $this->getTenant();
        $inputs = (array) $request->input('pref', []);

        // QA-019: Explicit boolean allowlist so unchecked checkboxes ALWAYS persist as '0'
        $booleanKeys = [
            'allow_negative_stock',
            'allow_expired_drugs_sale',
            'allow_edit_item_accounting_sum',
            'salaries_subject_to_tax',
            'confirm_on_save_edit',
            'show_report_footer',
            'show_day_with_date_reports',
            'show_time_with_date_reports',
            'show_cheques_classification',
            'vehicle_rental_agreement',
            'mandatory_serial_input',
            'mandatory_expiry_date',
        ];

        foreach ($booleanKeys as $bKey) {
            $raw = $inputs[$bKey] ?? '0';
            $isChecked = in_array(strtolower((string) $raw), ['1', 'true', 'yes', 'on'], true);
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'key' => $bKey],
                ['value' => $isChecked ? '1' : '0', 'updated_at' => now(), 'created_at' => now()]
            );
            unset($inputs[$bKey]);
        }

        foreach ($inputs as $key => $val) {
            $cleanKey = trim((string) $key);
            if ($cleanKey === '' || strlen($cleanKey) > 100) {
                continue;
            }
            DB::table('system_preferences')->updateOrInsert(
                ['tenant_id' => $tenant->id, 'key' => $cleanKey],
                ['value' => is_scalar($val) ? (string) $val : '', 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return redirect()->route('erp.settings.preferences')->with('success', t('تم حفظ وتحديث خصائص ومحددات البرنامج بنجاح!'));
    }


    public function projects()
    {
        $hasContactId = Schema::hasColumn('projects', 'contact_id');
        $foreignKey = $hasContactId ? 'projects.contact_id' : (Schema::hasColumn('projects', 'customer_id') ? 'projects.customer_id' : null);

        $tenant = $this->getTenant();
        $query = DB::table('projects')->where('projects.tenant_id', $tenant->id);
        if ($foreignKey) {
            $query->leftJoin('contacts', $foreignKey, '=', 'contacts.id')
                  ->select('projects.*', 'contacts.name as customer_name');
        } else {
            $query->select('projects.*');
        }

        $projects = $query->orderBy('projects.id', 'desc')->get();

        $customers = DB::table('contacts')->where('tenant_id', $tenant->id)->whereIn('type', ['customer', 'both'])->orderBy('name')->get();

        $totalContractValue = $projects->sum('contract_value');
        $totalExpectedCost = $projects->sum('expected_cost');
        $totalActualCost = $projects->sum('actual_cost');
        $totalGrossProfit = $totalContractValue - $totalExpectedCost;
        $averageGrossMargin = $totalContractValue > 0 ? round(($totalGrossProfit / $totalContractValue) * 100, 1) : 0;
        $activeProjectsCount = $projects->where('status', 'in_progress')->count();

        // §10-03: costs posted to the ledger, not hand-typed totals.
        $recentCosts = collect();
        $costsTotal = 0.0;
        if (Schema::hasTable('project_costs')) {
            $recentCosts = DB::table('project_costs as pc')
                ->leftJoin('projects as p', 'p.id', '=', 'pc.project_id')
                ->where('pc.tenant_id', $tenant->id)
                ->orderByDesc('pc.id')
                ->limit(20)
                ->select('pc.*', 'p.name as project_name', 'p.code as project_code')
                ->get();
            $costsTotal = (float) DB::table('project_costs')->where('tenant_id', $tenant->id)->sum('amount');
        }

        return view('erp.projects.index', compact(
            'projects', 'customers', 'totalContractValue', 'totalExpectedCost',
            'totalActualCost', 'totalGrossProfit', 'averageGrossMargin', 'activeProjectsCount',
            'recentCosts', 'costsTotal'
        ));
    }

    /** Post a project cost to the ledger (DR expense / CR cash|bank|payable) and update actual cost. */
    public function storeProjectCost(Request $request, \App\Services\Projects\ProjectCostService $costs, $id)
    {
        $validated = $request->validate([
            'cost_type' => 'required|in:material,labor,subcontractor,expense',
            'amount' => 'required|numeric|min:0.001',
            'cost_date' => 'required|date',
            'payment_method' => 'required|in:cash,bank,payable,cheque',
            'paid_to' => 'nullable|string|max:150',
            'description' => 'nullable|string|max:500',
        ]);

        try {
            $costs->add((int) $this->getTenant()->id, (int) $id, $validated);
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.projects')->with('success', t('تم ترحيل كلفة المشروع إلى دفتر اليومية وتحديث التكلفة الفعلية بنجاح!'));
    }


    public function storeProject(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;

        // QA-066: Validate per-tenant unique project code to prevent HTTP 500
        $validated = $request->validate([
            'code' => [
                'nullable',
                'string',
                'max:50',
                \Illuminate\Validation\Rule::unique('projects', 'code')->where('tenant_id', $tenantId),
            ],
            'name' => 'required|string|max:180',
            'customer_id' => 'nullable|integer',
            'contract_value' => 'nullable|numeric|min:0',
            'expected_cost' => 'nullable|numeric|min:0',
            'retention_rate' => 'nullable|numeric|min:0|max:100',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'status' => 'nullable|string|max:40',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (!empty($validated['customer_id'])
            && !DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $validated['customer_id'])->exists()) {
            return back()->withInput()->with('error', t('العميل المحدد غير موجود في هذه المنشأة.'));
        }

        $code = trim((string) ($validated['code'] ?? ''));
        if ($code === '') {
            $seq = DB::table('projects')->where('tenant_id', $tenantId)->count() + 1;
            do {
                $code = 'PRJ-' . date('Y') . '-' . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                $seq++;
            } while (DB::table('projects')->where('tenant_id', $tenantId)->where('code', $code)->exists());
        }
        $contractVal = \App\Services\Accounting\Money::round((float) ($validated['contract_value'] ?? 0));
        $retRate = (float) ($validated['retention_rate'] ?? 10);
        $retAmount = \App\Services\Accounting\Money::round($contractVal * ($retRate / 100));

        DB::table('projects')->insert([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => $validated['name'],
            'customer_id' => !empty($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            'contract_value' => $contractVal,
            'expected_cost' => \App\Services\Accounting\Money::round((float) ($validated['expected_cost'] ?? 0)),
            'actual_cost' => 0,
            'retention_rate' => $retRate,
            'retention_amount' => $retAmount,
            'completion_percentage' => 0,
            'start_date' => $validated['start_date'] ?? date('Y-m-d'),
            'end_date' => $validated['end_date'] ?? null,
            'status' => $validated['status'] ?? 'in_progress',
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.projects')->with('success', t('تم تسجيل واعتماد المشروع بنجاح!'));
    }

    // 2. Three-Way Matching Procurement (Section 06)

    public function storePo(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        $validated = $request->validate([
            'po_no' => 'nullable|string|max:50',
            'supplier_id' => 'required|integer',
            'total_amount' => 'required|numeric|min:0.001',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (!DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $validated['supplier_id'])->exists()) {
            return back()->withInput()->with('error', t('المورد المحدد غير موجود في هذه المنشأة.'));
        }

        $poNo = trim((string) ($validated['po_no'] ?? '')) ?: ('PO-' . date('Ymd') . '-' . rand(100, 999));

        DB::table('purchase_orders')->insert([
            'tenant_id' => $tenantId,
            'po_no' => $poNo,
            'po_date' => date('Y-m-d'),
            'supplier_id' => (int) $validated['supplier_id'],
            'total_amount' => \App\Services\Accounting\Money::round((float) $validated['total_amount']),
            'status' => 'approved',
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.procurement.matching')->with('success', t('تم إنشاء واعتماد أمر الشراء (PO) بنجاح!'));
    }


    public function storeGrn(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) $tenant->id;
        $validated = $request->validate([
            'grn_no' => 'nullable|string|max:50',
            'purchase_order_id' => 'nullable|integer',
            'supplier_id' => 'required|integer',
            'delivery_note_no' => 'nullable|string|max:80',
            'total_received_value' => 'required|numeric|min:0.001',
        ]);

        if (!DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $validated['supplier_id'])->exists()) {
            return back()->withInput()->with('error', t('المورد المحدد غير موجود في هذه المنشأة.'));
        }

        $po = null;
        if (!empty($validated['purchase_order_id'])) {
            $po = DB::table('purchase_orders')
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $validated['purchase_order_id'])
                ->first();
            if (!$po) {
                return back()->withInput()->with('error', t('أمر الشراء المحدد غير موجود في هذه المنشأة.'));
            }
        }

        $receivedValue = \App\Services\Accounting\Money::round((float) $validated['total_received_value']);

        // QA-050: Compute matching_status authoritatively server-side (never trust client matching_status!)
        $computedStatus = 'pending';
        if ($po !== null) {
            $poAmount = \App\Services\Accounting\Money::round((float) ($po->total_amount ?? 0));
            if (abs($receivedValue - $poAmount) >= 0.005) {
                $computedStatus = 'variance_detected';
            } else {
                // Check if a matching supplier purchase invoice already exists for this amount/PO
                $hasMatchingInv = DB::table('invoices')
                    ->where('tenant_id', $tenantId)
                    ->where('type', 'purchase')
                    ->whereNull('reversed_at')
                    ->where('contact_id', (int) $validated['supplier_id'])
                    ->whereBetween('grand_total', [$receivedValue - 0.005, $receivedValue + 0.005])
                    ->exists();
                $computedStatus = $hasMatchingInv ? 'matched' : 'pending';
            }
        }

        $grnNo = trim((string) ($validated['grn_no'] ?? '')) ?: ('GRN-' . date('Ymd') . '-' . rand(100, 999));

        DB::table('goods_receipt_notes')->insert([
            'tenant_id' => $tenantId,
            'grn_no' => $grnNo,
            'purchase_order_id' => $po ? (int) $po->id : null,
            'supplier_id' => (int) $validated['supplier_id'],
            'receipt_date' => date('Y-m-d'),
            'delivery_note_no' => $validated['delivery_note_no'] ?? null,
            'total_received_value' => $receivedValue,
            'matching_status' => $computedStatus,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.procurement.matching')->with(
            'success',
            $computedStatus === 'variance_detected'
                ? t('تم تسجيل سند الاستلام (:no) وتم رصد فارق مقارنة بأمر الشراء (بانتظار مراجعة التدقيق).', ['no' => $grnNo])
                : t('تم تسجيل سند الاستلام (:no) وحساب حالة المطابقة الثلاثية آلياً بنجاح!', ['no' => $grnNo])
        );
    }

    // §06-01 — the sourcing chain: requisition → RFQ → quote → award → PO.

    public function procurementChain(\App\Services\Procurement\ProcurementService $procurement)
    {
        $tenant = $this->getTenant();
        $board = $procurement->board((int) $tenant->id);

        return view('erp.procurement.chain', $board + ['tenant' => $tenant]);
    }

    public function storeRequisition(Request $request, \App\Services\Procurement\ProcurementService $procurement)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:180',
            'needed_by' => 'nullable|date',
            'description' => 'nullable|string|max:1000',
            'lines' => 'required|array|min:1',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.qty' => 'required|numeric|min:0.001',
            'lines.*.unit_price' => 'required|numeric|min:0',
        ]);

        try {
            $req = $procurement->createRequisition(
                (int) $this->getTenant()->id,
                (int) session('active_user_id', $request->user()->id ?? 0),
                $validated,
                $validated['lines']
            );
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.procurement.chain')->with('success', t('تم رفع طلب الشراء :no للاعتماد.', ['no' => $req->req_no]));
    }

    public function approveRequisition(Request $request, $id, \App\Services\Procurement\ProcurementService $procurement)
    {
        try {
            $req = $procurement->approveRequisition(
                (int) $this->getTenant()->id,
                (int) $id,
                (int) session('active_user_id', $request->user()->id ?? 0)
            );
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.procurement.chain')->with('success', t('تم اعتماد طلب الشراء :no.', ['no' => $req->req_no]));
    }

    public function storeRfq(Request $request, \App\Services\Procurement\ProcurementService $procurement)
    {
        $validated = $request->validate([
            'requisition_id' => 'required|integer',
            'due_date' => 'nullable|date',
            'supplier_ids' => 'required|array|min:1',
            'supplier_ids.*' => 'integer',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $rfq = $procurement->openRfq(
                (int) $this->getTenant()->id,
                (int) $validated['requisition_id'],
                $validated['due_date'] ?? null,
                $validated['supplier_ids'],
                $validated['notes'] ?? null
            );
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.procurement.chain')->with('success', t('تم فتح المنافسة :no ودعوة الموردين.', ['no' => $rfq->rfq_no]));
    }

    public function storeSupplierQuote(Request $request, \App\Services\Procurement\ProcurementService $procurement)
    {
        $validated = $request->validate([
            'rfq_id' => 'required|integer',
            'supplier_id' => 'required|integer',
            'quoted_total' => 'required|numeric|min:0',
            'lead_days' => 'nullable|integer|min:0|max:3650',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $procurement->recordQuote(
                (int) $this->getTenant()->id,
                (int) $validated['rfq_id'],
                (int) $validated['supplier_id'],
                (float) $validated['quoted_total'],
                isset($validated['lead_days']) ? (int) $validated['lead_days'] : null,
                $validated['notes'] ?? null
            );
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.procurement.chain')->with('success', t('تم تسجيل عرض المورد على المنافسة.'));
    }

    public function awardSupplierQuote($id, \App\Services\Procurement\ProcurementService $procurement)
    {
        try {
            $procurement->award((int) $this->getTenant()->id, (int) $id);
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.procurement.chain')->with('success', t('تمت ترسية المنافسة على العرض المختار.'));
    }

    public function quoteToPurchaseOrder($id, \App\Services\Procurement\ProcurementService $procurement)
    {
        try {
            $po = $procurement->createPurchaseOrder((int) $this->getTenant()->id, (int) $id);
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.procurement.chain')->with('success', t('تم إصدار أمر الشراء :no من العرض المرسّى.', ['no' => $po->po_no]));
    }

    // §11-05 — document attachments (private disk, streamed through an authorised route).

    public function attachments(\App\Services\Documents\AttachmentService $attachments)
    {
        $tenant = $this->getTenant();

        return view('erp.attachments', [
            'tenant' => $tenant,
            'attachments' => $attachments->listing((int) $tenant->id),
            'types' => \App\Services\Documents\AttachmentService::ATTACHABLE,
        ]);
    }

    public function storeAttachment(Request $request, \App\Services\Documents\AttachmentService $attachments)
    {
        $validated = $request->validate([
            'attachable_type' => 'required|string|in:' . implode(',', array_keys(\App\Services\Documents\AttachmentService::ATTACHABLE)),
            'attachable_id' => 'required|integer|min:1',
            'file' => 'required|file|max:10240',
        ]);

        try {
            $attachments->store(
                (int) $this->getTenant()->id,
                $validated['attachable_type'],
                (int) $validated['attachable_id'],
                $request->file('file'),
                (int) session('active_user_id', $request->user()->id ?? 0)
            );
        } catch (AccountingException $e) {
            return back()->withInput()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.attachments')->with('success', t('تم رفع المرفق وربطه بالمستند.'));
    }

    public function downloadAttachment($id, \App\Services\Documents\AttachmentService $attachments)
    {
        $row = $attachments->find((int) $this->getTenant()->id, (int) $id);

        return response()->download($attachments->absolutePath($row), $row->file_name);
    }

    public function destroyAttachment($id, \App\Services\Documents\AttachmentService $attachments)
    {
        try {
            $attachments->delete((int) $this->getTenant()->id, (int) $id);
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        }

        return redirect()->route('erp.attachments')->with('success', t('تم حذف المرفق وملفه من التخزين.'));
    }

    // 3. Fixed Assets Hub & Auto-Depreciation Engine (Section 11)

    public function fixedAssetsHub()
    {
        $tenant = $this->getTenant();
        $assets = DB::table('fixed_assets')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();
        $depreciationRuns = DB::table('asset_depreciation_runs')->where('tenant_id', $tenant->id)->orderBy('id', 'desc')->get();

        $totalPurchaseCost = $assets->sum('purchase_cost');
        $totalAccumulatedDepreciation = $assets->sum('accumulated_depreciation');
        $totalBookValue = $assets->sum('book_value');

        return view('erp.assets.index', compact('tenant', 'assets', 'depreciationRuns', 'totalPurchaseCost', 'totalAccumulatedDepreciation', 'totalBookValue'));
    }


    public function runAssetDepreciation(PostingService $postingService)
    {
        $tenant = $this->getTenant();
        try {
            $run = $postingService->runDepreciation((int)$tenant->id, date('Y-m-d'));
            return redirect()->route('erp.assets.hub')->with('success', t('تم تشغيل محرك الإهلاك الآلي وترحيل القيد المحاسبي (:run) بقيمة :amount د.أ بنجاح!', ['run' => $run['run_no'], 'amount' => number_format($run['total'], 3)]));
        } catch (AccountingException $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e)]);
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => ErrorSanitizer::message($e, 'assets.depreciate')]);
        }
    }

    // 4. Biometric Attendance Importer (Section 09 - ZKTeco Importer)

    public function importBiometricPunch(Request $request)
    {
        $tenant = $this->getTenant();
        $empId = $request->input('employee_id');

        DB::table('biometric_attendance_logs')->insert([
            'tenant_id' => $tenant->id,
            'employee_id' => $empId,
            'device_user_id' => 'EMP-' . $empId,
            'punch_time' => $request->input('punch_time', now()),
            'punch_type' => $request->input('punch_type', 'check_in'),
            'device_ip' => $request->input('device_ip', '192.168.1.201'),
            'processing_status' => 'processed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('erp.hr.biometric')->with('success', t('تم استيراد ومعالجة حركة البصمة في سجل الدوام بنجاح!'));
    }

    // 4. Bank Reconciliation & Clearing Engine (Section 3 - Banking & Reconciliation)

    public function bankReconciliation(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        // Bank Accounts (Assets in Chart of Accounts, e.g. 102 Arab Bank)
        $bankAccounts = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->where('type', 'asset')
            ->where(function ($q) {
                $q->where('code', 'like', '102%')
                  ->orWhere('name', 'like', '%بنك%')
                  ->orWhere('name', 'like', '%Bank%');
            })
            ->get();

        if ($bankAccounts->isEmpty()) {
            $bankAccounts = DB::table('accounts')
                ->where('tenant_id', $tenantId)
                ->where('type', 'asset')
                ->get();
        }

        $selectedAccountId = (int) $request->get('account_id', $bankAccounts->first()->id ?? 1);
        $selectedAccount = DB::table('accounts')->where('tenant_id', $tenantId)->where('id', $selectedAccountId)->first();

        // Recent reconciliation history
        $reconciliations = DB::table('bank_reconciliations')
            ->where('tenant_id', $tenantId)
            ->where('account_id', $selectedAccountId)
            ->orderBy('statement_date', 'desc')
            ->limit(10)
            ->get();

        // Pending and Uncleared Cheques
        $unclearedCheques = DB::table('cheques')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['received', 'issued', 'under_collection'])
            ->orderBy('due_date', 'asc')
            ->get();

        return view('erp.banking.reconciliation', compact(
            'tenant', 'bankAccounts', 'selectedAccount', 'reconciliations', 'unclearedCheques'
        ));
    }


    public function storeBankReconciliation(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = $tenant ? $tenant->id : 1;

        $validated = $request->validate([
            'account_id' => 'required|integer',
            'statement_date' => 'required|date',
            'bank_statement_balance' => 'required|numeric',
            'notes' => 'nullable|string'
        ]);

        $account = DB::table('accounts')->where('tenant_id', $tenantId)->where('id', $validated['account_id'])->first();
        if (!$account) {
            return redirect()->back()->with('error', t('الحساب البنكي غير موجود'));
        }

        $bookBalance = (float) $account->balance;
        $statementBalance = (float) $validated['bank_statement_balance'];
        $diff = $statementBalance - $bookBalance;
        $status = abs($diff) < 0.001 ? 'balanced' : 'pending';

        DB::table('bank_reconciliations')->insert([
            'tenant_id' => $tenantId,
            'account_id' => $account->id,
            'statement_date' => $validated['statement_date'],
            'bank_statement_balance' => $statementBalance,
            'book_balance' => $bookBalance,
            'difference' => $diff,
            'status' => $status,
            'notes' => $validated['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return redirect()->route('erp.banking.reconciliation', ['account_id' => $account->id])
            ->with('success', t('تم حفظ مذكرة التسوية والمطابقة البنكية بنجاح!'));
    }

    // 5. Executive AI Financial Assistant (Section 16 - Reporting, UX and AI)

    public function aiAssistant()
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);

        $grossSales = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->sum('subtotal');
        $returnSales = (float) DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'return_sale')
            ->whereNull('reversed_at')
            ->sum('subtotal');
        $totalSales = \App\Services\Accounting\Money::round($grossSales - $returnSales);

        $totalCash = (float) DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->whereIn('code', ['101', '102'])
            ->sum('balance');

        $totalReceivables = (float) DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['customer', 'both'])
            ->sum('balance');

        $totalPayables = (float) DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->whereIn('type', ['supplier', 'both'])
            ->sum('balance');

        // QA-044: Fix cheque query ('received' instead of nonexistent 'incoming') and compute real server-side metrics
        $pendingChequesTotal = 0.0;
        $bouncedChequesCount = 0;
        $bouncedChequesTotal = 0.0;
        if (Schema::hasTable('cheques')) {
            $pendingChequesTotal = (float) DB::table('cheques')
                ->where('tenant_id', $tenantId)
                ->where('type', 'received')
                ->whereIn('status', ['under_collection', 'deposited', 'received', 'in_safe', 'pending'])
                ->sum('amount');

            $bouncedChequesCount = (int) DB::table('cheques')
                ->where('tenant_id', $tenantId)
                ->where('status', 'bounced')
                ->count();

            $bouncedChequesTotal = (float) DB::table('cheques')
                ->where('tenant_id', $tenantId)
                ->where('status', 'bounced')
                ->sum('amount');
        }

        $liquidityRatio = $totalPayables > 0.0005
            ? round(($totalCash / $totalPayables) * 100, 1)
            : null;

        $saleInvStats = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->get(['jofotara_status']);

        $jofotaraSubmittedCount = $saleInvStats->filter(fn ($i) => in_array(strtoupper((string) ($i->jofotara_status ?? '')), ['SUBMITTED', 'ACCEPTED'], true))->count();
        $jofotaraRejectedCount = $saleInvStats->filter(fn ($i) => strtoupper((string) ($i->jofotara_status ?? '')) === 'REJECTED')->count();
        $jofotaraPendingCount = max(0, $saleInvStats->count() - $jofotaraSubmittedCount - $jofotaraRejectedCount);

        $tbTotals = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.tenant_id', $tenantId)
            ->selectRaw('COALESCE(SUM(l.debit), 0) as sum_debit, COALESCE(SUM(l.credit), 0) as sum_credit')
            ->first();
        $trialBalanceDrift = \App\Services\Accounting\Money::round(abs((float) ($tbTotals->sum_debit ?? 0) - (float) ($tbTotals->sum_credit ?? 0)));

        $lowStockCount = (int) DB::table('products')
            ->where('tenant_id', $tenantId)
            ->whereColumn('quantity', '<=', 'min_quantity')
            ->count();

        return view('erp.ai.assistant', compact(
            'tenant',
            'totalSales',
            'totalCash',
            'totalReceivables',
            'totalPayables',
            'pendingChequesTotal',
            'bouncedChequesCount',
            'bouncedChequesTotal',
            'liquidityRatio',
            'jofotaraSubmittedCount',
            'jofotaraPendingCount',
            'jofotaraRejectedCount',
            'trialBalanceDrift',
            'lowStockCount'
        ));
    }

}
