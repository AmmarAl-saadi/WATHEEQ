<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait ResolvesTenant
{
    private ?object $tenantCache = null;
    private string $tenantCacheKey = '';

    protected function getTenant(): ?object
    {
        $cacheKey = (int) session('active_tenant_id', 0) . ':' . (int) session('active_user_id', 0);
        if ($this->tenantCache !== null && $this->tenantCacheKey === $cacheKey) {
            return $this->tenantCache;
        }

        $this->tenantCache = null;
        $this->tenantCacheKey = $cacheKey;

        // 1. Session-based active tenant (allows seamless company switching in UI)
        $sessionTenantId = session('active_tenant_id');
        if ($sessionTenantId) {
            $t = DB::table('tenants')->where('id', (int) $sessionTenantId)->first();
            if ($t) {
                return $this->tenantCache = $t;
            }
        }

        // 2. Logged-in user's assigned tenant
        $activeUserId = session('active_user_id');
        if ($activeUserId && Schema::hasTable('users') && Schema::hasColumn('users', 'tenant_id')) {
            $userTenantId = DB::table('users')->where('id', (int) $activeUserId)->value('tenant_id');
            if ($userTenantId) {
                $t = DB::table('tenants')->where('id', (int) $userTenantId)->first();
                if ($t) {
                    return $this->tenantCache = $t;
                }
            }
        }

        // 3. Reject missing tenant context for authenticated users
        if ($activeUserId) {
            abort(403, 'Tenant context missing.');
        }

        return null;
    }
}
