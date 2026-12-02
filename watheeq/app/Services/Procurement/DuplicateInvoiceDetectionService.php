<?php

namespace App\Services\Procurement;

use App\Services\Accounting\AccountingException;
use Illuminate\Support\Facades\DB;

class DuplicateInvoiceDetectionService
{
    public static function assertNotDuplicate(int $tenantId, int $supplierId, string $supplierRef): void
    {
        $exists = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'purchase')
            ->where('contact_id', $supplierId)
            ->where('invoice_number', $supplierRef)
            ->exists();

        if ($exists) {
            throw new AccountingException("فاتورة المورد ({$supplierRef}) مسجلة مسبقاً لهذا المورد.");
        }
    }
}
