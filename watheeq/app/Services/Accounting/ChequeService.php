<?php

namespace App\Services\Accounting;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Cheque life cycle with an explicit state machine and one journal per money-moving transition.
 *
 * Received:  issue  DR cheques_in(103) / CR receivable(104)
 *            clear  DR bank(102)       / CR cheques_in(103)
 *            bounce DR receivable(104) / CR cheques_in(103)
 * Issued:    issue  DR payable(201)    / CR cheques_out(202)
 *            clear  DR cheques_out(202)/ CR bank(102)
 *            bounce DR cheques_out(202)/ CR payable(201)
 * "deposited" is a status change only (the cheque is still a portfolio item) – no journal.
 * "represented" (bounced -> under_collection) re-books the issue entry so a later clear is balanced.
 */
class ChequeService
{
    public function __construct(private JournalService $journals)
    {
    }

    public static function allowedFrom(string $status, string $type = 'received'): array
    {
        $map = [
            'under_collection' => $type === 'issued' ? ['cleared', 'bounced'] : ['deposited', 'bounced'],
            'deposited' => ['cleared', 'bounced'],
            'bounced' => ['under_collection'],
            'cleared' => [],
        ];

        return $map[$status] ?? [];
    }

    /** Create a cheque and book its originating entry atomically. @return int cheque id */
    public function create(int $tenantId, array $d): int
    {
        return DB::transaction(function () use ($tenantId, $d) {
            $date = $d['issue_date'] ?? date('Y-m-d');
            PeriodGuard::assertOpen($date, $tenantId);

            $id = DB::table('cheques')->insertGetId([
                'tenant_id' => $tenantId,
                'cheque_no' => $d['cheque_no'], 'type' => $d['type'],
                'bank_name' => $d['bank_name'], 'branch' => $d['branch'] ?? null,
                'drawer_name' => $d['drawer_name'] ?? ($d['type'] === 'received' ? 'عميل' : 'الشركة'),
                'beneficiary' => $d['beneficiary'] ?? ($d['type'] === 'issued' ? 'مورد' : 'الشركة'),
                'amount' => $d['amount'], 'due_date' => $d['due_date'],
                'status' => 'under_collection', 'notes' => $d['notes'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->bookIssue($tenantId, $id, $d['type'], (float) $d['amount'], $d['cheque_no'], $date, "cheque:issue:{$id}");
            $je = DB::table('journal_entries')->where('source_posting_key', "cheque:issue:{$id}")->value('id');
            $this->movement($tenantId, $id, 'issued', null, 'under_collection', (float) $d['amount'], $date, $je, null);
            AuditService::log('cheque.created', 'cheque', $id, null,
                ['cheque_no' => $d['cheque_no'], 'type' => $d['type'], 'amount' => $d['amount'], 'journal_entry_id' => $je], null, $tenantId);

            return $id;
        });
    }

    /** @throws ModelNotFoundException when the cheque is not this tenant's */
    public function transition(int $tenantId, int $id, string $to, ?string $date = null, ?string $notes = null): object
    {
        $cheque = DB::table('cheques')->where('id', $id)->where('tenant_id', $tenantId)->first();
        if (!$cheque) {
            throw (new ModelNotFoundException())->setModel('cheques', [$id]);
        }

        return DB::transaction(function () use ($tenantId, $cheque, $to, $date, $notes) {
            // re-read with a lock so two concurrent clicks cannot both pass the state check
            $cheque = DB::table('cheques')->where('id', $cheque->id)->where('tenant_id', $tenantId)->lockForUpdate()->first();
            $from = $cheque->status;
            if (!in_array($to, self::allowedFrom($from, $cheque->type), true)) {
                throw new AccountingException(t('انتقال غير مسموح للشيك :cheque: من (:from) إلى (:to).', ['cheque' => $cheque->cheque_no, 'from' => $from, 'to' => $to]));
            }

            $date = $date ?: date('Y-m-d');
            PeriodGuard::assertOpen($date, $tenantId);
            $amount = (float) $cheque->amount;
            $received = $cheque->type === 'received';
            $seq = DB::table('cheque_movements')->where('cheque_id', $cheque->id)->count() + 1;
            $key = "cheque:{$cheque->id}:{$seq}";
            $je = null;
            $event = $to;

            if ($to === 'cleared') {
                $je = $this->journals->post($tenantId, $date, "تحصيل/صرف شيك {$cheque->cheque_no}",
                    $received
                        ? [['role' => 'bank', 'debit' => $amount, 'description' => "تحصيل شيك {$cheque->cheque_no}"],
                           ['role' => 'cheques_in', 'credit' => $amount, 'description' => $cheque->drawer_name]]
                        : [['role' => 'cheques_out', 'debit' => $amount, 'description' => $cheque->beneficiary],
                           ['role' => 'bank', 'credit' => $amount, 'description' => "صرف شيك {$cheque->cheque_no}"]],
                    ['source_type' => 'cheque', 'source_id' => $cheque->id, 'posting_key' => $key]);
            } elseif ($to === 'bounced') {
                $je = $this->journals->post($tenantId, $date, "ارتجاع شيك {$cheque->cheque_no}",
                    $received
                        ? [['role' => 'receivable', 'debit' => $amount, 'description' => "ارتجاع شيك على {$cheque->drawer_name}"],
                           ['role' => 'cheques_in', 'credit' => $amount, 'description' => "استبعاد شيك مرتجع"]]
                        : [['role' => 'cheques_out', 'debit' => $amount, 'description' => "شيك صادر عاد للدرج"],
                           ['role' => 'payable', 'credit' => $amount, 'description' => "عودة الالتزام للمورد {$cheque->beneficiary}"]],
                    ['source_type' => 'cheque', 'source_id' => $cheque->id, 'posting_key' => $key]);
            } elseif ($to === 'under_collection') { // re-presented after a bounce
                $event = 'represented';
                $this->bookIssue($tenantId, $cheque->id, $cheque->type, $amount, $cheque->cheque_no, $date, $key);
                $je = DB::table('journal_entries')->where('source_posting_key', $key)->value('id');
            }
            // 'deposited': status only, no journal

            DB::table('cheques')->where('id', $cheque->id)->update(['status' => $to, 'updated_at' => now()]);
            $this->movement($tenantId, $cheque->id, $event, $from, $to, $amount, $date, $je, $notes);
            AuditService::log('cheque.transition', 'cheque', (int) $cheque->id, ['status' => $from],
                ['status' => $to, 'amount' => $amount, 'journal_entry_id' => $je], $notes, $tenantId);

            return DB::table('cheques')->where('id', $cheque->id)->first();
        });
    }

    private function bookIssue(int $tenantId, int $id, string $type, float $amount, string $no, string $date, string $key): void
    {
        $lines = $type === 'issued'
            ? [['role' => 'payable', 'debit' => $amount, 'description' => "تسوية مورد بشيك آجل {$no}"],
               ['role' => 'cheques_out', 'credit' => $amount, 'description' => "شيك صادر {$no}"]]
            : [['role' => 'cheques_in', 'debit' => $amount, 'description' => "شيك وارد {$no}"],
               ['role' => 'receivable', 'credit' => $amount, 'description' => "تسوية عميل بشيك {$no}"]];
        $this->journals->post($tenantId, $date, "تسجيل شيك {$no}", $lines,
            ['source_type' => 'cheque', 'source_id' => $id, 'posting_key' => $key]);
    }

    private function movement(int $tenantId, int $id, string $event, ?string $from, string $to, float $amount, string $date, $je, ?string $notes): void
    {
        DB::table('cheque_movements')->insert([
            'tenant_id' => $tenantId, 'cheque_id' => $id, 'event' => $event, 'from_status' => $from,
            'to_status' => $to, 'amount' => $amount, 'action_date' => $date,
            'journal_entry_id' => $je ?: null, 'notes' => $notes, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

