<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['work_orders', 'progress_billings'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'journal_entry_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('journal_entry_id')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        // Forward-only migrations per §12-03.
    }
};
