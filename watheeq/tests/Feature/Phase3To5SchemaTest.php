<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase3To5SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_procurement_hr_and_saas_tables_exist_after_migrations(): void
    {
        foreach ([
            'purchase_requisitions',
            'rfqs',
            'supplier_quotes',
            'contracts',
            'attachments',
            'plans',
            'subscriptions',
            'bank_accounts',
            'batches',
            'tax_snapshots',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }
    }
}
