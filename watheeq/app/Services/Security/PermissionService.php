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

        if (($user->role ?? '') === 'admin' || !empty($user->is_platform_admin)) {
            return true;
        }

        if (!Schema::hasTable('user_roles') || !Schema::hasTable('role_permissions') || !Schema::hasTable('permissions')) {
            return false;
        }

        // Any assignment anywhere disables the bridge: a user who has a role in
        // one tenant must not inherit implicit access to another tenant.
        $hasRoles = DB::table('user_roles')->where('user_id', $userId)->exists();

        // Fail-closed by default (QA-024): a non-admin account with zero role
        // assignments is denied access unless the legacy bridge is explicitly
        // enabled via config (`WATHEEQ_LEGACY_RBAC_OPEN=true`).
        if (!$hasRoles) {
            return (bool) config('permissions.legacy_unassigned_users_open', false);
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
