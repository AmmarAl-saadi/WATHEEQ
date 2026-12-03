<?php

namespace Tests\Unit;

use Tests\TestCase;

class ConfigAndPaginationTest extends TestCase
{
    public function test_pagination_per_page_is_configured(): void
    {
        $this->assertGreaterThanOrEqual(10, config('pagination.per_page'));
    }
}
