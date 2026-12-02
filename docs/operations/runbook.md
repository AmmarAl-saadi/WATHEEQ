# WATHEEQ Operations Runbook (`W-64`)

## 1. Scheduled Jobs (HostGator cPanel Cron)
- **Frequency:** Every minute (`* * * * *`)
- **Command:**
  ```bash
  cd /home1/juygbnte/watheeq.dctechjo.com && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
  ```
- **Jobs:** `jofotara:process-outbox` (resumable, idempotent, `--withoutOverlapping()`).

## 2. Backups & Restore Drill
- **Daily:** cPanel Automated Full Backup + MySQL `juygbnte_dctechjo_watheeq` dump.
- **Restore Verification:** Import dump into staging DB and verify row counts on `journal_entries`, `invoices`, and `accounts`.

## 3. Dead-Letter Queue (`jofotara_outbox`)
- Items failing 5+ times move to `status = 'dead'`.
- Inspect `jofotara_outbox WHERE status = 'dead'`, fix payload/credentials, reset `status = 'pending', attempts = 0`.
