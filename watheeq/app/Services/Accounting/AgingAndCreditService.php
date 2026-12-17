<?php

namespace App\Services\Accounting;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AgingAndCreditService
{
    public static function bucket(string $dueDate, string $asOfDate): string
    {
        $days = Carbon::parse($dueDate)->diffInDays(Carbon::parse($asOfDate), false);

        if ($days <= 0) {
            return 'current';
        }
        if ($days <= 30) {
            return '1_30';
        }
        if ($days <= 60) {
            return '31_60';
        }
        if ($days <= 90) {
            return '61_90';
        }
        return '90_plus';
    }

    public static function checkCreditLimit(float $currentBalance, float $newAmount, float $creditLimit): void
    {
        if ($creditLimit > 0 && ($currentBalance + $newAmount) > $creditLimit) {
            throw new AccountingException(t('تجاوز حد الائتمان المسموح به للعميل.'));
        }
    }

    /**
     * Build a chronological, 3-decimal JOD statement of account for a contact.
     * Excludes reversed invoices & vouchers, classifies purchase bills as Supplier Bills (Credit -),
     * and guarantees the running balance end matches the closing balance.
     *
     * @param array{from?:?string,to?:?string,include_opening?:bool,show_invoices?:bool,show_vouchers?:bool} $options
     * @return array{rows:array<int,object>,opening_balance:float,total_debit:float,total_credit:float,closing_balance:float,is_supplier:bool}
     */
    public static function statementForContact(int $tenantId, object $contact, array $options = []): array
    {
        $from = !empty($options['from']) ? (string) $options['from'] : null;
        $to = !empty($options['to']) ? (string) $options['to'] : null;
        $includeOpening = $options['include_opening'] ?? true;
        $showInvoices = $options['show_invoices'] ?? true;
        $showVouchers = $options['show_vouchers'] ?? true;
        $isSupplier = ($contact->type ?? 'customer') === 'supplier';

        $invoices = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('contact_id', $contact->id)
            ->whereNull('reversed_at')
            ->where(function ($q) {
                $q->whereNull('status')->orWhereNotIn('status', ['reversed', 'cancelled', 'void']);
            })
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $vouchers = DB::table('vouchers')
            ->where('tenant_id', $tenantId)
            ->where('contact_name', $contact->name)
            ->whereNull('reversed_at')
            ->where(function ($q) {
                $q->whereNull('document_status')->orWhere('document_status', '!=', 'reversed');
            })
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        // Pair cash/card `paid` invoices with matching vouchers (if any) so self-settled
        // PostingService cash/card invoices do not drift from contact balance.
        $matchedVoucherIds = [];
        $allEvents = [];

        if ($showInvoices) {
            foreach ($invoices as $inv) {
                $type = (string) ($inv->type ?? 'sale');
                $amount = Money::round((float) ($inv->grand_total ?? 0));

                [$label, $badge, $debit, $credit, $expectedVoucherType] = match ($type) {
                    'purchase' => [
                        t('فاتورة مشتريات'),
                        'bg-purple-100 text-purple-800',
                        0.0,
                        $amount,
                        'payment',
                    ],
                    'return_sale', 'sale_return' => [
                        t('مردودات مبيعات'),
                        'bg-amber-100 text-amber-800',
                        0.0,
                        $amount,
                        'payment',
                    ],
                    'return_purchase', 'purchase_return' => [
                        t('مردودات مشتريات'),
                        'bg-teal-100 text-teal-800',
                        $amount,
                        0.0,
                        'receipt',
                    ],
                    default => [
                        t('فاتورة مبيعات'),
                        'bg-blue-100 text-blue-800',
                        $amount,
                        0.0,
                        'receipt',
                    ],
                };

                $allEvents[] = [
                    'date' => (string) $inv->date,
                    'sort_order' => 1,
                    'id' => (int) $inv->id,
                    'ref' => (string) $inv->invoice_no,
                    'type' => $type,
                    'label' => $label,
                    'badge' => $badge,
                    'description' => $inv->notes ?: ($type === 'purchase' ? t('إصدار فاتورة مشتريات ضريبية') : t('إصدار فاتورة مبيعات ضريبية')),
                    'debit' => $debit,
                    'credit' => $credit,
                ];

                $effectiveMethod = (($inv->settlement_type ?? null) === 'bank_transfer')
                    ? 'bank_transfer'
                    : (string) ($inv->payment_method ?? '');
                $isPaidImmediate = ($inv->status ?? '') === 'paid'
                    && in_array($effectiveMethod, ['cash', 'card', 'bank_transfer'], true);

                if ($isPaidImmediate && $amount > 0) {
                    $matched = null;
                    foreach ($vouchers as $v) {
                        if (isset($matchedVoucherIds[$v->id])) {
                            continue;
                        }
                        if ($v->type === $expectedVoucherType
                            && abs(Money::round((float) $v->amount) - $amount) < 0.001) {
                            $matched = $v;
                            break;
                        }
                    }

                    if ($matched) {
                        $matchedVoucherIds[$matched->id] = true;
                    } elseif ($showVouchers) {
                        $methodTxt = match ($effectiveMethod) {
                            'card' => t('بطاقة'),
                            'bank_transfer' => t('تحويل بنكي'),
                            default => t('نقداً'),
                        };
                        $allEvents[] = [
                            'date' => (string) $inv->date,
                            'sort_order' => 2,
                            'id' => (int) $inv->id,
                            'ref' => (string) $inv->invoice_no,
                            'type' => 'immediate_settlement',
                            'label' => t('سداد فوري'),
                            'badge' => 'bg-emerald-100 text-emerald-800',
                            'description' => t('تسوية فورية (:method)', ['method' => $methodTxt]),
                            'debit' => $credit,
                            'credit' => $debit,
                        ];
                    }
                }
            }
        }

        if ($showVouchers) {
            foreach ($vouchers as $vch) {
                $amount = Money::round((float) ($vch->amount ?? 0));
                $isReceipt = ($vch->type ?? 'receipt') === 'receipt';

                $allEvents[] = [
                    'date' => (string) $vch->date,
                    'sort_order' => 3,
                    'id' => (int) $vch->id,
                    'ref' => (string) $vch->voucher_no,
                    'type' => (string) $vch->type,
                    'label' => $isReceipt ? t('سند قبض مالي') : t('سند صرف مالي'),
                    'badge' => $isReceipt ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800',
                    'description' => (string) ($vch->statement ?? ''),
                    'debit' => $isReceipt ? 0.0 : $amount,
                    'credit' => $isReceipt ? $amount : 0.0,
                ];
            }
        }

        usort($allEvents, static function (array $a, array $b): int {
            return [$a['date'], $a['sort_order'], $a['id']] <=> [$b['date'], $b['sort_order'], $b['id']];
        });

        $openingFils = 0;
        $periodEvents = [];
        foreach ($allEvents as $ev) {
            if ($from !== null && $ev['date'] < $from) {
                if ($includeOpening) {
                    $dFils = Money::toFils($ev['debit']);
                    $cFils = Money::toFils($ev['credit']);
                    $openingFils += $isSupplier ? ($cFils - $dFils) : ($dFils - $cFils);
                }
                continue;
            }
            if ($to !== null && $ev['date'] > $to) {
                continue;
            }
            $periodEvents[] = $ev;
        }

        $runningFils = $openingFils;
        $totalDebitFils = 0;
        $totalCreditFils = 0;
        $rows = [];

        foreach ($periodEvents as $ev) {
            $dFils = Money::toFils($ev['debit']);
            $cFils = Money::toFils($ev['credit']);
            $totalDebitFils += $dFils;
            $totalCreditFils += $cFils;
            $runningFils += $isSupplier ? ($cFils - $dFils) : ($dFils - $cFils);

            $rows[] = (object) [
                'date' => $ev['date'],
                'ref' => $ev['ref'],
                'type' => $ev['type'],
                'label' => $ev['label'],
                'badge' => $ev['badge'],
                'description' => $ev['description'],
                'debit' => Money::fromFils($dFils),
                'credit' => Money::fromFils($cFils),
                'running_balance' => Money::fromFils($runningFils),
            ];
        }

        return [
            'rows' => $rows,
            'opening_balance' => Money::fromFils($openingFils),
            'total_debit' => Money::fromFils($totalDebitFils),
            'total_credit' => Money::fromFils($totalCreditFils),
            'closing_balance' => Money::fromFils($runningFils),
            'is_supplier' => $isSupplier,
        ];
    }

    /**
     * Compute AR/AP aging buckets for a tenant, excluding reversed documents and
     * applying unapplied vouchers / return notes / opposite-side bills in FIFO order.
     *
     * @return array{agingData:array<int,array<string,mixed>>,grandTotals:array<string,float>}
     */
    public static function buildContactAging(int $tenantId, string $type = 'customer', ?string $asOfDate = null): array
    {
        $asOfDate = $asOfDate ?: date('Y-m-d');
        $today = new \DateTime($asOfDate);

        $contacts = DB::table('contacts')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($type) {
                if ($type === 'customer') {
                    $q->whereIn('type', ['customer', 'both']);
                } else {
                    $q->whereIn('type', ['supplier', 'both']);
                }
            })
            ->orderBy('id')
            ->get();

        $agingData = [];
        $grandTotals = [
            'current' => 0.0,
            'days_30' => 0.0,
            'days_60' => 0.0,
            'days_90' => 0.0,
            'days_120_plus' => 0.0,
            'total' => 0.0,
        ];

        $primaryInvType = $type === 'customer' ? 'sale' : 'purchase';
        $contraInvTypes = $type === 'customer' ? ['return_sale', 'sale_return', 'purchase'] : ['return_purchase', 'purchase_return', 'sale'];
        $sameSideReturnTypes = $type === 'customer' ? ['return_purchase', 'purchase_return'] : ['return_sale', 'sale_return'];
        $settleVoucherType = $type === 'customer' ? 'receipt' : 'payment';
        $contraVoucherType = $type === 'customer' ? 'payment' : 'receipt';

        foreach ($contacts as $c) {
            $invoices = DB::table('invoices')
                ->where('tenant_id', $tenantId)
                ->where('contact_id', $c->id)
                ->whereNull('reversed_at')
                ->where(function ($q) {
                    $q->whereNull('status')->orWhereNotIn('status', ['reversed', 'cancelled', 'void']);
                })
                ->orderBy('date')
                ->orderBy('id')
                ->get();

            $vouchers = DB::table('vouchers')
                ->where('tenant_id', $tenantId)
                ->where('contact_name', $c->name)
                ->whereNull('reversed_at')
                ->where(function ($q) {
                    $q->whereNull('document_status')->orWhere('document_status', '!=', 'reversed');
                })
                ->orderBy('date')
                ->orderBy('id')
                ->get();

            // Match vouchers that already settled `paid` cash/card invoices so they don't reduce open invoices twice
            $consumedVoucherIds = [];
            foreach ($invoices as $inv) {
                if (($inv->status ?? '') === 'paid' && $inv->type === $primaryInvType) {
                    $amt = Money::round((float) $inv->grand_total);
                    foreach ($vouchers as $v) {
                        if (!isset($consumedVoucherIds[$v->id]) && $v->type === $settleVoucherType
                            && abs(Money::round((float) $v->amount) - $amt) < 0.001) {
                            $consumedVoucherIds[$v->id] = true;
                            break;
                        }
                    }
                }
            }

            // Open primary invoices (oldest first for FIFO settlement)
            $openInvoices = [];
            foreach ($invoices as $inv) {
                if ($inv->type === $primaryInvType && ($inv->status ?? '') !== 'paid') {
                    $openInvoices[] = [
                        'date' => (string) $inv->date,
                        'amount_fils' => Money::toFils((float) $inv->grand_total),
                    ];
                }
            }

            // Credits that reduce open receivables/payables
            $creditPoolFils = 0;
            foreach ($vouchers as $v) {
                if (isset($consumedVoucherIds[$v->id])) {
                    continue;
                }
                $fils = Money::toFils((float) $v->amount);
                if ($v->type === $settleVoucherType) {
                    $creditPoolFils += $fils;
                } elseif ($v->type === $contraVoucherType) {
                    $creditPoolFils -= $fils;
                }
            }

            foreach ($invoices as $inv) {
                if (($inv->status ?? '') === 'paid') {
                    continue;
                }
                $fils = Money::toFils((float) $inv->grand_total);
                if (in_array($inv->type, $contraInvTypes, true)) {
                    $creditPoolFils += $fils;
                } elseif (in_array($inv->type, $sameSideReturnTypes, true)) {
                    $creditPoolFils -= $fils;
                }
            }

            $creditPoolFils = max(0, $creditPoolFils);

            // Apply credits FIFO to oldest open invoices
            foreach ($openInvoices as &$openInv) {
                if ($creditPoolFils <= 0) {
                    break;
                }
                $applied = min($openInv['amount_fils'], $creditPoolFils);
                $openInv['amount_fils'] -= $applied;
                $creditPoolFils -= $applied;
            }
            unset($openInv);

            $currentFils = 0;
            $days30Fils = 0;
            $days60Fils = 0;
            $days90Fils = 0;
            $days120Fils = 0;

            foreach ($openInvoices as $openInv) {
                if ($openInv['amount_fils'] <= 0) {
                    continue;
                }
                $invDate = new \DateTime($openInv['date']);
                $diff = $invDate->diff($today);
                $diffDays = $diff->invert ? 0 : (int) $diff->days;

                if ($diffDays <= 30) {
                    $currentFils += $openInv['amount_fils'];
                } elseif ($diffDays <= 60) {
                    $days30Fils += $openInv['amount_fils'];
                } elseif ($diffDays <= 90) {
                    $days60Fils += $openInv['amount_fils'];
                } elseif ($diffDays <= 120) {
                    $days90Fils += $openInv['amount_fils'];
                } else {
                    $days120Fils += $openInv['amount_fils'];
                }
            }

            $contactTotalFils = $currentFils + $days30Fils + $days60Fils + $days90Fils + $days120Fils;

            // Only fall back to static opening contact balance when the contact has no invoices or vouchers at all
            if ($contactTotalFils === 0 && $invoices->isEmpty() && $vouchers->isEmpty() && (float) ($c->balance ?? 0) > 0) {
                $currentFils = Money::toFils((float) $c->balance);
                $contactTotalFils = $currentFils;
            }

            if ($contactTotalFils > 0) {
                $row = [
                    'contact' => $c,
                    'current' => Money::fromFils($currentFils),
                    'days_30' => Money::fromFils($days30Fils),
                    'days_60' => Money::fromFils($days60Fils),
                    'days_90' => Money::fromFils($days90Fils),
                    'days_120_plus' => Money::fromFils($days120Fils),
                    'total' => Money::fromFils($contactTotalFils),
                ];
                $agingData[] = $row;

                $grandTotals['current'] = Money::round($grandTotals['current'] + $row['current']);
                $grandTotals['days_30'] = Money::round($grandTotals['days_30'] + $row['days_30']);
                $grandTotals['days_60'] = Money::round($grandTotals['days_60'] + $row['days_60']);
                $grandTotals['days_90'] = Money::round($grandTotals['days_90'] + $row['days_90']);
                $grandTotals['days_120_plus'] = Money::round($grandTotals['days_120_plus'] + $row['days_120_plus']);
                $grandTotals['total'] = Money::round($grandTotals['total'] + $row['total']);
            }
        }

        return compact('agingData', 'grandTotals');
    }
}
