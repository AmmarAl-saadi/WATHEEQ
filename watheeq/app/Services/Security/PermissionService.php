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

        return DB::table('user_roles')
            ->join('role_permissions', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->where('user_roles.user_id', $userId)
            ->where('user_roles.tenant_id', $tenantId)
            ->where('permissions.name', $permission)
            ->exists();
    }
}
