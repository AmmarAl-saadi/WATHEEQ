# Posting manual — automatic entries introduced by FR-A1…FR-A6

**Audience:** the accountant who signs gate D1, and whoever supports the ledger.
**Rule:** every entry below is written by `JournalService::post()`; nothing else
writes `journal_entries`, `journal_entry_lines` or `accounts.balance`. Each entry
is balanced to the fils, period-checked and idempotent by `posting_key`.

Money is JOD with three decimals. Debit/credit below are for the *normal* case;
a negative amount is refused, so a correction is a reversal, never a negative
line.

## 1. Recurring journals (FR-A1)

| Aspect | Value |
| --- | --- |
| Trigger | `php artisan recurring:run --date=YYYY-MM-DD`, or the screen's **Run** button |
| Source | `source_type = recurring`, `source_id = template_id` |
| Idempotency | `unique(template_id, period_key)` — one entry per template per period |
| Auto-post | Yes → `posted`; No → `draft` in the approver queue |
| Closed period | The run is recorded as `queued_closed_period` and retried by the next run after reopening |
| Reversal | Reversing the generated entry never deletes it; the template keeps its link |

Lines come from `recurring_template_lines`. A line names an account, a side
(debit/credit) and an amount type: `fixed`, `percentage_of_account` (percentage
of a named account's period balance) or `formula`. If a base account has no
balance, the template produces a `draft` at zero and is flagged **no base
balance** — it never posts a zero entry.

## 2. Accruals and amortisation (FR-A2)

**Accrual reversal.** A journal flagged `accrual` with `auto_reverse_on` is
mirrored on that date with `reversal_of_id` set and `posting_key =
reversal:<entry_id>`. Running the job twice produces one reversal.

**Amortisation.** A schedule posts one row per period:

| Line | Account | Debit | Credit |
| --- | --- | --- | --- |
| 1 | `account_id` (expense / income) | period amount | — |
| 2 | `offset_account_id` (prepayment / deferred income) | — | period amount |

Straight-line with day-count proration on the first and last period; the final
row absorbs the rounding so the total equals the schedule amount exactly.
Re-spreading rewrites only rows from the chosen period forward. Early
termination posts the residual once with a reason code and refuses a second
termination.

## 3. Consolidation (FR-A3)

Consolidation writes **no member journal entries**. Eliminations live in
`consolidation_run_lines` with `elimination_flag = 1` and are visible only in the
group statements. Matched intercompany pairs are eliminated automatically;
unmatched items are stored in `unmatched_ic_json` and block the run until an
"accept difference" reason is recorded. Ownership percentage is applied to each
member's trial balance; the translation difference goes to the translation
reserve, never to profit.

## 4. Budgets and commitments (FR-A4)

Budgets do not post. They read posted journals (actual) and
`budget_commitments` (committed). A commitment is written when a purchase order
is approved and released when it is invoiced or cancelled, so a PO is never
counted twice. A posting that breaches a hard block is refused inside
`BudgetService` before `JournalService` is reached; an override requires the
override permission and is audited with a reason.

## 5. Write-offs and recoveries (FR-A5)

| Document | Debit | Credit |
| --- | --- | --- |
| Write-off | bad-debt expense | receivables (customer) |
| Recovery | receivables (customer) | bad-debt expense |

`created_by` is stamped on the draft and `approveAndPost` refuses when the
approver is the maker. Writing off more than the open balance, or writing off the
same invoice twice, is refused. A recovery re-opens the invoice balance and the
statement shows both events.

## 6. Tax (FR-A6)

Tax itself is unchanged: output tax is credited and input tax debited at the rate
snapshotted on the line. FR-A6 adds three controls around it:

- A zero-rated, exempt or out-of-scope line without a `tax_reason_id` is refused
  before posting, with a bilingual error naming the line.
- A purchase line records `tax_recoverable_pct`. The recoverable part goes to
  input tax; the non-recoverable part is capitalised into the line's cost
  (inventory or expense) in the same entry, so the voucher and the input register
  agree.
- Reverse-charge purchases post output and input tax in one entry, netting to
  zero tax effect while appearing in both registers.

Historical documents keep the classification snapshotted on their lines after a
tax code is edited.

## Posting roles

`AccountResolver` maps a role to an account, so a tenant's chart can move without
changing code. Roles used by the automatic entries above and by the operational
modules:

| Role | Used by |
| --- | --- |
| `receivable`, `payable`, `bad_debt` | A5, invoicing, portal |
| `input_tax`, `output_tax` | A6, declarations |
| `fixed_asset`, `accumulated_depreciation` | C2, depreciation |
| `gain_on_disposal`, `loss_on_disposal` | C2 disposal |
| `work_in_progress`, `finished_goods` | C3 work orders |
| `retention_receivable`, `contract_asset` | C4 progress billing |
| `inventory`, `cost_of_sales` | B3, B4, C5 |

## Verification

- `ContractTest`/`JournalService` tests assert every posting balances to the fils.
- `PostingImmutabilityTest` asserts a posted entry cannot be edited.
- `recurring:run`, `schedules:post`, `webhooks:retry`, `collections:refresh` and
  `dunning:run` are idempotent; running each twice is asserted to change nothing.
- `security:audit-integrity` proves the audit trail behind every posting has not
  been edited.
