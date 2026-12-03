<?php

namespace App\Services\Security;

class ThemeService
{
    public static function palette(?object $tenant): array
    {
        $primary = ($tenant && !empty($tenant->primary_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $tenant->primary_color))
            ? $tenant->primary_color
            : '#1F2E4A';

        $accent = ($tenant && !empty($tenant->accent_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $tenant->accent_color))
            ? $tenant->accent_color
            : '#2563EB';

        return [
            'primary' => $primary,
            'accent'  => $accent,
        ];
    }
}
