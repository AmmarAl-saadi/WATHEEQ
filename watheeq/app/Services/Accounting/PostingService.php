<?php

namespace App\Services\Accounting;

use App\Services\Inventory\SerialNumberService;
use Illuminate\Support\Facades\DB;

/**
 * Source documents -> balanced ledger entries (ACC-03). Controllers never touch
 * account balances; they call this service which posts through JournalService.
 */
class PostingService
{
    public function __construct(
        private JournalService $journals,
        private InventoryService $inventory,
        private DocumentNumberService $numbers,
        private SerialNumberService $serials,
    ) {
    }

    // ------------------------------------------------------------------ invoices

    /** @param array<string,mixed> $v validated request data (+ items[]) */
    public function createInvoice(object $tenant, array $v): int
    {
        $tenantId = (int) $tenant->id;
        $type = $v['type'];            // sale | purchase
        $method = $v['payment_method']; // cash | credit | cheque | card
        $date = $v['date'] ?? date('Y-m-d');

        $contact = DB::table('contacts')->where('id', $v['contact_id'])->where('tenant_id', $tenantId)->first();
        if (!$contact) {
            throw new AccountingException(t('العميل/المورد غير موجود.'));
        }

        // §03-05: the rate effective on the document date wins over today's tenant default,
        // so a back-dated invoice cannot be taxed with a rate that only applies later.
        $taxRule = TaxEngineService::resolveRule($tenantId, 'VAT', $date);
        $effectiveRate = $taxRule ? (float) $taxRule->rate : (float) $tenant->tax_rate;

        $calc = $this->calculate($tenantId, $v['items'], $effectiveRate,
            !empty($v['is_tax_inclusive']), (float) ($v['discount_total'] ?? 0));

        if ($type === 'sale' && $method === 'credit' && (float) $contact->credit_limit > 0
            && ((float) $contact->balance + $calc['grand']) > (float) $contact->credit_limit + 0.0005) {
            throw new AccountingException(t('تجاوز الحد الائتماني للعميل (:limit): الرصيد الحالي :balance + الفاتورة :invoice.', [
                'limit' => number_format((float) $contact->credit_limit, 3),
                'balance' => number_format((float) $contact->balance, 3),
                'invoice' => number_format($calc['grand'], 3),
            ]));
        }

        return DB::transaction(function () use ($tenantId, $type, $method, $date, $contact, $calc, $v, $taxRule) {
            PeriodGuard::assertOpen($date, $tenantId);

            $invoiceNo = $this->numbers->next($tenantId, 'invoice_' . $type, $date);
            $dbPaymentMethod = $method === 'bank_transfer' ? 'card' : $method;
            $invoicePayload = [
                'tenant_id' => $tenantId,
                'invoice_no' => $invoiceNo,
                'type' => $type,
                'contact_id' => $contact->id,
                'contact_name' => $contact->name,
                'date' => $date,
                'due_date' => date('Y-m-d', strtotime($date . ' +30 days')),
                'status' => in_array($method, ['cash', 'card', 'bank_transfer'], true) ? 'paid' : 'unpaid',
                'document_status' => 'draft',
                'payment_method' => $dbPaymentMethod,
                'subtotal' => $calc['net'],
                'tax_total' => $calc['tax'],
                'discount_total' => $calc['discount'],
                'grand_total' => $calc['grand'],
                'is_tax_inclusive' => !empty($v['is_tax_inclusive']) ? 1 : 0,
                'notes' => $v['notes'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('invoices', 'settlement_type')) {
                $invoicePayload['settlement_type'] = $method;
            }
            $invoiceId = DB::table('invoices')->insertGetId($invoicePayload);

            $cogs = 0.0;
            $inventoryNet = 0.0;
            $serviceNet = 0.0;
            foreach ($calc['lines'] as $ln) {
                DB::table('invoice_items')->insert([
                    'invoice_id' => $invoiceId,
                    'product_id' => $ln['product']->id ?? null,
                    'item_name' => $ln['name'],
                    'unit' => $ln['unit'],
                    'quantity' => $ln['qty'],
                    'unit_price' => $ln['price'],
                    'discount' => $ln['discount'],
                    'tax' => $ln['tax'],
                    'tax_rate' => $ln['tax_rate'],
                    'total' => $ln['total'],
                    'batch_no' => $ln['batch_no'],
                    'expiry_date' => $ln['expiry_date'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if (!$ln['product']) {
                    $serviceNet += $ln['net'];
                    continue;
                }
                if ($type === 'sale') {
                    $cogs += $this->inventory->issue($tenantId, (int) $ln['product']->id, $ln['qty'], 'sale', 'invoice', $invoiceId, $date, $invoiceNo);
                } elseif ($type === 'return_sale') {
                    $unitCost = (float) ($ln['product']->cost_price ?? 0);
                    $this->inventory->receive($tenantId, (int) $ln['product']->id, $ln['qty'], $unitCost, 'sale_return', 'invoice', $invoiceId, $date, $invoiceNo);
                    $cogs += Money::round($ln['qty'] * $unitCost);
                } elseif ($type === 'return_purchase') {
                    $this->inventory->issue($tenantId, (int) $ln['product']->id, $ln['qty'], 'purchase_return', 'invoice', $invoiceId, $date, $invoiceNo, $ln['net'] / $ln['qty']);
                    $inventoryNet += $ln['net'];
                } else {
                    $this->inventory->receive($tenantId, (int) $ln['product']->id, $ln['qty'], $ln['net'] / $ln['qty'], 'purchase', 'invoice', $invoiceId, $date, $invoiceNo);
                    $inventoryNet += $ln['net'];
                }

                // §07-01: a serial-tracked item leaves and enters stock by serial, not by count.
                if ($type === 'sale' && $this->serials->tracked($tenantId, (int) $ln['product']->id)) {
                    $this->serials->issue($tenantId, (int) $ln['product']->id, $ln['qty'], 'invoice', $invoiceId, $ln['serials'] ?? null);
                } elseif ($type === 'purchase' && !empty($ln['serials'])) {
                    $this->serials->register($tenantId, (int) $ln['product']->id, $ln['serials'], 'invoice', $invoiceId);
                }
            }

            $lines = match ($type) {
                'sale' => $this->saleLines($method, $calc, Money::round($cogs)),
                'return_sale' => $this->returnSaleLines($method, $calc, Money::round($cogs)),
                'return_purchase' => $this->returnPurchaseLines($method, $calc, $inventoryNet, $serviceNet),
                default => $this->purchaseLines($method, $calc, $inventoryNet, $serviceNet),
            };

            $label = match ($type) {
                'sale' => 'فاتورة مبيعات ',
                'return_sale' => 'مردودات مبيعات ',
                'return_purchase' => 'مردودات مشتريات ',
                default => 'فاتورة مشتريات ',
            };
            $this->journals->post($tenantId, $date, $label . "{$invoiceNo} - {$contact->name}", $lines, [
                'source_type' => 'invoice', 'source_id' => $invoiceId, 'posting_key' => "invoice:{$invoiceId}",
            ]);

            DocumentLifecycleService::markPosted($tenantId, 'invoices', $invoiceId);

            // Freeze what was actually applied: the rule, the rate and the base of each rate group.
            TaxSnapshotService::recordInvoice($tenantId, 'invoice_' . $type, $invoiceId, $calc['lines'], $date, $taxRule);

            if ($method === 'credit') {
                $delta = $this->contactInvoiceDelta((string) ($contact->type ?? 'customer'), $type, $calc['grand']);
                $this->applyContactBalanceDelta((int) $contact->id, $delta);
            }

            AuditService::log('invoice.created', 'invoice', $invoiceId, null,
                ['invoice_no' => $invoiceNo, 'type' => $type, 'grand_total' => $calc['grand']], null, $tenantId);

            return $invoiceId;
        });
    }

    public function reverseInvoice(int $invoiceId, string $reason, int|string|null $actorOrTenantId = null, ?int $tenantId = null): int
    {
        if (trim($reason) === '') {
            throw new AccountingException(t('سبب العكس إلزامي.'));
        }

        $scopedTenantId = $tenantId ?? (is_int($actorOrTenantId) ? $actorOrTenantId : null);

        return DB::transaction(function () use ($invoiceId, $reason, $scopedTenantId) {
            $query = DB::table('invoices')->where('id', $invoiceId);
            if ($scopedTenantId !== null) {
                $query->where('tenant_id', $scopedTenantId);
            }
            $inv = $query->lockForUpdate()->first();
            if (!$inv) {
                throw new AccountingException(t('الفاتورة غير موجودة.'));
            }
            if ($inv->reversed_at) {
                throw new AccountingException(t('تم عكس هذه الفاتورة سابقاً.'));
            }
            if (!empty($inv->jofotara_uuid)) {
                throw new AccountingException(t('هذه الفاتورة أُرسلت إلى منظومة الفوترة الوطنية (JoFotara) ولا يجوز إلغاؤها محلياً؛ أصدر إشعاراً دائناً بدلاً من ذلك.'));
            }
            $entry = DB::table('journal_entries')
                ->where('tenant_id', (int) $inv->tenant_id)
                ->where('source_posting_key', "invoice:{$invoiceId}")
                ->first();
            if (!$entry) {
                throw new AccountingException(t('هذه فاتورة قديمة بلا قيد محاسبي مرتبط، لا يمكن عكسها آلياً.'));
            }

            $today = date('Y-m-d');
            PeriodGuard::assertOpen($today, (int) $inv->tenant_id);

            // stock back to where it was, at the cost it moved
            foreach (DB::table('stock_movements')->where('source_type', 'invoice')->where('source_id', $invoiceId)->get() as $m) {
                if ((float) $m->quantity < 0) {
                    $this->inventory->receive((int) $inv->tenant_id, (int) $m->product_id, abs((float) $m->quantity), (float) $m->unit_cost, 'sale_return', 'invoice_reversal', $invoiceId, $today, $reason);
                } else {
                    $this->inventory->issue((int) $inv->tenant_id, (int) $m->product_id, (float) $m->quantity, 'purchase_return', 'invoice_reversal', $invoiceId, $today, $reason, (float) $m->unit_cost);
                }
            }

            if ($inv->payment_method === 'credit' && !empty($inv->contact_id)) {
                $contact = DB::table('contacts')
                    ->where('tenant_id', (int) $inv->tenant_id)
                    ->where('id', $inv->contact_id)
                    ->first();
                if ($contact) {
                    $delta = -$this->contactInvoiceDelta((string) ($contact->type ?? 'customer'), (string) $inv->type, (float) $inv->grand_total);
                    $this->applyContactBalanceDelta((int) $contact->id, $delta);
                }
            }

            // §07-01: the very same serials go back on the shelf.
            $this->serials->release((int) $inv->tenant_id, 'invoice', $invoiceId);

            $reversalId = $this->journals->reverse((int) $entry->id, $reason, $today, true);

            DocumentLifecycleService::update((int) $inv->tenant_id, 'invoices', $invoiceId, [
                'reversed_at' => now(), 'reversal_reason' => $reason,
            ], 'reversed');
            AuditService::log('invoice.reversed', 'invoice', $invoiceId, ['status' => $inv->status],
                ['reversal_entry_id' => $reversalId], $reason, (int) $inv->tenant_id);

            return $reversalId;
        });
    }

    // ------------------------------------------------------------------ vouchers

    public function createVoucher(object $tenant, array $v): int
    {
        $tenantId = (int) $tenant->id;
        $date = $v['date'] ?? date('Y-m-d');
        $amount = Money::round($v['amount']);
        if ($amount <= 0) {
            throw new AccountingException(t('مبلغ السند يجب أن يكون أكبر من صفر.'));
        }

        return DB::transaction(function () use ($tenant, $tenantId, $v, $date, $amount) {
            PeriodGuard::assertOpen($date, $tenantId);
            $contact = null;
            if (! empty($v['contact_id'])) {
                $contact = DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $v['contact_id'])->first();
                if (! $contact) {
                    throw new AccountingException(t('جهة الاتصال غير موجودة في هذه الشركة.'));
                }
                $v['contact_name'] = $contact->name;
            } elseif (! empty($v['contact_name'])) {
                $contact = DB::table('contacts')->where('tenant_id', $tenantId)->where('name', $v['contact_name'])->first();
            }

            $isReceipt = $v['type'] === 'receipt';
            $requestedNo = isset($v['voucher_no']) ? trim((string) $v['voucher_no']) : '';
            if ($requestedNo !== '' && !DB::table('vouchers')->where('tenant_id', $tenantId)->where('voucher_no', $requestedNo)->exists()) {
                $voucherNo = $requestedNo;
            } else {
                $voucherNo = $this->numbers->next($tenantId, $isReceipt ? 'receipt' : 'payment', $date);
            }

            $voucherId = DB::table('vouchers')->insertGetId([
                'tenant_id' => $tenantId, 'voucher_no' => $voucherNo, 'type' => $v['type'], 'date' => $date,
                'contact_name' => $v['contact_name'], 'amount' => $amount, 'currency' => $tenant->currency,
                'payment_type' => $v['payment_type'], 'bank_name' => $v['bank_name'] ?? null,
                'cheque_no' => $v['cheque_no'] ?? null, 'cheque_due_date' => $v['cheque_due_date'] ?? null,
                'cheque_status' => $v['payment_type'] === 'cheque' ? 'under_collection' : null,
                'statement' => $v['statement'], 'document_status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
            ]);

            $settle = match ($v['payment_type']) {
                'cash' => 'cash',
                'bank_transfer' => 'bank',
                default => $isReceipt ? 'cheques_in' : 'cheques_out',
            };
            $lines = $isReceipt
                ? [['role' => $settle, 'debit' => $amount, 'description' => $v['statement']],
                   ['role' => 'receivable', 'credit' => $amount, 'description' => $v['contact_name']]]
                : [['role' => 'payable', 'debit' => $amount, 'description' => $v['contact_name']],
                   ['role' => $settle, 'credit' => $amount, 'description' => $v['statement']]];

            $this->journals->post($tenantId, $date, ($isReceipt ? 'سند قبض ' : 'سند صرف ') . "{$voucherNo} - {$v['contact_name']}", $lines, [
                'source_type' => 'voucher', 'source_id' => $voucherId, 'posting_key' => "voucher:{$voucherId}",
            ]);

            DocumentLifecycleService::markPosted($tenantId, 'vouchers', $voucherId);

            if ($contact) {
                $delta = $this->contactVoucherDelta((string) ($contact->type ?? ($isReceipt ? 'customer' : 'supplier')), (string) $v['type'], $amount);
                $this->applyContactBalanceDelta((int) $contact->id, $delta);
            }

            AuditService::log('voucher.created', 'voucher', $voucherId, null,
                ['voucher_no' => $voucherNo, 'type' => $v['type'], 'amount' => $amount], null, $tenantId);

            return $voucherId;
        });
    }

    public function reverseVoucher(int $voucherId, string $reason, int|string|null $actorOrTenantId = null, ?int $tenantId = null): int
    {
        if (trim($reason) === '') {
            throw new AccountingException(t('سبب العكس إلزامي.'));
        }

        $scopedTenantId = $tenantId ?? (is_int($actorOrTenantId) ? $actorOrTenantId : null);

        return DB::transaction(function () use ($voucherId, $reason, $scopedTenantId) {
            $query = DB::table('vouchers')->where('id', $voucherId);
            if ($scopedTenantId !== null) {
                $query->where('tenant_id', $scopedTenantId);
            }
            $v = $query->lockForUpdate()->first();
            if (!$v) {
                throw new AccountingException(t('السند غير موجود.'));
            }
            if ($v->reversed_at) {
                throw new AccountingException(t('تم عكس هذا السند سابقاً.'));
            }
            $entry = DB::table('journal_entries')
                ->where('tenant_id', (int) $v->tenant_id)
                ->where('source_posting_key', "voucher:{$voucherId}")
                ->first();
            if (!$entry) {
                throw new AccountingException(t('هذا سند قديم بلا قيد محاسبي مرتبط، لا يمكن عكسه آلياً.'));
            }
            $today = date('Y-m-d');
            $reversalId = $this->journals->reverse((int) $entry->id, $reason, $today, true);
            $contact = DB::table('contacts')->where('tenant_id', $v->tenant_id)->where('name', $v->contact_name)->first();
            if ($contact) {
                $delta = -$this->contactVoucherDelta((string) ($contact->type ?? ($v->type === 'payment' ? 'supplier' : 'customer')), (string) $v->type, (float) $v->amount);
                $this->applyContactBalanceDelta((int) $contact->id, $delta);
            }
            DocumentLifecycleService::update((int) $v->tenant_id, 'vouchers', $voucherId, [
                'reversed_at' => now(), 'reversal_reason' => $reason,
            ], 'reversed');
            AuditService::log('voucher.reversed', 'voucher', $voucherId, null, ['reversal_entry_id' => $reversalId], $reason, (int) $v->tenant_id);

            return $reversalId;
        });
    }

    // ------------------------------------------------------------------ expenses

    public function createExpense(object $tenant, array $v): int
    {
        $tenantId = (int) $tenant->id;
        $amount = Money::round($v['amount']);

        return DB::transaction(function () use ($tenantId, $v, $amount) {
            PeriodGuard::assertOpen($v['date'], $tenantId);
            $no = $this->numbers->next($tenantId, 'expense', $v['date']);
            $id = DB::table('expenses')->insertGetId(array_merge($v, [
                'tenant_id' => $tenantId, 'expense_no' => $no, 'amount' => $amount, 'document_status' => 'posted',
                'created_at' => now(), 'updated_at' => now(),
            ]));

            $cat = (string) $v['category'];
            $expenseRole = preg_match('/إيجار/u', $cat) ? 'rent_expense'
                : (preg_match('/كهرباء|مياه|اتصالات|إنترنت|انترنت|طاقة/u', $cat) ? 'utilities_expense' : 'general_expense');
            $payRole = preg_match('/نقد|صندوق/u', (string) $v['payment_method']) ? 'cash' : 'bank';

            $this->journals->post($tenantId, $v['date'], "مصروف {$no} - {$cat} - {$v['paid_to']}", [
                ['role' => $expenseRole, 'debit' => $amount, 'description' => $v['description']],
                ['role' => $payRole, 'credit' => $amount, 'description' => $v['paid_to']],
            ], ['source_type' => 'expense', 'source_id' => $id, 'posting_key' => "expense:{$id}"]);

            AuditService::log('expense.created', 'expense', $id, null, ['expense_no' => $no, 'amount' => $amount], null, $tenantId);

            return $id;
        });
    }

    // ------------------------------------------------------------------ depreciation

    /** @return array{run_no:string,total:float,assets:int,entry_id:int} */
    public function runDepreciation(int $tenantId, string $date): array
    {
        $period = date('Y-m', strtotime($date));

        return DB::transaction(function () use ($tenantId, $date, $period) {
            PeriodGuard::assertOpen($date, $tenantId);
            if (DB::table('journal_entries')->where('source_posting_key', "depreciation:{$tenantId}:{$period}")->exists()) {
                throw new AccountingException(t('تم تشغيل إهلاك الفترة :period مسبقاً ولا يمكن تشغيله مرتين.', ['period' => $period]));
            }

            $totalFils = 0;
            $count = 0;
            foreach (DB::table('fixed_assets')->where('tenant_id', $tenantId)->get() as $a) {
                $depreciable = max(0.0, (float) $a->purchase_cost - (float) $a->salvage_value);
                $remaining = max(0.0, $depreciable - (float) $a->accumulated_depreciation);
                $monthly = Money::round(($depreciable * ((float) $a->depreciation_rate / 100)) / 12);
                $charge = min($monthly, Money::round($remaining));
                if ($charge <= 0) {
                    continue;
                }
                $accum = Money::round((float) $a->accumulated_depreciation + $charge);
                DB::table('fixed_assets')->where('id', $a->id)->update([
                    'accumulated_depreciation' => $accum,
                    'book_value' => Money::round((float) $a->purchase_cost - $accum),
                    'updated_at' => now(),
                ]);
                $totalFils += Money::toFils($charge);
                $count++;
            }
            if ($totalFils === 0) {
                throw new AccountingException(t('لا توجد أصول قابلة للإهلاك في هذه الفترة.'));
            }
            $total = Money::fromFils($totalFils);

            $runNo = $this->numbers->next($tenantId, 'depreciation', $date);
            $entryId = $this->journals->post($tenantId, $date, "قيد إهلاك الأصول الثابتة للفترة {$period} ({$runNo})", [
                ['role' => 'depreciation_expense', 'debit' => $total, 'description' => "إهلاك {$period}"],
                ['role' => 'accumulated_depreciation', 'credit' => $total, 'description' => "إهلاك {$period}"],
            ], ['source_type' => 'depreciation', 'source_id' => null, 'posting_key' => "depreciation:{$tenantId}:{$period}"]);

            $entryNo = DB::table('journal_entries')->where('id', $entryId)->value('entry_no');
            DB::table('asset_depreciation_runs')->insert([
                'tenant_id' => $tenantId,
                'run_no' => $runNo, 'period_name' => $period, 'run_date' => $date, 'total_depreciation' => $total,
                'assets_count' => $count, 'journal_entry_no' => $entryNo, 'status' => 'posted',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            AuditService::log('depreciation.run', 'depreciation', null, null, ['period' => $period, 'total' => $total, 'journal' => $entryNo], null, $tenantId);

            return ['run_no' => $runNo, 'total' => $total, 'assets' => $count, 'entry_id' => $entryId];
        });
    }

    // ------------------------------------------------------------------ internals

    /** Server-side tax/discount maths in integer fils (client totals are never trusted). */
    private function calculate(int $tenantId, array $items, float $ratePct, bool $inclusive, float $docDiscount): array
    {
        $rows = [];
        $grossTotal = 0;
        foreach ($items as $i => $it) {
            $qty = (float) ($it['qty'] ?? 0);
            $price = (float) ($it['price'] ?? 0);
            if ($qty <= 0) {
                throw new AccountingException(t('كمية البند :line يجب أن تكون أكبر من صفر.', ['line' => $i + 1]));
            }
            if ($price < 0) {
                throw new AccountingException(t('سعر البند :line لا يمكن أن يكون سالباً.', ['line' => $i + 1]));
            }
            $gross = Money::toFils($qty * $price);
            $grossTotal += $gross;

            $product = $this->inventory->findProduct($tenantId, $it);
            // A typed code that matches no item is a typo, not a service line: refuse it
            // instead of posting a sale that never relieves stock.
            if ($product === null && trim((string) ($it['code'] ?? '')) !== '') {
                throw new AccountingException(t('الصنف ذو الرمز :code غير موجود في هذا المستودع.', ['code' => trim((string) $it['code'])]));
            }

            $rows[] = ['it' => $it, 'qty' => $qty, 'price' => $price, 'gross' => $gross,
                'product' => $product];
        }
        if ($grossTotal <= 0) {
            throw new AccountingException(t('إجمالي الفاتورة يجب أن يكون أكبر من صفر.'));
        }

        $discFils = min(max(Money::toFils($docDiscount), 0), $grossTotal);
        $allocated = 0;
        $n = count($rows);
        $netTotal = $taxTotal = $grandTotal = 0;
        $lines = [];
        foreach ($rows as $idx => $r) {
            $disc = $idx === $n - 1 ? $discFils - $allocated : (int) floor($discFils * $r['gross'] / $grossTotal);
            $allocated += $disc;
            $base = $r['gross'] - $disc;

            // Support line-item specific tax rate if provided (e.g. 0% exempt, 4%, 8%, 16%)
            // Otherwise fallback to tenant default tax rate
            $itemTaxRate = isset($r['it']['tax_rate']) && is_numeric($r['it']['tax_rate'])
                ? (float) $r['it']['tax_rate']
                : $ratePct;

            if ($inclusive) {
                $total = $base;
                $net = $itemTaxRate > 0 ? (int) round($total / (1 + $itemTaxRate / 100)) : $total;
                $tax = $total - $net;
            } else {
                $net = $base;
                $tax = $itemTaxRate > 0 ? (int) round($net * $itemTaxRate / 100) : 0;
                $total = $net + $tax;
            }
            $netTotal += $net;
            $taxTotal += $tax;
            $grandTotal += $total;

            if ($r['product'] && InventoryService::pref('sell_below_cost_action', 'warning', $tenantId) === 'prevent'
                && ($r['it']['__type'] ?? 'sale') === 'sale'
                && ($net / 1000) / $r['qty'] < (float) $r['product']->cost_price - 0.0005) {
                throw new AccountingException(t('لا يسمح بالبيع بأقل من التكلفة للصنف (:product) حسب إعدادات النظام.', ['product' => $r['product']->name]));
            }

            $lines[] = [
                'product' => $r['product'],
                'name' => $r['it']['name'] ?? ($r['product']->name ?? 'بند'),
                'unit' => $r['it']['unit'] ?? 'قطعة',
                'qty' => $r['qty'], 'price' => Money::round($r['price']),
                'tax_rate' => $itemTaxRate,
                'discount' => Money::fromFils($disc), 'net' => Money::fromFils($net),
                'tax' => Money::fromFils($tax), 'total' => Money::fromFils($total),
                'batch_no' => $r['it']['batch_no'] ?? null,
                'serials' => $r['it']['serials'] ?? null,
                'expiry_date' => !empty($r['it']['expiry_date']) ? $r['it']['expiry_date'] : null,
            ];
        }

        return [
            'lines' => $lines, 'discount' => Money::fromFils($discFils),
            'net' => Money::fromFils($netTotal), 'tax' => Money::fromFils($taxTotal), 'grand' => Money::fromFils($grandTotal),
        ];
    }

    private function saleLines(string $method, array $calc, float $cogs): array
    {
        $settle = ['cash' => 'cash', 'card' => 'bank', 'bank_transfer' => 'bank', 'cheque' => 'cheques_in', 'credit' => 'receivable'][$method];
        $lines = [['role' => $settle, 'debit' => $calc['grand'], 'description' => 'قيمة الفاتورة'],
                  ['role' => 'revenue', 'credit' => $calc['net'], 'description' => 'إيراد المبيعات']];
        if ($calc['tax'] > 0) {
            $lines[] = ['role' => 'output_tax', 'credit' => $calc['tax'], 'description' => 'ضريبة المبيعات المستحقة'];
        }
        if ($cogs > 0) {
            $lines[] = ['role' => 'cogs', 'debit' => $cogs, 'description' => 'تكلفة البضاعة المباعة'];
            $lines[] = ['role' => 'inventory', 'credit' => $cogs, 'description' => 'تنزيل المخزون'];
        }

        return $lines;
    }

    private function purchaseLines(string $method, array $calc, float $inventoryNet, float $serviceNet): array
    {
        $settle = ['cash' => 'cash', 'card' => 'bank', 'bank_transfer' => 'bank', 'cheque' => 'cheques_out', 'credit' => 'payable'][$method];
        $lines = [];
        if ($inventoryNet > 0) {
            $lines[] = ['role' => 'inventory', 'debit' => Money::round($inventoryNet), 'description' => 'مشتريات مخزون'];
        }
        if ($serviceNet > 0) {
            $lines[] = ['role' => 'general_expense', 'debit' => Money::round($serviceNet), 'description' => 'مشتريات خدمات'];
        }
        if ($calc['tax'] > 0) {
            $lines[] = ['role' => 'input_tax', 'debit' => $calc['tax'], 'description' => 'ضريبة المدخلات'];
        }
        $lines[] = ['role' => $settle, 'credit' => $calc['grand'], 'description' => 'قيمة فاتورة المورد'];

        return $lines;
    }

    private function returnSaleLines(string $method, array $calc, float $cogs): array
    {
        $settle = ['cash' => 'cash', 'card' => 'bank', 'bank_transfer' => 'bank', 'cheque' => 'cheques_in', 'credit' => 'receivable'][$method];
        $lines = [
            ['role' => 'revenue', 'debit' => $calc['net'], 'description' => 'مردودات مبيعات'],
            ['role' => $settle, 'credit' => $calc['grand'], 'description' => 'تسوية مردود المبيعات'],
        ];
        if ($calc['tax'] > 0) {
            $lines[] = ['role' => 'output_tax', 'debit' => $calc['tax'], 'description' => 'رد ضريبة المبيعات'];
        }
        if ($cogs > 0) {
            $lines[] = ['role' => 'inventory', 'debit' => $cogs, 'description' => 'إعادة بضاعة مردودة للمخزون'];
            $lines[] = ['role' => 'cogs', 'credit' => $cogs, 'description' => 'عكس تكلفة البضاعة المردودة'];
        }

        return $lines;
    }

    private function returnPurchaseLines(string $method, array $calc, float $inventoryNet, float $serviceNet): array
    {
        $settle = ['cash' => 'cash', 'card' => 'bank', 'bank_transfer' => 'bank', 'cheque' => 'cheques_out', 'credit' => 'payable'][$method];
        $lines = [['role' => $settle, 'debit' => $calc['grand'], 'description' => 'تسوية مردود المشتريات']];
        if ($inventoryNet > 0) {
            $lines[] = ['role' => 'inventory', 'credit' => Money::round($inventoryNet), 'description' => 'مردود مشتريات مخزون'];
        }
        if ($serviceNet > 0) {
            $lines[] = ['role' => 'general_expense', 'credit' => Money::round($serviceNet), 'description' => 'مردود مشتريات خدمات'];
        }
        if ($calc['tax'] > 0) {
            $lines[] = ['role' => 'input_tax', 'credit' => $calc['tax'], 'description' => 'عكس ضريبة المدخلات'];
        }

        return $lines;
    }

    /**
     * Customer/both balances track net Receivable (AR - AP); supplier balances track Payable (AP - AR).
     */
    private function contactInvoiceDelta(string $contactType, string $invoiceType, float $amount): float
    {
        $amt = Money::round($amount);
        if ($contactType === 'supplier') {
            return match ($invoiceType) {
                'purchase', 'return_sale' => $amt,
                'return_purchase', 'sale' => -$amt,
                default => 0.0,
            };
        }

        return match ($invoiceType) {
            'sale', 'return_purchase' => $amt,
            'return_sale', 'purchase' => -$amt,
            default => 0.0,
        };
    }

    private function contactVoucherDelta(string $contactType, string $voucherType, float $amount): float
    {
        $amt = Money::round($amount);
        if ($contactType === 'supplier') {
            return $voucherType === 'payment' ? -$amt : $amt;
        }

        return $voucherType === 'receipt' ? -$amt : $amt;
    }

    private function applyContactBalanceDelta(int $contactId, float $delta): void
    {
        $rounded = Money::round($delta);
        if ($rounded > 0) {
            DB::table('contacts')->where('id', $contactId)->increment('balance', $rounded);
        } elseif ($rounded < 0) {
            DB::table('contacts')->where('id', $contactId)->decrement('balance', abs($rounded));
        }
    }
}
