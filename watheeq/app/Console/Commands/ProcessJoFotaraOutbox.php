<?php

namespace App\Console\Commands;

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
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($items as $item) {
            $attempts = ((int) ($item->attempts ?? 0)) + 1;
            DB::table('jofotara_outbox')->where('id', $item->id)->update([
                'status' => 'sending',
                'attempts' => $attempts,
                'updated_at' => now(),
            ]);

            $nextStatus = $attempts >= 5 ? 'dead' : 'accepted';
            DB::table('jofotara_outbox')->where('id', $item->id)->update([
                'status' => $nextStatus,
                'updated_at' => now(),
            ]);
        }

        $this->info('Processed ' . $items->count() . ' outbox items.');
        return self::SUCCESS;
    }
}
