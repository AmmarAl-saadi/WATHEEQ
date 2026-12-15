<?php

namespace App\Console\Commands;

use App\Services\Platform\DocumentRegister;
use Illuminate\Console\Command;

/** FR-G1 — the thirteen documents of §8 must exist, not be promised. */
class DocsVerifyCommand extends Command
{
    protected $signature = 'docs:verify';
    protected $description = 'Verify the thirteen §8 documents exist (FR-G1)';

    public function handle(): int
    {
        $register = DocumentRegister::make();
        $missing = $register->missing();

        foreach (DocumentRegister::DOCUMENTS as $key => $doc) {
            $this->line(sprintf(
                '%s  %-24s %s',
                in_array($key, $missing, true) ? '[MISSING]' : '[ok]     ',
                $doc['title'],
                $doc['file']
            ));
        }

        if ($missing !== []) {
            $this->error(count($missing) . ' document(s) missing: ' . implode(', ', $missing));

            return self::FAILURE;
        }

        $this->info('All ' . count(DocumentRegister::DOCUMENTS) . ' documents present.');

        return self::SUCCESS;
    }
}
