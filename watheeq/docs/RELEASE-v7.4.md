# Watheeq ERP — Release v7.4

**Date** 4 December 2026 · **Base** v7.3 (`db71d01`) · **Tests** 95 passed / 748 assertions
**Zip** `Accounting/watheeq_live_update_v7.4.zip`

## §16-02 — the interface is bilingual on the server, not in the browser

The old switcher was a browser-only trick: it rewrote the text of `<a>` elements
inside the header, nav and sidebar from a JavaScript dictionary, and stored the
choice in `localStorage`. Page bodies, tables, forms, validation messages and
printed documents stayed Arabic, and the layout hard-coded
`<html lang="ar" dir="rtl">`. The gap report scored the clause at ½ for exactly
that reason.

### What changed

1. **The locale is session state.**
   - `GET /language/{ar|en}` (`erp.language.switch`, gated by `dashboard.view`)
     stores the choice in the session and redirects back.
   - `SetLocaleMiddleware` — already registered first in `bootstrap/app.php` —
     applies it before the view renders.
   - An unsupported value returns 404; a corrupt session value falls back to `ar`.

2. **The document follows the locale.**
   - The layout reads `app()->getLocale()`: `<html lang="en" dir="ltr">` or
     `<html lang="ar" dir="rtl">`. No constant direction remains.
   - The header button is now a plain server-side link to the other language and
     labels itself accordingly (العربية / English).
   - The navigation dictionary still mirrors the locale so header links match,
     but it no longer overrides the server's direction or survives a locale the
     server did not choose.

3. **The dashboard is fully translated.**
   - New `lang/en/dashboard.php` and `lang/ar/dashboard.php` cover the entire
     screen: header, six KPI cards, monthly sales, action centre, project
     profitability, quick actions and the comparison chart.
   - `resources/views/erp/dashboard.blade.php` contains no Arabic literal.

4. **Guards.**
   - `tests/Feature/LocaleTest` (7 cases): every key in `messages`, `nav`,
     `accounting` and `dashboard` exists in both languages and is non-empty; the
     dashboard catalogue really differs; the middleware applies/falls back; the
     layout's direction comes from the locale; the dashboard body is translated
     rather than hard-coded; an unsupported locale is rejected.

### Extending it

The pattern for the remaining screens is the same three steps per view family:

1. add `lang/{en,ar}/<screen>.php`,
2. replace the literal with `__('<screen>.<key>')`,
3. add the screen to `LocaleTest::CATALOGUES` so key drift fails CI.

The guard test is what keeps a partial translation from silently rotting.

**No schema change, no migration, no SQL script.**

---

## Still open (§16-02 remainder)

Converted so far: the dashboard. Still Arabic-only: invoices, vouchers, journals,
contacts, products, accounts, reports, taxes, JoFotara, POS, HR, projects, admin
and the printed documents. Each is one view family plus one catalogue, and the
test above is the acceptance gate.
