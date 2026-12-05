<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Browser-side text (script blocks and inline event handlers) is generated after
 * the server rendered the page, so the translator has to run before it reaches
 * the browser: {{ t('…') }} for text and @json(t('…')) for a JavaScript string.
 *
 * This guard fails when Arabic is written straight into a script block or an
 * on*="" handler, because that text can no longer follow the interface language.
 * Submitted payloads (value="…") and matching keywords are allowed with a
 * `@data` marker on the line.
 */
class NoUntranslatedScriptArabicTest extends TestCase
{
    private const ARABIC = '/[\x{0600}-\x{06FF}]/u';

    public function test_script_text_is_translated(): void
    {
        $offenders = [];

        foreach ($this->views() as $path) {
            $source = file_get_contents($path);
            $relative = str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);

            foreach ($this->scriptBodies($source, $relative) as [$line, $text]) {
                $mine = $this->untranslated($text);
                if ($mine !== null) {
                    $offenders[] = $relative.':'.$line.' '.$mine;
                }
            }
        }

        $this->assertSame([], $offenders, "Untranslated Arabic reaches the browser from JavaScript:\n".implode("\n", $offenders));
    }

    /** @return array<int, string> */
    private function views(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Every <script> block body and on* handler, split per line so a failure names
     * the place to fix.
     *
     * @return array<int, array{0:int, 1:string}>
     */
    private function scriptBodies(string $source, string $relative): array
    {
        $lines = [];
        $lineOf = static fn (int $offset): int => substr_count(substr($source, 0, $offset), "\n") + 1;

        if (preg_match_all('/<script\b[^>]*>(.*?)<\/script>/is', $source, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as [$body, $offset]) {
                $start = $lineOf($offset);
                foreach (explode("\n", $body) as $i => $line) {
                    if (preg_match(self::ARABIC, $line)) {
                        $lines[] = [$start + $i, $line];
                    }
                }
            }
        }

        if (preg_match_all('/\bon[a-z]+="([^"]*)"/i', $source, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as [$value, $offset]) {
                if (preg_match(self::ARABIC, $value)) {
                    $lines[] = [$lineOf($offset), $value];
                }
            }
        }

        return $lines;
    }

    /** Arabic left in a fragment once translated spans, payloads and @data lines are removed. */
    private function untranslated(string $text): ?string
    {
        if (str_contains($text, '@data')) {
            return null;
        }

        // Blade echoes are rendered (and translated) on the server
        $stripped = preg_replace('/\{\{.*?\}\}/su', '', $text);
        // the translation calls themselves, with nested parentheses and arguments
        $stripped = $this->stripCall((string) $stripped, '@json');
        $stripped = $this->stripCall((string) $stripped, 't', true);
        // submitted payloads, not interface text
        $stripped = preg_replace(['/\bvalue="[^"]*"/u', "/\\bvalue='[^']*'/u"], '', (string) $stripped);

        return preg_match(self::ARABIC, (string) $stripped) ? trim($text) : null;
    }

    /** Remove every call of $needle(...) up to its balanced closing parenthesis. */
    private function stripCall(string $text, string $needle, bool $asFunction = false): string
    {
        $pattern = $asFunction ? '/(?<![\w$>)])'.preg_quote($needle, '/').'\s*\(/' : '/'.preg_quote($needle, '/').'\s*\(/';
        $offset = 0;

        while (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $match[0][1];
            $i = $start + strlen($match[0][0]);
            $depth = 1;
            $quote = null;
            $length = strlen($text);

            while ($i < $length && $depth > 0) {
                $char = $text[$i];

                if ($quote !== null) {
                    if ($char === '\\') {
                        $i++;
                    } elseif ($char === $quote) {
                        $quote = null;
                    }
                } elseif ($char === "'" || $char === '"') {
                    $quote = $char;
                } elseif ($char === '(') {
                    $depth++;
                } elseif ($char === ')') {
                    $depth--;
                }

                $i++;
            }

            $text = substr($text, 0, $start).substr($text, $i);
            $offset = $start;
        }

        return $text;
    }
}
