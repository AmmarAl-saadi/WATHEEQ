<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commercial\CustomerPortalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2ScreensTest extends TestCase
{
    use RefreshDatabase;

    private object $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->tenant = DB::table('tenants')->first();

        DB::table('users')->insert([
            'name' => 'Phase Two Admin', 'username' => 'phasetwoadmin',
            'email' => 'phasetwo@local.test',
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

    public function test_fr_b1_crm_pipeline_screen_renders(): void
    {
        $this->get('/crm/pipeline')->assertOk()->assertSee(t('مسار المبيعات والتنبؤ المرجّح'));
    }

    public function test_fr_b2_b3_b4_commercial_screen_renders(): void
    {
        $this->get('/commercial')->assertOk()->assertSee(t('إصدارات عروض الأسعار'));
    }

    public function test_fr_b5_portal_admin_screen_renders(): void
    {
        $this->get('/customer-portal')->assertOk()->assertSee(t('سجل توثيق الإرسال (يدوي)'));
    }

    public function test_fr_b5_portal_link_is_single_use_over_http(): void
    {
        $customer = DB::table('contacts')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $token = app(CustomerPortalService::class)->issuePortalToken((int) $this->tenant->id, (int) $customer->id);

        $this->get('/portal/' . $token)->assertOk()->assertSee('/portal/' . $token . '/confirm');
        $this->post('/portal/' . $token . '/confirm')->assertOk()->assertSee($customer->name);

        // The same link cannot be replayed.
        $this->get('/portal/' . $token)
            ->assertOk()
            ->assertSee(t('انتهت صلاحية هذا الرابط أو تم استخدامه مسبقاً. يرجى طلب رابط جديد من إدارة الشركة.'));
    }

    public function test_fr_b5_an_invalid_token_shows_the_expired_state(): void
    {
        $this->get('/portal/not-a-real-token')
            ->assertOk()
            ->assertSee(t('انتهت صلاحية هذا الرابط أو تم استخدامه مسبقاً. يرجى طلب رابط جديد من إدارة الشركة.'));
    }
}
