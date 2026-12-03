<?php

namespace Tests\Unit;

use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Http\Request;
use Tests\TestCase;

class LocaleAndThemeTest extends TestCase
{
    public function test_set_locale_middleware_applies_session_locale(): void
    {
        $middleware = new SetLocaleMiddleware();
        $request = Request::create('/', 'GET');
        $session = app('session.store');
        $session->put('locale', 'en');
        $request->setLaravelSession($session);

        $middleware->handle($request, fn () => response('ok'));
        $this->assertSame('en', app()->getLocale());
    }
}
