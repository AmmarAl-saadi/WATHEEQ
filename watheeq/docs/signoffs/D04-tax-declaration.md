# D04 — Sales tax declaration format accepted

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Tax advisor
- **Date:** ____________
- **Supporting reference:** ____________

## Scope

The layout of the system-produced sales-tax declaration: output and input totals,
the split by classification, the reason breakdown, and the drill-down from a
figure to the documents behind it.

## What the system produces (verified 6 December 2026)

| Element | Behaviour |
| --- | --- |
| Output vs input | separated, each split by classification |
| Reason breakdown | zero-rated / exempt / out-of-scope totals broken down by `tax_exemption_reasons` |
| Input recoverability | recoverable and capitalised parts shown separately |
| Reverse charge | appears in both registers, net effect zero |
| Drill-down | from a declaration figure to the filtered document list |
| Historical reproduction | re-running a past period reproduces the original figures from snapshots |
| Print | bilingual; `ui:extract` 0 missing across 4,075 phrases |

## Findings that must be resolved before signing

`tax_declarations` holds **0 rows** and no period has been closed, so there is no
produced declaration to inspect yet. The advisor needs one real sample: run a
month of postings in staging, produce the declaration, and compare it to the
declaration the business files today.

## Evidence to attach

- [ ] A produced declaration for one month, printed (Arabic and English)
- [ ] The same month's declaration as currently filed manually, for comparison
- [ ] Detail tab showing the classification and reason breakdown
- [ ] Drill-down from the output-tax total to the invoices that produced it
- [ ] Reconciled totals: declaration output tax = ledger `203` movement for the period

## Comparison worksheet

| Line | System figure | Current practice | Difference | Explained |
| --- | --- | --- | --- | --- |
| Standard-rated sales |  |  |  | ☐ |
| Zero-rated sales |  |  |  | ☐ |
| Exempt sales |  |  |  | ☐ |
| Out-of-scope |  |  |  | ☐ |
| Output tax total |  |  |  | ☐ |
| Recoverable input tax |  |  |  | ☐ |
| Non-recoverable input tax |  |  |  | ☐ |
| Net payable |  |  |  | ☐ |

## Result

- [ ] Accepted — the format matches what ISTD expects and reconciles to the ledger
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Produce a sample declaration in staging (0 currently exist) before review. | Lead accountant | Before this review |
| Confirm whether any filing-specific header or reference field must be printed. | Tax advisor | Before go-live |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
