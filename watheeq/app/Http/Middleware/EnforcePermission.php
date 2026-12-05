<?php

namespace App\Http\Middleware;

use App\Services\Security\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnforcePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $userId = (int) session('active_user_id', 0);
        $tenantId = (int) session('active_tenant_id', 0);

        // A session opened before a company was selected still resolves the
        // user's own tenant, exactly like ResolvesTenant does. Without one the
        // gate fails closed (§13-05, P-5) instead of defaulting to a tenant.
        if ($userId && !$tenantId) {
            $tenantId = (int) (DB::table('users')->where('id', $userId)->value('tenant_id') ?? 0);
            if ($tenantId) {
                session(['active_tenant_id' => $tenantId]);
            }
        }

        if (!$userId || !$tenantId || !PermissionService::can($userId, $permission, $tenantId)) {
            abort(403, t('ليس لديك صلاحية للوصول إلى هذا القسم.'));
        }

        return $next($request);
    }
}
