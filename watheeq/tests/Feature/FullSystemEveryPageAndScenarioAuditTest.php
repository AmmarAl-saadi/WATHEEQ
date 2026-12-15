<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FullSystemEveryPageAndScenarioAuditTest extends TestCase
{
    private string $tempDb = '';

    protected function setUp(): void
    {
        parent::setUp();
        $src = database_path('database.sqlite');
        $this->tempDb = storage_path('app/audit_copy.sqlite');
        copy($src, $this->tempDb);
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', $this->tempDb);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if ($this->tempDb && file_exists($this->tempDb)) {
            @unlink($this->tempDb);
        }
        parent::tearDown();
    }

    private function authenticateAsAdmin(string $locale = 'en'): void
    {
        $admin = DB::table('users')->where('role', 'admin')->first()
            ?? DB::table('users')->first();

        $this->withSession([
            'active_user_id' => $admin->id ?? 1,
            'active_tenant_id' => $admin->tenant_id ?? 1,
            'locale' => $locale,
        ]);
    }

    public function test_every_get_route_in_english_and_arabic(): void
    {
        $routes = Route::getRoutes()->getRoutesByMethod()['GET'] ?? [];
        $failures = [];
        $notFound = [];
        $rtlLeaks = [];
        $toFixed2Leaks = [];
        $alertLeaks = [];
        $passed = [];
        $checked = 0;

        $invoiceId = DB::table('invoices')->value('id') ?? 1;
        $accountId = DB::table('accounts')->value('id') ?? 1;
        $contactId = DB::table('contacts')->value('id') ?? 1;
        $productId = DB::table('products')->value('id') ?? 1;
        $voucherId = DB::table('vouchers')->value('id') ?? 1;
        $journalId = DB::table('journal_entries')->value('id') ?? 1;
        $employeeId = DB::table('employees')->value('id') ?? 1;

        $skipPrefixes = ['_ignition', 'sanctum', 'up', 'language/', 'logout', 'api/'];

        foreach ($routes as $uri => $route) {
            if (str_starts_with($uri, 'api/') || str_starts_with($uri, '_')) {
                continue;
            }
            $skip = false;
            foreach ($skipPrefixes as $p) {
                if (str_starts_with($uri, $p)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            $resolvedUri = $uri;
            if (str_contains($resolvedUri, '{')) {
                $resolvedUri = preg_replace('/\{id\??\}/', (string) $invoiceId, $resolvedUri);
                $resolvedUri = preg_replace('/\{invoice\??\}/', (string) $invoiceId, $resolvedUri);
                $resolvedUri = preg_replace('/\{account\??\}/', (string) $accountId, $resolvedUri);
                $resolvedUri = preg_replace('/\{contact\??\}/', (string) $contactId, $resolvedUri);
                $resolvedUri = preg_replace('/\{product\??\}/', (string) $productId, $resolvedUri);
                $resolvedUri = preg_replace('/\{voucher\??\}/', (string) $voucherId, $resolvedUri);
                $resolvedUri = preg_replace('/\{entry\??\}/', (string) $journalId, $resolvedUri);
                $resolvedUri = preg_replace('/\{employee\??\}/', (string) $employeeId, $resolvedUri);
                if (str_contains($resolvedUri, '{')) {
                    $resolvedUri = preg_replace('/\{[^}]+\}/', '1', $resolvedUri);
                }
            }

            $url = '/' . ltrim($resolvedUri, '/');

            foreach (['en', 'ar'] as $locale) {
                $this->authenticateAsAdmin($locale);
                try {
                    $response = $this->get($url);
                    $status = $response->getStatusCode();
                    $checked++;

                    if ($status >= 500) {
                        $ex = $response->exception ? get_class($response->exception) . ': ' . $response->exception->getMessage() : 'HTTP ' . $status;
                        $failures[] = "[$locale] GET $url ($uri) => $status | $ex";
                    } elseif ($status === 404) {
                        $notFound[] = "[$locale] GET $url ($uri) => 404";
                    } elseif ($status === 200) {
                        $passed[] = "[$locale] GET $url => 200";
                        if ($locale === 'en') {
                            $html = (string) $response->getContent();
                            if (str_contains($html, 'dir="rtl"')) {
                                $rtlLeaks[] = "GET $url ($uri) contains dir=\"rtl\" in EN mode";
                            }
                            if (str_contains($html, '.toFixed(2)')) {
                                $toFixed2Leaks[] = "GET $url ($uri) contains .toFixed(2)";
                            }
                            if (preg_match('/onclick="(alert|prompt)\(/', $html)) {
                                $alertLeaks[] = "GET $url ($uri) contains onclick alert/prompt";
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    $failures[] = "[$locale] GET $url ($uri) => THROW: " . $e->getMessage();
                }
            }
        }

        $report = [
            'checked_requests' => $checked,
            'passed_200_count' => count($passed),
            'server_errors' => $failures,
            'not_found_404' => $notFound,
            'rtl_leaks_in_en' => $rtlLeaks,
            'toFixed2_leaks' => $toFixed2Leaks,
            'alert_prompt_leaks' => $alertLeaks,
        ];
        file_put_contents(
            storage_path('app/full_route_audit.json'),
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        $this->assertEmpty($failures, "Found 500/Exception routes:\n" . implode("\n", $failures));
        $this->assertEmpty($rtlLeaks, "Found dir=\"rtl\" leaks in EN:\n" . implode("\n", $rtlLeaks));
        $this->assertEmpty($toFixed2Leaks, "Found .toFixed(2) leaks:\n" . implode("\n", $toFixed2Leaks));
    }
}
