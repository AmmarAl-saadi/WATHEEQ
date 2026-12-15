<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * The ONLY code allowed to write ledger rows and touch accounts.balance (ACC-01/03/04).
 * Every posting is atomic, balanced to the fils, period-checked, idempotent and audited.
 */
class JournalService
{
    public function __construct(private DocumentNumberService $numbers)
    {
    }

    /**
     * @param array<int,array{role?:string,account_code?:string,account_id?:int,debit?:mixed,credit?:mixed,description?:string,cost_center_id?:int}> $lines
     * @param array{source_type?:string,source_id?:int,posting_key?:string,reversal_of_id?:int,skip_period_check?:bool,created_by?:string} $opts
     */
    public function post(int $tenantId, string $date, string $narration, array $lines, array $opts = []): int
    {
        return DB::transaction(function () use ($tenantId, $date, $narration, $lines, $opts) {
            if (empty($opts['skip_period_check'])) {
                PeriodGuard::assertOpen($date, $tenantId);
            }

            $key = $opts['posting_key'] ?? null;
            if ($key) {
                $existing = DB::table('journal_entries')->where('source_posting_key', $key)->value('id');
                if ($existing) {
                    return (int) $existing; // idempotent re-post is a no-op
                }
            }

            $resolved = [];
            $debitFils = 0;
            $creditFils = 0;
            foreach ($lines as $i => $line) {
                $acc = $this->resolveAccount($tenantId, $line);
                $d = Money::toFils($line['debit'] ?? 0);
                $c = Money::toFils($line['credit'] ?? 0);
                if ($d < 0 || $c < 0) {
                    throw new AccountingException(t('لا يسمح بمبالغ سالبة في سطور القيد.'));
                }
                if (($d > 0) === ($c > 0)) {
                    throw new AccountingException(t('كل سطر قيد يجب أن يحتوي على مبلغ مدين أو دائن واحد فقط (السطر :line).', ['line' => $i + 1]));
                }
                $debitFils += $d;
                $creditFils += $c;
                $resolved[] = ['acc' => $acc, 'd' => $d, 'c' => $c, 'line' => $line];
            }
            if ($debitFils === 0 || $debitFils !== $creditFils) {
                throw new AccountingException(t('القيد غير متوازن: إجمالي المدين :debit لا يساوي إجمالي الدائن :credit.', [
                    'debit' => number_format(Money::fromFils($debitFils), 3),
                    'credit' => number_format(Money::fromFils($creditFils), 3),
                ]));
            }

            $entryNo = $this->numbers->next($tenantId, 'journal', $date);
            $createdBy = $opts['created_by'] ?? (session('active_user_id')
                ? DB::table('users')->where('id', session('active_user_id'))->value('name')
                : null) ?? t('النظام');

            $entryId = DB::table('journal_entries')->insertGetId([
                'tenant_id' => $tenantId,
                'entry_no' => $entryNo,
                'date' => $date,
                'narration' => $narration,
                'total_debit' => Money::fromFils($debitFils),
                'total_credit' => Money::fromFils($creditFils),
                'status' => 'posted',
                'document_status' => 'posted',
                'source_type' => $opts['source_type'] ?? null,
                'source_id' => $opts['source_id'] ?? null,
                'source_posting_key' => $key,
                'reversal_of_id' => $opts['reversal_of_id'] ?? null,
                'posted_at' => now(),
                'created_by' => $createdBy,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $deltas = [];
            foreach ($resolved as $r) {
                DB::table('journal_entry_lines')->insert([
                    'journal_entry_id' => $entryId,
                    'account_id' => $r['acc']->id,
                    'cost_center_id' => $r['line']['cost_center_id'] ?? null,
                    'debit' => Money::fromFils($r['d']),
                    'credit' => Money::fromFils($r['c']),
                    'description' => $r['line']['description'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $debitNature = in_array($r['acc']->type, ['asset', 'expense'], true);
                $deltas[$r['acc']->id] = ($deltas[$r['acc']->id] ?? 0) + ($debitNature ? $r['d'] - $r['c'] : $r['c'] - $r['d']);
            }
            foreach ($deltas as $accountId => $fils) {
                if ($fils !== 0) {
                    DB::table('accounts')->where('id', $accountId)->increment('balance', Money::fromFils($fils));
                }
            }

            AuditService::log('journal.posted', 'journal_entry', $entryId, null, [
                'entry_no' => $entryNo, 'date' => $date, 'total' => Money::fromFils($debitFils),
                'source' => ($opts['source_type'] ?? 'manual') . ':' . ($opts['source_id'] ?? '-'),
            ], null, $tenantId);

            return $entryId;
        });
    }

    /** Create the mirror entry and mark the original reversed. Posted entries are never edited. */
    public function reverse(int $entryId, string $reason, ?string $date = null, bool $allowSourced = false): int
    {
        if (trim($reason) === '') {
            throw new AccountingException(t('سبب العكس إلزامي.'));
        }

        return DB::transaction(function () use ($entryId, $reason, $date, $allowSourced) {
            $e = DB::table('journal_entries')->where('id', $entryId)->lockForUpdate()->first();
            if (!$e) {
                throw new AccountingException(t('القيد غير موجود.'));
            }
            if ($e->status === 'reversed') {
                throw new AccountingException(t('تم عكس هذا القيد سابقاً ولا يمكن عكسه مرتين.'));
            }
            if ($e->reversal_of_id) {
                throw new AccountingException(t('لا يمكن عكس قيد عكسي.'));
            }
            if ($e->status !== 'posted') {
                throw new AccountingException(t('يمكن عكس القيود المرحلة فقط.'));
            }
            if (!$allowSourced && $e->source_type && !in_array($e->source_type, ['manual', 'manual_journal', 'opening'], true)) {
                throw new AccountingException(t('هذا القيد مولّد تلقائياً من مستند (:type). اعكس المستند الأصلي ليتم عكس المخزون والأرصدة معاً.', ['type' => $e->source_type]));
            }

            $mirror = [];
            foreach (DB::table('journal_entry_lines')->where('journal_entry_id', $e->id)->get() as $l) {
                $mirror[] = [
                    'account_id' => $l->account_id,
                    'debit' => $l->credit,
                    'credit' => $l->debit,
                    'description' => 'عكس: ' . $l->description,
                    'cost_center_id' => $l->cost_center_id,
                ];
            }

            $reversalId = $this->post((int) $e->tenant_id, $date ?: date('Y-m-d'),
                "عكس القيد {$e->entry_no} — {$reason}", $mirror, [
                    'source_type' => $e->source_type, 'source_id' => $e->source_id,
                    'posting_key' => 'reversal:' . $e->id, 'reversal_of_id' => $e->id,
                ]);

            DB::table('journal_entries')->where('id', $e->id)->update([
                'status' => 'reversed', 'reversed_at' => now(), 'document_status' => 'reversed', 'reversal_reason' => $reason, 'updated_at' => now(),
            ]);

            AuditService::log('journal.reversed', 'journal_entry', (int) $e->id, ['status' => 'posted'],
                ['status' => 'reversed', 'reversal_entry_id' => $reversalId], $reason, (int) $e->tenant_id);

            return $reversalId;
        });
    }

    private function resolveAccount(int $tenantId, array $line): object
    {
        if (!empty($line['role'])) {
            $byRole = AccountResolver::account($tenantId, $line['role']);
            // A line must never name a role AND a different explicit account: fail loudly.
            if (!empty($line['account_code']) && (string) $line['account_code'] !== (string) $byRole->code) {
                throw new AccountingException(t('تعارض في سطر القيد: الدور (:role) يشير للحساب :byrole بينما الحساب المحدد :chosen.', ['role' => $line['role'], 'byrole' => $byRole->code, 'chosen' => $line['account_code']]));
            }
            if (!empty($line['account_id']) && (int) $line['account_id'] !== (int) $byRole->id) {
                throw new AccountingException(t('تعارض في سطر القيد: الدور (:role) لا يطابق الحساب المحدد.', ['role' => $line['role']]));
            }

            return $byRole;
        }
        $q = DB::table('accounts')->where('tenant_id', $tenantId);
        if (!empty($line['account_id'])) {
            $acc = $q->where('id', $line['account_id'])->first();
        } elseif (!empty($line['account_code'])) {
            $acc = $q->where('code', $line['account_code'])->first();
        } else {
            $acc = null;
        }
        if (!$acc) {
            throw new AccountingException(t('حساب غير صالح في أحد أسطر القيد.'));
        }

        return $acc;
    }
}

