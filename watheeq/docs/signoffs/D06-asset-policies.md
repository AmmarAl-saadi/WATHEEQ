# D06 — Fixed-asset useful lives and depreciation approved

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Lead accountant
- **Date:** ____________
- **Supporting reference:** ____________

## Scope

Per asset class: useful life, depreciation method, salvage value, the approval
threshold for disposals, and the policy for revaluation deficits and impairment
bases. Tenant 1 currently holds **9 assets**.

## What the system already asserts (measured 6 December 2026)

| Check | How it was run | Result |
| --- | --- | --- |
| Depreciation posts per asset per period, idempotently | `asset_depreciation_runs` | re-run does not double charge |
| Disposal de-recognises cost and accumulated depreciation | `asset_disposals` | implemented; 0 rows yet |
| Gain/loss computed against NBV | disposal posting | gain → `402`, loss → `507` |
| Second disposal refused | disposal guard | enforced |
| Impairment revises the base for the remaining life | `asset_impairments` | implemented |
| Revaluation surplus to equity | revaluation posting | never to profit |
| Branch transfer writes a dated trail | `asset_transfers` | implemented |
| Role accounts resolve | `AccountResolver::missingRoles(1)` | 0 missing (includes `fixed_asset`, `accumulated_depreciation`, gain/loss) |

## Evidence inspected

- [ ] `docs/handover/08-asset-policies.md`
- [ ] Asset register report for the tenant, showing class, life, method, cost, accumulated depreciation, NBV
- [ ] One depreciation run for a month, reconciled to a manual calculation for one asset
- [ ] `tests/Feature/Phase3OperationalDepthTest.php` — asset lifecycle
- [ ] The disposal approval threshold in settings

## Life and method to approve

| Asset class | Useful life (years) | Method | Salvage % | Approved |
| --- | --- | --- | --- | --- |
|  |  |  |  | ☐ |
|  |  |  |  | ☐ |
|  |  |  |  | ☐ |
|  |  |  |  | ☐ |

| Policy | Value | Approved |
| --- | --- | --- |
| Disposal approval threshold |  | ☐ |
| Revaluation deficit treatment |  | ☐ |
| Impairment basis |  | ☐ |

## Reconciliation worksheet (one asset, one month)

| Line | System | Manual | Difference |
| --- | --- | --- | --- |
| Cost |  |  |  |
| Accumulated depreciation |  |  |  |
| NBV |  |  |  |
| Period charge |  |  |  |

## Result

- [ ] Accepted — lives, methods and policies are the approved ones and the register agrees
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Confirm the life and method on each of the 9 registered assets against the fixed-asset register. | Lead accountant | Before go-live |
| State the disposal approval threshold so the first disposal is not refused unexpectedly. | Lead accountant | Before go-live |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
