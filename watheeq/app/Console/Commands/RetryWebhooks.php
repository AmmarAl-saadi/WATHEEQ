<?php

namespace App\Console\Commands;

use App\Services\Integration\WebhookService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * §14-04 — cPanel has no queue worker, so pending/failed deliveries are retried
 * from cron. Idempotent: a delivered row is never re-sent.
 */
class RetryWebhooks extends Command
{
    protected $signature = 'webhooks:retry {--limit=50}';
    protected $description = 'Retry pending or failed signed webhook deliveries (safe for cPanel cron)';

    public function handle(WebhookService $webhooks): int
    {
        if (!Schema::hasTable('webhook_deliveries')) {
            $this->info('No webhook tables yet — nothing to retry.');

            return self::SUCCESS;
        }

        $sent = $webhooks->retryFailed((int) $this->option('limit'));
        $this->info("Delivered {$sent} webhook(s).");

        return self::SUCCESS;
    }
}
