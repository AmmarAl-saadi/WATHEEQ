<?php

namespace App\Services\Collections;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AuditService;
use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/**
 * FR-D1 — the collections workbench.
 *
 * A case is derived state: it is recalculated from the invoice ledger, never
 * typed by hand, so the worklist can never disagree with the aging report.
 * Promises are the only human assertion, and they expire on their own.
 */
class CollectionsService
{
    /** Recompute every customer's overdue position and return the case count. */
    public function refresh(int $tenantId, ?string $date = null): int
    {
        $date = $date ?: now()->toDateString();
        $rows = $this->overdueByCustomer($tenantId, $date);
        $seen = [];

        foreach ($rows as $row) {
            if (! $row->contact_id) {
                continue;
            }
            $seen[] = (int) $row->contact_id;

            $case = DB::table('collection_cases')
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $row->contact_id)
                ->first();

            $payload = [
                'total_overdue' => Money::round($row->overdue),
                'oldest_due_date' => $row->oldest,
                'last_calculated_at' => now(),
                'updated_at' => now(),
            ];

            if (! $case) {
                DB::table('collection_cases')->insert($payload + [
                    'tenant_id' => $tenantId,
                    'customer_id' => (int) $row->contact_id,
                    'status' => 'open',
                    'created_at' => now(),
                ]);

                continue;
            }

            // A promise still inside its date keeps the case promised; anything
            // else reopens a case whose balance came back.
            $promiseAlive = $case->status === 'promised'
                && $case->promise_date
                && $case->promise_date >= $date;

            if (! $promiseAlive && $case->status !== 'open') {
                $payload['status'] = 'open';
                $payload['closed_at'] = null;
            }

            DB::table('collection_cases')->where('id', $case->id)->update($payload);
        }

        $resolved = DB::table('collection_cases')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['open', 'promised', 'broken']);

        if ($seen !== []) {
            $resolved->whereNotIn('customer_id', $seen);
        }

        $resolved->update([
            'status' => 'resolved',
            'total_overdue' => 0,
            'closed_at' => now(),
            'updated_at' => now(),
        ]);

        return count($seen);
    }

    public function assign(int $tenantId, int $customerId, ?int $ownerId): int
    {
        $this->refresh($tenantId);

        $case = DB::table('collection_cases')
            ->where('tenant_id', $tenantId)
            ->where('customer_id', $customerId)
            ->first();

        if (! $case) {
            throw new AccountingException(t('لا توجد مطالبة متأخرة لهذا العميل.'));
        }

        DB::table('collection_cases')->where('id', $case->id)->update([
            'owner_id' => $ownerId,
            'assigned_at' => now(),
            'updated_at' => now(),
        ]);

        AuditService::log('collection.assigned', 'collection_case', (int) $case->id,
            ['owner_id' => $case->owner_id], ['owner_id' => $ownerId], null, $tenantId);

        return (int) $case->id;
    }

    /**
     * @param array{kind:string,outcome?:?string,note?:?string,promise_date?:?string,promise_amount?:mixed} $data
     */
    public function recordAction(int $tenantId, int $caseId, array $data, int $userId): int
    {
        $case = DB::table('collection_cases')
            ->where('tenant_id', $tenantId)
            ->where('id', $caseId)
            ->first();

        if (! $case) {
            throw new AccountingException(t('ملف التحصيل غير موجود.'));
        }

        $kind = trim((string) ($data['kind'] ?? ''));
        if (! in_array($kind, ['call', 'email', 'visit', 'note'], true)) {
            throw new AccountingException(t('نوع إجراء التحصيل غير صالح.'));
        }

        $promiseDate = $data['promise_date'] ?? null;
        $promiseAmount = isset($data['promise_amount']) && $data['promise_amount'] !== null
            ? Money::round($data['promise_amount'])
            : null;

        if ($promiseDate && $promiseDate < now()->toDateString()) {
            throw new AccountingException(t('تاريخ الوعد لا يمكن أن يكون في الماضي.'));
        }

        $actionId = DB::table('collection_actions')->insertGetId([
            'tenant_id' => $tenantId,
            'case_id' => $caseId,
            'kind' => $kind,
            'outcome' => $data['outcome'] ?? null,
            'note' => $data['note'] ?? null,
            'promise_date' => $promiseDate,
            'promise_amount' => $promiseAmount,
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $update = ['last_action_at' => now(), 'updated_at' => now()];
        if ($promiseDate) {
            $update['status'] = 'promised';
            $update['promise_date'] = $promiseDate;
            $update['promise_amount'] = $promiseAmount;
        }
        DB::table('collection_cases')->where('id', $caseId)->update($update);

        AuditService::log('collection.action', 'collection_case', $caseId, null, [
            'kind' => $kind, 'promise_date' => $promiseDate, 'promise_amount' => $promiseAmount,
        ], null, $tenantId);

        return (int) $actionId;
    }

    /** Promises whose date has passed become broken, with the evidence attached. */
    public function breakExpiredPromises(int $tenantId, ?string $date = null): int
    {
        $date = $date ?: now()->toDateString();

        $expired = DB::table('collection_cases')
            ->where('tenant_id', $tenantId)
            ->where('status', 'promised')
            ->whereNotNull('promise_date')
            ->whereDate('promise_date', '<', $date)
            ->get();

        foreach ($expired as $case) {
            DB::table('collection_cases')->where('id', $case->id)->update([
                'status' => 'broken',
                'updated_at' => now(),
            ]);

            DB::table('collection_actions')->insert([
                'tenant_id' => $tenantId,
                'case_id' => $case->id,
                'kind' => 'promise_broken',
                'outcome' => 'broken',
                'note' => t('انقضى تاريخ الوعد دون سداد.'),
                'promise_date' => $case->promise_date,
                'promise_amount' => $case->promise_amount,
                'created_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $expired->count();
    }

    public function cases(int $tenantId): array
    {
        return DB::table('collection_cases as c')
            ->leftJoin('contacts as ct', 'ct.id', '=', 'c.customer_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.owner_id')
            ->where('c.tenant_id', $tenantId)
            ->orderByDesc('c.total_overdue')
            ->select('c.*', 'ct.name as customer_name', 'ct.phone as customer_phone', 'u.name as owner_name')
            ->limit(200)
            ->get()
            ->all();
    }

    public function actions(int $tenantId, int $limit = 50): array
    {
        return DB::table('collection_actions as a')
            ->leftJoin('collection_cases as c', 'c.id', '=', 'a.case_id')
            ->leftJoin('contacts as ct', 'ct.id', '=', 'c.customer_id')
            ->where('a.tenant_id', $tenantId)
            ->orderByDesc('a.id')
            ->limit($limit)
            ->select('a.*', 'ct.name as customer_name')
            ->get()
            ->all();
    }

    /** Per-collector scoreboard: what the credit-control meeting reads. */
    public function summary(int $tenantId): array
    {
        return DB::table('collection_cases as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.owner_id')
            ->where('c.tenant_id', $tenantId)
            ->whereIn('c.status', ['open', 'promised', 'broken'])
            ->groupBy('c.owner_id', 'u.name')
            ->selectRaw('c.owner_id, u.name as owner_name, COUNT(*) as cases')
            ->selectRaw('SUM(c.total_overdue) as overdue')
            ->selectRaw("SUM(CASE WHEN c.status = 'promised' THEN 1 ELSE 0 END) as promised")
            ->selectRaw("SUM(CASE WHEN c.status = 'broken' THEN 1 ELSE 0 END) as broken")
            ->orderByDesc('overdue')
            ->get()
            ->all();
    }

    private function overdueByCustomer(int $tenantId, string $date)
    {
        return DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('contact_id')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $date)
            ->groupBy('contact_id')
            ->selectRaw('contact_id, SUM(grand_total) as overdue, MIN(due_date) as oldest')
            ->get();
    }
}
