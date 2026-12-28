# WATHEEQ ERP (وثيق) — Enterprise Resource Planning & Financial Core

[![Laravel Version](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com)
[![PHP Version](https://img.shields.io/badge/PHP-8.3%2B-blue.svg)](https://php.net)
[![Database](https://img.shields.io/badge/Database-MySQL%208.0%20%7C%20SQLite-green.svg)](https://mysql.com)
[![Test Suite](https://img.shields.io/badge/Tests-323%20Passed%20%2F%2021%2C000%2B%20Assertions-brightgreen.svg)]()
[![Security Audit](https://img.shields.io/badge/SOC%20Pentest-18%2F18%20Passed-success.svg)]()
[![Bilingual](https://img.shields.io/badge/UI-Arabic%20(RTL)%20%26%20English%20(LTR)-indigo.svg)]()
[![Translations](https://img.shields.io/badge/i18n-5%2C987%20Phrases%20%2F%200%20Missing-blue.svg)]()
[![JoFotara Compliance](https://img.shields.io/badge/JoFotara-Phase%201%20%26%202%20Ready-emerald.svg)]()
[![License](https://img.shields.io/badge/License-Proprietary-orange.svg)]()

---

## 📌 Executive Summary

**WATHEEQ ERP (نظام وثيق السحابي لإدارة المنشآت)** is a high-performance, multi-tenant enterprise resource planning system designed to meet strict Middle Eastern (specifically Jordanian & Gulf) accounting, tax, and regulatory standards. 

Built on a robust Laravel monolithic architecture with Blade and Tailwind CSS, Watheeq combines raw transactional speed, zero front-end build dependencies at runtime, strict double-entry ledger invariants, and government-grade e-invoicing compliance (**ISTD JoFotara**).

---

## 🏗 High-Level Architecture & Technical Stack

```
┌─────────────────────────────────────────────────────────────────────────┐
│                           Client Browser                                │
│          Tailwind CSS (Local engine) + Vanilla JS + HTML5 QR           │
└────────────────────────────────────┬────────────────────────────────────┘
                                     │ HTTP / HTTPS (Fast Session Auth)
┌────────────────────────────────────▼────────────────────────────────────┐
│                  WATHEEQ Application Engine (Laravel)                   │
├─────────────────────────────────────────────────────────────────────────┤
│  Routing & Guards:                                                      │
│    • WatheeqAuthMiddleware (Multi-user auth & role resolution)          │
│    • GzipAndPerformanceMiddleware (Ultra-low latency HTTP compression)  │
│    • Dynamic Multi-Tenant Context Resolution (ErpController)            │
├─────────────────────────────────────────────────────────────────────────┤
│  Core Domain Services (app/Services/Accounting/):                      │
│    ├── PostingService          -> Atomic double-entry financial ledger   │
│    ├── JournalService          -> Journal voucher balance enforcement    │
│    ├── ChequeService           -> Cheque lifecycle state machine         │
│    ├── InventoryService        -> FIFO/Moving Average stock movements    │
│    ├── PayrollService          -> Jordanian Social Security (SSC) engine │
│    ├── AccountResolver         -> Configurable posting roles to COA      │
│    ├── PeriodGuard             -> Closed fiscal periods immutability     │
│    ├── AuditService            -> SHA-256 tamper-evident event hashing   │
│    └── DocumentNumberService   -> Gapless auto-sequencing per tenant     │
├─────────────────────────────────────────────────────────────────────────┤
│  Compliance Engines:                                                    │
│    └── JoFotaraService         -> QR generation, XML, ISTD API & Sandbox│
├─────────────────────────────────────────────────────────────────────────┤
│  Persistence Layer:                                                     │
│    • Database: MySQL 8.x (Production) / SQLite 3 (Testing/Local)        │
│    • Tenant Scoping: Universal NOT NULL tenant_id on all financial rows │
│    • Cache / Session: Optimized file/database session drivers           │
└─────────────────────────────────────────────────────────────────────────┘
```

- **Backend:** PHP 8.2 / 8.3 + Laravel
- **Frontend:** Server-Rendered Blade Templates + Tailwind CSS + Native Vanilla JavaScript (Zero npm build step needed in production).
- **QR Code Engine:** `html5-qrcode.min.js` and `watheeq-scanner.js` for instant physical invoice barcode / QR reading.
- **Database Support:** Fully dual-compatible with **MySQL 8.x / MariaDB** (Production on cPanel/HostGator) and **SQLite** (instant CI/CD test runner).

---

## ⚡ Core Functional Modules

### 1. Financial Accounting & General Ledger
- **Strict Double-Entry Invariant:** Every financial transaction must satisfy $\sum \text{Debits} = \sum \text{Credits}$. Unbalanced entries throw an `AccountingException` and rollback the transaction.
- **Dynamic Posting Roles:** Standard accounts (Cash, AR, AP, VAT, Inventory, Sales, Cost of Goods Sold) are decoupled from hardcoded IDs. The `AccountResolver` maps roles dynamically per tenant.
- **Multi-Currency Engine:** Real-time exchange rate calculation, automatic realized/unrealized foreign currency exchange gain/loss journalizing.
- **Fiscal Period Lockout:** The `PeriodGuard` prevents any retro-dated inserts, edits, or deletes in locked fiscal years or closed months.

### 2. Jordanian E-Invoicing & Tax Engine (ISTD JoFotara)
- **Phase 1 & Phase 2 Compliance:**
  - Automated generation of TLV base64 QR codes compliant with Jordanian Tax Authority standards.
  - Full tax breakdowns supporting mixed-rate tax invoices (0%, 4%, 8%, 10%, 16%, and Tax-Exempt).
  - Integration interface for JoFotara API (`client_id`, `client_secret`, sandbox test endpoints).

### 3. Inventory & Supply Chain
- **Item Ledger Tracking:** Every stock addition or deduction creates an immutable `stock_movement` record.
- **Negative Inventory Guard:** Configurable per tenant via `system_preferences`. When disallowed, attempting to invoice or dispatch stock below 0 instantly aborts.
- **3-Way Matching:** Links Purchase Orders (PO) $\to$ Goods Receipt Notes (GRN) $\to$ Supplier Invoices to eliminate discrepancy risks.

### 4. Cheque Portfolio Lifecycle
- Cheques follow a strict enterprise state machine:
  $$\text{Draft} \longrightarrow \text{Received/Issued} \longrightarrow \text{Deposited} \longrightarrow \text{Cleared / Bounced / Returned}$$
- Automatic double-entry journal vouchers are triggered during each lifecycle transition (e.g. moving funds from *Cheques Under Collection* into *Operating Bank Account*).

### 5. HR & Jordanian Social Security (SSC) Payroll
- Jordan SSC regulatory formula built-in:
  - **Employee Share:** $7.5\%$
  - **Employer Share:** $14.25\%$
- Automatic generation of payroll slips, salary vouchers, tax-exempt salary brackets, and single-click general ledger payroll posting.

### 6. POS, Retail, Pharmacies & Restaurants (`/pos`)
- **Hardware Barcode & Camera QR Scanning:** Instant USB HID auto-wedge + HTML5 camera scanning with double-scan protection.
- **80mm Thermal & A4 Printing:** Authentic 80mm thermal receipt layout alongside customizable A4 corporate invoices.
- **Bulk Product Import:** Zero-dependency pure-PHP `.xlsx` (Excel) & `.csv` product import with downloadable template.
- **Shifts & Z-Reports:** Cashier shift opening/closing with cash/card reconciliation, floor/table maps, and promotional campaigns.

### 7. Hotels, Projects, CRM, Field Service & Manufacturing
- **Hotels PMS:** Room inventory, check-in/check-out, guest folios, and automated posting.
- **Projects & CRM:** BOQ tracking, contract profitability, leads, and customer portal tokens.
- **Field Service & Manufacturing:** Work orders, bills of materials, and production costing.

### 8. SaaS Multi-Tenancy, Approvals & Security
- **Strict Tenant Isolation:** Every business is isolated by `tenant_id` across queries, user management, permissions, and exports—Platform Admins manage approvals, subscribed modules, and account status without entering private tenant workspaces.
- **Company Signup & Approval Workflow:** Self-service company registration with module selection, SMTP email notifications, and in-app Platform Admin bell alerts.
- **Portable Per-Tenant Backup & Restore:** Companies can export and restore their own tenant-scoped JSON backup.
- **Built-in TOTP 2FA (RFC 6238):** Self-contained 2FA with offline SVG QR generation and recovery codes (zero external APIs).

---

## 📂 Repository Structure

```
.
├── CPANEL_DEPLOYMENT_GUIDE.md    # Step-by-step production cPanel / HostGator runbook
├── DEVELOPERS_GUIDE.md           # Architecture rules & service implementation guidelines
├── README.md                     # System documentation & quickstart
├── START.bat                     # Windows one-click local development launcher
├── STOP.bat                      # Windows one-click process termination script
└── watheeq/                      # Application root directory
    ├── app/
    │   ├── Http/
    │   │   ├── Controllers/      # ErpController (core routes), AuthController
    │   │   └── Middleware/       # Session auth, Gzip speed compression
    │   ├── Models/               # User, Tenant, Eloquent models
    │   ├── Providers/            # Application service providers
    │   └── Services/Accounting/  # Domain engines (Posting, JoFotara, Cheques, etc.)
    ├── config/                   # System configurations (DB, Session, App)
    ├── database/
    │   ├── migrations/           # 28 versioned migrations from inception to v2.5
    │   └── seeders/              # DatabaseSeeder, UserSeeder
    ├── public/                   # Web root (index.php, CSS, JS assets, scanner)
    ├── resources/views/          # Blade templates (ERP modules, POS, Settings, Reports)
    ├── routes/                   # web.php, console.php
    └── tests/                    # Enterprise automated test suite
        ├── Feature/              # EnterpriseFixPlanSuiteTest, GoldenAccountingSuiteTest, etc.
        └── TestCase.php          # Base test environment setup
```

---

## 🚀 Getting Started (Local Development)

### Prerequisites
- **PHP:** `^8.2` or `^8.3` (with extensions: `pdo`, `pdo_sqlite`, `pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `curl`)
- **Composer:** `^2.5`
- **Git**

### Installation

1. **Clone the repository:**
   ```bash
   git clone https://github.com/AmmarAl-saadi/WATHEEQ.git
   cd WATHEEQ
   ```

2. **Quick Launch on Windows:**
   Double-click `START.bat` or run:
   ```cmd
   START.bat
   ```
   *This automatically creates `.env` if missing, prepares SQLite, executes migrations, seeds default admin credentials, and opens `http://127.0.0.1:8000` in your browser.*

3. **Manual Setup (Linux / macOS / PowerShell):**
   ```bash
   cd watheeq
   composer install
   cp .env.example .env
   php artisan key:generate
   
   # For local SQLite:
   touch database/database.sqlite
   php artisan migrate --seed
   
   # Start dev server:
   php artisan serve --port=8000
   ```

4. **Default Credentials:**
   - **URL:** `http://127.0.0.1:8000`
   - **Username:** `admin`
   - **Password:** `admin123`

---

## 🧪 Automated Testing & Quality Assurance

The codebase includes an enterprise-grade regression test suite verifying double-entry bookkeeping, tenant boundary isolation, JoFotara payloads, and payroll math.

To run the complete test suite:
```bash
cd watheeq
php artisan test
```

### Test Coverage Highlights:
- `LiveProductionAuditV13RegressionTest.php`: Verifies guest locale switching, reversed-invoice exclusions, cash-flow classification, offline JoFotara QR, tenant isolation, and HR/POS/Tax KPI accuracy.
- `AccountingModuleFullAuditTest.php`, `InventoryModuleFullAuditTest.php`, `PosModuleFullAuditTest.php`, `HrModuleFullAuditTest.php`, `HotelsModuleFullAuditTest.php`, `ProjectsCrmMfgFullAuditTest.php`: Full-lifecycle per-module QA suites.
- `EnterpriseFixPlanSuiteTest.php` & `GoldenAccountingSuiteTest.php`: Verifies double-entry balance enforcement, negative stock prevention, and fiscal period guards.

---

## 🌐 Production Deployment (cPanel / Shared Hosting / VPS)

For deploying Watheeq to cPanel, HostGator, or any Linux VPS:
1. Refer to the comprehensive [CPANEL_DEPLOYMENT_GUIDE.md](CPANEL_DEPLOYMENT_GUIDE.md).
2. Configure `.env` for production MySQL credentials and set `APP_ENV=production`, `APP_DEBUG=false`.
3. Set domain document root to the `public/` directory (or use the provided root `.htaccess`).
4. Ensure `storage/` and `bootstrap/cache/` are writable (`chmod -R 775`).

---

## 🛡 Security & Audit Capabilities

- **Tamper-Evident Hash Chains:** Critical transactional events compute a SHA-256 hash using the previous audit event's signature, making ledger alterations detectable.
- **Zero Raw Credential Exposure:** Environment variables are isolated; secrets and API keys are stored in secure environment parameters.
- **SQL Injection Defense:** All queries utilize PDO parameter binding and Eloquent/QueryBuilder parameter substitution.

---

## 📄 License & Ownership

Copyright © 2026 Watheeq Technologies / Ammar Al-saadi. All rights reserved.
Unauthorized copying, modification, distribution, or reverse engineering of this software is strictly prohibited.
