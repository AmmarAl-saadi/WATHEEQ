<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The HR employee card has always posted `account_name` (the ledger account the
     * employee's salary accrues to) but the column was never created, so saving a new
     * employee failed with "table employees has no column named account_name".
     */
    public function up(): void
    {
        if (!Schema::hasColumn('employees', 'account_name')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('account_name')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'account_name')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('account_name');
            });
        }
    }
};
