# WATHEEQ Security Manual (`W-64`)

1. **Authentication & MFA:** `AuthController` enforces `throttle:5,1` on `/setup`, `/login`, and `/login/mfa`. MFA OTPs are hashed (`Hash::make`), expire in 5 minutes, and lock out after 5 failed attempts.
2. **Tenant Isolation:** `ResolvesTenant` and `EnforcePermission` fail closed (`403 Forbidden`) whenever user or tenant context is missing.
3. **RBAC:** `WatheeqAuthMiddleware` denies by default (`403`) for any user lacking module access; `PermissionService::can()` checks `roles`, `permissions`, `role_permissions`, `user_roles`.
4. **Observability:** `CorrelationIdMiddleware` attaches `X-Correlation-ID` to every request and log entry.
5. **Production `.env`:** `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Amman`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`.
