# D02 — Tax codes, classifications and rates approved

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Tax advisor
- **Date:** ____________
- **Supporting reference:** ____________

## Scope

Every tax code the tenant will invoice with, its **classification** (standard,
zero-rated, exempt, out-of-scope, reverse-charge), the exemption-reason list, and
the rate effective dates for the 2026 fiscal year.

## What the system already asserts (measured 6 December 2026)

| Check | How it was run | Result |
| --- | --- | --- |
| Classification is an enum, not free text | `tax_codes.classification` | present |
| Zero-rated / exempt / out-of-scope lines require a reason | `TaxClassificationService` + `Phase1CloseCycleAndTaxTest` | enforced before posting |
| Reason list is maintained, not hard-coded | `tax_exemption_reasons` (code, Arabic and English name, active) | table present, **0 rows** |
| Historical lines keep their snapshot | `tax_snapshots`, `document_lines` snapshot columns | asserted by test |
| Declaration separates output and input by classification | `tax_declarations`, declaration detail tab | present |
| Bilingual errors | `php artisan ui:extract` | 4,075 phrases, 0 missing |

## Findings that block this gate

`tax_codes` and `tax_rules` currently hold **0 rows** in the tenant database, and
`tax_exemption_reasons` is empty. The engine is correct; there is nothing for it
to apply yet. Until the advisor enters the codes below, every invoice line would
be untaxed, so this gate cannot be signed on the current data.

## Evidence inspected

- [ ] `docs/handover/05-tax-configuration.md` — classifications, recoverability, reverse charge, declarations
- [ ] Tax code editor screen (`/tax` → codes) with the entered codes and rate dates
- [ ] Exemption-reason list screen
- [ ] `tests/Feature/Phase1CloseCycleAndTaxTest.php` — classification, reason requirement, recoverability split
- [ ] A sample declaration for a closed period, printed from the system

## Codes to be approved

| Code | Rate % | Classification | Effective from | Reason required | Approved |
| --- | --- | --- | --- | --- | --- |
|  |  |  |  |  | ☐ |
|  |  |  |  |  | ☐ |
|  |  |  |  |  | ☐ |
|  |  |  |  |  | ☐ |

## Exemption reasons to be approved

| Code | Arabic name | English name | Active | Approved |
| --- | --- | --- | --- | --- |
|  |  |  |  | ☐ |
|  |  |  |  | ☐ |
|  |  |  |  | ☐ |

## Result

- [ ] Accepted — codes, classifications and reasons are correct and current for 2026
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Enter the approved tax codes and rates (currently 0 rows). | Tax advisor | Before the first invoice |
| Enter the exemption-reason list (currently 0 rows). | Tax advisor | Before the first zero-rated sale |
| Confirm the non-recoverable input-tax percentage per purchase category. | Tax advisor | Before the first purchase voucher |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
