<?php

namespace App\Console\Commands;

use App\Services\Platform\AuditIntegrityService;
use Illuminate\Console\Command;

/** FR-E3 — verify the audit hash chain and name the first row that breaks it. */
class SecurityAuditIntegrityCommand extends Command
{
    protected $signature = 'security:audit-integrity';
    protected $description = 'Verify the tamper-evident audit log hash chain (FR-E3)';

    public function handle(AuditIntegrityService $integrity): int
    {
        $result = $integrity->verify();

        if (! $result['ok']) {
            $this->error(sprintf(
                'Audit chain broken at row %d (%s) after %d verified rows.',
                $result['first_bad_id'], $result['reason'], $result['checked']
            ));

            return self::FAILURE;
        }

        $this->info("Audit chain verified: {$result['checked']} hashed rows, no breaks.");

        return self::SUCCESS;
    }
}
