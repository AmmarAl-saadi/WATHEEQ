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

        $calc = $this->calculate(
            $tenantId,
            $v['items'],
            $effectiveRate,
            !empty($v['is_tax_inclusive']),
            (float) ($v['discount_total'] ?? 0),
            $type
        );

        // QA-050: Enforce PO / GRN 3-way matching variance guard on PO/GRN-linked purchase bills
        $threeWayContext = null;
        if ($type === 'purchase' && (!empty($v['purchase_order_id']) || !empty($v['grn_id']))) {
            $threeWayContext = $this->validateThreeWayMatching($tenantId, $v, $calc);
        }

        if ($type === 'sale' && $method === 'credit' && (float) $contact->credit_limit > 0
            && ((float) $contact->balance + $calc['grand']) > (float) $contact->credit_limit + 0.0005) {
            throw new AccountingException(t('تجاوز الحد الائتماني للعميل (:limit): الرصيد الحالي :balance + الفاتورة :invoice.', [
                'limit' => number_format((float) $contact->credit_limit, 3),
                'balance' => number_format((float) $contact->balance, 3),
                'invoice' => number_format($calc['grand'], 3),
            ]));
        }

        return DB::transaction(function () use ($tenantId, $type, $method, $date, $contact, $calc, $v, $taxRule, $threeWayContext) {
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
                'due_date' => !empty($v['due_date']) ? $v['due_date'] : date('Y-m-d', strtotime($date . ' +30 days')),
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
            if (\Illuminate\Support\Facades\Schema::hasColumn('invoices', 'currency_code') && !empty($v['currency_code'])) {
                $invoicePayload['currency_code'] = $v['currency_code'];
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('invoices', 'exchange_rate') && !empty($v['exchange_rate'])) {
                $invoicePayload['exchange_rate'] = (float) $v['exchange_rate'];
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('invoices', 'custom_data') && !empty($v['custom_data'])) {
                $invoicePayload['custom_data'] = is_string($v['custom_data'])
                    ? $v['custom_data']
                    : json_encode($v['custom_data'], JSON_UNESCAPED_UNICODE);
            }
            $invoiceId = DB::table('invoices')->insertGetId($invoicePayload);

            $cogs = 0.0;
            $inventoryNet = 0.0;
            $serviceNet = 0.0;
            foreach ($calc['lines'] as $ln) {
                $itemRow = [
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
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('invoice_items', 'tax_classification') && !empty($ln['tax_classification'])) {
                    $itemRow['tax_classification'] = $ln['tax_classification'];
                }
                DB::table('invoice_items')->insert($itemRow);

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

            // QA-089: If invoice settled by cheque with settlement cheque details, insert real cheque row
            if ($method === 'cheque' && !empty($v['settlement_cheque']) && is_array($v['settlement_cheque']) && \Illuminate\Support\Facades\Schema::hasTable('cheques')) {
                $sc = $v['settlement_cheque'];
                $scNo = trim((string) ($sc['cheque_no'] ?? ''));
                $scAmount = Money::round((float) ($sc['amount'] ?? $calc['grand']));
                if ($scNo !== '' && $scAmount > 0) {
                    $isReceivedCheque = in_array($type, ['sale', 'return_purchase'], true);
                    DB::table('cheques')->insert([
                        'tenant_id' => $tenantId,
                        'cheque_no' => $scNo,
                        'type' => $isReceivedCheque ? 'received' : 'issued',
                        'bank_name' => trim((string) ($sc['bank_name'] ?? '')) ?: t('بنك غير محدد'),
                        'branch' => null,
                        'drawer_name' => $isReceivedCheque ? $contact->name : ($v['tenant_name'] ?? t('المنشأة')),
                        'beneficiary' => $isReceivedCheque ? ($v['tenant_name'] ?? t('المنشأة')) : $contact->name,
                        'amount' => $scAmount,
                        'due_date' => !empty($sc['due_date']) ? $sc['due_date'] : $date,
                        'status' => 'under_collection',
                        'notes' => t('شيك مرتبط بالفاتورة :no', ['no' => $invoiceNo]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // QA-050: Record 3-way matching override or matched status on GRN
            if ($threeWayContext !== null) {
                if (!empty($threeWayContext['grn_id'])) {
                    DB::table('goods_receipt_notes')
                        ->where('tenant_id', $tenantId)
                        ->where('id', (int) $threeWayContext['grn_id'])
                        ->update([
                            'matching_status' => $threeWayContext['override'] ? 'approved_with_exception' : 'matched',
                            'updated_at' => now(),
                        ]);
                }
                if ($threeWayContext['override']) {
                    AuditService::log(
                        'invoice.three_way_override',
                        'invoice',
                        $invoiceId,
                        null,
                        [
                            'invoice_no' => $invoiceNo,
                            'po_id' => $threeWayContext['po_id'],
                            'grn_id' => $threeWayContext['grn_id'],
                            'variance' => $threeWayContext['variance'],
                            'approved_by' => session('active_user_id'),
                        ],
                        $threeWayContext['override_reason'],
                        $tenantId
                    );
                }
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
        $isReceipt = $v['type'] === 'receipt';
        $baseCurrency = $tenant->currency ?? 'JOD';
        $currency = strtoupper(trim((string) ($v['currency'] ?? $baseCurrency))) ?: $baseCurrency;
        $exchangeRate = max(0.0001, (float) ($v['exchange_rate'] ?? 1.0));
        $costCenterId = !empty($v['cost_center_id']) ? (int) $v['cost_center_id'] : null;

        // Detect multi-leg / split payment mode (QA-016, QA-017, QA-041)
        $hasMultiLeg = array_key_exists('cash_amount', $v)
            || array_key_exists('cheques', $v)
            || array_key_exists('card_amount', $v)
            || array_key_exists('endorsed_cheque_ids', $v);

        $rawCheques = is_array($v['cheques'] ?? null) ? $v['cheques'] : [];
        $normalizedCheques = [];
        $chequesTotalBase = 0.0;
        foreach ($rawCheques as $chq) {
            if (!is_array($chq)) {
                continue;
            }
            $chqAmt = (float) ($chq['amount'] ?? 0);
            if ($chqAmt <= 0) {
                continue;
            }
            $chqCurr = strtoupper(trim((string) ($chq['currency'] ?? $currency))) ?: $currency;
            $chqRate = isset($chq['exchange_rate']) && is_numeric($chq['exchange_rate']) && (float) $chq['exchange_rate'] > 0
                ? (float) $chq['exchange_rate']
                : ($chqCurr === $baseCurrency ? 1.0 : $exchangeRate);
            $chqBase = Money::round($chqAmt * $chqRate);
            if ($chqBase <= 0) {
                continue;
            }
            $normalizedCheques[] = [
                'cheque_no' => trim((string) ($chq['no'] ?? $chq['cheque_no'] ?? '')),
                'bank_name' => trim((string) ($chq['bank'] ?? $chq['bank_name'] ?? '')) ?: t('بنك غير محدد'),
                'account_no' => trim((string) ($chq['account'] ?? $chq['acc'] ?? $chq['account_no'] ?? '')),
                'due_date' => !empty($chq['due_date'] ?? $chq['due'] ?? null) ? (string) ($chq['due_date'] ?? $chq['due']) : $date,
                'currency' => $chqCurr,
                'exchange_rate' => $chqRate,
                'amount' => Money::round($chqAmt),
                'amount_base' => $chqBase,
                'statement' => trim((string) ($chq['statement'] ?? $chq['notes'] ?? '')),
                'branch' => trim((string) ($chq['branch'] ?? '')) ?: null,
            ];
            $chequesTotalBase = Money::round($chequesTotalBase + $chqBase);
        }

        $cashBase = 0.0;
        $cardBase = 0.0;
        if ($hasMultiLeg) {
            $cashRaw = max(0.0, (float) ($v['cash_amount'] ?? 0));
            $cardRaw = max(0.0, (float) ($v['card_amount'] ?? 0));
            $cashBase = Money::round($cashRaw * $exchangeRate);
            $cardBase = Money::round($cardRaw * $exchangeRate);
        } else {
            $legacyAmount = Money::round((float) ($v['amount'] ?? 0) * $exchangeRate);
            if ($legacyAmount <= 0) {
                throw new AccountingException(t('مبلغ السند يجب أن يكون أكبر من صفر.'));
            }
        }

        return DB::transaction(function () use (
            $tenant,
            $tenantId,
            $v,
            $date,
            $isReceipt,
            $baseCurrency,
            $currency,
            $exchangeRate,
            $costCenterId,
            $hasMultiLeg,
            $normalizedCheques,
            $chequesTotalBase,
            $cashBase,
            $cardBase
        ) {
            PeriodGuard::assertOpen($date, $tenantId);

            $contact = null;
            if (!empty($v['contact_id'])) {
                $contact = DB::table('contacts')->where('tenant_id', $tenantId)->where('id', (int) $v['contact_id'])->first();
                if (!$contact) {
                    throw new AccountingException(t('جهة الاتصال غير موجودة في هذه الشركة.'));
                }
                $v['contact_name'] = $contact->name;
            } elseif (!empty($v['contact_name'])) {
                $contact = DB::table('contacts')->where('tenant_id', $tenantId)->where('name', $v['contact_name'])->first();
            }

            // QA-016: Resolve explicit debit_account_id for payment vouchers (strict tenant ownership!)
            $debitAccount = null;
            if (!$isReceipt && !empty($v['debit_account_id'])) {
                $debitAccount = DB::table('accounts')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $v['debit_account_id'])
                    ->first();
                if (!$debitAccount) {
                    throw new AccountingException(t('حساب الصرف المحدد غير موجود في دليل حسابات المنشأة.'));
                }
                if (empty($v['contact_name'])) {
                    $v['contact_name'] = '[' . $debitAccount->code . '] ' . $debitAccount->name;
                }
            }

            // QA-041: Resolve optional card_bank_account_id (strict tenant ownership)
            $cardBankAccount = null;
            if ($cardBase > 0 && !empty($v['card_bank_account_id'])) {
                $cardBankAccount = DB::table('accounts')
                    ->where('tenant_id', $tenantId)
                    ->where('id', (int) $v['card_bank_account_id'])
                    ->first();
                if (!$cardBankAccount) {
                    throw new AccountingException(t('حساب البنك المحدد لبطاقة الائتمان غير موجود في هذه المنشأة.'));
                }
            }

            // QA-041: Resolve endorsed received cheques on payment vouchers (strict tenant ownership)
            $endorsedCheques = collect();
            $endorsedTotalBase = 0.0;
            $endorsedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($v['endorsed_cheque_ids'] ?? [])))));
            if (!$isReceipt && !empty($endorsedIds)) {
                $endorsedCheques = DB::table('cheques')
                    ->where('tenant_id', $tenantId)
                    ->where('type', 'received')
                    ->whereIn('id', $endorsedIds)
                    ->whereIn('status', ['under_collection', 'deposited', 'received', 'in_safe'])
                    ->lockForUpdate()
                    ->get();
                if ($endorsedCheques->count() !== count($endorsedIds)) {
                    throw new AccountingException(t('أحد الشيكات المختارة للتجيير غير صالح أو تم تحصيله/تجييره مسبقاً.'));
                }
                foreach ($endorsedCheques as $ec) {
                    $endorsedTotalBase = Money::round($endorsedTotalBase + (float) $ec->amount);
                }
            }

            $amount = $hasMultiLeg
                ? Money::round($cashBase + $cardBase + $chequesTotalBase + $endorsedTotalBase)
                : Money::round((float) ($v['amount'] ?? 0) * $exchangeRate);

            if ($amount <= 0) {
                throw new AccountingException(t('مبلغ السند يجب أن يكون أكبر من صفر.'));
            }

            $requestedNo = isset($v['voucher_no']) ? trim((string) $v['voucher_no']) : '';
            if ($requestedNo !== '' && !DB::table('vouchers')->where('tenant_id', $tenantId)->where('voucher_no', $requestedNo)->exists()) {
                $voucherNo = $requestedNo;
            } else {
                $voucherNo = $this->numbers->next($tenantId, $isReceipt ? 'receipt' : 'payment', $date);
            }

            // Determine effective payment_type stored on vouchers row
            $firstCheque = $normalizedCheques[0] ?? null;
            if ($hasMultiLeg) {
                $hasAnyCheque = $chequesTotalBase > 0 || $endorsedTotalBase > 0;
                if ($hasAnyCheque) {
                    $effectivePaymentType = 'cheque';
                } elseif ($cardBase > 0 && $cashBase <= 0) {
                    $effectivePaymentType = 'bank_transfer';
                } else {
                    $effectivePaymentType = ($v['payment_type'] ?? 'cash') === 'bank_transfer' ? 'bank_transfer' : 'cash';
                }
            } else {
                $effectivePaymentType = (string) ($v['payment_type'] ?? 'cash');
            }

            $voucherId = DB::table('vouchers')->insertGetId([
                'tenant_id' => $tenantId,
                'voucher_no' => $voucherNo,
                'type' => $v['type'],
                'date' => $date,
                'contact_name' => $v['contact_name'],
                'amount' => $amount,
                'currency' => $baseCurrency,
                'payment_type' => $effectivePaymentType,
                'bank_name' => $firstCheque['bank_name'] ?? ($v['bank_name'] ?? null),
                'cheque_no' => $firstCheque['cheque_no'] ?? ($v['cheque_no'] ?? null),
                'cheque_due_date' => $firstCheque['due_date'] ?? ($v['cheque_due_date'] ?? null),
                'cheque_status' => $effectivePaymentType === 'cheque' ? 'under_collection' : null,
                'statement' => $v['statement'],
                'document_status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Build balanced double-entry GL lines
            $lines = [];
            if ($hasMultiLeg) {
                $cashRole = (($v['payment_type'] ?? 'cash') === 'bank_transfer') ? 'bank' : 'cash';
                if ($isReceipt) {
                    if ($cashBase > 0) {
                        $lines[] = [
                            'role' => $cashRole,
                            'debit' => $cashBase,
                            'description' => $v['statement'],
                            'cost_center_id' => $costCenterId,
                        ];
                    }
                    if ($cardBase > 0) {
                        $cardLine = [
                            'debit' => $cardBase,
                            'description' => trim(t('بطاقة ائتمان') . ' ' . ($v['card_ref'] ?? '')),
                            'cost_center_id' => $costCenterId,
                        ];
                        if ($cardBankAccount) {
                            $cardLine['account_id'] = (int) $cardBankAccount->id;
                        } else {
                            $cardLine['role'] = 'bank';
                        }
                        $lines[] = $cardLine;
                    }
                    if ($chequesTotalBase > 0) {
                        $lines[] = [
                            'role' => 'cheques_in',
                            'debit' => $chequesTotalBase,
                            'description' => t('شيكات برسم التحصيل') . ' — ' . $voucherNo,
                            'cost_center_id' => $costCenterId,
                        ];
                    }
                    $lines[] = [
                        'role' => 'receivable',
                        'credit' => $amount,
                        'description' => $v['contact_name'],
                        'cost_center_id' => $costCenterId,
                    ];
                } else {
                    // Payment voucher: debit selected GL account (QA-016) or payable fallback
                    $debitLine = [
                        'debit' => $amount,
                        'description' => $v['contact_name'],
                        'cost_center_id' => $costCenterId,
                    ];
                    if ($debitAccount) {
                        $debitLine['account_id'] = (int) $debitAccount->id;
                    } else {
                        $debitLine['role'] = 'payable';
                    }
                    $lines[] = $debitLine;

                    if ($cashBase > 0) {
                        $lines[] = [
                            'role' => $cashRole,
                            'credit' => $cashBase,
                            'description' => $v['statement'],
                            'cost_center_id' => $costCenterId,
                        ];
                    }
                    if ($cardBase > 0) {
                        $cardDesc = trim(t('دفع ببطاقة') . ' ' . ($v['card_type'] ?? '') . ' ' . ($v['card_ref'] ?? ''));
                        $cardLine = [
                            'credit' => $cardBase,
                            'description' => $cardDesc ?: $v['statement'],
                            'cost_center_id' => $costCenterId,
                        ];
                        if ($cardBankAccount) {
                            $cardLine['account_id'] = (int) $cardBankAccount->id;
                        } else {
                            $cardLine['role'] = 'bank';
                        }
                        $lines[] = $cardLine;
                    }
                    if ($chequesTotalBase > 0) {
                        $lines[] = [
                            'role' => 'cheques_out',
                            'credit' => $chequesTotalBase,
                            'description' => t('شيكات صادرة') . ' — ' . $voucherNo,
                            'cost_center_id' => $costCenterId,
                        ];
                    }
                    if ($endorsedTotalBase > 0) {
                        $lines[] = [
                            'role' => 'cheques_in',
                            'credit' => $endorsedTotalBase,
                            'description' => t('تجيير شيكات واردة') . ' — ' . $voucherNo,
                            'cost_center_id' => $costCenterId,
                        ];
                    }
                }
            } else {
                $settle = match ($effectivePaymentType) {
                    'cash' => 'cash',
                    'bank_transfer', 'card' => 'bank',
                    default => $isReceipt ? 'cheques_in' : 'cheques_out',
                };
                if ($isReceipt) {
                    $lines = [
                        ['role' => $settle, 'debit' => $amount, 'description' => $v['statement'], 'cost_center_id' => $costCenterId],
                        ['role' => 'receivable', 'credit' => $amount, 'description' => $v['contact_name'], 'cost_center_id' => $costCenterId],
                    ];
                } else {
                    $debitLine = $debitAccount
                        ? ['account_id' => (int) $debitAccount->id, 'debit' => $amount, 'description' => $v['contact_name'], 'cost_center_id' => $costCenterId]
                        : ['role' => 'payable', 'debit' => $amount, 'description' => $v['contact_name'], 'cost_center_id' => $costCenterId];
                    $lines = [
                        $debitLine,
                        ['role' => $settle, 'credit' => $amount, 'description' => $v['statement'], 'cost_center_id' => $costCenterId],
                    ];
                }
            }

            $entryId = $this->journals->post($tenantId, $date, ($isReceipt ? 'سند قبض ' : 'سند صرف ') . "{$voucherNo} - {$v['contact_name']}", $lines, [
                'source_type' => 'voucher', 'source_id' => $voucherId, 'posting_key' => "voucher:{$voucherId}",
            ]);

            DocumentLifecycleService::markPosted($tenantId, 'vouchers', $voucherId);

            // QA-016 & QA-017: Persist real `cheques` + `voucher_cheques` + `cheque_movements` rows!
            $hasChequesTable = \Illuminate\Support\Facades\Schema::hasTable('cheques');
            $hasVoucherChequesTable = \Illuminate\Support\Facades\Schema::hasTable('voucher_cheques');
            $hasChequeMovementsTable = \Illuminate\Support\Facades\Schema::hasTable('cheque_movements');

            // Legacy single cheque submitted via payment_type=cheque without cheques[] array
            if (empty($normalizedCheques) && $effectivePaymentType === 'cheque' && !empty($v['cheque_no'])) {
                $normalizedCheques[] = [
                    'cheque_no' => trim((string) $v['cheque_no']),
                    'bank_name' => trim((string) ($v['bank_name'] ?? '')) ?: t('بنك غير محدد'),
                    'account_no' => '',
                    'due_date' => !empty($v['cheque_due_date']) ? (string) $v['cheque_due_date'] : $date,
                    'currency' => $baseCurrency,
                    'exchange_rate' => 1.0,
                    'amount' => $amount,
                    'amount_base' => $amount,
                    'statement' => (string) ($v['statement'] ?? ''),
                    'branch' => null,
                ];
            }

            foreach ($normalizedCheques as $idx => $chq) {
                $chqNo = $chq['cheque_no'] !== '' ? $chq['cheque_no'] : ($voucherNo . '-CHQ-' . ($idx + 1));
                $chqType = $isReceipt ? 'received' : 'issued';
                $drawer = $isReceipt ? $v['contact_name'] : ($tenant->name ?? t('المنشأة'));
                $beneficiary = $isReceipt ? ($tenant->name ?? t('المنشأة')) : $v['contact_name'];
                $chqNotes = trim($voucherNo . ($chq['statement'] !== '' ? ' - ' . $chq['statement'] : ''));

                if ($hasChequesTable) {
                    $chequeId = DB::table('cheques')->insertGetId([
                        'tenant_id' => $tenantId,
                        'cheque_no' => $chqNo,
                        'type' => $chqType,
                        'bank_name' => $chq['bank_name'],
                        'branch' => $chq['branch'],
                        'drawer_name' => $drawer,
                        'beneficiary' => $beneficiary,
                        'amount' => $chq['amount_base'],
                        'due_date' => $chq['due_date'],
                        'status' => 'under_collection',
                        'notes' => $chqNotes,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    if ($hasChequeMovementsTable) {
                        DB::table('cheque_movements')->insert([
                            'tenant_id' => $tenantId,
                            'cheque_id' => $chequeId,
                            'event' => 'issued',
                            'from_status' => null,
                            'to_status' => 'under_collection',
                            'amount' => $chq['amount_base'],
                            'action_date' => $date,
                            'journal_entry_id' => $entryId,
                            'notes' => $chqNotes,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                if ($hasVoucherChequesTable) {
                    DB::table('voucher_cheques')->insert([
                        'voucher_id' => $voucherId,
                        'cheque_no' => $chqNo,
                        'bank_name' => $chq['bank_name'],
                        'account_no' => $chq['account_no'] ?: null,
                        'due_date' => $chq['due_date'],
                        'currency' => $chq['currency'],
                        'exchange_rate' => $chq['exchange_rate'],
                        'amount' => $chq['amount'],
                        'amount_base' => $chq['amount_base'],
                        'status' => 'under_collection',
                        'statement' => $chq['statement'] ?: $v['statement'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // QA-041: Mark endorsed received cheques as endorsed with audit movement
            foreach ($endorsedCheques as $ec) {
                $fromStatus = (string) $ec->status;
                $endorseNote = trim(($ec->notes ? $ec->notes . ' | ' : '') . t('مجيّر بموجب سند الصرف :no إلى :payee', ['no' => $voucherNo, 'payee' => $v['contact_name']]));
                DB::table('cheques')->where('tenant_id', $tenantId)->where('id', $ec->id)->update([
                    'status' => 'endorsed',
                    'notes' => $endorseNote,
                    'updated_at' => now(),
                ]);
                if ($hasChequeMovementsTable) {
                    DB::table('cheque_movements')->insert([
                        'tenant_id' => $tenantId,
                        'cheque_id' => $ec->id,
                        'event' => 'endorsed',
                        'from_status' => $fromStatus,
                        'to_status' => 'endorsed',
                        'amount' => (float) $ec->amount,
                        'action_date' => $date,
                        'journal_entry_id' => $entryId,
                        'notes' => $endorseNote,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            if ($contact && (!$debitAccount || $debitAccount->type === 'liability')) {
                $delta = $this->contactVoucherDelta((string) ($contact->type ?? ($isReceipt ? 'customer' : 'supplier')), (string) $v['type'], $amount);
                $this->applyContactBalanceDelta((int) $contact->id, $delta);
            }

            AuditService::log('voucher.created', 'voucher', $voucherId, null,
                ['voucher_no' => $voucherNo, 'type' => $v['type'], 'amount' => $amount, 'cheques_count' => count($normalizedCheques), 'endorsed_count' => $endorsedCheques->count()], null, $tenantId);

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
    private function calculate(int $tenantId, array $items, float $ratePct, bool $inclusive, float $docDiscount, string $type = 'sale'): array
    {
        $rows = [];
        $grossTotal = 0;
        $hasLineDiscountInput = false;
        $sumLineDiscFils = 0;
        $postLineGrossTotal = 0;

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

            // QA-018: Per-line discount_pct applied BEFORE per-line VAT
            $lineDiscFils = 0;
            if (isset($it['discount_pct']) && $it['discount_pct'] !== '' && is_numeric($it['discount_pct'])) {
                $hasLineDiscountInput = true;
                $pct = max(0.0, min(100.0, (float) $it['discount_pct']));
                $lineDiscFils = (int) round($gross * ($pct / 100));
            } elseif (isset($it['discount_amount']) && $it['discount_amount'] !== '' && is_numeric($it['discount_amount'])) {
                $hasLineDiscountInput = true;
                $lineDiscFils = min($gross, max(0, Money::toFils((float) $it['discount_amount'])));
            }
            $sumLineDiscFils += $lineDiscFils;
            $postLineGross = $gross - $lineDiscFils;
            $postLineGrossTotal += $postLineGross;

            $product = $this->inventory->findProduct($tenantId, $it);
            // A typed code that matches no item is a typo, not a service line: refuse it
            // instead of posting a sale that never relieves stock.
            if ($product === null && trim((string) ($it['code'] ?? '')) !== '') {
                throw new AccountingException(t('الصنف ذو الرمز :code غير موجود في هذا المستودع.', ['code' => trim((string) $it['code'])]));
            }

            $rows[] = [
                'it' => $it,
                'qty' => $qty,
                'price' => $price,
                'gross' => $gross,
                'line_disc' => $lineDiscFils,
                'post_line_gross' => $postLineGross,
                'product' => $product,
            ];
        }
        if ($grossTotal <= 0) {
            throw new AccountingException(t('إجمالي الفاتورة يجب أن يكون أكبر من صفر.'));
        }

        // Only allocate document-level discount pro-rata if no per-line discounts were supplied,
        // or if an extra header discount beyond the sum of line discounts was explicitly supplied.
        $rawDocDiscFils = min(max(Money::toFils($docDiscount), 0), $grossTotal);
        if ($hasLineDiscountInput) {
            $extraDocDiscFils = ($rawDocDiscFils > $sumLineDiscFils + 2)
                ? min($postLineGrossTotal, $rawDocDiscFils - $sumLineDiscFils)
                : 0;
        } else {
            $extraDocDiscFils = $rawDocDiscFils;
        }

        $allocatedExtra = 0;
        $totalDiscFils = 0;
        $n = count($rows);
        $netTotal = $taxTotal = $grandTotal = 0;
        $lines = [];
        foreach ($rows as $idx => $r) {
            if ($extraDocDiscFils > 0 && $postLineGrossTotal > 0) {
                $extraLineDisc = $idx === $n - 1
                    ? $extraDocDiscFils - $allocatedExtra
                    : (int) floor($extraDocDiscFils * $r['post_line_gross'] / $postLineGrossTotal);
                $allocatedExtra += $extraLineDisc;
            } else {
                $extraLineDisc = 0;
            }

            $disc = min($r['gross'], $r['line_disc'] + $extraLineDisc);
            $totalDiscFils += $disc;
            $base = $r['gross'] - $disc;

            // Support line-item specific tax rate if provided (e.g. 0% exempt, 4%, 8%, 16%)
            // Otherwise fallback to tenant default tax rate
            $itemTaxRate = isset($r['it']['tax_rate']) && $r['it']['tax_rate'] !== '' && is_numeric($r['it']['tax_rate'])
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

            // QA-049: Enforce sell_below_cost_action=prevent ONLY on sales (never block purchase bills!)
            if ($r['product']
                && $type === 'sale'
                && InventoryService::pref('sell_below_cost_action', 'warning', $tenantId) === 'prevent'
                && ($net / 1000) / $r['qty'] < (float) $r['product']->cost_price - 0.0005) {
                throw new AccountingException(t('لا يسمح بالبيع بأقل من التكلفة للصنف (:product) حسب إعدادات النظام.', ['product' => $r['product']->name]));
            }

            $lines[] = [
                'product' => $r['product'],
                'name' => $r['it']['name'] ?? ($r['product']->name ?? 'بند'),
                'unit' => $r['it']['unit'] ?? 'قطعة',
                'qty' => $r['qty'], 'price' => Money::round($r['price']),
                'tax_rate' => $itemTaxRate,
                'tax_classification' => $r['it']['tax_classification'] ?? null,
                'discount' => Money::fromFils($disc), 'net' => Money::fromFils($net),
                'tax' => Money::fromFils($tax), 'total' => Money::fromFils($total),
                'batch_no' => $r['it']['batch_no'] ?? null,
                'serials' => $r['it']['serials'] ?? null,
                'expiry_date' => !empty($r['it']['expiry_date']) ? $r['it']['expiry_date'] : null,
            ];
        }

        return [
            'lines' => $lines, 'discount' => Money::fromFils($totalDiscFils),
            'net' => Money::fromFils($netTotal), 'tax' => Money::fromFils($taxTotal), 'grand' => Money::fromFils($grandTotal),
        ];
    }

    /**
     * QA-050: Validate PO/GRN 3-way matching on PO/GRN-linked purchase bills.
     * Returns metadata for post-insert GRN update & audited override logging.
     *
     * @return array{po_id:?int,grn_id:?int,variance:float,override:bool,override_reason:?string}|null
     */
    private function validateThreeWayMatching(int $tenantId, array $v, array $calc): ?array
    {
        $poId = !empty($v['purchase_order_id']) ? (int) $v['purchase_order_id'] : null;
        $grnId = !empty($v['grn_id']) ? (int) $v['grn_id'] : null;

        $po = null;
        $grn = null;

        if ($grnId !== null) {
            $grn = DB::table('goods_receipt_notes')
                ->where('tenant_id', $tenantId)
                ->where('id', $grnId)
                ->first();
            if (!$grn) {
                throw new AccountingException(t('سند الاستلام (GRN) المحدد غير موجود في هذه المنشأة.'));
            }
            if ($poId === null && !empty($grn->purchase_order_id)) {
                $poId = (int) $grn->purchase_order_id;
            }
        }

        if ($poId !== null) {
            $po = DB::table('purchase_orders')
                ->where('tenant_id', $tenantId)
                ->where('id', $poId)
                ->first();
            if (!$po) {
                throw new AccountingException(t('أمر الشراء (PO) المحدد غير موجود في هذه المنشأة.'));
            }
            if ($grn === null) {
                $grn = DB::table('goods_receipt_notes')
                    ->where('tenant_id', $tenantId)
                    ->where('purchase_order_id', $poId)
                    ->orderByDesc('id')
                    ->first();
                if ($grn) {
                    $grnId = (int) $grn->id;
                }
            }
        }

        $invGrand = Money::round((float) $calc['grand']);
        $variance = 0.0;
        if ($grn !== null) {
            $grnVar = Money::round($invGrand - (float) $grn->total_received_value);
            if (abs($grnVar) > abs($variance)) {
                $variance = $grnVar;
            }
        }
        if ($po !== null) {
            $poVar = Money::round($invGrand - (float) $po->total_amount);
            if (abs($poVar) > abs($variance)) {
                $variance = $poVar;
            }
        }

        $hasVariance = abs($variance) >= 0.005;
        $overrideFlag = !empty($v['three_way_matching_override']);
        $overrideReason = trim((string) ($v['three_way_override_reason'] ?? $v['override_reason'] ?? ''));

        if ($hasVariance) {
            if (!$overrideFlag || mb_strlen($overrideReason) < 5) {
                throw new AccountingException(t('فشل التدقيق الثلاثي (3-Way Matching): يوجد فارق بقيمة :variance مقارنة بأمر الشراء/سند الاستلام. يتطلب الترحيل موافقة استثنائية مع سبب موثق.', [
                    'variance' => number_format($variance, 3),
                ]));
            }
        }

        return [
            'po_id' => $poId,
            'grn_id' => $grnId,
            'variance' => $variance,
            'override' => $hasVariance && $overrideFlag,
            'override_reason' => $hasVariance && $overrideFlag ? $overrideReason : null,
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
