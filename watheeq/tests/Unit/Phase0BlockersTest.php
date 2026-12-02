<?php

namespace Tests\Unit;

use Tests\TestCase;

class Phase0BlockersTest extends TestCase
{
    public function test_operating_timezone_is_asia_amman(): void
    {
        $this->assertSame('Asia/Amman', config('app.timezone'));
    }

    public function test_public_live_audit_script_is_removed(): void
    {
        $this->assertFileDoesNotExist(public_path('live_audit.php'));
    }
}
