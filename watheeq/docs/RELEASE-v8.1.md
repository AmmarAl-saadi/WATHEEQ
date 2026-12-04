# Watheeq ERP — Release v8.1

**Date** 4 December 2026 · **Tests** 163 passed

## §16-02 — invoice, voucher and tax screens are bilingual

Continues the dictionary sweep started in v8.0. Arabic remains the source text in
the Blade files; `t('...')` resolves it through `lang/en/ui/*.php` when the
session locale is English and returns the Arabic source otherwise.

| Screen | `t()` call sites | Dictionary entries |
|---|---|---|
| Invoices list, A4 tax invoice, 80 mm thermal receipt, invoice editor | 75 | 71 |
| Receipt/payment vouchers, cheque portfolio, voucher print | 53 | 53 |
| Tax centre, ISTD return, tax ledger, WHT, tax profile settings | 86 | 87 |

Running total: **477 translated phrases**, 214 new in this release, across the
application shell, authentication, all five financial reports, invoicing,
vouchers and the tax centre.

`php artisan ui:extract` reports the remaining backlog per screen; it is now
**2,809 occurrences**, down from 3,237 when the sweep started, with no
architectural work left — only translation and the mechanical `t()` conversion
of each remaining view.

## Verification

- `php artisan test` → 163 passed (2,430 assertions).
- `php artisan view:cache` → every converted Blade template compiles.
- `php artisan ui:extract` → report regenerated; no missing-phrase crash.

## Upgrade

No schema change. Upload the code, then
`php artisan view:clear && php artisan view:cache`.
