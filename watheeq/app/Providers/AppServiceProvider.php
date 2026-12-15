<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('*', function ($view) {
            try {
                if (!Schema::hasTable('tenants')) {
                    return;
                }
                $allTenantsRaw = DB::table('tenants')->get();
                $allUsersRaw = Schema::hasTable('users') ? DB::table('users')->where('is_active', true)->get() : collect();

                $activeUserId = session('active_user_id');
                $currentUser = null;
                if ($activeUserId && $allUsersRaw->isNotEmpty()) {
                    $currentUser = $allUsersRaw->firstWhere('id', $activeUserId);
                }

                $isPlatformAdmin = \App\Services\Platform\ModuleSubscriptionService::isPlatformAdmin($currentUser);

                $sessionTenantId = session('active_tenant_id');
                $tenant = null;
                if (!$isPlatformAdmin && $currentUser && !empty($currentUser->tenant_id)) {
                    $tenant = $allTenantsRaw->firstWhere('id', (int) $currentUser->tenant_id);
                }
                if (!$tenant && $sessionTenantId && $allTenantsRaw->isNotEmpty()) {
                    $tenant = $allTenantsRaw->firstWhere('id', $sessionTenantId);
                }
                if (!$tenant) {
                    $tenant = $allTenantsRaw->first();
                }

                $tenantId = $tenant ? (int) $tenant->id : 1;

                // Strict multi-tenant isolation: regular company admins NEVER see other companies or their users
                // Strict tenant isolation: never expose other companies or their users in header switchers.
                $allTenants = $tenant ? collect([$tenant]) : collect();
                $allUsers = $allUsersRaw->where('tenant_id', $tenantId)->values();

                $hasModule = static function (string $moduleKey) use ($tenant, $currentUser): bool {
                    return \App\Services\Platform\ModuleSubscriptionService::tenantHasModule($tenant, $currentUser, $moduleKey);
                };

                $userModules = ($currentUser && is_string($currentUser->enabled_modules))
                    ? json_decode($currentUser->enabled_modules, true)
                    : ($currentUser->enabled_modules ?? ['dashboard', 'definitions', 'invoicing', 'taxes', 'hr', 'hotels', 'pos', 'reports', 'jofotara', 'customizer']);

                if (empty($userModules) || !is_array($userModules)) {
                    $userModules = ['dashboard', 'definitions', 'invoicing', 'taxes', 'hr', 'hotels', 'pos', 'reports', 'jofotara', 'customizer'];
                }

                $userTools = ($currentUser && is_string($currentUser->enabled_tools))
                    ? json_decode($currentUser->enabled_tools, true)
                    : ($currentUser->enabled_tools ?? ['jofotara', 'taxes', 'sales_invoice', 'purchase_invoice', 'receipt_voucher', 'payment_voucher', 'journal_voucher', 'price_adjustment', 'salary_editor', 'hotel_guests', 'cheques', 'dispatches', 'phonebook', 'notepad', 'pos', 'reports']);

                if (empty($userTools) || !is_array($userTools)) {
                    $userTools = ['jofotara', 'taxes', 'sales_invoice', 'purchase_invoice', 'receipt_voucher', 'payment_voucher', 'journal_voucher', 'price_adjustment', 'salary_editor', 'hotel_guests', 'cheques', 'dispatches', 'phonebook', 'notepad', 'pos', 'reports'];
                }

                $userPermissions = [];
                if ($currentUser) {
                    if (($currentUser->role ?? '') === 'admin') {
                        $userPermissions = ['*'];
                    } else {
                        $hasAssignedRoles = Schema::hasTable('user_roles')
                            && DB::table('user_roles')->where('user_id', (int) $currentUser->id)->exists();
                        if (!$hasAssignedRoles && config('permissions.legacy_unassigned_users_open', true)) {
                            $userPermissions = ['*'];
                        } else {
                            $userPermissions = \App\Services\Security\PermissionService::forUser((int) $currentUser->id, $tenantId);
                        }
                    }
                }
                $canPerm = static function (string $perm) use ($userPermissions): bool {
                    return in_array('*', $userPermissions, true) || in_array($perm, $userPermissions, true);
                };

                $impersonatorAdmin = null;
                $impersonatorId = session('impersonator_admin_id');
                if ($impersonatorId && $currentUser && (int) $impersonatorId !== (int) $currentUser->id) {
                    $impersonatorAdmin = $allUsersRaw->firstWhere('id', $impersonatorId);
                }

                $erpAlerts = ['low_stock' => 0, 'due_cheques' => 0, 'expiring' => 0, 'pending_signups' => 0, 'total' => 0];
                if ($currentUser) {
                    if ($isPlatformAdmin && Schema::hasTable('tenants') && Schema::hasColumn('tenants', 'approval_status')) {
                        $erpAlerts['pending_signups'] = (int) DB::table('tenants')
                            ->where('approval_status', 'pending')
                            ->count();
                    }
                    if (Schema::hasTable('products')) {
                        $erpAlerts['low_stock'] = (int) DB::table('products')
                            ->where('tenant_id', $tenantId)
                            ->whereColumn('quantity', '<=', 'min_quantity')
                            ->count();
                        if (Schema::hasColumn('products', 'expiry_date')) {
                            $erpAlerts['expiring'] = (int) DB::table('products')
                                ->where('tenant_id', $tenantId)
                                ->whereNotNull('expiry_date')
                                ->where('expiry_date', '<=', now()->addDays(60)->toDateString())
                                ->count();
                        }
                    }
                    if (Schema::hasTable('cheques')) {
                        $erpAlerts['due_cheques'] = (int) DB::table('cheques')
                            ->where('tenant_id', $tenantId)
                            ->whereIn('status', ['received', 'under_collection', 'issued', 'pending'])
                            ->where('due_date', '<=', now()->addDays(7)->toDateString())
                            ->count();
                    }
                    $erpAlerts['total'] = $erpAlerts['pending_signups'] + $erpAlerts['low_stock'] + $erpAlerts['due_cheques'] + $erpAlerts['expiring'];
                }

                $view->with([
                    'tenant' => $tenant,
                    'allTenants' => $allTenants,
                    'currentUser' => $currentUser,
                    'allUsers' => $allUsers,
                    'userModules' => (array) $userModules,
                    'userTools' => (array) $userTools,
                    'userPermissions' => $userPermissions,
                    'canPerm' => $canPerm,
                    'isPlatformAdmin' => $isPlatformAdmin,
                    'hasModule' => $hasModule,
                    'impersonatorAdmin' => $impersonatorAdmin,
                    'erpAlerts' => $erpAlerts,
                ]);
            } catch (\Throwable $e) {
                // Fail gracefully during maintenance or early bootstrap
            }
        });
    }
}
