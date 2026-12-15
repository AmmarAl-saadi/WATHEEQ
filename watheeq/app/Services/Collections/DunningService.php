<?php

namespace App\Services\Collections;

use App\Services\Accounting\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * FR-D2 — dunning levels and reminder scheduling.
 *
 * The highest level whose threshold the customer has crossed is issued once per
 * customer per calendar month. The unique key is the idempotency guarantee; the
 * delivery row is the audit trail a customer dispute is answered from.
 */
class DunningService
{
    public function seedDefaultLevels(int $tenantId): void
    {
        if (DB::table('dunning_levels')->where('tenant_id', $tenantId)->exists()) {
            return;
        }

        $defaults = [
            ['level' => 1, 'days_overdue' => 15, 'template_ar' => 'تذكير ودّي بفاتورة مستحقة.', 'template_en' => 'A friendly reminder about an overdue invoice.'],
            ['level' => 2, 'days_overdue' => 30, 'template_ar' => 'مطالبة ثانية: يرجى السداد لتجنب إيقاف الحساب.', 'template_en' => 'Second notice: please settle to avoid account suspension.'],
            ['level' => 3, 'days_overdue' => 60, 'template_ar' => 'إشعار أخير قبل إحالة الملف إلى التحصيل القانوني.', 'template_en' => 'Final notice before the file is referred to legal collection.'],
        ];

        foreach ($defaults as $row) {
            DB::table('dunning_levels')->insert($row + [
                'tenant_id' => $tenantId,
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function levels(int $tenantId): array
    {
        return DB::table('dunning_levels')
            ->where('tenant_id', $tenantId)
            ->where('active', true)
            ->orderBy('days_overdue')
            ->get()
            ->all();
    }

    /** The highest level the customer has crossed, or null when below all of them. */
    public function levelFor(int $tenantId, int $daysOverdue): ?object
    {
        return DB::table('dunning_levels')
            ->where('tenant_id', $tenantId)
            ->where('active', true)
            ->where('days_overdue', '<=', $daysOverdue)
            ->orderByDesc('days_overdue')
            ->first();
    }

    public function issueForCustomer(int $tenantId, int $customerId, ?string $date = null): ?int
    {
        $date = $date ?: now()->toDateString();
        $position = $this->overduePosition($tenantId, $customerId, $date);

        if (! $position || (int) $position->days === 0) {
            return null;
        }

        $level = $this->levelFor($tenantId, (int) $position->days);
        if (! $level) {
            return null;
        }

        $periodKey = substr($date, 0, 7);

        $existing = DB::table('dunning_issues')
            ->where('tenant_id', $tenantId)
            ->where('customer_id', $customerId)
            ->where('level_id', $level->id)
            ->where('period_key', $periodKey)
            ->value('id');

        // Already issued this month: a re-run issues nothing new.
        if ($existing) {
            return null;
        }

        $email = (string) (DB::table('contacts')->where('id', $customerId)->value('email') ?? '');

        return DB::transaction(function () use ($tenantId, $customerId, $level, $periodKey, $position, $email, $date): int {
            $issueId = DB::table('dunning_issues')->insertGetId([
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'level_id' => $level->id,
                'period_key' => $periodKey,
                'amount' => Money::round($position->amount),
                'status' => 'issued',
                'issued_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $deliveryId = DB::table('message_deliveries')->insertGetId([
                'tenant_id' => $tenantId,
                'channel' => 'email',
                'to_address' => $email !== '' ? $email : 'unknown@example.invalid',
                'document_type' => 'dunning',
                'document_id' => $issueId,
                'status' => 'queued',
                'attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('dunning_issues')->where('id', $issueId)->update(['delivery_id' => $deliveryId]);

            return (int) $issueId;
        });
    }

    /** @return array{issued:int,skipped:int} */
    public function run(int $tenantId, ?string $date = null): array
    {
        $date = $date ?: now()->toDateString();
        $issued = 0;
        $skipped = 0;

        foreach ($this->overdueCustomers($tenantId, $date) as $customerId) {
            $id = $this->issueForCustomer($tenantId, (int) $customerId, $date);
            $id === null ? $skipped++ : $issued++;
        }

        return ['issued' => $issued, 'skipped' => $skipped];
    }

    public function issues(int $tenantId, int $limit = 50): array
    {
        return DB::table('dunning_issues as i')
            ->leftJoin('contacts as c', 'c.id', '=', 'i.customer_id')
            ->leftJoin('dunning_levels as l', 'l.id', '=', 'i.level_id')
            ->where('i.tenant_id', $tenantId)
            ->orderByDesc('i.id')
            ->limit($limit)
            ->select('i.*', 'c.name as customer_name', 'l.level', 'l.days_overdue')
            ->get()
            ->all();
    }

    private function overdueCustomers(int $tenantId, string $date): array
    {
        return DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('type', 'sale')
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('contact_id')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $date)
            ->distinct()
            ->pluck('contact_id')
            ->all();
    }

    private function overduePosition(int $tenantId, int $customerId, string $date): ?object
    {
        $oldest = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('contact_id', $customerId)
            ->where('type', 'sale')
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $date)
            ->min('due_date');

        if (! $oldest) {
            return null;
        }

        $amount = DB::table('invoices')
            ->where('tenant_id', $tenantId)
            ->where('contact_id', $customerId)
            ->where('type', 'sale')
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $date)
            ->sum('grand_total');

        return (object) [
            'days' => Carbon::parse($oldest)->startOfDay()->diffInDays(Carbon::parse($date)->startOfDay()),
            'amount' => (float) $amount,
        ];
    }
}
