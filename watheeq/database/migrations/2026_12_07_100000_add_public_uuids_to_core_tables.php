<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'tenants',
        'companies',
        'users',
        'customers',
        'suppliers',
        'products',
        'accounts',
        'journal_entries',
        'invoices',
        'purchase_orders',
        'cheques',
        'projects',
        'employees',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'uuid')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->uuid('uuid')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
    }
};
