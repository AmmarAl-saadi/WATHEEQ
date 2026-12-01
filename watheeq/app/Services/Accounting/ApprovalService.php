<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

class ApprovalService
{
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

        $tableMap = [
            'invoice' => 'invoices',
            'voucher' => 'vouchers',
            'journal_entry' => 'journal_entries',
            'expense' => 'expenses',
        ];
        if (isset($tableMap[$docType]) && \Illuminate\Support\Facades\Schema::hasTable($tableMap[$docType])) {
            DB::table($tableMap[$docType])
                ->where('id', $docId)
                ->where('tenant_id', $tenantId)
                ->update(['status' => 'approved', 'updated_at' => now()]);
        }
    }
}
