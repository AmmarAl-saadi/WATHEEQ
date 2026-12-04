<?php

namespace Tests\Unit;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\PayrollRules;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('payroll_rules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('rule_name');
            $t->decimal('employee_ssc_pct', 6, 3)->default(0);
            $t->decimal('employer_ssc_pct', 6, 3)->default(0);
            $t->decimal('ssc_cap', 15, 3)->nullable();
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('system_preferences', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
        });

        DB::table('payroll_rules')->insert([
            [
                'tenant_id' => 1, 'rule_name' => '2025 decree', 'employee_ssc_pct' => 7.5,
                'employer_ssc_pct' => 14.25, 'ssc_cap' => 3000,
                'effective_from' => '2025-01-01', 'effective_to' => '2025-12-31', 'is_active' => true,
            ],
            [
                'tenant_id' => 1, 'rule_name' => '2026 decree', 'employee_ssc_pct' => 8.0,
                'employer_ssc_pct' => 15.0, 'ssc_cap' => 3500,
                'effective_from' => '2026-01-01', 'effective_to' => null, 'is_active' => true,
            ],
        ]);
    }

    public function test_back_dated_month_uses_the_rule_in_force_then(): void
    {
        $old = PayrollRules::settingsFor(1, '2025-06');
        $new = PayrollRules::settingsFor(1, '2026-03');

        $this->assertEquals(7.5, (float) $old['ssc_employee_rate']);
        $this->assertEquals(3000.0, (float) $old['ssc_ceiling']);
        $this->assertEquals(8.0, (float) $new['ssc_employee_rate']);
        $this->assertEquals(3500.0, (float) $new['ssc_ceiling']);
        $this->assertTrue(PayrollRules::configuredFor(1, '2026-03'));
    }

    public function test_a_month_outside_every_rule_falls_back_to_preferences(): void
    {
        // 2024 is covered by no rule and no preference is configured.
        $s = PayrollRules::settingsFor(1, '2024-05');

        $this->assertNull($s['ssc_employee_rate']);
        $this->assertFalse(PayrollRules::configuredFor(1, '2024-05'));
    }

    public function test_overlapping_rule_is_refused(): void
    {
        $this->expectException(AccountingException::class);

        PayrollRules::store(1, [
            'rule_name' => 'Overlapping decree',
            'employee_ssc_pct' => 9,
            'employer_ssc_pct' => 16,
            'effective_from' => '2026-06-01',
            'effective_to' => null,
        ]);
    }

    public function test_end_date_before_start_date_is_refused(): void
    {
        $this->expectException(AccountingException::class);

        PayrollRules::store(1, [
            'rule_name' => 'Backwards',
            'employee_ssc_pct' => 9,
            'employer_ssc_pct' => 16,
            'effective_from' => '2027-06-01',
            'effective_to' => '2027-05-01',
        ]);
    }

    public function test_a_disjoint_rule_can_be_added_and_is_used(): void
    {
        // Close the open 2026 decree first: two open-ended rules would overlap.
        DB::table('payroll_rules')->where('rule_name', '2026 decree')->update(['effective_to' => '2026-12-31']);

        PayrollRules::store(1, [
            'rule_name' => '2027 decree',
            'employee_ssc_pct' => 9,
            'employer_ssc_pct' => 16,
            'ssc_cap' => 4000,
            'effective_from' => '2027-01-01',
        ]);

        $future = PayrollRules::settingsFor(1, '2027-04');

        $this->assertEquals(9.0, (float) $future['ssc_employee_rate']);
        $this->assertEquals(4000.0, (float) $future['ssc_ceiling']);
        $this->assertSame('2027 decree', $future['rule_name']);
    }
}
