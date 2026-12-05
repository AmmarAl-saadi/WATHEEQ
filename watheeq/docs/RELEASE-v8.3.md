# Watheeq v8.3 — defects found by driving the running application

## Summary

The application was opened in a real browser, signed in, and 69 screens were loaded in
both locales. Three defects that the test suite could not see were found and fixed, and
the English interface was completed for the surfaces that only render at runtime.

## Defects fixed

1. **Every permission-gated screen returned 403 on a fresh session.**
   `AuthController` never wrote `active_tenant_id` to the session, so `EnforcePermission`
   failed closed. Login, MFA verification and first-run setup now all go through one
   `establishSession()` that records the user and their tenant, and the middleware falls
   back to `users.tenant_id` when the session key is absent (it still answers 403 when
   the user has no tenant at all). Setup also now persists `tenant_id`.

2. **The dashboard rendered a `ParseError` instead of a page.**
   Three views used the inline `@php(...)` form, which compiles to `<?php(` without a
   closing tag and swallows the rest of the template. `dashboard.blade.php`,
   `settings/fiscal_calendar.blade.php` and `layouts/app.blade.php` now use the block
   form, and every compiled view lints clean (`php -l`, 0 failures).

3. **English-mode leaks from labels that only exist at runtime.**
   Module and quick-tool labels come from the admin controller catalogue, page titles
   come from `@section('title')`, and role labels come from a database column. All three
   now render through `t()`: `lang/en/ui/admin_modules.php`, `lang/en/ui/titles.php` and
   `lang/en/ui/roles.php` were added, and `page_title()` translates titles segment by
   segment so the brand suffix is translated once for all 68 screens. The header VAT chip
   was a mixed Blade string and is now translated too.

## Verification

- `php artisan test` — **163 passed (10,147 assertions)**.
- `php artisan ui:extract` — **3,049 phrases, 0 missing occurrences across 0 views**.
- `php artisan view:cache` — clean; every compiled view passes `php -l`.
- 69 authenticated routes crawled in English: **69 × HTTP 200**, no console errors beyond
  the Tailwind CDN development warning.
- Locale switch verified: `<html lang="en" dir="ltr">`, English `<title>`, English
  navigation, seeded Arabic *data* (tenant name, user names, item and account names)
  correctly left as data.

## Still open (needs humans, not code)

- N-01…N-07: signed legal matrix, accountant sign-off of the ISTD mapping, security
  review, live ISTD acceptance and stakeholder sign-off.
- ~400 flash/validation strings and a few dozen labels interpolated inside controllers
  (`'العدد:'`, `'الرقم الضريبي:'`) are still Arabic-only in English mode; they are
  listed for the next sweep rather than translated blind.
