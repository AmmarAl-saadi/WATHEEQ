# D10 — Data migration and opening balances reconciled

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Lead accountant
- **Date:** ____________
- **Supporting reference (source system / trial balance date):** ____________

## Scope

The opening trial balance as at the cut-over date, imported into the system, and
reconciled to the source: balances, receivables by customer, payables by
supplier, inventory by item, and fixed assets by register line.

## What the system already provides

| Capability | Where | State |
| --- | --- | --- |
| Opening balances as a journal | journal editor, `source_type` on the entry | available; opening entry not yet posted for this tenant |
| Customers and suppliers imported | master-data screens | available |
| Inventory opening by item and warehouse | stock opening | available |
| Fixed assets with cost and accumulated depreciation | asset register | 9 assets present |
| Reconciliation to the source | trial balance + aging, both printable | available |
| Additive migrations only | six v9.0 migrations | applied cleanly to a populated database |

## Current position

No opening trial balance has been imported and posted for this tenant, so there
is nothing yet to reconcile. `fiscal_periods` also holds 0 rows. This gate is
therefore signed **after** the cut-over import, not before it.

## Procedure at cut-over

1. Obtain the source trial balance as at the cut-over date, signed by the accountant.
2. Enter customers, suppliers, items and fixed assets; confirm counts against the source.
3. Post one opening journal: each balance-sheet account at its source balance,
   with the difference to a clearly named opening-equity line (never to P&L).
4. Post opening receivables and payables as documents, not as a lump sum, so the
   aging report is real from day one.
5. Run the reconciliation below; every difference must be zero or explained.
6. Sign, and keep the source trial balance with this file.

## Reconciliation worksheet

| Area | Source | System | Difference | Explained |
| --- | --- | --- | --- | --- |
| Total assets |  |  |  | ☐ |
| Total liabilities |  |  |  | ☐ |
| Total equity |  |  |  | ☐ |
| Receivables — aging total |  |  |  | ☐ |
| Payables — supplier total |  |  |  | ☐ |
| Inventory value |  |  |  | ☐ |
| Fixed assets — cost |  |  |  | ☐ |
| Fixed assets — accumulated depreciation |  |  |  | ☐ |
| Opening journal: debits = credits |  |  |  | ☐ |

## Evidence to attach

- [ ] Signed source trial balance as at the cut-over date
- [ ] Opening journal, printed, with its `source_type`
- [ ] Aging report and supplier statement totals, printed
- [ ] Inventory valuation report and fixed-asset register, printed
- [ ] The completed worksheet above with every difference explained

## Result

- [ ] Accepted — every balance reconciles to the source to the fils
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Import and post the opening trial balance (not yet done for this tenant). | Lead accountant | At cut-over |
| Open the 2026 fiscal periods (`fiscal_periods` is empty) before the opening entry is posted. | Lead accountant | At cut-over |
| Agree the treatment of any pre-cut-over transactions still in flight. | Lead accountant | At cut-over |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
