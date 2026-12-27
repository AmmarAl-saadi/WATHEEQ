<?php

namespace App\Console\Commands;

use App\Support\Ui;
use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;

/**
 * §16-02 — measure the bilingual sweep instead of guessing at it.
 *
 * Scans every Blade view, and every `t('…')` call in app/ (flash messages,
 * exception messages, validation text), lists the Arabic phrases that do not
 * yet have an English entry, and writes them to storage/app/ui-missing.txt
 * grouped by file. Exit code is 0 even when phrases are missing, so it can run
 * as a report in cron.
 */
class UiExtract extends Command
{
    protected $signature = 'ui:extract {--view= : Limit to one view path or filename}';
    protected $description = 'List Arabic interface phrases that still lack an English translation';

    public function handle(): int
    {
        $only = $this->option('view');
        $missingByPhrase = [];
        $missingByFile = [];
        $total = 0;

        $sources = [];
        foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
            $sources[] = [$file->getPathname(), 'views/' . str_replace('\\', '/', $file->getRelativePathname())];
        }
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            $sources[] = [$file->getPathname(), 'app/' . str_replace('\\', '/', $file->getRelativePathname())];
        }

        foreach ($sources as [$pathname, $path]) {
            if ($only && !str_contains($path, (string) $only)) {
                continue;
            }

            $contents = (string) file_get_contents($pathname);
            // Views are scanned twice: bare text nodes, and the phrases already
            // wrapped in t('…') inside an expression or a label glued to a value.
            $phrases = str_ends_with($pathname, '.blade.php')
                ? array_values(array_unique(array_merge($this->phrases($contents), $this->phpPhrases($contents))))
                : $this->phpPhrases($contents);
            if ($phrases === []) {
                continue;
            }

            $absent = [];
            foreach ($phrases as $phrase) {
                if (!Ui::has($phrase)) {
                    $absent[] = $phrase;
                    $missingByPhrase[$phrase] = ($missingByPhrase[$phrase] ?? 0) + 1;
                }
            }

            $total += count($absent);
            $missingByFile[$path] = count($absent);
        }

        arsort($missingByFile);
        arsort($missingByPhrase);

        $lines = ['Watheeq UI translation backlog — ' . date('Y-m-d H:i')];
        foreach ($missingByFile as $path => $count) {
            if ($count > 0) {
                $lines[] = sprintf('%4d  %s', $count, $path);
            }
        }
        $lines[] = '';
        $lines[] = 'Phrases (Arabic => English):';
        $lines[] = '';
        foreach ($missingByPhrase as $phrase => $count) {
            $lines[] = sprintf('%-3d %s', $count, $phrase);
        }

        $target = storage_path('app/ui-missing.txt');
        @mkdir(dirname($target), 0775, true);
        file_put_contents($target, implode("\n", $lines) . "\n");

        $this->info('Translated phrases: ' . count(Ui::english()));
        $this->info("Missing occurrences: {$total} across " . count(array_filter($missingByFile)) . ' file(s)');
        $this->line('Report written to storage/app/ui-missing.txt');

        return self::SUCCESS;
    }

    /**
     * Arabic phrases in text nodes and user-visible attributes, trimmed and
     * de-duplicated. Script blocks are skipped because translating a JS literal
     * with an HTML-escaping helper would corrupt the string.
     *
     * @return array<int,string>
     */
    public function phrases(string $contents): array
    {
        $contents = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $contents) ?? $contents;

        $found = [];
        if (preg_match_all('/>([^<>]+)</u', $contents, $m)) {
            foreach ($m[1] as $text) {
                $found[] = trim(html_entity_decode($text));
            }
        }
        if (preg_match_all('/\b(?:title|placeholder|aria-label|alt)="([^"]*)"/u', $contents, $m)) {
            foreach ($m[1] as $text) {
                $found[] = trim($text);
            }
        }

        $out = [];
        foreach ($found as $text) {
            if ($text === '' || !preg_match('/[\x{0600}-\x{06FF}]/u', $text)) {
                continue;
            }
            // A text node that closes a Blade expression (`... }}`) is not
            // prose: it is the tail of a PHP statement the template prints.
            if (str_contains($text, '{{') || str_contains($text, '}}') || str_contains($text, '@')) {
                continue;
            }
            // Skip PHP/Blade expression fragments matched between `=>`/`->` and the next `<`.
            if (str_starts_with($text, "t('") || str_starts_with($text, 't("') || str_contains($text, '?? t(')) {
                continue;
            }
            $out[$text] = $text;
        }

        return array_values($out);
    }

    /**
     * Arabic phrases passed to t() in PHP code — the flash, validation and
     * exception messages raised by controllers, middleware and services.
     *
     * @return array<int,string>
     */
    public function phpPhrases(string $contents): array
    {
        $out = [];
        if (preg_match_all('/\bt\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/u', $contents, $m)) {
            foreach ($m[2] as $text) {
                $text = trim($text);
                if ($text !== '' && preg_match('/[\x{0600}-\x{06FF}]/u', $text)) {
                    $out[$text] = $text;
                }
            }
        }

        return array_values($out);
    }
}
