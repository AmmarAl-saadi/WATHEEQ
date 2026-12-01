# ADR-001: Fixed Delivery Platform Ratification

- **Date:** 2026-12-01
- **Status:** Accepted
- **Decision (D-01 Option B):** WATHEEQ is ratified as a modular monolith on **Laravel 13 + PHP 8.3 + MySQL 8 + HostGator cPanel**.
- **Adaptations (Appendix A):**
  1. **12-04 (Background Jobs):** Transactional outbox (`jofotara_outbox`) + scheduled resumable cron (`php artisan jofotara:process-outbox`) replaces Redis/Horizon.
  2. **13-05 (Row-Level Security):** Tenant-scoped query builders, `ResolvesTenant` hard-403 guard, and automated isolation tests replace PostgreSQL RLS.
