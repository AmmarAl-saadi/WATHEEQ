<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\GzipAndPerformanceMiddleware;
use App\Http\Middleware\SetLocaleMiddleware;
use App\Http\Middleware\WatheeqAuthMiddleware;
use App\Services\Accounting\AccountingException;
use Illuminate\Http\Request;

if (! function_exists('t') && is_file(__DIR__.'/../app/Support/helpers.php')) {
    require_once __DIR__.'/../app/Support/helpers.php';
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(GzipAndPerformanceMiddleware::class);
        $middleware->web(
            replace: [
                \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class => \App\Http\Middleware\StrictCsrfMiddleware::class,
            ],
            append: [
                CorrelationIdMiddleware::class,
                SetLocaleMiddleware::class,
                WatheeqAuthMiddleware::class,
            ],
        );
        $middleware->api(append: [
            CorrelationIdMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AccountingException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        });
    })->create();
