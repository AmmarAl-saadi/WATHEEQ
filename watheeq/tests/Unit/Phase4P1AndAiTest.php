<?php

namespace Tests\Unit;

use App\Services\Security\AiReadOnlyGuardService;
use Tests\TestCase;

class Phase4P1AndAiTest extends TestCase
{
    public function test_ai_guard_blocks_write_sql_and_allows_select(): void
    {
        $this->assertTrue(AiReadOnlyGuardService::isSafeQuery('SELECT id, name FROM accounts WHERE tenant_id = 1'));
        $this->assertFalse(AiReadOnlyGuardService::isSafeQuery('DELETE FROM journal_entries WHERE id = 1'));
        $this->assertFalse(AiReadOnlyGuardService::isSafeQuery('UPDATE users SET role = "admin"'));
    }

    public function test_ai_guard_redacts_sensitive_fields(): void
    {
        $clean = AiReadOnlyGuardService::redactSensitive([
            'name' => 'Admin',
            'password' => 'secret123',
            'client_secret' => 'jofotara-key',
        ]);

        $this->assertSame('Admin', $clean['name']);
        $this->assertSame('[REDACTED]', $clean['password']);
        $this->assertSame('[REDACTED]', $clean['client_secret']);
    }
}
