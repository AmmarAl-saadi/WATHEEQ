<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DemoBaselineSeeder extends Seeder
{
    public function run(): void
    {
        if (Schema::hasTable('tenants') && !DB::table('tenants')->where('id', 1)->exists()) {
            DB::table('tenants')->insert([
                'id' => 1,
                'name' => 'شركة وثيق التجريبية',
                'currency' => 'JOD',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('tax_codes') && !DB::table('tax_codes')->where('code', 'GST16')->exists()) {
            $codeId = DB::table('tax_codes')->insertGetId([
                'tenant_id' => 1,
                'code' => 'GST16',
                'name' => 'ضريبة المبيعات العامة 16%',
                'category' => 'standard',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (Schema::hasTable('tax_rules')) {
                DB::table('tax_rules')->insert([
                    'tenant_id' => 1,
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
                if (!DB::table('system_preferences')->where('tenant_id', 1)->where('key', $k)->exists()) {
                    DB::table('system_preferences')->insert([
                        'tenant_id' => 1,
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
