<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforcePermission;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TenantIsolationHttpTest extends TestCase
{
    public function test_enforce_permission_blocks_missing_tenant_or_user_with_403(): void
    {
        $middleware = new EnforcePermission();
        $request = Request::create('/crm', 'GET');
        $request->setLaravelSession(app('session.store'));

        $this->expectException(HttpException::class);
        $middleware->handle($request, fn () => response('ok'), 'crm.view');
    }
}
