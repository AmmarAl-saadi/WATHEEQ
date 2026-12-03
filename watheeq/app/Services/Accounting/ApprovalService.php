<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ApprovalService
{
    /** Documents that carry an approval lifecycle (§02-02, §14-03). */
    private const DOCUMENT_TABLES = [
        'invoice' => 'invoices',
        'voucher' => 'vouchers',
        'journal_entry' => 'journal_entries',
        'expense' => 'expenses',
    ];

    public static function materialHash(array $fields): string
    {
        ksort($fields);
        return hash('sha256', json_encode($fields, JSON_UNESCAPED_UNICODE));
    }

    public static function submit(int $tenantId, string $docType, int $docId, int $actorId, array $materialFields): string
    {
        $hash = self::materialHash($materialFields);

        DB::table('approval_logs')->insert([
            'tenant_id' => $tenantId,
            'document_type' => $docType,
            'document_id' => $docId,
            'action' => 'submitted',
            'actor_id' => $actorId,
            'material_hash' => $hash,
            'created_at' => now(),
        ]);

        self::setDocumentStatus($tenantId, $docType, $docId, 'submitted');

        return $hash;
    }

    public static function approve(int $tenantId, string $docType, int $docId, int $approverId, array $currentFields): void
    {
        $lastSubmit = DB::table('approval_logs')
            ->where('tenant_id', $tenantId)
            ->where('document_type', $docType)
            ->where('document_id', $docId)
            ->where('action', 'submitted')
            ->orderByDesc('id')
            ->first();

        if (!$lastSubmit) {
            throw new AccountingException('Document must be submitted before approval.');
        }

        if ((int) $lastSubmit->actor_id === $approverId) {
            throw new AccountingException('Maker-checker violation: submitter cannot approve their own document.');
        }

        if ($lastSubmit->material_hash !== self::materialHash($currentFields)) {
            throw new AccountingException('Material fields changed after submission; re-submission required.');
        }

        DB::table('approval_logs')->insert([
            'tenant_id' => $tenantId,
            'document_type' => $docType,
            'document_id' => $docId,
            'action' => 'approved',
            'actor_id' => $approverId,
            'material_hash' => $lastSubmit->material_hash,
            'created_at' => now(),
        ]);

        self::setDocumentStatus($tenantId, $docType, $docId, 'approved');
    }

    /**
     * Write the lifecycle column only. The payment status column (paid /
     * partial / unpaid) is a different concern and is never touched here.
     */
    private static function setDocumentStatus(int $tenantId, string $docType, int $docId, string $status): void
    {
        $table = self::DOCUMENT_TABLES[$docType] ?? null;

        if ($table === null || !Schema::hasTable($table) || !Schema::hasColumn($table, 'document_status')) {
            return;
        }

        DB::table($table)
            ->where('id', $docId)
            ->where('tenant_id', $tenantId)
            ->update(['document_status' => $status, 'updated_at' => now()]);
    }
}
