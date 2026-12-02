<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DocumentLifecycleService
{
    private const TRANSITIONS = [
        'draft'     => ['submitted', 'cancelled'],
        'submitted' => ['approved', 'draft', 'cancelled'],
        'approved'  => ['posted', 'draft', 'cancelled'],
        'posted'    => ['reversed'],
        'reversed'  => [],
        'cancelled' => [],
    ];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function transition(int $tenantId, string $table, int $docId, string $toStatus): void
    {
        if (!Schema::hasTable($table)) {
            throw new AccountingException("Unknown document table: {$table}");
        }

        $row = DB::table($table)->where('id', $docId)->where('tenant_id', $tenantId)->first();
        if (!$row) {
            throw new AccountingException('Document not found.');
        }

        $fromStatus = $row->document_status ?? 'draft';
        if (!self::canTransition($fromStatus, $toStatus)) {
            throw new AccountingException("Illegal lifecycle transition: {$fromStatus} -> {$toStatus}");
        }

        DB::table($table)
            ->where('id', $docId)
            ->where('tenant_id', $tenantId)
            ->update(['document_status' => $toStatus, 'updated_at' => now()]);
    }
}
