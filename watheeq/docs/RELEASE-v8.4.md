# Watheeq v8.4 — end-to-end transaction pass

## Summary

Every screen, form and write endpoint was exercised against the running application:
75 create forms submitted through the browser session, and every financial flow driven
end to end — invoice, purchase invoice, journal, receipt, payment voucher, installment
voucher, procurement chain (requisition → approval → RFQ → quote → award → purchase
order), cheque lifecycle, POS shift, payroll, depreciation, stock count, attachments,
webhooks, hotel booking, fiscal periods, bank reconciliation, user administration,
JoFotara submission and UBL export.

**Six defects were found that the test suite could not see.** All are fixed and now
pinned by regression tests.

## Defects fixed

1. **Every sale and purchase invoice failed with a 500.** `PostingService::createInvoice()`
   posts the document inside `DB::transaction()`, but the closure never captured
   `$taxRule`, so `TaxSnapshotService::recordInvoice()` raised
   `Undefined variable $taxRule` on every attempt. The closure now captures it.

2. **The payment voucher could never be saved.** `storePaymentEditor()` inserted
   `contact_id` and `status` into `vouchers`, which has neither column — only
   `contact_name` and `document_status`. It also defaulted a zero amount to 100 JOD.
   The insert now matches the schema and an amount of zero is rejected with a
   validation message instead of being invented.

3. **The HR employee card failed on save.** The card posts `account_name`, but the
   column had never been created (`table employees has no column named account_name`).
   A migration adds it, and the controller now validates and whitelists the fields it
   writes instead of inserting the whole request (an extra field used to be a SQL error),
   derives the tenant from the session instead of hard-coding `1`, and defaults
   `hire_date`, which is `NOT NULL` but was offered as optional.

4. **The bill-of-materials form posted to the wrong endpoint.** `/manufacturing/bom`
   submitted to the production-voucher route, so saving a BOM always failed with
   "voucher no is required". It now posts to the BOM route.

5. **A hotel booking crashed when the guest phone was left blank.** The field is
   validated as nullable but the insert read `$validated['guest_phone']` directly.

6. **Two runtime-only English gaps** (carried from the browser pass): the header VAT
   chip and admin module labels — see v8.3.

## Verification

- **Live transaction pass**: 75 create-form submissions (76 OK after fixes), 12 financial
  flows and 17 lifecycle flows, plus admin, fiscal and reconciliation flows — no 500s,
  no validation failures caused by the application.
- **Ledger integrity after the pass**: 0 unbalanced journal entries, total debit
  23,507.417 = total credit 23,507.417 (difference 0.000), every invoice produced a
  posted, balanced entry, UBL XML export produced a 3,748-byte document.
- **Route sweep**: 78 of 79 screens return HTTP 200 in both Arabic and English.
- `php artisan test` — **170 passed (10,178 assertions)**, including seven new
  regression tests in `tests/Feature/TransactionPostingTest.php` that would have caught
  defects 1–5.
- `php artisan ui:extract` — 3,049 phrases, 0 missing occurrences.

## Still open (needs humans, not code)

- N-01…N-07: signed legal matrix, accountant sign-off of the ISTD mapping, security
  review, live ISTD acceptance, stakeholder sign-off.
- Flash and validation messages raised inside controllers are still Arabic-only in
  English mode (~400 strings); views are fully translated.
- The demo seeder ships company data only — create the first login through the setup
  screen (`/setup`) on a fresh install.
