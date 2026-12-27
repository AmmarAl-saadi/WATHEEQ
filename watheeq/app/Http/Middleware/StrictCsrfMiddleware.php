<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Strict token-only CSRF protection.
 *
 * Disables Laravel 13's Fetch-Metadata (`Sec-Fetch-Site: same-origin`) bypass
 * so EVERY state-changing web request (POST/PUT/PATCH/DELETE) strictly requires
 * a valid CSRF token (`_token` or `X-XSRF-TOKEN`), even from same-origin calls.
 */
class StrictCsrfMiddleware extends PreventRequestForgery
{
    /**
     * Never trust Origin / Sec-Fetch-Site headers in place of a real CSRF token.
     */
    protected function hasValidOrigin($request): bool
    {
        return false;
    }
}
