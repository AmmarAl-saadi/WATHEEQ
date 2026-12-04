<?php

namespace App\Support;

/**
 * §16-02 — the interface dictionary.
 *
 * Arabic is the source language written in the Blade files. `lang/en/ui.php`
 * maps each Arabic phrase to its English rendering, so a phrase translated once
 * is translated on every screen that uses it. Anything not yet in the catalogue
 * falls back to the Arabic source instead of showing a raw key.
 */
class Ui
{
    /** @var array<string,string>|null */
    private static ?array $english = null;

    /** @var array<string,string>|null */
    private static ?array $arabic = null;

    public static function t(string $text, array $replace = []): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $out = app()->getLocale() === 'ar'
            ? (self::arabic()[$text] ?? $text)
            : (self::english()[$text] ?? $text);

        foreach ($replace as $key => $value) {
            $out = str_replace(':' . $key, (string) $value, $out);
        }

        return $out;
    }

    public static function has(string $text): bool
    {
        return isset(self::english()[trim($text)]);
    }

    /** @return array<string,string> */
    public static function english(): array
    {
        return self::$english ??= self::load('en');
    }

    /** @return array<string,string> */
    public static function arabic(): array
    {
        return self::$arabic ??= self::load('ar');
    }

    public static function flush(): void
    {
        self::$english = self::$arabic = null;
    }

    /** @return array<string,string> */
    private static function load(string $locale): array
    {
        $path = lang_path("{$locale}/ui.php");
        $files = array_merge(
            is_file($path) ? [$path] : [],
            glob(lang_path("{$locale}/ui/*.php")) ?: []
        );

        $map = [];
        foreach ($files as $file) {
            $part = require $file;
            if (is_array($part)) {
                $map += $part;
            }
        }
        if ($map === []) {
            return [];
        }

        $clean = [];
        foreach ($map as $source => $translation) {
            $clean[trim((string) $source)] = (string) $translation;
        }

        return $clean;
    }
}
