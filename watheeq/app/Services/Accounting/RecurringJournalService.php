<?php

namespace App\Services\Accounting;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * FR-A1: Recurring journal templates and idempotent period generation.
 */
class RecurringJournalService
{
    public function __construct(
        private readonly JournalService $journals,
        private readonly PeriodGuard $periods,
    ) {}

    public function createTemplate(int $tenantId, array $data, array $lines, ?int $userId = null): int
    {
        return DB::transaction(function () use ($tenantId, $data, $lines, $userId): int {
            $id = DB::table('recurring_templates')->insertGetId([
                'tenant_id' => $tenantId,
                'company_id' => $data['company_id'] ?? null,
                'name' => $data['name'],
                'frequency' => $data['frequency'] ?? 'monthly',
                'interval' => (int) ($data['interval'] ?? 1),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'day_rule' => $data['day_rule'] ?? 'day_of_month',
                'currency' => $data['currency'] ?? 'JOD',
                'auto_post' => (bool) ($data['auto_post'] ?? false),
                'requires_approval' => (bool) ($data['requires_approval'] ?? false),
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($lines as $line) {
                DB::table('recurring_template_lines')->insert([
                    'template_id' => $id,
                    'account_id' => (int) $line['account_id'],
                    'cost_centre_id' => $line['cost_centre_id'] ?? null,
                    'side' => $line['side'],
                    'amount_type' => $line['amount_type'] ?? 'fixed',
                    'amount' => Money::round($line['amount'] ?? 0),
                    'percentage' => $line['percentage'] ?? null,
                    'base_account_id' => $line['base_account_id'] ?? null,
                    'description' => $line['description'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $id;
        });
    }

    public function pause(int $templateId): void
    {
        DB::table('recurring_templates')->where('id', $templateId)->update(['paused_at' => now(), 'updated_at' => now()]);
    }

    public function resume(int $templateId): void
    {
        DB::table('recurring_templates')->where('id', $templateId)->update(['paused_at' => null, 'updated_at' => now()]);
    }

    public function previewNext(int $templateId, int $count = 3): array
    {
        $tpl = DB::table('recurring_templates')->where('id', $templateId)->first();
        if (! $tpl) {
            return [];
        }
        $lines = DB::table('recurring_template_lines')->where('template_id', $templateId)->get();
        $cursor = Carbon::parse($tpl->last_run_at ?? $tpl->start_date);
        $out = [];

        for ($i = 0; $i < $count; $i++) {
            $date = $this->nextDate($cursor, $tpl->frequency, (int) $tpl->interval, $tpl->day_rule);
            if ($tpl->end_date && $date->gt(Carbon::parse($tpl->end_date))) {
                break;
            }
            $out[] = [
                'date' => $date->toDateString(),
                'period_key' => $date->format('Y-m'),
                'total_debit' => Money::round($lines->where('side', 'debit')->sum('amount')),
                'total_credit' => Money::round($lines->where('side', 'credit')->sum('amount')),
            ];
            $cursor = $date->copy()->addDay();
        }

        return $out;
    }

    /**
     * Run all due recurring templates for a given date. Idempotent per (template_id, period_key).
     */
    public function runForDate(string $date, ?int $tenantId = null): array
    {
        $target = Carbon::parse($date);
        $periodKey = $target->format('Y-m');

        $query = DB::table('recurring_templates')
            ->whereNull('paused_at')
            ->where('start_date', '<=', $target->toDateString())
            ->where(function ($q) use ($target) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $target->toDateString());
            });

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $results = ['created' => 0, 'skipped' => 0, 'queued' => 0];

        foreach ($query->get() as $tpl) {
            $existingRun = DB::table('recurring_runs')
                ->where('template_id', $tpl->id)
                ->where('period_key', $periodKey)
                ->first();

            // A run queued because the period was closed is not a skip: once the
            // period is reopened the entry must still be generated, otherwise the
            // template silently loses the period forever.
            if ($existingRun && $existingRun->status !== 'queued_closed_period') {
                $results['skipped']++;
                continue;
            }
            $retryRunId = $existingRun->id ?? null;

            $lines = DB::table('recurring_template_lines')->where('template_id', $tpl->id)->get();
            if ($lines->isEmpty()) {
                $results['skipped']++;
                continue;
            }

            $journalLines = [];
            $flaggedZero = false;
            foreach ($lines as $line) {
                $amt = (float) $line->amount;
                if ($line->amount_type === 'pct_of_account' && $line->base_account_id) {
                    $baseBal = $this->accountPeriodBalance((int) $tpl->tenant_id, (int) $line->base_account_id, $periodKey);
                    if (Money::toFils($baseBal) === 0) {
                        $flaggedZero = true;
                    }
                    $amt = Money::round($baseBal * ((float) $line->percentage / 100));
                }
                $journalLines[] = [
                    'account_id' => (int) $line->account_id,
                    'cost_center_id' => $line->cost_centre_id,
                    'debit' => $line->side === 'debit' ? $amt : 0.0,
                    'credit' => $line->side === 'credit' ? $amt : 0.0,
                    'description' => $line->description ?? $tpl->name,
                ];
            }

            $periodClosed = $this->isPeriodClosed((int) $tpl->tenant_id, $target->toDateString());
            if ($periodClosed) {
                $queued = [
                    'template_id' => $tpl->id,
                    'period_key' => $periodKey,
                    'journal_entry_id' => null,
                    'status' => 'queued_closed_period',
                    'note' => 'Queued because period is closed',
                    'updated_at' => now(),
                ];
                if ($retryRunId) {
                    DB::table('recurring_runs')->where('id', $retryRunId)->update($queued);
                } else {
                    DB::table('recurring_runs')->insert($queued + ['created_at' => now()]);
                }
                $results['queued']++;
                continue;
            }

            $entryId = $this->journals->post(
                (int) $tpl->tenant_id,
                $target->toDateString(),
                $tpl->name . ' (' . $periodKey . ')',
                $journalLines,
                [
                    'source_type' => 'recurring',
                    'source_id' => $tpl->id,
                    'posting_key' => "recurring:{$tpl->id}:{$periodKey}",
                ]
            );

            $run = [
                'template_id' => $tpl->id,
                'period_key' => $periodKey,
                'journal_entry_id' => $entryId,
                'status' => $flaggedZero ? 'flagged_zero' : 'posted',
                'note' => $flaggedZero ? 'No base balance' : null,
                'updated_at' => now(),
            ];
            if ($retryRunId) {
                DB::table('recurring_runs')->where('id', $retryRunId)->update($run);
            } else {
                DB::table('recurring_runs')->insert($run + ['created_at' => now()]);
            }

            DB::table('recurring_templates')->where('id', $tpl->id)->update(['last_run_at' => now()]);
            $results['created']++;
        }

        return $results;
    }

    private function nextDate(Carbon $from, string $freq, int $interval, string $dayRule): Carbon
    {
        $d = $from->copy();
        match ($freq) {
            'daily' => $d->addDays($interval),
            'weekly' => $d->addWeeks($interval),
            'quarterly' => $d->addMonths($interval * 3),
            'annual' => $d->addYears($interval),
            default => $d->addMonths($interval),
        };
        if ($dayRule === 'last_day') {
            $d->endOfMonth();
        } elseif ($dayRule === 'last_working_day') {
            $d->endOfMonth();
            while (in_array($d->dayOfWeek, [Carbon::FRIDAY, Carbon::SATURDAY], true)) {
                $d->subDay();
            }
        }
        return $d;
    }

    private function accountPeriodBalance(int $tenantId, int $accountId, string $periodKey): float
    {
        $row = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.tenant_id', $tenantId)
            ->whereIn('e.status', ['posted', 'reversed'])
            ->where('l.account_id', $accountId)
            ->where('e.date', 'like', $periodKey . '%')
            ->selectRaw('COALESCE(SUM(l.debit - l.credit), 0) as net')
            ->first();

        return Money::round(abs((float) ($row->net ?? 0)));
    }

    private function isPeriodClosed(int $tenantId, string $date): bool
    {
        try {
            $this->periods->assertOpen($date, $tenantId);
            return false;
        } catch (PeriodClosedException) {
            return true;
        }
    }
}
