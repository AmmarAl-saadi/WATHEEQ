<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesTenant;
use App\Services\Accounting\FinancialStatementService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * High-impact accountant workflows benchmarked against Hesabate ERP:
 *  - 1-click View Accounting Entry (GL debit/credit preview per invoice/voucher)
 *  - Real |<< << Query >> >>| record navigation + Clone on Invoice & Voucher editors
 *  - Inline Quick-Add Contact (+) modal endpoint without leaving editors
 *  - 1-click Excel (UTF-8 BOM CSV) export for Trial Balance, Income Statement & Balance Sheet
 *  - Cashbox-to-Cashbox / Treasury Transfer (سند من صندوق إلى صندوق)
 */
class HesabateWorkflowController extends Controller
{
    use ResolvesTenant;

    public function sourceEntry(string $sourceType, int $sourceId)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $allowed = ['invoice', 'voucher', 'journal', 'hotel_booking'];
        if (!in_array($sourceType, $allowed, true)) {
            return response()->json(['found' => false, 'message' => t('نوع مستند غير مدعوم.')], 422);
        }

        if ($sourceType === 'journal') {
            $entries = DB::table('journal_entries')
                ->where('tenant_id', $tenantId)
                ->where('id', $sourceId)
                ->get();
        } elseif ($sourceType === 'hotel_booking') {
            $entries = DB::table('journal_entries')
                ->where('tenant_id', $tenantId)
                ->whereIn('source_type', ['hotel_booking', 'hotel_charge', 'hotel_checkout'])
                ->where('source_id', $sourceId)
                ->orderBy('id')
                ->get();

            if ($entries->isEmpty() && Schema::hasTable('hotel_bookings')) {
                $bookingNo = DB::table('hotel_bookings')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $sourceId)
                    ->value('booking_no');
                if ($bookingNo) {
                    $entries = DB::table('journal_entries')
                        ->where('tenant_id', $tenantId)
                        ->where('narration', 'like', '%' . $bookingNo . '%')
                        ->orderBy('id')
                        ->get();
                }
            }
        } else {
            $entries = DB::table('journal_entries')
                ->where('tenant_id', $tenantId)
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->orderBy('id')
                ->get();

            // Fallback lookup by document number in narration for older demo records
            if ($entries->isEmpty()) {
                $docNo = $sourceType === 'invoice'
                    ? DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $sourceId)->value('invoice_no')
                    : DB::table('vouchers')->where('tenant_id', $tenantId)->where('id', $sourceId)->value('voucher_no');

                if ($docNo) {
                    $entries = DB::table('journal_entries')
                        ->where('tenant_id', $tenantId)
                        ->where('narration', 'like', '%' . $docNo . '%')
                        ->orderBy('id')
                        ->get();
                }
            }
        }

        if ($entries->isEmpty()) {
            return response()->json([
                'found' => false,
                'message' => t('لا يوجد قيد محاسبي مرتبط بهذا المستند حتى الآن.'),
            ]);
        }

        $payload = [];
        foreach ($entries as $entry) {
            $lines = DB::table('journal_entry_lines as l')
                ->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('l.journal_entry_id', $entry->id)
                ->select('a.code as account_code', 'a.name as account_name', 'l.debit', 'l.credit', 'l.description')
                ->orderBy('l.id')
                ->get();

            $sumDebit = round((float) $lines->sum('debit'), 3);
            $sumCredit = round((float) $lines->sum('credit'), 3);

            $payload[] = [
                'id' => $entry->id,
                'entry_no' => $entry->entry_no,
                'date' => $entry->date,
                'status' => $entry->status,
                'narration' => $entry->narration,
                'sum_debit' => number_format($sumDebit, 3, '.', ''),
                'sum_credit' => number_format($sumCredit, 3, '.', ''),
                'balanced' => abs($sumDebit - $sumCredit) < 0.001,
                'lines' => $lines->map(fn ($l) => [
                    'account_code' => $l->account_code,
                    'account_name' => $l->account_name,
                    'debit' => number_format((float) $l->debit, 3, '.', ''),
                    'credit' => number_format((float) $l->credit, 3, '.', ''),
                    'description' => $l->description ?? '',
                ])->all(),
            ];
        }

        return response()->json([
            'found' => true,
            'entries' => $payload,
        ]);
    }

    public function lookupInvoice(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $dir = (string) $request->query('dir', 'last');
        $type = (string) $request->query('type', 'sale');
        $currentId = (int) $request->query('current_id', 0);
        $q = trim((string) $request->query('q', ''));

        $base = DB::table('invoices')->where('tenant_id', $tenantId);
        if (in_array($type, ['sale', 'purchase', 'sales', 'return_sale', 'return_purchase'], true)) {
            $normType = $type === 'sales' ? 'sale' : $type;
            $base->where('type', $normType);
        }

        $inv = match ($dir) {
            'first' => (clone $base)->orderBy('id', 'asc')->first(),
            'last' => (clone $base)->orderBy('id', 'desc')->first(),
            'prev' => $currentId > 0
                ? ((clone $base)->where('id', '<', $currentId)->orderBy('id', 'desc')->first() ?? (clone $base)->orderBy('id', 'asc')->first())
                : (clone $base)->orderBy('id', 'desc')->first(),
            'next' => $currentId > 0
                ? ((clone $base)->where('id', '>', $currentId)->orderBy('id', 'asc')->first() ?? (clone $base)->orderBy('id', 'desc')->first())
                : (clone $base)->orderBy('id', 'asc')->first(),
            'query' => (clone $base)
                ->where(function ($w) use ($q) {
                    $w->where('invoice_no', 'like', "%{$q}%")
                        ->orWhere('contact_name', 'like', "%{$q}%");
                })
                ->orderByDesc('id')
                ->first(),
            default => (clone $base)->orderBy('id', 'desc')->first(),
        };

        if (!$inv) {
            return response()->json(['found' => false, 'message' => t('لم يتم العثور على فاتورة مطابقة.')]);
        }

        $items = [];
        if (Schema::hasTable('invoice_items')) {
            $items = DB::table('invoice_items')
                ->leftJoin('products', 'products.id', '=', 'invoice_items.product_id')
                ->where('invoice_items.invoice_id', $inv->id)
                ->select(
                    'invoice_items.item_name as name',
                    'invoice_items.quantity as qty',
                    'invoice_items.unit_price as price',
                    'invoice_items.discount',
                    'invoice_items.unit',
                    'products.code as code'
                )
                ->get()
                ->all();
        }
        if (empty($items) && !empty($inv->items_json)) {
            $decoded = json_decode((string) $inv->items_json, true);
            if (is_array($decoded)) {
                $items = $decoded;
            }
        }

        return response()->json([
            'found' => true,
            'invoice' => [
                'id' => $inv->id,
                'invoice_no' => $inv->invoice_no,
                'type' => $inv->type,
                'date' => $inv->date,
                'contact_id' => $inv->contact_id,
                'contact_name' => $inv->contact_name,
                'subtotal' => number_format((float) ($inv->subtotal ?? 0), 3, '.', ''),
                'tax_amount' => number_format((float) ($inv->tax_total ?? $inv->tax_amount ?? 0), 3, '.', ''),
                'total' => number_format((float) ($inv->grand_total ?? $inv->total ?? 0), 3, '.', ''),
                'notes' => $inv->notes ?? '',
                'print_url' => route('erp.invoices.print', $inv->id),
                'items' => $items,
            ],
        ]);
    }

    public function lookupVoucher(Request $request)
    {
        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $dir = (string) $request->query('dir', 'last');
        $type = (string) $request->query('type', 'receipt');
        $currentId = (int) $request->query('current_id', 0);
        $q = trim((string) $request->query('q', ''));

        $base = DB::table('vouchers')->where('tenant_id', $tenantId);
        if (in_array($type, ['receipt', 'payment'], true)) {
            $base->where('type', $type);
        }

        $v = match ($dir) {
            'first' => (clone $base)->orderBy('id', 'asc')->first(),
            'last' => (clone $base)->orderBy('id', 'desc')->first(),
            'prev' => $currentId > 0
                ? ((clone $base)->where('id', '<', $currentId)->orderBy('id', 'desc')->first() ?? (clone $base)->orderBy('id', 'asc')->first())
                : (clone $base)->orderBy('id', 'desc')->first(),
            'next' => $currentId > 0
                ? ((clone $base)->where('id', '>', $currentId)->orderBy('id', 'asc')->first() ?? (clone $base)->orderBy('id', 'desc')->first())
                : (clone $base)->orderBy('id', 'asc')->first(),
            'query' => (clone $base)
                ->where(function ($w) use ($q) {
                    $w->where('voucher_no', 'like', "%{$q}%")
                        ->orWhere('contact_name', 'like', "%{$q}%");
                })
                ->orderByDesc('id')
                ->first(),
            default => (clone $base)->orderBy('id', 'desc')->first(),
        };

        if (!$v) {
            return response()->json(['found' => false, 'message' => t('لم يتم العثور على سند مطابق.')]);
        }

        return response()->json([
            'found' => true,
            'voucher' => [
                'id' => $v->id,
                'voucher_no' => $v->voucher_no,
                'type' => $v->type,
                'date' => $v->date,
                'contact_name' => $v->contact_name,
                'amount' => number_format((float) ($v->amount ?? 0), 3, '.', ''),
                'currency' => $v->currency ?? 'JOD',
                'payment_type' => $v->payment_type ?? 'cash',
                'statement' => $v->statement ?? '',
            ],
        ]);
    }

    public function quickStoreContact(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'type' => 'required|in:customer,supplier,both',
            'phone' => 'nullable|string|max:50',
            'tax_id' => 'nullable|string|max:50',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $prefix = $validated['type'] === 'supplier' ? 'SUPP' : 'CUST';
        $seq = DB::table('contacts')->where('tenant_id', $tenantId)->where('type', $validated['type'])->count() + 1;
        do {
            $code = sprintf('%s-%04d', $prefix, $seq);
            $seq++;
        } while (DB::table('contacts')->where('tenant_id', $tenantId)->where('code', $code)->exists());

        $row = [
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => trim($validated['name']),
            'type' => $validated['type'],
            'phone' => $validated['phone'] ?? '',
            'tax_id' => $validated['tax_id'] ?? null,
            'credit_limit' => 0.000,
            'balance' => 0.000,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('contacts', 'uuid')) {
            $row['uuid'] = (string) Str::uuid();
        }

        $id = DB::table('contacts')->insertGetId($row);

        return response()->json([
            'ok' => true,
            'contact' => [
                'id' => $id,
                'code' => $code,
                'name' => $row['name'],
                'balance' => '0.000',
            ],
        ]);
    }

    public function exportStatementCsv(Request $request, FinancialStatementService $statements)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $statement = (string) $request->query('statement', 'trial');
        $from = (string) $request->query('from', date('Y-01-01'));
        $to = (string) $request->query('to', date('Y-m-d'));

        $rows = [];
        $filename = "watheeq_{$statement}_{$to}.csv";

        if ($statement === 'income') {
            $inc = $statements->incomeStatement($tenantId, $from, $to);
            $rows[] = ['Section', 'Code', 'Account', 'Amount (JOD)'];
            foreach ($inc['revenue'] as $r) {
                $rows[] = ['Revenue', $r['code'], $r['name'], number_format((float) $r['amount'], 3, '.', '')];
            }
            $rows[] = ['Total Revenue', '', '', number_format((float) $inc['totals']['revenue'], 3, '.', '')];
            foreach ($inc['expenses'] as $e) {
                $rows[] = ['Expense', $e['code'], $e['name'], number_format((float) $e['amount'], 3, '.', '')];
            }
            $rows[] = ['Total Expenses', '', '', number_format((float) $inc['totals']['expenses'], 3, '.', '')];
            $rows[] = ['Net Profit / (Loss)', '', '', number_format((float) $inc['totals']['net'], 3, '.', '')];
        } elseif ($statement === 'balance') {
            $bs = $statements->balanceSheet($tenantId, $to);
            $rows[] = ['Section', 'Code', 'Account', 'Balance (JOD)'];
            foreach (['assets' => 'Assets', 'liabilities' => 'Liabilities', 'equity' => 'Equity'] as $key => $label) {
                foreach ($bs[$key] as $line) {
                    $rows[] = [$label, $line['code'], $line['name'], number_format((float) $line['amount'], 3, '.', '')];
                }
                $rows[] = ["Total {$label}", '', '', number_format((float) $bs['totals'][$key], 3, '.', '')];
            }
            $rows[] = ['Current Year Net Profit', '', '', number_format((float) ($bs['totals']['current_profit'] ?? 0), 3, '.', '')];
        } else {
            $movements = DB::table('journal_entry_lines as l')
                ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->join('accounts as a', 'a.id', '=', 'l.account_id')
                ->where('e.tenant_id', $tenantId)
                ->whereIn('e.status', ['posted', 'reversed'])
                ->whereBetween('e.date', [$from, $to])
                ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
                ->selectRaw('a.code, a.name, a.type, SUM(l.debit) as debit, SUM(l.credit) as credit')
                ->orderBy('a.code')
                ->get();

            $rows[] = ['Code', 'Account Name', 'Type', 'Debit (JOD)', 'Credit (JOD)', 'Net (JOD)'];
            $sumD = 0.0;
            $sumC = 0.0;
            foreach ($movements as $m) {
                $d = (float) $m->debit;
                $c = (float) $m->credit;
                $sumD += $d;
                $sumC += $c;
                $rows[] = [
                    $m->code,
                    $m->name,
                    strtoupper((string) $m->type),
                    number_format($d, 3, '.', ''),
                    number_format($c, 3, '.', ''),
                    number_format($d - $c, 3, '.', ''),
                ];
            }
            $rows[] = ['TOTAL', '', '', number_format($sumD, 3, '.', ''), number_format($sumC, 3, '.', ''), number_format($sumD - $sumC, 3, '.', '')];
        }

        // UTF-8 BOM ensures Microsoft Excel opens Arabic headers & names without mojibake
        // QA-110: Neutralize CSV formula injection (=, +, -, @, \t, \r) while preserving signed numeric columns
        $sanitizeCell = static function ($v): string {
            $s = (string) $v;
            if ($s !== '' && !preg_match('/^-?\d+(?:\.\d+)?$/', $s) && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $s = "'" . $s;
            }
            return '"' . str_replace('"', '""', $s) . '"';
        };
        $csv = "\xEF\xBB\xBF";
        foreach ($rows as $row) {
            $escaped = array_map($sanitizeCell, $row);
            $csv .= implode(',', $escaped) . "\r\n";
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function storeTreasuryTransfer(Request $request, JournalService $journals)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'from_account_id' => 'required|integer|different:to_account_id',
            'to_account_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.001',
            'narration' => 'nullable|string|max:255',
        ]);

        $tenantId = (int) ($this->getTenant()->id ?? 1);
        $fromAcc = DB::table('accounts')->where('tenant_id', $tenantId)->where('id', $validated['from_account_id'])->first();
        $toAcc = DB::table('accounts')->where('tenant_id', $tenantId)->where('id', $validated['to_account_id'])->first();

        if (!$fromAcc || !$toAcc) {
            return back()->with('error', t('يرجى اختيار حسابي صندوق أو بنك صحيحين للتحويل.'));
        }

        $amount = Money::round((float) $validated['amount']);
        $narration = trim((string) ($validated['narration'] ?? '')) ?: t('تحويل نقدي من :from إلى :to', ['from' => $fromAcc->name, 'to' => $toAcc->name]);

        $journals->post($tenantId, $validated['date'], $narration, [
            ['account_id' => $toAcc->id, 'debit' => $amount, 'credit' => 0, 'description' => t('استلام تحويل نقدي')],
            ['account_id' => $fromAcc->id, 'debit' => 0, 'credit' => $amount, 'description' => t('صرف تحويل نقدي')],
        ], ['source_type' => 'treasury_transfer']);

        return redirect()->route('erp.vouchers')->with('success', t('تم ترحيل سند التحويل بين الصناديق بمبلغ :amount دينار بنجاح!', ['amount' => number_format($amount, 3)]));
    }

    public function downloadBackup(Request $request)
    {
        $actor = DB::table('users')->where('id', (int) session('active_user_id', 0))->first();
        $isPlatformAdmin = \App\Services\Platform\ModuleSubscriptionService::isPlatformAdmin($actor);

        // Tenant-only isolation: regular company admins ALWAYS receive ONLY their own tenant's portable backup!
        if (!$isPlatformAdmin) {
            $tenantId = (int) ($this->getTenant()->id ?? 1);
            $bundle = \App\Services\Platform\TenantBackupService::exportTenant($tenantId);
            return response($bundle['json'], 200, [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $bundle['filename'] . '"',
            ]);
        }

        $driver = DB::connection()->getDriverName();

        // Native pure-PHP SQL dump for MySQL / MariaDB (works on shared cPanel without shell/mysqldump)
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $filename = 'watheeq_mysql_backup_' . date('Y-m-d_His') . '.sql';
            $pdo = DB::connection()->getPdo();
            $tables = array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW TABLES'));

            return response()->streamDownload(function () use ($pdo, $tables) {
                echo "-- Watheeq ERP MySQL Backup (" . date('Y-m-d H:i:s') . ")\n";
                echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

                foreach ($tables as $table) {
                    $qTable = '`' . str_replace('`', '``', (string) $table) . '`';
                    $createRow = DB::select("SHOW CREATE TABLE {$qTable}");
                    if (!empty($createRow)) {
                        $createSql = array_values((array) $createRow[0])[1] ?? '';
                        echo "DROP TABLE IF EXISTS {$qTable};\n{$createSql};\n\n";
                    }

                    $rows = DB::table($table)->get();
                    if ($rows->isEmpty()) {
                        continue;
                    }
                    $cols = array_keys((array) $rows->first());
                    $colList = implode(', ', array_map(fn ($c) => '`' . str_replace('`', '``', (string) $c) . '`', $cols));

                    foreach ($rows->chunk(100) as $chunk) {
                        $valuesList = [];
                        foreach ($chunk as $row) {
                            $vals = [];
                            foreach ($cols as $col) {
                                $v = $row->{$col};
                                if ($v === null) {
                                    $vals[] = 'NULL';
                                } elseif (is_bool($v)) {
                                    $vals[] = $v ? '1' : '0';
                                } elseif (is_int($v) || is_float($v)) {
                                    $vals[] = (string) $v;
                                } else {
                                    $vals[] = $pdo->quote((string) $v);
                                }
                            }
                            $valuesList[] = '(' . implode(', ', $vals) . ')';
                        }
                        echo "INSERT INTO {$qTable} ({$colList}) VALUES\n" . implode(",\n", $valuesList) . ";\n\n";
                    }
                }

                echo "SET FOREIGN_KEY_CHECKS = 1;\n";
            }, $filename, [
                'Content-Type' => 'application/sql; charset=UTF-8',
            ]);
        }

        $dbPath = database_path('database.sqlite');
        if (!file_exists($dbPath)) {
            return back()->with('error', t('ملف قاعدة البيانات غير متاح للتنزيل المباشر.'));
        }
        $filename = 'watheeq_backup_' . date('Y-m-d_His') . '.sqlite';
        return response()->download($dbPath, $filename, [
            'Content-Type' => 'application/x-sqlite3',
        ]);
    }

    public function salesProfitReport(Request $request)
    {
        $tenant = $this->getTenant();
        $tenantId = (int) ($tenant->id ?? 1);
        $from = (string) $request->query('from', date('Y-01-01'));
        $to = (string) $request->query('to', date('Y-m-d'));

        $invoices = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereNull('reversed_at')
            ->whereBetween('date', [$from, $to])
            ->where(function ($q) {
                $q->whereNull('status')->orWhereNotIn('status', ['reversed', 'cancelled', 'void']);
            })
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $totNet = 0.0;
        $totCost = 0.0;
        $totProfit = 0.0;

        foreach ($invoices as $inv) {
            $items = DB::table('invoice_items as ii')
                ->leftJoin('products as p', 'p.id', '=', 'ii.product_id')
                ->where('ii.invoice_id', $inv->id)
                ->select('ii.quantity', 'ii.unit_price', 'ii.discount', 'p.cost_price')
                ->get();

            $cost = 0.0;
            foreach ($items as $it) {
                $cost += (float) $it->quantity * (float) ($it->cost_price ?? 0);
            }
            $net = (float) ($inv->subtotal ?? 0);
            $profit = round($net - $cost, 3);
            $margin = $net > 0 ? round(($profit / $net) * 100, 1) : 0.0;

            $totNet += $net;
            $totCost += $cost;
            $totProfit += $profit;

            $rows[] = (object) [
                'id' => $inv->id,
                'invoice_no' => $inv->invoice_no,
                'date' => $inv->date,
                'contact_name' => $inv->contact_name,
                'net' => $net,
                'cost' => round($cost, 3),
                'profit' => $profit,
                'margin' => $margin,
            ];
        }

        $overallMargin = $totNet > 0 ? round(($totProfit / $totNet) * 100, 1) : 0.0;

        return view('erp.reports.sales_profit', compact(
            'tenant', 'from', 'to', 'rows', 'totNet', 'totCost', 'totProfit', 'overallMargin'
        ));
    }
}
