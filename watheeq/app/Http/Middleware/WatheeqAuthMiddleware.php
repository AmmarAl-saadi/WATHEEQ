<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\AuthController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session, lifecycle and admin-area guard.
 *
 * CT-17: this middleware used to deny only the `cashier` role on a hand-written
 * list of URL prefixes. That meant every other non-admin role passed every
 * financial screen, and a cashier could still reach anything the list forgot.
 * The module gate has been retired: fine-grained authorisation is now owned by
 * EnforcePermission + PermissionService, which every route carries (B-05), and
 * which is sourced from `role_permissions` rather than a hard-coded role name.
 */
class WatheeqAuthMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Allow static assets, favicon, livewire, or debug routes if any
        if ($request->is('static/*') || $request->is('favicon.*') || $request->is('up')) {
            return $next($request);
        }

        // 1. Check if the system has at least one super admin initialized
        $isInitialized = AuthController::isInitialized();
        if (!$isInitialized) {
            if (!$request->is('setup*')) {
                return redirect()->route('setup');
            }
            return $next($request);
        }

        // 2. If already initialized, visiting /setup redirects to /login
        if ($request->is('setup*')) {
            return redirect()->route('login');
        }

        // 3. Allow public unauthenticated routes (login page, login submission)
        if ($request->is('login*')) {
            return $next($request);
        }

        // 4. Verify Active User Session
        $activeUserId = session('active_user_id');
        if (!$activeUserId) {
            return redirect()->route('login')->with('error', t('يرجى تسجيل الدخول للوصول إلى منظومة وثيق.'));
        }

        $currentUser = DB::table('users')->where('id', $activeUserId)->first();
        if (!$currentUser || !$currentUser->is_active) {
            session()->forget('active_user_id');
            return redirect()->route('login')->with('error', t('جلسة الدخول منتهية أو تم تعطيل هذا الحساب. يرجى تسجيل الدخول مجدداً.'));
        }

        // 5. Restrict Admin Panel to Super Admin role
        if ($request->is('admin*') || $request->is('customizer*')) {
            if ($currentUser->role !== 'admin') {
                return redirect()->route('erp.dashboard')->with('error', t('عذراً، لوحة الإدارة وتخصيص الحسابات مخصصة لمدير النظام فقط.'));
            }
        }

        return $next($request);
    }
}
