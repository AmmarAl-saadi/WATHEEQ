<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * G3: Customer credit notes for partial returns and price adjustments without voiding the original invoice.
 */
class CustomerCreditNoteService
{
    public function __construct(private readonly JournalService $journals) {}

    public function postCreditNote(
        int $tenantId,
        int $invoiceId,
        int $customerId,
        float $subtotal,
        float $taxAmount,
        int $revenueAccountId,
        int $outputTaxAccountId,
        int $arAccountId,
        string $reason = 'Partial return / adjustment'
    ): int {
        $sub = Money::round($subtotal);
        $tax = Money::round($taxAmount);
        $total = Money::round($sub + $tax);

        return DB::transaction(function () use ($tenantId, $invoiceId, $customerId, $sub, $tax, $total, $revenueAccountId, $outputTaxAccountId, $arAccountId, $reason): int {
            $cnId = DB::table('customer_credit_notes')->insertGetId([
                'tenant_id' => $tenantId,
                'invoice_id' => $invoiceId,
                'customer_id' => $customerId,
                'note_date' => now()->toDateString(),
                'reason' => $reason,
                'subtotal' => $sub,
                'tax_amount' => $tax,
                'total' => $total,
                'status' => 'posted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lines = [
                ['account_id' => $revenueAccountId, 'debit' => $sub, 'credit' => 0.0],
                ['account_id' => $arAccountId, 'debit' => 0.0, 'credit' => $total],
            ];
            if (Money::toFils($tax) > 0) {
                $lines[] = ['account_id' => $outputTaxAccountId, 'debit' => $tax, 'credit' => 0.0];
            }

            $entryId = $this->journals->post(
                $tenantId,
                now()->toDateString(),
                "Customer Credit Note #{$cnId} (Invoice #{$invoiceId}): {$reason}",
                $lines,
                [
                    'source_type' => 'customer_credit_note',
                    'source_id' => $cnId,
                    'posting_key' => "cust_cn:{$cnId}",
                ]
            );

            DB::table('customer_credit_notes')->where('id', $cnId)->update(['journal_entry_id' => $entryId]);
            return $cnId;
        });
    }
}
