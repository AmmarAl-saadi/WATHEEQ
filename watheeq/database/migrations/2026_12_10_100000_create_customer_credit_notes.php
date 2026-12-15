<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_credit_notes')) {
            Schema::create('customer_credit_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('invoice_id')->index();
                $table->unsignedBigInteger('customer_id')->index();
                $table->date('note_date');
                $table->string('reason')->nullable();
                $table->decimal('subtotal', 18, 3)->default(0);
                $table->decimal('tax_amount', 18, 3)->default(0);
                $table->decimal('total', 18, 3)->default(0);
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->string('status', 20)->default('posted');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
    }
};
