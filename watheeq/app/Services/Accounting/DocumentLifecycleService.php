<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §02-02 / CT-07 / CT-08 — the document lifecycle.
 *
 * Draft → submitted → approved → posted → reversed. `transition()` enforces the
 * map; `update()` is the only guarded write path for a document row after it has
 * been created, and it is what makes a posted document immutable: any change to
 * a posted row is refused unless it is the reversal that terminates its life.
 */
class DocumentLifecycleService
{
    private const TRANSITIONS = [
        'draft'     => ['submitted', 'approved', 'posted', 'cancelled'],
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

    public static function status(int $tenantId, string $table, int $docId): string
    {
        $row = DB::table($table)->where('id', $docId)->where('tenant_id', $tenantId)->first();
        if (!$row) {
            throw new AccountingException('Document not found.');
        }

        return (string) ($row->document_status ?? 'draft');
    }

    /** Strict lifecycle step. An illegal step is a domain error, never a silent write. */
    public static function transition(int $tenantId, string $table, int $docId, string $toStatus): void
    {
        if (!Schema::hasTable($table)) {
            throw new AccountingException("Unknown document table: {$table}");
        }

        $fromStatus = self::status($tenantId, $table, $docId);
        if (!self::canTransition($fromStatus, $toStatus)) {
            throw new AccountingException("Illegal lifecycle transition: {$fromStatus} -> {$toStatus}");
        }

        self::write($table, $docId, $tenantId, ['document_status' => $toStatus]);
    }

    /**
     * The single guarded write path for an existing document row.
     *
     * - a reversed or cancelled document is frozen;
     * - a posted document is immutable, so its only legal edit is the reversal
     *   that moves it to `reversed`;
     * - `$toStatus` follows the transition map.
     *
     * @param array<string,mixed> $values
     */
    public static function update(int $tenantId, string $table, int $docId, array $values, ?string $toStatus = null): void
    {
        if (!Schema::hasTable($table)) {
            throw new AccountingException("Unknown document table: {$table}");
        }

        $current = self::status($tenantId, $table, $docId);

        if ($current === 'reversed' || $current === 'cancelled') {
            throw new AccountingException((string) __('messages.document_reversed_immutable'));
        }

        if ($current === 'posted' && $toStatus !== 'reversed') {
            throw new AccountingException((string) __('messages.document_posted_immutable'));
        }

        if ($toStatus !== null) {
            if ($toStatus !== 'reversed' && !self::canTransition($current, $toStatus)) {
                throw new AccountingException((string) __('messages.illegal_transition'));
            }
            $values['document_status'] = $toStatus;
        }

        self::write($table, $docId, $tenantId, $values);
    }

    /** Terminate a document through the reversal path (posted → reversed). */
    public static function reverse(int $tenantId, string $table, int $docId): void
    {
        self::update($tenantId, $table, $docId, [], 'reversed');
    }

    /** A document that the system posts on save goes straight to `posted`. */
    public static function markPosted(int $tenantId, string $table, int $docId): void
    {
        self::transition($tenantId, $table, $docId, 'posted');
    }

    public static function isImmutable(string $status): bool
    {
        return in_array($status, ['posted', 'reversed', 'cancelled'], true);
    }

    /** @param array<string,mixed> $values */
    private static function write(string $table, int $docId, int $tenantId, array $values): void
    {
        DB::table($table)
            ->where('id', $docId)
            ->where('tenant_id', $tenantId)
            ->update($values + ['updated_at' => now()]);
    }
}
