<?php

namespace App\Console\Commands;

use App\Services\Reporting\LedgerAuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * G1 — prove or disprove that the books agree, without writing anything.
 *
 * Exit code 1 means the tenant needs a repair before the figures can be shown to
 * an accountant: either the journal itself is not balanced, or a stored account
 * balance disagrees with the posted lines.
 */
class LedgerAuditCommand extends Command
{
    protected $signature = 'ledger:audit {--tenant=1 : Tenant id to audit}';

    protected $description = 'Compare stored account balances with the posted journal (read-only)';

    public function handle(LedgerAuditService $audit): int
    {
        $tenantId = (int) $this->option('tenant');
        $tenant = DB::table('tenants')->where('id', $tenantId)->first();
        if (!$tenant) {
            $this->error("Tenant {$tenantId} does not exist.");

            return self::FAILURE;
        }

        $snap = $audit->snapshot($tenantId);

        $this->line('Tenant: ' . $tenant->name . " (#{$tenantId})");
        $this->line(sprintf('Posted journal lines: %d, debit %s = credit %s',
            $snap['lines'], number_format($snap['debit'], 3), number_format($snap['credit'], 3)));
        $this->line($snap['balanced'] ? 'The journal balances.' : 'THE JOURNAL DOES NOT BALANCE.');

        $rows = [];
        foreach ($snap['accounts'] as $a) {
            if (abs($a['diff']) < 0.0005) {
                continue;
            }
            $rows[] = [$a['code'], mb_substr($a['name'], 0, 34), $a['type'],
                number_format($a['stored'], 3), number_format($a['ledger'], 3), number_format($a['diff'], 3)];
        }

        if ($rows === []) {
            $this->info('Every stored balance equals its posted lines.');
        } else {
            $this->warn(count($rows) . ' account(s) disagree with the journal. Total gap: ' . number_format($snap['drift'], 3));
            $this->table(['Code', 'Account', 'Type', 'Stored', 'From journal', 'Difference'], $rows);
        }

        $checks = [];
        foreach ($snap['checks'] as $c) {
            $diff = $c['ledger'] - $c['operational'];
            $checks[] = [$c['label'], number_format($c['ledger'], 3), number_format($c['operational'], 3),
                number_format($diff, 3), abs($diff) < 0.0005 ? 'agree' : 'CHECK'];
        }
        $this->table(['Operational check', 'From journal', 'From data', 'Difference', ''], $checks);

        return $snap['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
