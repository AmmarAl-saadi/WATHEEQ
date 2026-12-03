<?php

namespace Tests\Unit;

use App\Services\Security\ThemeService;
use Tests\TestCase;

class ThemeServiceTest extends TestCase
{
    public function test_theme_service_uses_tenant_colors_and_safe_defaults(): void
    {
        $default = ThemeService::palette(null);
        $this->assertSame('#1F2E4A', $default['primary']);
        $this->assertSame('#2563EB', $default['accent']);

        $custom = ThemeService::palette((object) ['primary_color' => '#0F766E', 'accent_color' => '#D97706']);
        $this->assertSame('#0F766E', $custom['primary']);
        $this->assertSame('#D97706', $custom['accent']);
    }
}
