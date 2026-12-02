<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaMigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_migrations_create_core_and_lifecycle_tables(): void
    {
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('tenants'));
        $this->assertTrue(Schema::hasTable('invoices'));
        $this->assertTrue(Schema::hasColumn('invoices', 'document_status'));
        $this->assertTrue(Schema::hasTable('approval_logs'));
        $this->assertTrue(Schema::hasTable('fiscal_periods'));
        $this->assertTrue(Schema::hasTable('tax_codes'));
        $this->assertTrue(Schema::hasTable('tax_rules'));
        $this->assertTrue(Schema::hasTable('valuation_layers'));
        $this->assertTrue(Schema::hasTable('ecommerce_orders'));
    }
}
