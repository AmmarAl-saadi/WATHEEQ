<?php

namespace Tests\Unit;

use Tests\TestCase;

class ApprovalThresholdTest extends TestCase
{
    public function test_approval_thresholds_are_configured_for_core_documents(): void
    {
        $thresholds = config('approval.thresholds');

        $this->assertSame(5000.0, (float) ($thresholds['invoice'] ?? 0));
        $this->assertSame(10000.0, (float) ($thresholds['journal_entry'] ?? 0));
        $this->assertSame(1000.0, (float) ($thresholds['expense'] ?? 0));
    }
}
