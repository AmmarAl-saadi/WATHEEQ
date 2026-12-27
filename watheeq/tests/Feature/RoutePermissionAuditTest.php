<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforcePermission;
use App\Services\Security\PermissionCatalogue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * B-05 / CT-13 — the permission matrix is only real if the route table proves it.
 *
 * This test fails when a route is added without an explicit permission, when a
 * permission is not in the catalogue (so it can never be granted), or when the
 * public allowlist grows without a deliberate edit here.
 */
class RoutePermissionAuditTest extends TestCase
{
    /** Only these routes may be reachable without an ERP permission. */
    private const PUBLIC_ALLOWLIST = [
        'setup',
        'setup.save',
        'login',
        'login.submit',
        'register',
        'register.submit',
        'login.mfa',
        'login.mfa.verify',
        'locale.public',
        'logout',
        'api.v1.openapi',
        'api.v1.health',
        // Laravel's framework-owned local disk routes (`/storage/{path}`). They
        // serve already-public files and are registered by the filesystem
        // service provider, not by routes/web.php.
        'storage.local',
        'storage.local.upload',
        // FR-B5: the customer portal is reached with a single-use, expiring
        // token that is itself the credential; there is no ERP session.
        'erp.portal.view',
        'erp.portal.confirm',
        // FR-E1: the write API authenticates with a bearer token that carries a
        // tenant and explicit abilities; there is no ERP session to gate on.
        'api.v1.customers.store',
        'api.v1.journals.store',
    ];

    public function test_every_erp_and_api_route_carries_an_enforced_permission(): void
    {
        $checked = 0;
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name === '' || in_array($name, self::PUBLIC_ALLOWLIST, true)) {
                continue;
            }

            $checked++;
            $permission = $this->permissionOf($route->gatherMiddleware());
            if ($permission === null) {
                $missing[] = $name;
                continue;
            }

            $this->assertArrayHasKey(
                $permission,
                PermissionCatalogue::all(),
                "Route {$name} requires permission {$permission}, which is not in the catalogue and can never be granted."
            );
        }

        $this->assertSame([], $missing, 'Routes without EnforcePermission: ' . implode(', ', $missing));
        $this->assertGreaterThan(100, $checked, 'The audit must see the whole route table.');
    }

    public function test_no_mutating_route_is_reachable_without_a_gate(): void
    {
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name === '' || in_array($name, self::PUBLIC_ALLOWLIST, true)) {
                continue;
            }
            $this->assertNotNull(
                $this->permissionOf($route->gatherMiddleware()),
                "Mutating route {$name} ({$route->uri()}) has no permission gate."
            );
        }
    }

    public function test_every_catalogue_permission_guards_at_least_one_route(): void
    {
        $used = [];
        foreach (Route::getRoutes() as $route) {
            $permission = $this->permissionOf($route->gatherMiddleware());
            if ($permission !== null) {
                $used[$permission] = true;
            }
        }

        $dead = array_values(array_diff(PermissionCatalogue::names(), array_keys($used)));
        $this->assertSame([], $dead, 'Catalogue permissions that no route uses: ' . implode(', ', $dead));
    }

    /**
     * `EnforcePermission:module.action` is registered as the middleware class
     * with the permission as its parameter.
     *
     * @param array<int,string> $middlewares
     */
    private function permissionOf(array $middlewares): ?string
    {
        foreach ($middlewares as $middleware) {
            if (str_starts_with((string) $middleware, EnforcePermission::class . ':')) {
                return substr((string) $middleware, strlen(EnforcePermission::class) + 1);
            }
        }

        return null;
    }
}
