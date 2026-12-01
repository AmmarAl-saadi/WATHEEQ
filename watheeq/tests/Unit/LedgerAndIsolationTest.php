<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\JournalService;
use App\Services\Security\PermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LedgerAndIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('name');
            $t->string('role')->default('user');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('module');
            $t->timestamps();
        });
        Schema::create('role_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('permission_id');
        });
        Schema::create('user_roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('fiscal_years', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('title');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status')->default('open');
        });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('code');
            $t->string('name');
            $t->string('type')->default('asset');
            $t->decimal('balance', 15, 3)->default(0);
        });
        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('entry_number');
            $t->date('entry_date');
            $t->string('description')->nullable();
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('source_posting_key')->nullable();
            $t->unsignedBigInteger('reversed_entry_id')->nullable();
            $t->string('status')->default('posted');
            $t->timestamps();
        });
        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('journal_entry_id');
            $t->unsignedBigInteger('account_id');
            $t->decimal('debit', 15, 3)->default(0);
            $t->decimal('credit', 15, 3)->default(0);
            $t->string('memo')->nullable();
        });

        DB::table('tenants')->insert(['id' => 1, 'name' => 'Tenant A']);
        DB::table('tenants')->insert(['id' => 2, 'name' => 'Tenant B']);
        DB::table('accounts')->insert([
            ['id' => 1, 'tenant_id' => 1, 'code' => '1101', 'name' => 'Cash', 'type' => 'asset'],
            ['id' => 2, 'tenant_id' => 1, 'code' => '4101', 'name' => 'Sales', 'type' => 'revenue'],
        ]);
    }

    public function test_gc03_unbalanced_journal_is_rejected(): void
    {
        $this->expectException(AccountingException::class);

        app(JournalService::class)->post(1, date('Y-m-d'), 'Unbalanced', [
            ['account_id' => 1, 'debit' => 100.000, 'credit' => 0],
            ['account_id' => 2, 'debit' => 0, 'credit' => 90.000],
        ]);
    }

    public function test_gc04_posting_into_closed_period_is_rejected(): void
    {
        DB::table('fiscal_years')->insert([
            'tenant_id' => 1,
            'title' => 'FY 2025',
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'status' => 'closed',
        ]);

        $this->expectException(\Throwable::class);

        app(JournalService::class)->post(1, '2025-06-15', 'Closed period test', [
            ['account_id' => 1, 'debit' => 100.000, 'credit' => 0],
            ['account_id' => 2, 'debit' => 0, 'credit' => 100.000],
        ]);
    }

    public function test_gc11_rbac_permission_and_tenant_isolation(): void
    {
        DB::table('users')->insert([
            ['id' => 10, 'tenant_id' => 1, 'name' => 'Sales', 'role' => 'sales', 'is_active' => true],
        ]);
        DB::table('roles')->insert(['id' => 1, 'tenant_id' => 1, 'name' => 'sales']);
        DB::table('permissions')->insert(['id' => 1, 'name' => 'sales.view', 'module' => 'sales']);
        DB::table('role_permissions')->insert(['role_id' => 1, 'permission_id' => 1]);
        DB::table('user_roles')->insert(['tenant_id' => 1, 'user_id' => 10, 'role_id' => 1]);

        $this->assertTrue(PermissionService::can(10, 'sales.view', 1));
        $this->assertFalse(PermissionService::can(10, 'accounting.post', 1));
        $this->assertFalse(PermissionService::can(10, 'sales.view', 2));
    }
}
