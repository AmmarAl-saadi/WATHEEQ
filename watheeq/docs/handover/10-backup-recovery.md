# 10 — Backup and recovery runbook

**Owner:** Operations lead (gate D9).

## What must be backed up

1. The database (MySQL dump or the SQLite file).
2. `storage/app` — attachments, exemption certificates, generated PDFs.
3. `.env` (encrypted, stored separately from the database backup).
4. The evidence folders `docs/signoffs/` and `storage/app/drills/`.

A backup that omits `storage/app` restores an ERP whose documents cannot be
printed, so the drill below counts both.

## Drill procedure

```bash
php artisan system:backup-drill
```

The command:

1. copies a file-backed SQLite database to `storage/app/drills/restore-<ts>.sqlite`
   (or performs an integrity pass against the live server for MySQL),
2. **opens the copy** and counts its tables and rows,
3. computes a checksum over the table list and row count,
4. records the measured RTO in `system_drills`,
5. writes a dated report to `storage/app/drills/report-<ts>.md`.

The row it writes is the evidence: `rto_seconds`, `tables_checked`,
`rows_checked`, `checksum`, `evidence_path`, `performed_at`.

## Recommended schedule

| Item | Frequency | Retention |
| --- | --- | --- |
| Database dump | nightly | 30 days |
| `storage/app` | nightly | 30 days |
| Off-site copy | weekly | 12 weeks |
| Restore drill | monthly, and before every release | keep the reports |
| Full disaster rehearsal | before go-live | keep the signed record |

## Restore procedure (MySQL)

1. Put the application in maintenance mode: `php artisan down`.
2. Restore the dump into a **new** schema, not over the live one.
3. Point a staging `.env` at it and run `php artisan migrate --force` (additive;
   a restore from an older release is safe).
4. Open the application, post a test journal, reverse it, and check the trial
   balance still balances.
5. Only then switch the live DSN and `php artisan up`.

## Gate D9

The drill proves the procedure works and produces a number. The operations lead
signs `docs/signoffs/D09-backup-drill.md` with the RTO, the date and where the
off-site copy lives. Until that signature exists the point is withheld — the
score command reads the register, not this document.
