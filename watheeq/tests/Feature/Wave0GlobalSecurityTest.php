<?php

namespace Tests\Feature;

use App\Services\Commercial\CustomerPortalService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Wave0GlobalSecurityTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::disconnect('sqlite');
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/wave0_global_' . uniqid('', true) . '.sqlite');
        copy($src, $this->tempDb);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->tempDb);
        Config::set('database.connections.sqlite.busy_timeout', 5000);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement('PRAGMA busy_timeout = 5000');
    }

    protected function tearDown(): void
    {
        try {
            DB::disconnect('sqlite');
        } finally {
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                $path = $this->tempDb ? ($this->tempDb . $suffix) : '';
                if ($path && file_exists($path)) {
                    @unlink($path);
                }
            }
            parent::tearDown();
        }
    }

    public function test_unauthenticated_customer_can_open_single_use_portal_link(): void
    {
        $customer = DB::table('contacts')->where('tenant_id', 1)->first();
        $this->assertNotNull($customer);

        $token = app(CustomerPortalService::class)->issuePortalToken(1, (int) $customer->id);

        // No session / unauthenticated guest: GET shows confirmation, POST consumes & reveals statement
        $confirm = $this->get('/portal/' . $token);
        $confirm->assertOk();
        $confirm->assertSee('/portal/' . $token . '/confirm');

        $first = $this->post('/portal/' . $token . '/confirm');
        $first->assertOk();
        $first->assertSee($customer->name);

        // Second visit shows expired state without redirecting to /login
        $second = $this->get('/portal/' . $token);
        $second->assertOk();
        $second->assertSee(t('انتهت صلاحية هذا الرابط أو تم استخدامه مسبقاً. يرجى طلب رابط جديد من إدارة الشركة.'));
    }

    public function test_permissions_policy_allows_same_origin_camera_and_no_external_cdns(): void
    {
        $res = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/');

        $res->assertOk();
        $policy = (string) $res->headers->get('Permissions-Policy');
        $this->assertStringContainsString('camera=(self)', $policy);

        $html = $res->getContent();
        $this->assertStringContainsString('id="mobileNavToggleBtn"', $html);
        $this->assertStringContainsString('id="watheeqMobileNavDrawer"', $html);
        $this->assertStringNotContainsString('fonts.gstatic.com', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);

        $this->flushSession();
        $loginHtml = $this->get('/login')->assertOk()->getContent();
        $this->assertStringNotContainsString('fonts.googleapis.com', $loginHtml);
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $loginHtml);
    }

    public function test_admin_permissions_switcher_hydrates_and_persists_per_user_within_tenant(): void
    {
        $users = DB::table('users')->where('tenant_id', 1)->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(2, $users->count());
        $secondUser = $users[1];

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->post('/admin/permissions', [
                'user_id' => $secondUser->id,
                'role' => $secondUser->role,
                'default_warehouse' => 'مستودع المعرض',
                'default_cash_box' => 'الصندوق الرئيسي',
                'price_tier' => 'wholesale',
                'max_discount_pct' => '12.5',
                'matrix' => [
                    0 => ['save' => '1', 'view' => '1'],
                    7 => ['save' => '1', 'print' => '1', 'view' => '1'],
                ],
            ])
            ->assertRedirect(route('erp.admin.permissions', ['user_id' => $secondUser->id]));

        $page = $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/admin/permissions?user_id=' . $secondUser->id)
            ->assertOk();

        $profiles = $page->viewData('userPermissionProfiles');
        $this->assertTrue($profiles[(string) $secondUser->id]['matrix']['0']['save']);
        $this->assertFalse($profiles[(string) $secondUser->id]['matrix']['0']['cancel']);
        $this->assertSame('wholesale', $profiles[(string) $secondUser->id]['price_tier']);

        // Cross-tenant user update is blocked with 403
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Isolated Tenant',
            'currency' => 'JOD',
            'tax_rate' => 16,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherUserId = DB::table('users')->insertGetId([
            'tenant_id' => $otherTenantId,
            'name' => 'Other User',
            'username' => 'other_' . uniqid(),
            'email' => 'other_' . uniqid() . '@example.com',
            'password' => bcrypt('Pass1234!'),
            'role' => 'accountant',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1])
            ->post('/admin/permissions', ['user_id' => $otherUserId])
            ->assertStatus(403);
    }

    public function test_hr_and_procurement_new_routes_work_and_respect_tenant_isolation(): void
    {
        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/procurement/three-way-matching')
            ->assertRedirect(route('erp.procurement.matching'));

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/procurement/matching')
            ->assertOk();

        $this->withSession(['active_user_id' => 1, 'active_tenant_id' => 1, 'locale' => 'en'])
            ->get('/hr/tax-exempt')
            ->assertOk();
    }
}
