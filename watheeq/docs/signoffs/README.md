# Sign-off register (PRD §19-04)

The PRD's evidence rule holds ten points that code cannot earn. Each needs a
record in this directory, signed by the named role, before the corresponding
points count. **Nothing in this directory is signed yet** — every row below is
`UNSIGNED`, so those points remain withheld from the conformance score.

| # | Gate | Required signer | Evidence file | Status |
|---|------|-----------------|---------------|--------|
| D1 | Chart of accounts and posting rules reviewed | Lead accountant | `D01-chart-of-accounts.md` | UNSIGNED |
| D2 | Tax codes, classifications and rates approved | Tax advisor | `D02-tax-classification.md` | UNSIGNED |
| D3 | JoFotara / ISTD credentials issued and tested | Tax advisor + ISTD | `D03-istd-credentials.md` | UNSIGNED |
| D4 | Sales tax declaration format accepted | Tax advisor | `D04-tax-declaration.md` | UNSIGNED |
| D5 | Payroll rules and income-tax brackets approved | HR + accountant | `D05-payroll-rules.md` | UNSIGNED |
| D6 | Fixed-asset useful lives and depreciation approved | Lead accountant | `D06-asset-policies.md` | UNSIGNED |
| D7 | Year-end close and retained-earnings treatment approved | Lead accountant | `D07-year-end-close.md` | UNSIGNED |
| D8 | Security review completed (RBAC, tenancy, secrets) | Security reviewer | `D08-security-review.md` | UNSIGNED |
| D9 | Backup and restore drill evidence recorded | Operations lead | `D09-backup-drill.md` | UNSIGNED |
| D10 | Data migration and opening balances reconciled | Lead accountant | `D10-opening-balances.md` | UNSIGNED |

## How a record is completed

1. Copy `TEMPLATE.md` to the evidence file named above.
2. Fill in the scope, the artefacts inspected, the result and any exceptions.
3. The signer writes their name, role, date and a reference to the supporting
   document (signed PDF, ticket, or ISTD correspondence reference).
4. Do not edit the evidence file after signing; add an addendum instead.

The automated suite can prove that a control exists and is exercised. It cannot
prove that a qualified person reviewed the numbers, so no code change can move a
row out of `UNSIGNED`.
