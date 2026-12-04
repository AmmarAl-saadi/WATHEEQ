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
