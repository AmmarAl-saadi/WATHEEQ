<?php

namespace App\Console\Commands;

use App\Services\JoFotaraService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProcessJoFotaraOutbox extends Command
{
    protected $signature = 'jofotara:process-outbox {--limit=20}';
    protected $description = 'Resumable, idempotent JoFotara outbox relay for cPanel cron (P-2)';

    public function handle(): int
    {
        if (!Schema::hasTable('jofotara_outbox')) {
            return self::SUCCESS;
        }

        $items = DB::table('jofotara_outbox')
            ->whereIn('status', ['pending', 'retry_scheduled'])
            ->where(function ($q) {
                $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
            })
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $service = app(JoFotaraService::class);

        foreach ($items as $item) {
            $attempts = ((int) ($item->attempts ?? 0)) + 1;
            DB::table('jofotara_outbox')->where('id', $item->id)->update([
                'status' => 'sending',
                'attempts' => $attempts,
                'updated_at' => now(),
            ]);

            try {
                $result = $service->submitInvoice((int) $item->invoice_id);
                $jStatus = strtoupper((string) ($result['status'] ?? ''));

                if (in_array($jStatus, ['SUBMITTED', 'SIMULATED', 'ACCEPTED'], true)) {
                    $status = 'accepted';
                    $nextRetry = null;
                } elseif (in_array($jStatus, ['TIMEOUT', 'UNCERTAIN'], true)) {
                    // CT-09: Quarantine timed-out submissions as 'uncertain'; never resend without reconciliation
                    $status = 'uncertain';
                    $nextRetry = null;
                } elseif ($jStatus === 'CONNECTION_FAILED') {
                    $status = $attempts >= 5 ? 'dead' : 'retry_scheduled';
                    $nextRetry = $status === 'retry_scheduled' ? now()->addMinutes(2 ** $attempts) : null;
                } else {
                    $status = 'rejected';
                    $nextRetry = null;
                }
            } catch (\Throwable $e) {
                $status = 'uncertain';
                $nextRetry = null;
            }

            DB::table('jofotara_outbox')->where('id', $item->id)->update([
                'status' => $status,
                'next_retry_at' => $nextRetry,
                'updated_at' => now(),
            ]);
        }

        $this->info('Processed ' . $items->count() . ' outbox items.');
        return self::SUCCESS;
    }
}
