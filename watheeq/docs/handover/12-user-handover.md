# 12 — User handover guide

**Owner:** Product. One page per role; every screen named here exists and is
permission-gated.

## Financial accountant

| Task | Screen | Notes |
| --- | --- | --- |
| Define a recurring entry | `/recurring-journals` | pause/resume, preview the next three runs |
| Set up a prepayment | `/amortisation` | re-spread from a period; terminate early with a reason |
| Enter a budget | `/budgets` | approve, then lock; variance shows committed separately |
| Write off a balance | `/write-offs` | a second user must approve |
| Classify tax | `/tax-classification` | zero-rated lines need a reason |

## Credit controller

| Task | Screen | Notes |
| --- | --- | --- |
| Work the overdue list | `/collections` | cases are recalculated from the ledger |
| Assign an owner | `/collections` → **إسناد** | audited |
| Record a call and a promise | `/collections` → action form | a past promise date is refused |
| Issue this month's notices | `/collections` → **إصدار تنبيهات الشهر** | one per customer per level per month |
| Read the exposure | `/insights` | deterministic; no external model |

## Sales manager

`/crm/pipeline` (stages, forecast), `/commercial` (quotation versions,
reservations, debit notes), `/customer-portal` (single-use links and delivery log).

## Procurement and warehouse

Debit notes and settlements on `/commercial`; reservations show ATP; counting and
replenishment on `/operations`.

## HR officer

Attendance import, shifts and the exception queue on `/operations`; payroll runs
consume the computed days.

## Project manager

Progress billing, retention and WIP on `/operations`; the project contract tab
holds the retention percentage and recognition policy.

## Systems administrator

| Task | Screen / command |
| --- | --- |
| Issue an API token | `/platform` → API tokens (copy once) |
| Run a restore drill | `/platform` → **تنفيذ تمرين** or `system:backup-drill` |
| Check performance | `/platform` → **تشغيل القياس** or `system:performance` |
| Verify the audit chain | `security:audit-integrity` |
| Verify the document set | `docs:verify` |
| Read the conformance score | `conformance:score` |

## Language

Arabic is the source; English is a catalogue (`lang/en/ui/*.php`). Switching the
UI language changes every label, message and printed document; a phrase that has
no English entry shows its Arabic source rather than a broken key, and
`php artisan ui:extract` lists anything still missing.

## Support facts worth knowing

- A posted entry cannot be edited — corrections are reversals. This is deliberate.
- A locked period refuses postings; re-opening is audited.
- A document number is never reused, even after a cancellation.
- The portal link works once and expires; issue a new one rather than re-sending.
- Every write API call needs `Idempotency-Key`; a retry with the same key is safe.
