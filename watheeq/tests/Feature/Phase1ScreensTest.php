<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * PRD evidence rule: a requirement is only earned when it is reachable from a
 * screen. These tests hit the real route + controller + Blade path, behind the
 * same permission middleware production uses.
 */
class Phase1ScreensTest extends TestCase
{
    use RefreshDatabase;

    private object $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->tenant = DB::table('tenants')->first();

        DB::table('users')->insert([
            'name' => 'Phase One Admin', 'username' => 'phaseoneadmin',
            'email' => 'phaseone@local.test',
            'password' => bcrypt('TempCheck2026!'),
            'role' => 'admin', 'role_name_ar' => 'مدير النظام',
            'tenant_id' => $this->tenant->id, 'is_active' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admin = User::where('role', 'admin')->firstOrFail();
        $this->withSession([
            'active_user_id' => $admin->id,
            'active_tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_fr_a1_recurring_screen_renders(): void
    {
        $this->get('/recurring-journals')->assertOk()->assertSee(t('القيود الدورية (Recurring Journals)'));
    }

    public function test_fr_a2_amortisation_screen_renders(): void
    {
        $this->get('/amortisation')->assertOk()->assertSee(t('جداول الاستحقاق والمصروفات المقدمة'));
    }

    public function test_fr_a3_consolidation_screen_renders(): void
    {
        $this->get('/consolidation')->assertOk()->assertSee(t('توحيد القوائم المالية للمجموعة (Consolidation)'));
    }

    public function test_fr_a4_budgets_screen_renders(): void
    {
        $this->get('/budgets')->assertOk()->assertSee(t('الموازنات التقديرية (Budgets)'));
    }

    public function test_fr_a5_write_offs_screen_renders(): void
    {
        $this->get('/write-offs')->assertOk()->assertSee(t('إعدام الديون المعدومة (Write-offs)'));
    }

    public function test_fr_a6_tax_classification_screen_renders(): void
    {
        $this->get('/tax-classification')->assertOk()->assertSee(t('تصنيف رموز الضريبة وأسباب الإعفاء'));
    }

    public function test_a_template_can_be_created_from_the_screen(): void
    {
        $accounts = DB::table('accounts')->where('tenant_id', $this->tenant->id)->limit(2)->pluck('id')->all();
        $this->assertCount(2, $accounts, 'the seeded chart of accounts must offer at least two accounts');

        $this->post('/recurring-journals', [
            'name' => 'Screen Template',
            'frequency' => 'monthly',
            'interval' => 1,
            'start_date' => '2026-01-01',
            'day_rule' => 'day_of_month',
            'lines' => [
                ['account_id' => $accounts[0], 'side' => 'debit', 'amount' => 100],
                ['account_id' => $accounts[1], 'side' => 'credit', 'amount' => 100],
            ],
        ])->assertRedirect(route('erp.recurring'));

        $this->assertSame(1, DB::table('recurring_templates')->where('tenant_id', $this->tenant->id)->where('name', 'Screen Template')->count());
    }
}
