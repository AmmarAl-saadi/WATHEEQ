<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * §16-02 — the interface language is a server decision: the session locale
 * drives translations, the document direction, and every page body.
 */
class LocaleTest extends TestCase
{
    private const CATALOGUES = ['messages', 'nav', 'accounting', 'dashboard'];

    /** @return array<int,string> */
    private function keysOf(string $file): array
    {
        $path = lang_path("en/{$file}.php");
        if (!is_file($path)) {
            return [];
        }

        $keys = [];
        $walk = function (array $array, string $prefix) use (&$walk, &$keys) {
            foreach ($array as $key => $value) {
                $name = $prefix === '' ? (string) $key : $prefix . '.' . $key;
                if (is_array($value)) {
                    $walk($value, $name);
                } else {
                    $keys[] = $name;
                }
            }
        };
        $walk(require $path, '');

        return $keys;
    }

    public function test_every_english_key_has_an_arabic_translation(): void
    {
        foreach (self::CATALOGUES as $catalogue) {
            $en = require lang_path("en/{$catalogue}.php");
            $ar = require lang_path("ar/{$catalogue}.php");

            $flatten = function (array $array, string $prefix = '') use (&$flatten) {
                $out = [];
                foreach ($array as $key => $value) {
                    $name = $prefix === '' ? (string) $key : $prefix . '.' . $key;
                    if (is_array($value)) {
                        $out += $flatten($value, $name);
                    } else {
                        $out[$name] = $value;
                    }
                }
                return $out;
            };

            $flatEn = $flatten($en);
            $flatAr = $flatten($ar);

            $missingAr = array_diff(array_keys($flatEn), array_keys($flatAr));
            $missingEn = array_diff(array_keys($flatAr), array_keys($flatEn));

            $this->assertSame([], array_values($missingAr), "{$catalogue}: keys missing from ar");
            $this->assertSame([], array_values($missingEn), "{$catalogue}: keys missing from en");

            foreach ($flatEn as $key => $value) {
                $this->assertNotSame('', trim((string) $value), "{$catalogue}.{$key} is empty in en");
                $this->assertNotSame('', trim((string) $flatAr[$key]), "{$catalogue}.{$key} is empty in ar");
            }
        }
    }

    public function test_the_dashboard_catalogue_actually_differs_between_languages(): void
    {
        app()->setLocale('en');
        $english = __('dashboard.kpi.gross_profit');

        app()->setLocale('ar');
        $arabic = __('dashboard.kpi.gross_profit');

        $this->assertSame('Gross profit', $english);
        $this->assertSame('الربح الإجمالي', $arabic);
        $this->assertNotSame($english, $arabic);
    }

    public function test_the_middleware_applies_the_session_locale(): void
    {
        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        session(['locale' => 'en']);

        (new SetLocaleMiddleware())->handle($request, fn () => response('ok'));

        $this->assertSame('en', app()->getLocale());
    }

    public function test_an_unknown_session_locale_falls_back_to_arabic(): void
    {
        $request = Request::create('/dashboard', 'GET');
        $request->setLaravelSession(app('session.store'));
        session(['locale' => 'fr']);

        (new SetLocaleMiddleware())->handle($request, fn () => response('ok'));

        $this->assertSame('ar', app()->getLocale());
    }

    public function test_the_document_direction_comes_from_the_locale_not_a_constant(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));

        $this->assertStringContainsString("dir=\"{{ \$watheeqLocale === 'ar' ? 'rtl' : 'ltr' }}\"", $layout);
        $this->assertStringNotContainsString('<html lang="ar" dir="rtl"', $layout);
        $this->assertStringContainsString("route('erp.language.switch'", $layout);
    }

    public function test_the_dashboard_body_is_translated_rather_than_hard_coded(): void
    {
        $view = file_get_contents(resource_path('views/erp/dashboard.blade.php'));

        $this->assertGreaterThanOrEqual(20, substr_count($view, "__('dashboard."));
        $this->assertStringNotContainsString('الربح الإجمالي', $view);
        $this->assertStringNotContainsString('مركز التنبيهات', $view);
    }

    public function test_the_switch_route_rejects_an_unsupported_locale(): void
    {
        $controller = new \App\Http\Controllers\LocaleController();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->switch(Request::create('/language/fr', 'GET'), 'fr');
    }
}
