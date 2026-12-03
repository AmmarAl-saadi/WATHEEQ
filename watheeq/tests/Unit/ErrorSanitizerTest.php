<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use Tests\TestCase;

class ErrorSanitizerTest extends TestCase
{
    public function test_accounting_exception_carries_domain_message(): void
    {
        $e = new AccountingException('القيد غير متوازن.');
        $this->assertSame('القيد غير متوازن.', $e->getMessage());
    }
}
