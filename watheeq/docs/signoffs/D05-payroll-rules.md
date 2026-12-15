# D05 — Payroll rules and income-tax brackets approved

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** HR + accountant
- **Date:** ____________
- **Supporting reference:** ____________

## Scope

The configuration a payroll run consumes for 2026: social-security percentages
(employee and employer), the progressive income-tax brackets, the overtime
multiplier, and the approved treatment of unpaid leave, unexcused absence and
end-of-service.

## What the system already asserts (measured 6 December 2026)

| Check | How it was run | Result |
| --- | --- | --- |
| Payroll consumes computed days, not raw punches | `attendance_days` → payroll run | implemented |
| Night shift across midnight | `Phase3OperationalDepthTest` | worked minutes correct, boundary counted once |
| Paid holiday | holiday `paid` flag | no absence; run reflects it |
| Posting is idempotent per run | payroll run id | one entry per run |
| Past payslips reproducible | run stores the rates it used | implemented |
| Bilingual | `ui:extract` | 0 missing |
| Suite green | `php artisan test --compact` | 237 passed, 13,592 assertions |

## Findings that block this gate

`payroll_rules` currently holds **0 rows**. The brackets and percentages the HR
officer and accountant approve must be entered as effective-dated rows; until
they are, a payroll run cannot reproduce the business's own calculation and the
gate cannot be signed.

## Evidence inspected

- [ ] `docs/handover/07-payroll-rules.md`
- [ ] Payroll rules screen with the entered brackets and percentages, effective 2026-01-01
- [ ] `tests/Feature/Phase3OperationalDepthTest.php` — attendance, shifts, holidays
- [ ] One payroll run for a test month, with payslips, reconciled to the manual calculation

## Configuration to approve

| Element | Value entered | Approved |
| --- | --- | --- |
| Social security — employee % |  | ☐ |
| Social security — employer % |  | ☐ |
| Insurable wage ceiling |  | ☐ |
| Overtime multiplier |  | ☐ |
| Income-tax bracket 1 (from – to, %) |  | ☐ |
| Income-tax bracket 2 |  | ☐ |
| Income-tax bracket 3 |  | ☐ |
| Income-tax bracket 4 |  | ☐ |
| Personal exemption / allowances |  | ☐ |
| Unpaid leave treatment |  | ☐ |
| End-of-service policy |  | ☐ |

## Reconciliation worksheet (one employee, one month)

| Line | System | Manual | Difference |
| --- | --- | --- | --- |
| Gross |  |  |  |
| Employee SSC |  |  |  |
| Income tax |  |  |  |
| Other deductions |  |  |  |
| Net pay |  |  |  |
| Employer SSC (cost) |  |  |  |

## Result

- [ ] Accepted — the rules and brackets are the approved 2026 policy and reconcile
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Enter the approved brackets and percentages (`payroll_rules` is empty). | HR + accountant | Before the first run |
| Confirm end-of-service and unpaid-leave treatment in writing. | HR | Before go-live |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
