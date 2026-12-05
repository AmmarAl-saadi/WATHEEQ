# Watheeq v8.2 — §16-02 bilingual interface completed

## Summary

The bilingual sweep specified by §16-02 is finished. Every Arabic phrase printed by a
Blade view now resolves through the interface dictionary, which carries **2,961 Arabic
→ English entries**, and `php artisan ui:extract` reports:

```
Translated phrases: 2961
Missing occurrences: 0 across 0 view(s)
```

The backlog was 3,286 occurrences across 81 views when the sweep started (v8.0),
2,809 at v8.1, and is now zero.

## What changed

- **Sixteen new domain dictionaries** under `lang/en/ui/` so a phrase is translated once
  and rendered on every screen that uses it:

  | File | Domain |
  | --- | --- |
  | `common.php` | shared labels (post, notes, attachments, JOD, yes/no) |
  | `ledger.php` | chart of accounts and journal vouchers |
  | `admin.php` | administration console, permissions, financial assistant |
  | `assets.php` | fixed asset register, depreciation, attachments |
  | `banking.php` | bank reconciliation and the cheque portfolio |
  | `print.php` | print designer (header, line columns, footer, SMS/email templates) |
  | `hub.php` | invoicing hub and master-data definitions |
  | `hr.php` | employee cards, payroll, attendance |
  | `settings.php` | system preferences and POS configuration |
  | `jofotara.php` | JoFotara / ISTD integration |
  | `invoicing.php` | invoice editor and item master card |
  | `hospitality.php` | hotels: rooms, bookings, guest register |
  | `projects.php` | projects, tenders, BOQ and retention |
  | `statements.php` | reports hub and the closing statements |
  | `logistics.php` | delivery notes and branch transfers |
  | `payroll.php` | statutory rates, rules and payroll runs |
  | `procurement.php` | three-way matching and the RFQ chain |
  | `pos.php` | POS terminal options and campaigns |
  | `catalog.php` | item catalogue, expense vouchers, contact cards |
  | `cashier.php` | shift handover and hall tables |
  | `directory.php` | phone book, notepad, currencies |
  | `production.php` | production orders and manufacturing cost |
  | `payments.php` | payment vouchers and the asset register |
  | `corporate.php` | legal structure, exchange rates, tax invoice |
  | `pricing.php` | bulk price adjustment and salary adjustments |
  | `entries.php` | cash/cheque voucher editor and webhooks |
  | `counting.php` | stock counting and the live cashier screen |
  | `frontdesk.php` | guest register and the CRM pipeline |
  | `periods.php` | fiscal periods and HR attendance standards |
  | `posreports.php` | POS invoice statement and bulk pricing |
  | `instalments.php` | instalment vouchers and the contact card |
  | `taxexempt.php` | tax exemption vouchers and termination |
  | `finstatements.php` | cash flow, income statement, instalment register |
  | `branding.php` | tenant identity customisation |
  | `closing.php` | financial position, journal editor, customer statements |
  | `modules.php` | field service, production, landed cost, serials, HR vouchers |
  | `cheques.php` | cheque portfolio |
  | `misc.php` | leftover single-screen phrases |

- **81 Blade views converted.** Arabic remains only inside `{{ }}` expressions, which is
  the contract: the source is Arabic, `t()` resolves it, and an untranslated phrase still
  renders Arabic instead of leaking a raw key.
- **`UiExtract` now ignores expression tails.** A text node that closes a Blade
  expression (`... name ?? 'fallback' }}`) is the tail of a PHP statement, not prose;
  counting it inflated the backlog by 50 phantom "phrases". The extractor skips it, and
  the converter refused it all along.
- **Regression guard.** `BilingualUiTest::test_the_extract_command_reports_no_remaining_backlog`
  asserts the command reports zero missing occurrences, so a new screen cannot ship
  untranslated.

## Verification

```
php artisan view:cache     # Blade templates cached successfully
php artisan ui:extract     # Missing occurrences: 0 across 0 view(s)
php artisan test           # 163 passed (9,882 assertions)
```

## Honest status against the specification

Code conformance is complete for §16-02 and for every prior section shipped in
v7.6 – v8.1. Two items still stand between the project and a literal 100/100, and both
are human acts, not code:

- **N-01 – N-07**: signed legal-compliance matrix, accountant sign-off of the tax
  mapping, security review attestation, live ISTD acceptance test, stakeholder sign-off.
- The dictionary should be reviewed by a native Arabic/English accountant before it is
  presented to ISTD, since tax terminology carries legal weight.

## Upgrade

1. Replace the application files (the release zip contains no `.env`).
2. No database migration is required for this release.
3. `php artisan optimize:clear` then `php artisan view:cache`.
4. Set `APP_LOCALE=en` for the English interface or `ar` for Arabic; both are complete.
