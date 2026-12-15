# 05 — Tax configuration guide (Jordan)

**Owner:** Tax advisor (gates D2 and D4).

## Tax codes

Each code carries `rate`, an effective date range and a **classification**:

| Classification | Meaning | Reason required |
| --- | --- | --- |
| `standard` | taxed at the code's rate | no |
| `zero_rated` | 0% but reportable (export, qualifying goods) | **yes** |
| `exempt` | outside the tax base by statute | **yes** |
| `out_of_scope` | not a taxable supply | **yes** |
| `reverse_charge` | buyer accounts for the tax | no (posts both sides) |

A zero-rated, exempt or out-of-scope line without a reason is refused before the
entry is posted, with a bilingual message naming the line. Reasons are maintained
in `tax_exemption_reasons` (code, Arabic and English name, active) so the
declaration can break the total down by reason — the breakdown an ISTD inspector
asks for.

## Input-tax recoverability

Each purchase line records `tax_recoverable_pct`:

| Value | Posting |
| --- | --- |
| 100 | full input tax to the input-tax account |
| 0 | tax capitalised into the line's cost (inventory or expense) |
| 0 < p < 100 | split: recoverable part to input tax, remainder to cost |

Both parts appear on the voucher and in the input register, so a partial
recovery is visible rather than approximated.

## Reverse charge

A reverse-charge purchase posts output tax and input tax in the same entry. The
net tax effect is zero, but the supply appears in both registers, which is what
the declaration requires.

## Declarations

The sales-tax declaration separates output and input by classification and
carries the reason breakdown. Filing is still a human act: the system prepares
the figures and the audit trail; the advisor signs gate D4 that the format is
accepted.

## Historical integrity

Editing a tax code never rewrites history: each line keeps the classification,
rate and reason snapshotted when it was saved. Re-running a declaration for a
past period therefore reproduces the original figures.

## Go-live checklist for the advisor

1. Confirm the rate and classification of every code in use.
2. Confirm the exemption-reason list matches ISTD's accepted categories.
3. Confirm that non-recoverable input tax is capitalised as the business intends.
4. Confirm the declaration layout, then sign D2 and D4.
