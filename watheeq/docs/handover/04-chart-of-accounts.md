# 04 — Chart of accounts and posting rules

**Owner:** Lead accountant (gate D1). This document states what the code expects;
the accountant confirms the tenant's actual chart satisfies it.

## Roles, not codes

Code never names an account directly. `AccountResolver` maps a **role** to an
account in the tenant's chart, so a tenant can renumber its chart without a code
change, and a missing role fails loudly instead of posting to the wrong place.

| Role | Nature | Typical account |
| --- | --- | --- |
| `receivable` | asset | 1210 Accounts receivable |
| `payable` | liability | 2110 Accounts payable |
| `bad_debt` | expense | 5300 Bad debts |
| `input_tax` | asset | 1250 Input tax recoverable |
| `output_tax` | liability | 2150 Output tax payable |
| `inventory` | asset | 1300 Inventory |
| `cost_of_sales` | expense | 5100 Cost of sales |
| `fixed_asset` | asset | 1500 Property, plant and equipment |
| `accumulated_depreciation` | asset (contra) | 1590 Accumulated depreciation |
| `gain_on_disposal` | income | 4020 Gain on disposal |
| `loss_on_disposal` | expense | 5070 Loss on disposal |
| `work_in_progress` | asset | 1350 Work in progress |
| `finished_goods` | asset | 1360 Finished goods |
| `retention_receivable` | asset | 1220 Retention receivable |
| `contract_asset` | asset | 1230 Contract asset |

## Balance sign convention

`accounts.balance` is maintained by `JournalService` using the account's normal
nature: debit-nature accounts (`asset`, `expense`) increase on debit; credit-
nature accounts (`liability`, `equity`, `income`) increase on credit. A trial
balance therefore reads correctly without a sign flip in the report.

## What must be true before go-live

1. Every role above resolves to exactly one account in the tenant's chart.
2. No role account is also used as a control account for another module.
3. Control accounts that must never go negative (receivables, inventory) are
   flagged as such; the accrual reversal path refuses a reversal that would.
4. The opening trial balance is imported and reconciled — gate D10.

`php artisan conformance:score` and `docs:verify` prove the *software* side.
They cannot prove that the tenant's chart is right; that is what the signature on
`docs/signoffs/D01-chart-of-accounts.md` attests.
