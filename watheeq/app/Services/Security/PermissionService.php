<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PermissionService
{
    public static function can(int $userId, string $permission, int $tenantId): bool
    {
        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user || !$user->is_active) {
            return false;
        }

        if (($user->role ?? '') === 'admin') {
            return true;
        }

        if (!Schema::hasTable('user_roles') || !Schema::hasTable('role_permissions') || !Schema::hasTable('permissions')) {
            return false;
        }

        // Any assignment anywhere disables the bridge: a user who has a role in
        // one tenant must not inherit implicit access to another tenant.
        $hasRoles = DB::table('user_roles')->where('user_id', $userId)->exists();

        // Migration bridge (§15-01): accounts that were created before the
        // role matrix was rolled out have no role assignment at all. They keep
        // the module-level gate enforced by WatheeqAuthMiddleware, which is the
        // behaviour they had before EnforcePermission was attached to the whole
        // route table. As soon as an administrator assigns a role, the strict
        // permission matrix below applies and the bridge stops for that user.
        if (!$hasRoles && config('permissions.legacy_unassigned_users_open', true)) {
            return true;
        }

        return DB::table('user_roles')
            ->join('role_permissions', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->where('user_roles.user_id', $userId)
            ->where('user_roles.tenant_id', $tenantId)
            ->where('permissions.name', $permission)
            ->exists();
    }

    /** @return array<int,string> */
    public static function forUser(int $userId, int $tenantId): array
    {
        if (!Schema::hasTable('user_roles') || !Schema::hasTable('role_permissions') || !Schema::hasTable('permissions')) {
            return [];
        }

        return DB::table('user_roles')
            ->join('role_permissions', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->where('user_roles.user_id', $userId)
            ->where('user_roles.tenant_id', $tenantId)
            ->pluck('permissions.name')
            ->all();
    }
}
