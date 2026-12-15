<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employee_leaves')) {
            Schema::create('employee_leaves', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('employee_id')->index();
                $table->string('leave_type', 30)->default('annual'); // annual, sick, unpaid, maternity, official
                $table->date('start_date');
                $table->date('end_date');
                $table->unsignedSmallInteger('days')->default(1);
                $table->string('status', 20)->default('pending'); // pending, approved, rejected
                $table->text('reason')->nullable();
                $table->string('approved_by', 120)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_leaves');
    }
};
