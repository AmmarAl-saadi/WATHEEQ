<?php

namespace Tests\Unit;

use App\Services\Security\PermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * CT-17 / §15-01 — authorisation is the permission matrix, not a role name.
 */
class RbacMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('name')->nullable();
            $t->string('role')->default('accountant');
            $t->boolean('is_active')->default(true);
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->string('name');
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('module');
        });

        Schema::create('role_permissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('role_id');
            $t->unsignedBigInteger('permission_id');
        });

        Schema::create('user_roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->default(1);
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('role_id');
        });
    }

    private function user(string $role = 'cashier'): int
    {
        return DB::table('users')->insertGetId([
            'tenant_id' => 1,
            'name' => 'test',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function grant(int $userId, string $permission): void
    {
        $roleId = DB::table('roles')->insertGetId(['tenant_id' => 1, 'name' => 'r' . $userId]);
        $permissionId = DB::table('permissions')->insertGetId(['name' => $permission, 'module' => explode('.', $permission)[0]]);
        DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        DB::table('user_roles')->insert(['tenant_id' => 1, 'user_id' => $userId, 'role_id' => $roleId]);
    }

    public function test_the_cashier_only_module_block_is_retired(): void
    {
        $source = file_get_contents(app_path('Http/Middleware/WatheeqAuthMiddleware.php'));

        $this->assertStringNotContainsString("=== 'cashier'", $source);
        $this->assertStringNotContainsString('moduleRouteMap', $source);
    }

    public function test_a_permission_granted_through_role_permissions_is_honoured_for_any_role(): void
    {
        $userId = $this->user('cashier');
        $this->grant($userId, 'reports.view');

        $this->assertTrue(PermissionService::can($userId, 'reports.view', 1));
        $this->assertFalse(PermissionService::can($userId, 'hr.manage', 1));
    }

    public function test_an_unassigned_user_is_denied_once_the_legacy_bridge_is_off(): void
    {
        config(['permissions.legacy_unassigned_users_open' => false]);
        $userId = $this->user('accountant');

        $this->assertFalse(PermissionService::can($userId, 'accounting.view', 1));
    }

    public function test_the_legacy_bridge_covers_only_users_with_no_role_at_all(): void
    {
        config(['permissions.legacy_unassigned_users_open' => true]);
        $bridged = $this->user('accountant');
        $this->assertTrue(PermissionService::can($bridged, 'accounting.view', 1));

        $assigned = $this->user('accountant');
        $this->grant($assigned, 'reports.view');
        $this->assertFalse(PermissionService::can($assigned, 'accounting.view', 1));
    }

    public function test_an_inactive_user_is_never_authorised(): void
    {
        $userId = $this->user('admin');
        DB::table('users')->where('id', $userId)->update(['is_active' => false]);

        $this->assertFalse(PermissionService::can($userId, 'dashboard.view', 1));
    }
}
