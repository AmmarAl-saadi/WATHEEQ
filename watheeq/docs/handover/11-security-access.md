# 11 — Security and access control

**Owner:** Security reviewer (gate D8).

## Authentication

- Session login with a hashed password (bcrypt/argon via Laravel's hasher).
- Optional TOTP second factor (`login.mfa`), enforced per user.
- Session regenerated on login; logout invalidates it.

## Authorisation

- One permission per route, enforced by `EnforcePermission`. A route without one
  fails the build: `RoutePermissionAuditTest` walks the entire route table.
- The public allowlist is four entries — setup wizard, login flow, API
  health/OpenAPI — plus the customer portal (single-use expiring token) and the
  two token-authenticated API writes. Anything else needs a permission.
- Permissions live in `PermissionCatalogue`; a permission no route uses also
  fails the build, so the matrix cannot rot.

## Tenancy

Every query filters on `tenant_id`. The application has no row-level security
because it targets MySQL and SQLite; isolation is enforced in code and asserted by
tests that attempt cross-tenant reads and writes.

## Secrets

- JoFotara credentials and SMTP passwords are stored encrypted in settings.
- `AuditService` redacts `password`, `secret`, `token`, `api_key` and the JoFotara
  keys before writing an audit row.
- API tokens are stored as SHA-256 digests; the plaintext exists once.
- Nothing sensitive is committed: `.env` stays out of version control.

## Audit trail

Every posting, approval, reversal, token event and collection action writes an
audit row. Each row stores `prev_hash` and `row_hash`, forming a chain:

```bash
php artisan security:audit-integrity
```

The command recomputes the chain and prints the first row whose hash or link no
longer matches, exiting non-zero. Editing or deleting an audit row is therefore
detectable, not merely discouraged.

## Transport and headers

Serve over HTTPS. The reverse proxy should set HSTS, `X-Content-Type-Options:
nosniff`, `X-Frame-Options: SAMEORIGIN` and a content-security policy appropriate
to the deployment. CSRF protection is on for every session-authenticated form;
the token API is exempt because it carries no cookie.

## What gate D8 covers

A reviewer confirms: the permission matrix matches the organisation's roles, no
account has more access than intended, secrets are stored outside the repository,
the audit chain verifies, and the deployment's TLS and headers are correct. Record
the findings and exceptions on `docs/signoffs/D08-security-review.md`.
