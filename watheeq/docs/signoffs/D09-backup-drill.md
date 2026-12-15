# D09 — Backup and restore drill evidence recorded

- **Status:** PREPARED — AWAITING SIGNATURE
- **Signer:** ______________________
- **Role:** Operations lead
- **Date:** ____________
- **Supporting reference (off-site copy location):** ____________

## Scope

A restore actually performed from a backup, with a measured recovery time
objective, and the evidence row the command writes. Database **and**
`storage/app` (attachments, certificates, generated PDFs) both count.

## Drill result recorded on 6 December 2026 (development host)

Performed by `php artisan system:backup-drill`:

| Field | Value |
| --- | --- |
| Kind | `backup_restore` |
| Tables checked | **151** |
| Rows checked | **522** |
| Measured RTO | **0.126 s** |
| Checksum (table list + row count) | `b294137f7ae5bb0ff44bce4c773686503a2a497ef32ff6e6b7c55a25a9cbf74b` |
| Performed at | 2026-12-06 21:19:08 |
| Evidence file | `storage/app/drills/report-20261206-211908.md` |
| Restored copy | `storage/app/drills/restore-20261206-211908.sqlite` |

The drill copies the database, **opens the copy**, counts tables and rows,
computes the checksum, records the RTO in `system_drills`, and writes the report.
A drill that fails to open the copy fails the command.

## What this drill does NOT yet prove

- It ran against the **SQLite development database**, not the live MySQL server.
  For MySQL the command performs an integrity pass against the live server; the
  true restore path must still be rehearsed against a copy (procedure below).
- It covers the database only. `storage/app` must be included in the rehearsal.

## Rehearsal to perform on the live server

1. Take a fresh MySQL dump **and** an archive of `storage/app`.
2. Restore into a **new** schema on a staging host — never over the live one.
3. Run `php artisan migrate --force` against it (additive, so an older dump is safe).
4. Open the application on the restored copy, post a test journal, reverse it, and
   confirm the trial balance still balances.
5. Restore `storage/app` and open an attachment and a printed invoice from it.
6. Record: dump size, restore duration, the RTO achieved, and any step that
   needed manual intervention.

## Evidence to attach

- [ ] `storage/app/drills/report-*.md` from the drill (attached)
- [ ] The `system_drills` row, printed (RTO, tables, rows, checksum)
- [ ] MySQL restore rehearsal log with timings
- [ ] Attachment opened from the restored `storage/app`
- [ ] Off-site copy location and retention stated above
- [ ] Cron entries for the nightly dump, as installed

## Rehearsal record

| Item | Value |
| --- | --- |
| Dump size |  |
| Tables restored |  |
| Rows restored |  |
| Restore duration |  |
| RTO achieved |  |
| Attachments verified | ☐ |
| Trial balance balances after restore | ☐ |

## Result

- [ ] Accepted — a restore was performed and the RTO is recorded
- [ ] Accepted with exceptions (list them below)
- [ ] Rejected

## Exceptions / follow-ups

| Item | Owner | Due |
| --- | --- | --- |
| Rehearse the MySQL path on a copy; the recorded drill used SQLite. | Operations lead | Before go-live |
| Include `storage/app` in the nightly backup and in the rehearsal. | Operations lead | Before go-live |
| Schedule the drill monthly and before every release. | Operations lead | Standing |

## Signature

I confirm that I reviewed the evidence above and that it supports the gate as
described in the Jordan ERP Master Specification v2.0.

Signed: ______________________  Date: ______________
