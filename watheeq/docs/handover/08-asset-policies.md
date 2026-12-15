# 08 — Fixed-asset policies

**Owner:** Lead accountant (gate D6).

## Register and depreciation

An asset carries cost, capitalisation date, useful life, method (straight line or
declining balance), salvage value, branch and cost centre. The monthly run posts:

```
DR  Depreciation expense
    CR  Accumulated depreciation
```

idempotently per asset per period, so a re-run after a failure does not double
charge. A later impairment or revaluation changes the carrying amount, and the
next run uses the revised base over the remaining life — never a full-life
recalculation.

## Disposal

A disposal (sale, scrap or trade-in) de-recognises cost and accumulated
depreciation and recognises the result:

```
DR  Accumulated depreciation     accumulated to date
DR  Cash / receivable            proceeds
    CR  Fixed asset                  cost
    CR  Gain on disposal             NBV < proceeds
DR  Loss on disposal             NBV > proceeds
```

A second disposal of the same asset is refused. Approval above the configured
threshold is required before the entry posts.

## Impairment and revaluation

- **Impairment** reduces the carrying amount with a documented basis; the loss is
  an expense.
- **Revaluation** posts the surplus to the revaluation surplus account (equity),
  never to profit, and a deficit first offsets any existing surplus for that
  asset before touching profit.

## Transfers

A branch transfer moves the asset's branch and cost centre and writes a dated
movement row, so the register can be reconstructed as at any date.

## What gate D6 covers

The useful lives, methods and salvage values per asset class, the approval
threshold for disposals, and the policy for revaluation deficits. The software
enforces whatever policy is configured; the signature attests that the policy is
the approved one.
