<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * §02-02 document lifecycle. `status` on invoices is the PAYMENT status
 * (paid / partial / unpaid) and must never carry approval state, so the
 * lifecycle gets its own column. Nullable-by-default would let a document
 * skip draft, hence the explicit 'draft' default.
 */
return new class extends Migration
{
    private array $tables = ['invoices', 'vouchers', 'journal_entries', 'expenses'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'document_status')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('document_status', 20)->default('draft')->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'document_status')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('document_status');
                });
            }
        }
    }
};
