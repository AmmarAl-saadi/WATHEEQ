<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * Gap-free, collision-free document numbers per tenant + type + year (FND-01).
 * Must be called inside the same DB transaction as the document insert so a
 * rolled-back document also rolls back its number (no gaps, no duplicates).
 */
class DocumentNumberService
{
    public const PREFIXES = [
        'invoice_sale' => 'INV', 'invoice_purchase' => 'BILL',
        'invoice_return_sale' => 'SR', 'invoice_return_purchase' => 'PRET',
        'receipt' => 'RV',
        'payment' => 'PV', 'journal' => 'JV', 'expense' => 'EXP', 'depreciation' => 'DEPR',
        'closing' => 'CLS', 'reversal' => 'REV',
        'requisition' => 'PR', 'rfq' => 'RFQ', 'purchase_order' => 'PO',
    ];

    public function next(int $tenantId, string $docType, ?string $date = null): string
    {
        $year = (int) date('Y', strtotime($date ?: 'now'));

        return DB::transaction(function () use ($tenantId, $docType, $year) {
            $where = ['tenant_id' => $tenantId, 'doc_type' => $docType, 'year' => $year];

            DB::table('document_sequences')->insertOrIgnore($where + [
                'next_number' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $row = DB::table('document_sequences')->where($where)->lockForUpdate()->first();
            $number = (int) $row->next_number;

            DB::table('document_sequences')->where($where)->update([
                'next_number' => $number + 1, 'updated_at' => now(),
            ]);

            $prefix = self::PREFIXES[$docType] ?? strtoupper(substr($docType, 0, 4));

            return sprintf('%s-%d-%06d', $prefix, $year, $number);
        });
    }
}
