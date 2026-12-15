# D08 — Security review completed (RBAC, tenancy, secrets)

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Security reviewer
- **Date:** ____________
- **Supporting reference:** ____________

## Scope

Authentication and second factor, the route permission matrix, tenant isolation,
secret storage, the audit hash chain, and transport/headers on the deployment.

## What the system already asserts (measured 6 December 2026)

| Check | How it was run | Result |
| --- | --- | --- |
| Every route carries a permission | `tests/Feature/RoutePermissionAuditTest.php` (walks the whole route table) | **passing** |
| Permission matrix cannot rot | a permission no route uses also fails the build | **passing** |
| Public surface is minimal | allowlist: setup, login, API health/OpenAPI, customer portal (single-use token), two token-authenticated API writes | 6 entries |
| Tenant isolation | `tests/Feature/TenantIsolationHttpTest.php` attempts cross-tenant reads and writes | **passing** |
| API tokens stored hashed | `api_tokens` stores SHA-256 digests, plaintext shown once | implemented |
| Audit rows are hash-chained | `php artisan security:audit-integrity` | **"Audit chain verified: 0 hashed rows, no breaks."** |
| Audit rows cannot be edited/deleted | database trigger refuses UPDATE/DELETE on `audit_logs` | present |
| Secrets redacted from audit | `password`, `secret`, `token`, `api_key`, JoFotara keys | implemented |
| Secrets not in the repository | `.env` out of version control | verified |
| Bilingual security messages | `ui:extract` | 0 missing |

Note on the audit result: the chain verifies, but the message reports **0 hashed
rows** because rows written before the chain existed carry no hash. The reviewer
should confirm this is understood — the chain protects everything written from
v9.0 onward; it cannot retroactively hash history.

## Evidence inspected

- [ ] `docs/handover/11-security-access.md`
- [ ] `tests/Feature/RoutePermissionAuditTest.php` and `tests/Feature/TenantIsolationHttpTest.php` output
- [ ] Permission catalogue vs the organisation's job roles (the real review)
- [ ] User list with each account's roles and last login (5 users currently)
- [ ] `php artisan security:audit-integrity` run **on the live server**, output attached
- [ ] TLS certificate, HSTS, `X-Content-Type-Options`, `X-Frame-Options`, CSP as served
- [ ] `.gitignore` proving `.env` and keys are excluded

## Reviewer checklist

| Item | Result | Notes |
| --- | --- | --- |
| No account has more access than its job requires | ☐ | |
| Each role maps to the intended permission set | ☐ | |
| Second factor enabled for administrative accounts | ☐ | |
| API tokens issued only where needed (0 currently) | ☐ | |
| Cross-tenant access attempts refused | ☐ | |
| Backup files and `.env` stored outside the web root | ☐ | |
| HTTPS enforced; HTTP redirects | ☐ | |
| Security headers present on the served response | ☐ | |
| Audit chain verifies on the live server | ☐ | |
| Deleting/editing an audit row is refused (trigger) | ☐ | |
| No credentials in the repository or in chat/logs | ☐ | |

## Result

- [ ] Accepted — no findings, or findings closed
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Review the `roles` table — it is currently **empty**; confirm how roles are assigned in production and that the matrix is populated there. | Security reviewer | Before go-live |
| Confirm security headers are set by the reverse proxy (the app does not set them itself). | Operations lead | Before go-live |
| Rotate any credential that has ever been transmitted in plain text. | Operations lead | Before go-live |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
