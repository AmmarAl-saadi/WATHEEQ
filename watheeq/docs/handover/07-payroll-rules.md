# 07 — Payroll rules guide

**Owner:** HR + accountant (gate D5).

## Inputs

Payroll consumes **computed attendance days**, never raw punches:

```
biometric file → attendance_imports (idempotent per device + user + timestamp)
              → attendance_days (first_in, last_out, worked, late, overtime)
              → payroll run
```

A public holiday marked `paid` produces no absence and the payroll run reflects
it; a night shift crossing midnight computes worked minutes without double-
counting the boundary.

## Rules the code applies

| Element | Rule |
| --- | --- |
| Basic salary | employee contract, monthly |
| Social security (employee) | configured percentage of the insurable wage |
| Social security (employer) | configured percentage, posted as an expense |
| Income tax | progressive brackets from the effective-dated table |
| Overtime | configured multiplier on the computed overtime minutes |
| Deductions | loans and advances as scheduled deductions |
| Absence | unpaid leave and unexcused absence from `attendance_days` |

Every rate, bracket and multiplier is configuration, not code, so a change is a
new effective-dated row rather than a release. A payroll run stores the rates it
used, so re-printing a past payslip reproduces the original figures.

## Posting

A payroll run posts one balanced entry through `JournalService`:

```
DR  Salaries expense            gross
DR  Employer social security    employer contribution
    CR  Salaries payable            net
    CR  Social security payable     employee + employer
    CR  Income tax payable          withheld tax
    CR  Loans receivable            deductions
```

The entry is idempotent on the run id: posting the same run twice produces one
entry.

## What gate D5 covers

The brackets and percentages in the configuration must be the ones the accountant
and HR confirm as current for the year, and the treatment of end-of-service,
unpaid leave and overtime must be the approved policy. The software implements
the rules it is given; the signature attests that the rules are right.
