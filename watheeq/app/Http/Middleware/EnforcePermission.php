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
        $tenantId = (int) session('active_tenant_id', 1);

        if (!$userId || !PermissionService::can($userId, $permission, $tenantId)) {
            abort(403, 'ليس لديك صلاحية للوصول إلى هذا القسم.');
        }

        return $next($request);
    }
}
