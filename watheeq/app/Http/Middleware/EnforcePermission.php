<?php

namespace App\Http\Middleware;

use App\Services\Security\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $userId = (int) session('active_user_id', 0);
        $tenantId = (int) session('active_tenant_id', 0);

        // Fail closed: no user or no tenant context is a 403, never a default
        // tenant. This mirrors the ResolvesTenant guard (§13-05, P-5).
        if (!$userId || !$tenantId || !PermissionService::can($userId, $permission, $tenantId)) {
            abort(403, 'ليس لديك صلاحية للوصول إلى هذا القسم.');
        }

        return $next($request);
    }
}
