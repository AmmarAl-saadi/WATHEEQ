<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vouchers') && Schema::hasColumn('vouchers', 'amount')) {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->decimal('amount', 15, 3)->change();
            });
        }

        if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'amount')) {
            Schema::table('expenses', function (Blueprint $table) {
                $table->decimal('amount', 15, 3)->change();
            });
        }

        if (Schema::hasTable('cheques') && Schema::hasColumn('cheques', 'amount')) {
            Schema::table('cheques', function (Blueprint $table) {
                $table->decimal('amount', 15, 3)->change();
            });
        }
    }

    public function down(): void
    {
        // Forward-only precision widening
    }
};
