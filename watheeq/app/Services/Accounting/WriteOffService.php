<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

/**
 * FR-A5: Customer write-offs with maker-checker approval and recovery.
 */
class WriteOffService
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly AccountResolver $accounts,
    ) {}

    public function createDraft(int $tenantId, int $customerId, array $lines, string $reasonCode, ?string $note = null, ?int $userId = null): int
    {
        return DB::transaction(function () use ($tenantId, $customerId, $lines, $reasonCode, $note, $userId): int {
            $totalFils = 0;
            foreach ($lines as $line) {
                $invoiceId = (int) $line['invoice_id'];
                $alreadyWrittenOff = DB::table('write_off_lines as wol')
                    ->join('write_offs as wo', 'wo.id', '=', 'wol.write_off_id')
                    ->where('wo.tenant_id', $tenantId)
                    ->where('wol.invoice_id', $invoiceId)
                    ->whereIn('wo.status', ['approved', 'posted'])
                    ->sum('wol.amount');

                $invoice = DB::table('invoices')->where('id', $invoiceId)->where('tenant_id', $tenantId)->first();
                if ($invoice && Money::toFils($alreadyWrittenOff) >= Money::toFils($invoice->total_amount ?? $invoice->total ?? 0)) {
                    throw new AccountingException("Invoice #{$invoiceId} is already fully written off.");
                }
                $totalFils += Money::toFils($line['amount']);
            }

            $id = DB::table('write_offs')->insertGetId([
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'reason_code' => $reasonCode,
                'note' => $note,
                'total' => Money::fromFils($totalFils),
                'status' => 'draft',
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($lines as $line) {
                DB::table('write_off_lines')->insert([
                    'write_off_id' => $id,
                    'invoice_id' => (int) $line['invoice_id'],
                    'amount' => Money::round($line['amount']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $id;
        });
    }

    /**
     * Maker-checker: the approver may not be the person who raised the draft.
     */
    public function approveAndPost(int $writeOffId, int $approverId, int $badDebtAccountId, int $receivableAccountId, ?int $tenantId = null): int
    {
        return DB::transaction(function () use ($writeOffId, $approverId, $badDebtAccountId, $receivableAccountId, $tenantId): int {
            $query = DB::table('write_offs')->where('id', $writeOffId);
            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }
            $wo = $query->firstOrFail();
            if ($wo->status === 'posted') {
                throw new AccountingException('Write-off is already posted.');
            }
            if ($wo->created_by !== null && (int) $wo->created_by === $approverId) {
                throw new AccountingException('The approver must be a different user from the person who raised the write-off.');
            }

            $validAccounts = DB::table('accounts')
                ->where('tenant_id', (int) $wo->tenant_id)
                ->whereIn('id', [$badDebtAccountId, $receivableAccountId])
                ->count();
            if ($validAccounts !== 2) {
                throw new AccountingException('Supplied accounts must belong to the write-off tenant.');
            }

            $entryId = $this->journals->post(
                (int) $wo->tenant_id,
                now()->toDateString(),
                "Bad-debt write-off #{$writeOffId} ({$wo->reason_code})",
                [
                    ['account_id' => $badDebtAccountId, 'debit' => (float) $wo->total, 'credit' => 0.0],
                    ['account_id' => $receivableAccountId, 'debit' => 0.0, 'credit' => (float) $wo->total],
                ],
                [
                    'source_type' => 'write_off',
                    'source_id' => $writeOffId,
                    'posting_key' => "write_off:{$writeOffId}",
                ]
            );

            DB::table('write_offs')->where('id', $writeOffId)->update([
                'status' => 'posted',
                'journal_entry_id' => $entryId,
                'approved_by' => $approverId,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);

            return $entryId;
        });
    }

    public function recover(int $writeOffId, int $invoiceId, float $amount, int $badDebtAccountId, int $receivableAccountId, ?int $tenantId = null): int
    {
        return DB::transaction(function () use ($writeOffId, $invoiceId, $amount, $badDebtAccountId, $receivableAccountId, $tenantId): int {
            $query = DB::table('write_offs')->where('id', $writeOffId);
            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }
            $wo = $query->firstOrFail();
            $validAccounts = DB::table('accounts')
                ->where('tenant_id', (int) $wo->tenant_id)
                ->whereIn('id', [$badDebtAccountId, $receivableAccountId])
                ->count();
            if ($validAccounts !== 2) {
                throw new AccountingException('Supplied accounts must belong to the write-off tenant.');
            }
            $amt = Money::round($amount);

            $entryId = $this->journals->post(
                (int) $wo->tenant_id,
                now()->toDateString(),
                "Write-off recovery #{$writeOffId} for invoice #{$invoiceId}",
                [
                    ['account_id' => $receivableAccountId, 'debit' => $amt, 'credit' => 0.0],
                    ['account_id' => $badDebtAccountId, 'debit' => 0.0, 'credit' => $amt],
                ],
                [
                    'source_type' => 'write_off_recovery',
                    'source_id' => $writeOffId,
                    'posting_key' => "write_off_rec:{$writeOffId}:{$invoiceId}",
                ]
            );

            DB::table('write_off_recoveries')->insert([
                'write_off_id' => $writeOffId,
                'invoice_id' => $invoiceId,
                'amount' => $amt,
                'journal_entry_id' => $entryId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('write_offs')->where('id', $writeOffId)->update(['status' => 'recovered', 'updated_at' => now()]);

            return $entryId;
        });
    }
}
