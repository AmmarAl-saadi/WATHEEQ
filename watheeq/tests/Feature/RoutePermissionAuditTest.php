<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RoutePermissionAuditTest extends TestCase
{
    public function test_every_erp_route_is_protected_by_auth_or_permission_middleware(): void
    {
        $routes = Route::getRoutes();
        $erpCount = 0;

        foreach ($routes as $route) {
            $name = (string) $route->getName();
            if (!str_starts_with($name, 'erp.')) {
                continue;
            }
            $erpCount++;
            $middlewares = $route->gatherMiddleware();
            $hasGuard = collect($middlewares)->contains(
                fn ($m) => $m === 'web'
                    || str_contains((string) $m, 'WatheeqAuthMiddleware')
                    || str_contains((string) $m, 'EnforcePermission')
            );
            $this->assertTrue($hasGuard, "Route {$name} has no auth/permission middleware.");
        }

        $this->assertGreaterThan(50, $erpCount);
    }
}
