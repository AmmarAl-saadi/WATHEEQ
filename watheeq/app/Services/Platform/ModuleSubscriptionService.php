<?php

namespace App\Services\Platform;

/**
 * Commercial SaaS ERP Module Catalog & Route Enforcement.
 *
 * Platform Super Admin (is_platform_admin = 1) ALWAYS has full access to all 6 modules
 * plus the Platform Approvals & User Management Console.
 * Registered client companies only access the modules approved for their tenant.
 */
class ModuleSubscriptionService
{
    /** @return array<string, array{key:string,icon:string,name:string,desc:string}> */
    public static function catalog(): array
    {
        return [
            'accounting' => [
                'key' => 'accounting',
                'icon' => 'bi-calculator',
                'name' => 'المحاسبة والمالية والفوترة والضرائب',
                'desc' => 'شجرة الحسابات، القيود، الفواتير، السندات، البنوك، الشيكات، الضرائب، JoFotara، الأصول، والتقارير المالية',
            ],
            'inventory' => [
                'key' => 'inventory',
                'icon' => 'bi-box-seam',
                'name' => 'المستودعات والمخزون والمشتريات',
                'desc' => 'الأصناف، الباركود، مطابقة الجرد الفعلي، تقارير الصلاحية والتشغيلات، التحويلات، والمطابقة الثلاثية',
            ],
            'pos' => [
                'key' => 'pos',
                'icon' => 'bi-display',
                'name' => 'نقاط البيع (POS) والمطاعم',
                'desc' => 'شاشة الكاشير السريعة، الورديات، تعليق الفواتير (F9)، ومخطط الطاولات والصالات',
            ],
            'hr' => [
                'key' => 'hr',
                'icon' => 'bi-people',
                'name' => 'الموارد البشرية والرواتب (HR)',
                'desc' => 'سجل الموظفين، الإجازات والموافقات، قسائم الرواتب A4، ومسير الرواتب والضمان الاجتماعي الأردني',
            ],
            'hotels' => [
                'key' => 'hotels',
                'icon' => 'bi-building',
                'name' => 'إدارة الفنادق والضيافة (Hotels PMS)',
                'desc' => 'مخطط إشغال الغرف، التنظيف والصيانة، الحجوزات، وسجل النزلاء',
            ],
            'projects' => [
                'key' => 'projects',
                'icon' => 'bi-kanban',
                'name' => 'المشاريع وCRM والصيانة والتصنيع',
                'desc' => 'إدارة المشاريع وجدول الكميات BOQ، مسار المبيعات CRM، الصيانة الميدانية، وأوامر الإنتاج',
            ],
        ];
    }

    /** @return array<int,string> */
    public static function allKeys(): array
    {
        return array_keys(self::catalog());
    }

    public static function isPlatformAdmin(?object $user): bool
    {
        return $user !== null && !empty($user->is_platform_admin);
    }

    /** @return array<int,string> */
    public static function forTenant(?object $tenant): array
    {
        if (!$tenant || empty($tenant->subscribed_modules)) {
            return self::allKeys();
        }
        $decoded = is_string($tenant->subscribed_modules)
            ? json_decode($tenant->subscribed_modules, true)
            : (is_array($tenant->subscribed_modules) ? $tenant->subscribed_modules : null);

        if (!is_array($decoded) || empty($decoded)) {
            return self::allKeys();
        }

        $valid = self::allKeys();
        return array_values(array_intersect($valid, $decoded));
    }

    public static function tenantHasModule(?object $tenant, ?object $user, string $module): bool
    {
        if (self::isPlatformAdmin($user)) {
            return true;
        }
        return in_array($module, self::forTenant($tenant), true);
    }

    /**
     * Map an incoming request path to its commercial ERP module key (null = shared/core route).
     */
    public static function moduleForPath(string $path): ?string
    {
        $p = '/' . ltrim(strtolower($path), '/');

        // Shared / platform / auth / security / backup routes are always allowed by module gate
        foreach (['/login', '/register', '/logout', '/setup', '/security', '/company/backup', '/admin', '/customizer', '/platform', '/language', '/users/', '/tenants/', '/phonebook', '/notepad', '/settings', '/import', '/ai', '/webhooks', '/definitions', '/companies', '/insights', '/api/'] as $shared) {
            if ($p === $shared || str_starts_with($p, $shared . '/') || str_starts_with($p, $shared)) {
                return null;
            }
        }
        if ($p === '/' || $p === '/dashboard') {
            return null;
        }

        // Order matters: more specific paths before broad prefixes
        if (str_starts_with($p, '/hr')) {
            return 'hr';
        }
        if (str_starts_with($p, '/hotels')) {
            return 'hotels';
        }
        if (str_starts_with($p, '/pos')) {
            return 'pos';
        }
        if (str_starts_with($p, '/projects') || str_starts_with($p, '/crm') || str_starts_with($p, '/commercial') || str_starts_with($p, '/customer-portal') || str_starts_with($p, '/field-service') || str_starts_with($p, '/manufacturing') || str_starts_with($p, '/operations')) {
            return 'projects';
        }
        if (str_starts_with($p, '/products') || str_starts_with($p, '/inventory') || str_starts_with($p, '/stock-count') || str_starts_with($p, '/dispatches') || str_starts_with($p, '/transfers') || str_starts_with($p, '/landed-costs') || str_starts_with($p, '/procurement') || str_starts_with($p, '/serials') || str_starts_with($p, '/reports/expiry') || str_starts_with($p, '/reports/stock-ledger')) {
            return 'inventory';
        }
        if (str_starts_with($p, '/accounts') || str_starts_with($p, '/accounting') || str_starts_with($p, '/journals') || str_starts_with($p, '/invoices') || str_starts_with($p, '/invoicing') || str_starts_with($p, '/vouchers') || str_starts_with($p, '/treasury') || str_starts_with($p, '/cheques') || str_starts_with($p, '/expenses') || str_starts_with($p, '/fixed-assets') || str_starts_with($p, '/assets') || str_starts_with($p, '/taxes') || str_starts_with($p, '/tax-classification') || str_starts_with($p, '/jofotara') || str_starts_with($p, '/banking') || str_starts_with($p, '/collections') || str_starts_with($p, '/fiscal') || str_starts_with($p, '/currencies') || str_starts_with($p, '/recurring-journals') || str_starts_with($p, '/amortisation') || str_starts_with($p, '/budgets') || str_starts_with($p, '/write-offs') || str_starts_with($p, '/consolidation') || str_starts_with($p, '/reports')) {
            return 'accounting';
        }

        return null;
    }
}
