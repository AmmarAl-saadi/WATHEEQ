<?php

use App\Support\Ui;

if (!function_exists('t')) {
    /**
     * Translate an Arabic source phrase for the active locale (§16-02).
     *
     * Views keep the Arabic text they were written with and call t('...');
     * `lang/en/ui.php` supplies the English, and an untranslated phrase falls
     * back to its Arabic source rather than printing a key.
     */
    function t(string $text, array $replace = []): string
    {
        return Ui::t($text, $replace);
    }
}

if (!function_exists('page_title')) {
    /**
     * Translate a page title for the active locale (§16-02).
     *
     * Titles are written as segments joined by `|` (`كشف الحساب | حساباتي | وثيق ERP`);
     * each segment is translated on its own, so the brand and the screen name are
     * each translated once. An untranslated segment keeps its Arabic source.
     */
    function page_title(string $title): string
    {
        $title = trim($title);

        if (app()->getLocale() === 'ar') {
            return $title;
        }

        $segments = array_filter(array_map('trim', explode('|', $title)), static fn ($s) => $s !== '');

        return implode(' | ', array_map(static fn ($s) => t($s), $segments));
    }
}
