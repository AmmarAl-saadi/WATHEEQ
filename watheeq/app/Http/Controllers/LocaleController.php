<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * §16-02 — language is decided on the server.
 *
 * The old switcher only rewrote navigation links in the browser, so every page
 * body, table, form and printed document stayed Arabic and `dir` was frozen to
 * rtl in the layout. The locale now lives in the session: SetLocaleMiddleware
 * applies it before the view renders, the layout sets `lang` and `dir` from it,
 * and every `__()` call resolves against it.
 */
class LocaleController extends Controller
{
    public const SUPPORTED = ['ar', 'en'];

    public function switch(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, self::SUPPORTED, true), 404);

        $request->session()->put('locale', $locale);
        app()->setLocale($locale);

        $fallback = $request->session()->has('active_user_id') ? route('erp.dashboard') : route('login');
        return redirect()->back(fallback: $fallback);
    }
}
