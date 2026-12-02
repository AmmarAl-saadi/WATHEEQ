<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (Schema::hasColumn('invoices', 'subtotal')) {
                    $table->decimal('subtotal', 15, 3)->change();
                }
                if (Schema::hasColumn('invoices', 'tax_amount')) {
                    $table->decimal('tax_amount', 15, 3)->change();
                }
                if (Schema::hasColumn('invoices', 'total')) {
                    $table->decimal('total', 15, 3)->change();
                }
            });
        }
    }

    public function down(): void
    {
        // Forward-only money precision widening (P-1)
    }
};
