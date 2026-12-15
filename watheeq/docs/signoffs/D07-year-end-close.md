# D07 — Year-end close and retained-earnings treatment approved

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Lead accountant
- **Date:** ____________
- **Supporting reference:** ____________

## Scope

The 2026 fiscal year (1 Jan – 31 Dec, status `open`): the period-close checklist,
the transfer of the year's result to retained earnings, and the assertion that
opening balances for 2027 equal the 2026 closing balances to the fils.

## What the system already asserts (measured 6 December 2026)

| Check | How it was run | Result |
| --- | --- | --- |
| Locked period refuses a posting | `PeriodGuard::assertOpen` inside `JournalService` | enforced for every module |
| Posted entries are immutable | posting immutability guard | asserted by test |
| Close is idempotent | `fiscal_years.closing_entry_id` | one closing entry per year |
| Re-open requires a reason and is audited | `fiscal_years.reopen_reason` | implemented |
| Retained earnings role resolves | `retained_earnings` → `302` | resolves (0 missing roles) |
| Retained earnings account on the chart | 302 الأرباح المحتجزة (المبقاة) | present |
| Bilingual checklist | `docs/handover/09-period-close.md` | complete |

## Findings before this gate can be signed

- `fiscal_periods` holds **0 rows** and no year has been closed, so a complete
  close has never been performed on this data.
- The year-end transfer has not been executed, so the 2027 opening balances do
  not exist yet to compare.

The evidence therefore has to come from a **rehearsal on a copy** of the live
database, not from this dataset.

## Procedure

1. Take a copy of the live database; point a staging `.env` at it.
2. Run the ten pre-close steps in `docs/handover/09-period-close.md`; record any
   step that fails.
3. Lock the year; confirm a posting attempt into it is refused with a bilingual error.
4. Run the year-end transfer to retained earnings. Run it **twice**; confirm one
   entry exists, not two.
5. Produce 2027 opening balances and compare to the 2026 closing trial balance.
6. Attach the close pack, the two trial balances and the `security:audit-integrity`
   output taken after the close.

## Evidence to attach

- [ ] Close checklist with each step marked and timed
- [ ] Closing trial balance (2026) and opening trial balance (2027)
- [ ] Proof of equality to the fils: total debits = total credits, and each account's opening = closing
- [ ] The closing entry (retained earnings transfer), printed
- [ ] Attempt to post into the locked year → refused, message in both languages
- [ ] `php artisan security:audit-integrity` output captured after the close

## Equality worksheet

| Item | 2026 closing | 2027 opening | Difference |
| --- | --- | --- | --- |
| Total debits |  |  |  |
| Total credits |  |  |  |
| Retained earnings (302) |  |  |  |
| Year result transferred |  |  |  |

## Result

- [ ] Accepted — the close completes, the transfer is idempotent, and opening = closing
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Perform the rehearsal close on a database copy (no year has been closed yet). | Lead accountant | Before sign-off |
| Confirm retained-earnings presentation on the balance sheet. | Lead accountant | Before sign-off |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
