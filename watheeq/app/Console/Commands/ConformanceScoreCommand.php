<?php

namespace App\Console\Commands;

use App\Services\Platform\DocumentRegister;
use Illuminate\Console\Command;

/**
 * §2.3 / FR-G2 / P5 — recompute the score from evidence and print the arithmetic.
 *
 * The command never reports 100 while a gate is unsigned, because the register
 * is the only source of gate points and it is read, not assumed.
 */
class ConformanceScoreCommand extends Command
{
    protected $signature = 'conformance:score {--json : Print the raw evidence payload}';
    protected $description = 'Recompute the conformance score from the matrix, documents and gate register';

    public function handle(): int
    {
        $register = DocumentRegister::make();
        $score = $register->score();
        $trace = $register->traceability();

        if ($this->option('json')) {
            $this->line(json_encode($score + ['requirements' => $trace['rows']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->table(['Evidence', 'Count', 'Weight'], [
            ['Requirements verified', $score['verified'] . ' / ' . $trace['total'], '90 points'],
            ['§8 documents present', $score['documents'] . ' / ' . count(DocumentRegister::DOCUMENTS), 'scales the code points'],
            ['§9 gates signed', $score['signed_gates'] . ' / ' . count(DocumentRegister::GATES), '10 points'],
        ]);

        $this->line(sprintf('Code points: 90 × %d/%d × %d/%d = %.2f', $score['verified'], $trace['total'],
            $score['documents'], count(DocumentRegister::DOCUMENTS), $score['code_points']));
        $this->line(sprintf('Gate points: 10 × %d/%d = %.2f', $score['signed_gates'],
            count(DocumentRegister::GATES), $score['gate_points']));

        if ($score['missing'] !== []) {
            $this->warn('Missing documents: ' . implode(', ', $score['missing']));
        }

        if ($score['signed_gates'] < count(DocumentRegister::GATES)) {
            $this->warn(sprintf(
                'SCORE %.2f / 100 — %d gate point(s) withheld until docs/signoffs/ is signed.',
                $score['score'],
                count(DocumentRegister::GATES) - $score['signed_gates']
            ));
        } else {
            $this->info(sprintf('SCORE %.2f / 100 — every gate signed.', $score['score']));
        }

        return self::SUCCESS;
    }
}
