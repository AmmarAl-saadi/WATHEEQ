# 09 — Period close checklist

**Owner:** Lead accountant (gate D7). Run in this order; each step names the
control that makes it safe to repeat.

## Before close

1. **Sub-ledgers agree with control accounts.** Aging total vs `receivable`
   balance; supplier statement total vs `payable`. A difference blocks the close.
2. **Unposted documents.** Every draft journal, debit note, write-off and payroll
   run is either posted or explicitly cancelled.
3. **Recurring and amortisation.** `recurring:run` and `schedules:post` have run
   for the month, and every `queued_closed_period` row from the previous month is
   resolved. Idempotent by `(template_id, period_key)` and
   `(schedule_id, period_key)`.
4. **Accruals.** Every accrual has an `auto_reverse_on` date inside the next
   period; the reversal posts once.
5. **Tax.** Zero-rated, exempt and out-of-scope lines all carry a reason; the
   declaration reconciles to the ledger by classification.
6. **Inventory.** Cycle counts posted; variances above tolerance recounted.
7. **Fixed assets.** Depreciation run for the month; disposals approved.
8. **Projects.** Progress billings posted; retention and WIP reconcile.
9. **Budgets.** Variance report reviewed; variances above threshold carry an
   explanation.
10. **Collections.** `collections:refresh` run; broken promises reviewed.

## Close

11. Lock the period. A locked period refuses a posting; the guard is
    `PeriodGuard::assertOpen` inside `JournalService`, so no module can bypass it.
12. Re-run `security:audit-integrity` and store the output with the close pack.
13. Produce the trial balance, P&L, balance sheet and the tax declaration draft.

## After close

14. Re-open only through the documented action, with a reason; the re-open is
    audited.
15. Any correction is a reversing entry in the new period, never an edit of a
    posted entry (posting immutability is asserted by test).

## Year end (gate D7)

- Retained earnings: the year's result is transferred to retained earnings once,
  idempotently; the entry is stored with the fiscal year.
- Opening balances for the new year equal the closing balances, asserted to the
  fils.
- The accountant signs D7 that the close and the retained-earnings treatment are
  correct.
