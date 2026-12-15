# D03 — JoFotara / ISTD credentials issued and tested

- **Status:** PREPARED — AWAITING SIGNATURE (externally blocked)
- **Signer:** ______________________
- **Role:** Tax advisor + ISTD
- **Date:** ____________
- **Supporting reference (ISTD correspondence / taxpayer number):** ____________

## Scope

Issue of JoFotara credentials to the taxpayer, configuration in the system, and
one invoice accepted by ISTD end to end — submission, response and stored
reference.

## What the system already built (verified 6 December 2026)

| Capability | Where | State |
| --- | --- | --- |
| Durable submission queue | `jofotara_outbox` | table present; resumable, idempotent |
| Adapter and signing | `docs/handover/06-jofotara-integration.md`, `WebhookService` | implemented |
| Credential storage | settings, encrypted | implemented |
| Failure visibility | delivery status + audit row per attempt | implemented |
| Bilingual configuration screen | ERP settings → JoFotara | implemented |

Nothing in the code path is outstanding; what is missing is the taxpayer's
credential set and an acceptance from ISTD.

## Evidence to attach before signing

- [ ] ISTD taxpayer number and the credential letter (reference recorded above)
- [ ] Configuration screen showing the stored client id/secret **masked**
- [ ] One invoice submitted: `jofotara_outbox` row with `status = accepted`
- [ ] ISTD's response payload, stored with the invoice
- [ ] The invoice in the system, with its JoFotara reference visible on the print layout

## Procedure

1. Tax advisor obtains credentials from ISTD for the taxpayer entity.
2. Enter them in **الإعدادات → الفوترة الإلكترونية**; the values are encrypted at rest.
3. Submit a low-value test invoice in the sandbox if ISTD provides one, then a real
   invoice once approved.
4. Confirm the outbox row reaches `accepted` and re-running the submission command
   does **not** create a second submission.
5. Attach the evidence above and sign.

## Result

- [ ] Accepted — credentials issued, configured, one invoice accepted by ISTD
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| **Credentials not yet issued.** This gate cannot be signed until ISTD issues them; start this earliest — it has the longest lead time (3–6 weeks). | Tax advisor | — |
| Provide a sandbox or test endpoint reference from ISTD, if available. | Tax advisor | — |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
