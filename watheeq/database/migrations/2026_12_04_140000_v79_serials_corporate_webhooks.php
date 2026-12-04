<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * v7.9 — §07-01 serial numbers, §13-01 companies/branches/exchange rates,
 * §14-04 signed outbound webhooks.
 *
 * Every create is guarded, so running it on an installation that already has
 * part of the schema (or an earlier copy of this migration) is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('serial_numbers')) {
            Schema::create('serial_numbers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->default(1)->index();
                $t->unsignedBigInteger('product_id')->index();
                $t->string('serial_no', 100);
                $t->string('status', 30)->default('available');
                $t->string('reference_type', 50)->nullable();
                $t->unsignedBigInteger('reference_id')->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'serial_no']);
                $t->index(['tenant_id', 'product_id', 'status']);
            });
        }

        if (!Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->default(1)->index();
                $t->string('name', 180);
                $t->string('name_en', 180)->nullable();
                $t->string('tax_number', 30)->nullable();
                $t->string('commercial_record', 60)->nullable();
                $t->string('phone', 40)->nullable();
                $t->string('address', 255)->nullable();
                $t->string('currency', 10)->default('JOD');
                $t->boolean('is_default')->default(false);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->index(['tenant_id', 'tax_number']);
            });
        }

        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->default(1)->index();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('code', 30);
                $t->string('name', 180);
                $t->string('manager', 120)->nullable();
                $t->string('phone', 40)->nullable();
                $t->string('address', 255)->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->unique(['tenant_id', 'code']);
            });
        }

        if (!Schema::hasTable('exchange_rates')) {
            Schema::create('exchange_rates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->default(1)->index();
                $t->string('currency', 10);
                $t->string('base_currency', 10)->default('JOD');
                $t->decimal('rate', 18, 8);
                $t->date('effective_from');
                $t->timestamps();
                $t->unique(['tenant_id', 'currency', 'effective_from']);
            });
        }

        if (!Schema::hasTable('webhook_endpoints')) {
            Schema::create('webhook_endpoints', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->default(1)->index();
                $t->string('name', 120);
                $t->string('url', 500);
                $t->string('secret', 255);
                $t->json('events')->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('webhook_deliveries')) {
            Schema::create('webhook_deliveries', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->default(1)->index();
                $t->unsignedBigInteger('endpoint_id')->index();
                $t->string('event', 60);
                $t->longText('payload');
                $t->string('status', 20)->default('pending');
                $t->unsignedInteger('attempts')->default(0);
                $t->unsignedInteger('response_code')->nullable();
                $t->text('error')->nullable();
                $t->timestamp('delivered_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('companies');
    }
};
