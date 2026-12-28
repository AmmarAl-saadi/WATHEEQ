<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DemoBaselineSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = Schema::hasTable('tenants') ? (int) (DB::table('tenants')->orderBy('id')->value('id') ?? 0) : 0;
        if ($tenantId <= 0 && Schema::hasTable('tenants')) {
            $tenantId = (int) DB::table('tenants')->insertGetId([
                'name' => 'شركة وثيق التجريبية',
                'currency' => 'JOD',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        if ($tenantId <= 0) {
            $tenantId = 1;
        }

        if (Schema::hasTable('tax_codes') && !DB::table('tax_codes')->where('code', 'GST16')->exists()) {
            $codeId = DB::table('tax_codes')->insertGetId([
                'tenant_id' => $tenantId,
                'code' => 'GST16',
                'name' => 'ضريبة المبيعات العامة 16%',
                'category' => 'standard',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (Schema::hasTable('tax_rules')) {
                DB::table('tax_rules')->insert([
                    'tenant_id' => $tenantId,
                    'tax_code_id' => $codeId,
                    'rate' => 16.0,
                    'effective_from' => '2020-01-01',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
        if (Schema::hasTable('system_preferences')) {
            foreach (['ssc_employee_rate' => '7.5', 'ssc_employer_rate' => '14.25'] as $k => $v) {
                if (!DB::table('system_preferences')->where('tenant_id', $tenantId)->where('key', $k)->exists()) {
                    DB::table('system_preferences')->insert([
                        'tenant_id' => $tenantId,
                        'key' => $k,
                        'value' => $v,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }
}
