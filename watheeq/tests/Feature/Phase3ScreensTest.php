<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase3ScreensTest extends TestCase
{
    use RefreshDatabase;

    private object $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->tenant = DB::table('tenants')->first();

        DB::table('users')->insert([
            'name' => 'Operations Admin', 'username' => 'operationsadmin',
            'email' => 'operations@local.test',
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

    public function test_operations_desk_renders(): void
    {
        $this->get('/operations')->assertOk()->assertSee(t('مركز العمليات التشغيلية'));
    }

    public function test_fr_c1_a_shift_can_be_created_from_the_screen(): void
    {
        $this->post('/operations/shifts', [
            'name' => 'Night shift',
            'start_time' => '22:00',
            'end_time' => '06:00',
            'grace_minutes' => 15,
            'crosses_midnight' => 1,
        ])->assertRedirect(route('erp.operations'));

        $this->assertSame(1, DB::table('attendance_shifts')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_fr_c2_a_disposal_from_the_screen_posts_a_journal_entry(): void
    {
        $this->post('/operations/asset-disposals', [
            'asset_id' => 77,
            'kind' => 'sale',
            'disposal_date' => '2026-06-30',
            'cost' => 10000,
            'accumulated_depreciation' => 6000,
            'proceeds' => 5000,
        ])->assertRedirect(route('erp.operations'));

        $disposal = DB::table('asset_disposals')->where('asset_id', 77)->first();
        $this->assertNotNull($disposal);
        $this->assertNotNull($disposal->journal_entry_id);
    }

    public function test_fr_c4_a_progress_billing_from_the_screen_posts(): void
    {
        $this->post('/operations/progress-billings', [
            'project_id' => 1,
            'period_key' => '2026-06',
            'gross' => 30000,
            'retention_pct' => 10,
        ])->assertRedirect(route('erp.operations'));

        $billing = DB::table('progress_billings')->where('period_key', '2026-06')->first();
        $this->assertNotNull($billing);
        $this->assertNotNull($billing->journal_entry_id);
    }

    public function test_fr_c6_an_offline_sale_can_be_enqueued_from_the_screen(): void
    {
        $this->post('/operations/pos-offline', [
            'terminal_id' => 'POS-1',
            'local_seq' => 1,
            'total' => 120,
            'cap' => 500,
        ])->assertRedirect(route('erp.operations'));

        $this->assertSame(1, DB::table('pos_offline_queue')->where('terminal_id', 'POS-1')->count());
    }
}
