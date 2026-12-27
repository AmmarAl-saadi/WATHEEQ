<?php

namespace App\Services\Accounting;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * FR-A2: Auto-reversing accruals and prepayment/deferred-income amortisation schedules.
 */
class AmortisationService
{
    public function __construct(
        private readonly JournalService $journals,
    ) {}

    /**
     * Create an amortisation schedule with exact 3-decimal fils allocation (no rounding drift).
     */
    public function createSchedule(int $tenantId, array $data): int
    {
        $accountId = (int) $data['account_id'];
        $offsetAccountId = (int) $data['offset_account_id'];
        $validAccounts = DB::table('accounts')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', [$accountId, $offsetAccountId])
            ->count();
        if ($validAccounts !== 2) {
            throw new AccountingException('Supplied accounts must belong to the active tenant.');
        }

        return DB::transaction(function () use ($tenantId, $data, $accountId, $offsetAccountId): int {
            $totalFils = Money::toFils($data['total_amount']);
            $periods = max(1, (int) $data['periods']);
            $start = Carbon::parse($data['start_date']);
            $end = Carbon::parse($data['end_date']);

            $scheduleId = DB::table('amortisation_schedules')->insertGetId([
                'tenant_id' => $tenantId,
                'company_id' => $data['company_id'] ?? null,
                'name' => $data['name'],
                'source_document_type' => $data['source_document_type'] ?? null,
                'source_document_id' => $data['source_document_id'] ?? null,
                'account_id' => $accountId,
                'offset_account_id' => $offsetAccountId,
                'total_amount' => Money::fromFils($totalFils),
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'periods' => $periods,
                'method' => $data['method'] ?? 'straight_line',
                'status' => 'active',
                'currency' => $data['currency'] ?? 'JOD',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->generateRows($scheduleId, $totalFils, $periods, $start);

            return $scheduleId;
        });
    }

    private function generateRows(int $scheduleId, int $totalFils, int $periods, Carbon $start): void
    {
        $baseFils = intdiv($totalFils, $periods);
        $remainder = $totalFils - ($baseFils * $periods);

        for ($i = 0; $i < $periods; $i++) {
            $rowFils = $baseFils + ($i === $periods - 1 ? $remainder : 0);
            $postDate = $start->copy()->addMonths($i)->endOfMonth();
            DB::table('amortisation_rows')->insert([
                'schedule_id' => $scheduleId,
                'period_key' => $postDate->format('Y-m'),
                'post_date' => $postDate->toDateString(),
                'amount' => Money::fromFils($rowFils),
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Post all due amortisation rows up to $date. Idempotent per row.
     */
    public function postDueRows(string $date, ?int $tenantId = null): int
    {
        $rows = DB::table('amortisation_rows as r')
            ->join('amortisation_schedules as s', 's.id', '=', 'r.schedule_id')
            ->where('s.status', 'active')
            ->where('r.status', 'pending')
            ->where('r.post_date', '<=', $date)
            ->when($tenantId !== null, fn ($q) => $q->where('s.tenant_id', $tenantId))
            ->select('r.*', 's.tenant_id', 's.name', 's.account_id', 's.offset_account_id', 's.currency')
            ->get();

        $posted = 0;
        foreach ($rows as $row) {
            try {
                DB::transaction(function () use ($row, &$posted): void {
                $entryId = $this->journals->post(
                    (int) $row->tenant_id,
                    $row->post_date,
                    "Amortisation: {$row->name} ({$row->period_key})",
                    [
                        ['account_id' => (int) $row->account_id, 'debit' => (float) $row->amount, 'credit' => 0.0],
                        ['account_id' => (int) $row->offset_account_id, 'debit' => 0.0, 'credit' => (float) $row->amount],
                    ],
                    [
                        'source_type' => 'amortisation',
                        'source_id' => $row->schedule_id,
                        'posting_key' => "amort:{$row->schedule_id}:{$row->period_key}",
                    ]
                );

                DB::table('amortisation_rows')->where('id', $row->id)->update([
                    'journal_entry_id' => $entryId,
                    'status' => 'posted',
                    'updated_at' => now(),
                ]);
                $posted++;
                });
            } catch (PeriodClosedException) {
                // Leave the row pending: the next run after the period reopens
                // posts it. Posting into a closed period must never be forced.
                continue;
            }
        }

        return $posted;
    }

    /**
     * Re-spread remaining unposted balance across $newPeriods from $fromPeriodKey forward.
     */
    public function respreadRemaining(int $scheduleId, int $newPeriods, ?int $tenantId = null): void
    {
        DB::transaction(function () use ($scheduleId, $newPeriods, $tenantId): void {
            $scheduleQuery = DB::table('amortisation_schedules')->where('id', $scheduleId);
            if ($tenantId !== null) {
                $scheduleQuery->where('tenant_id', $tenantId);
            }
            $schedule = $scheduleQuery->firstOrFail();
            $postedFils = Money::toFils(
                DB::table('amortisation_rows')->where('schedule_id', $scheduleId)->where('status', 'posted')->sum('amount')
            );
            $remainingFils = Money::toFils($schedule->total_amount) - $postedFils;

            $lastPosted = DB::table('amortisation_rows')
                ->where('schedule_id', $scheduleId)
                ->where('status', 'posted')
                ->orderByDesc('post_date')
                ->first();

            DB::table('amortisation_rows')
                ->where('schedule_id', $scheduleId)
                ->where('status', 'pending')
                ->delete();

            $start = $lastPosted ? Carbon::parse($lastPosted->post_date)->addMonth()->startOfMonth() : Carbon::parse($schedule->start_date);
            $this->generateRows($scheduleId, $remainingFils, max(1, $newPeriods), $start);
        });
    }

    /**
     * Early termination: post residual balance once and mark schedule terminated.
     */
    public function terminate(int $scheduleId, string $date, string $reason, ?int $tenantId = null): int
    {
        return DB::transaction(function () use ($scheduleId, $date, $reason, $tenantId): int {
            $scheduleQuery = DB::table('amortisation_schedules')->where('id', $scheduleId);
            if ($tenantId !== null) {
                $scheduleQuery->where('tenant_id', $tenantId);
            }
            $schedule = $scheduleQuery->firstOrFail();
            if ($schedule->status === 'terminated') {
                throw new AccountingException('Schedule is already terminated.');
            }

            $validAccounts = DB::table('accounts')
                ->where('tenant_id', (int) $schedule->tenant_id)
                ->whereIn('id', [(int) $schedule->account_id, (int) $schedule->offset_account_id])
                ->count();
            if ($validAccounts !== 2) {
                throw new AccountingException('Schedule accounts do not belong to the schedule tenant.');
            }

            $pendingFils = Money::toFils(
                DB::table('amortisation_rows')->where('schedule_id', $scheduleId)->where('status', 'pending')->sum('amount')
            );

            $entryId = 0;
            if ($pendingFils > 0) {
                $amt = Money::fromFils($pendingFils);
                $entryId = $this->journals->post(
                    (int) $schedule->tenant_id,
                    $date,
                    "Early termination: {$schedule->name} ({$reason})",
                    [
                        ['account_id' => (int) $schedule->account_id, 'debit' => $amt, 'credit' => 0.0],
                        ['account_id' => (int) $schedule->offset_account_id, 'debit' => 0.0, 'credit' => $amt],
                    ],
                    [
                        'source_type' => 'amortisation_termination',
                        'source_id' => $scheduleId,
                        'posting_key' => "amort_term:{$scheduleId}",
                    ]
                );
            }

            DB::table('amortisation_rows')->where('schedule_id', $scheduleId)->where('status', 'pending')->update([
                'status' => 'terminated',
                'updated_at' => now(),
            ]);

            DB::table('amortisation_schedules')->where('id', $scheduleId)->update([
                'status' => 'terminated',
                'termination_reason' => $reason,
                'updated_at' => now(),
            ]);

            return $entryId;
        });
    }

    /**
     * Auto-reverse accruals whose auto_reverse_on <= $date. Idempotent via accrual_of_id check.
     */
    public function reverseDueAccruals(string $date, ?int $tenantId = null): int
    {
        $due = DB::table('journal_entries')
            ->where('status', 'posted')
            ->whereNotNull('auto_reverse_on')
            ->where('auto_reverse_on', '<=', $date)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->get();

        $count = 0;
        foreach ($due as $entry) {
            $alreadyReversed = DB::table('journal_entries')->where('accrual_of_id', $entry->id)->exists();
            if ($alreadyReversed) {
                continue;
            }
            $lines = DB::table('journal_entry_lines')->where('journal_entry_id', $entry->id)->get();
            $revLines = $lines->map(fn ($l) => [
                'account_id' => (int) $l->account_id,
                'cost_center_id' => $l->cost_center_id,
                'debit' => (float) $l->credit,
                'credit' => (float) $l->debit,
                'description' => 'Accrual reversal of #' . $entry->id,
            ])->all();

            $revId = $this->journals->post(
                (int) $entry->tenant_id,
                $entry->auto_reverse_on,
                'Auto-reversal of accrual #' . $entry->id,
                $revLines,
                [
                    'source_type' => 'accrual_reversal',
                    'source_id' => $entry->id,
                    'reversal_of_id' => $entry->id,
                    'posting_key' => "accrual_rev:{$entry->id}",
                ]
            );
            DB::table('journal_entries')->where('id', $revId)->update(['accrual_of_id' => $entry->id]);
            $count++;
        }

        return $count;
    }
}
