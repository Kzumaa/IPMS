# IPMS Demo Seeder Guide

This guide explains how to populate realistic sample data for demonstrating the IPMS Applicant Portal and Staff Portal using [`DemoDataSeeder.php`](../backend/database/seeders/DemoDataSeeder.php).

---

## 1. Running the Seeder

`DemoDataSeeder` automatically invokes `FeeCatalogSeeder`, `RequestFeeCatalogSeeder`, and `FeeRulesSeeder` before creating organizations, users, staff, applications, requests, fees, payments, protection titles, maintenance schedules, and previewable PDF files on the `local` disk.

### Standard Setup
```bash
cd backend
php artisan migrate
php artisan db:seed --class=DemoDataSeeder
```

### Fresh Database Reset
```bash
cd backend
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoDataSeeder
```

> **Idempotency:** All records use `firstOrCreate` / `updateOrCreate` / `upsert`, so running `php artisan db:seed --class=DemoDataSeeder` multiple times will not create duplicates.

---

## 2. Demo Login Credentials

All seeded accounts share the password: **`password`**

### Applicant Portal (`/login`)

| Account Type | Full Name | Email | Notes |
|---|---|---|---|
| Individual Applicant | Nguyen Van An | `applicant@example.com` | Primary demo applicant (`DRAFT`–`GRANTED`, `COMPLAINING`, `DECLINED`, Licensed asset) |
| Organization | VietTech Innovations JSC | `company@example.com` | Org applicant (`FORMALITY_PASSED` PCT Patent, `GRANTED` Design + Renewal, Licensed asset) |
| Co-Inventor / Assignee | Dr. Tran Minh Khoi | `partner@example.com` | Target assignee on the pending Assignment request (`App 8`) |

### Staff Portal (`/staff-login`)

| Role | Full Name | Email | Responsibility |
|---|---|---|---|
| `AUTH_ADMIN` | Nguyen Quang Minh | `admin@ipvietnam.gov.vn` | Authority Admin (HQ) |
| `FORMALITY_OFFICER` | Tran Thi Lan | `formality@ipvietnam.gov.vn` | Assigned to `SUBMITTED` (`App 2`) and `FORMALITY_EXAM` (`App 4`) |
| `EXAMINER` | Le Hoang Nam | `examiner@ipvietnam.gov.vn` | Assigned to `FORMALITY_PASSED`, `SUB_EXAM`, `UNDER_AMENDMENT`, and `COMPLAINING` |
| `CASHIER` | Pham Thu Ha | `cashier@ipvietnam.gov.vn` | Authority Cashier (HQ) |

---

## 3. Demo Walkthrough Checklist

| # | Application / Title | Status (`App No.`) | Owner | Recommended UI Screen to Demo |
|---|---|---|---|---|
| 1 | AI-Driven Smart Irrigation Controller with Soil Moisture Sensor Fusion | `DRAFT` (`PATENT`) | `applicant@example.com` | 4-Step Application Wizard (Edit draft, Step 3 metrics, Step 4 submit) |
| 2 | Solid-State Lithium-Sulfur Battery Separator Membrane | `SUBMITTED` (`PATENT`, SNTC) | `applicant@example.com` | Staff Portal (`formality@`) -> Start Formality Examination & SNTC details |
| 3 | Biodegradable Rice-Husk Thermal Packaging Composite | `SUBMITTED` / Unpaid `330,000 VND` (`UTILITY`) | `applicant@example.com` | Applicant Portal -> **Fees Management** (`/app/fees`) -> Pay Now / fee breakdown |
| 4 | Ergonomic Foldable Electric Scooter Frame | `FORMALITY_EXAM` (`INDUSTRIAL_DESIGN`) | `applicant@example.com` | Staff Portal (`formality@`) -> PDF Viewer, Classification Modal (`Locarno`), Formality Pass/Fail |
| 5 | High-Efficiency Perovskite-Silicon Tandem Solar Cell Architecture | `FORMALITY_PASSED` (`1-2026-00105`, PCT + JP Priority) | `company@example.com` | Staff Portal (`examiner@`) -> **Publish Application** |
| 6 | Low-Latency Edge Neural Speech Recognition Chip for Vietnamese Dialects | `SUB_EXAM` (`1-2025-00412`, Versions `v1`/`v2`) | `applicant@example.com` | Applicant/Staff -> **Version History** modal diff & **Substantive Exam / Grant Decision** |
| 7 | Automated Aquaculture Water Quality Monitoring Buoy | `UNDER_AMENDMENT` (`1-2025-00588`) | `applicant@example.com` | Staff Requests (`examiner@`) -> **PendingVersionComparison** side-by-side diff (`title`, `metrics`, `priority_claims`) -> Approve/Refuse |
| 8 | Smart Grid Real-Time Fault Localization Relay | `GRANTED` (`1-2023-00219`, Title `VN-1-0038421`) | `applicant@example.com` | Protection Title & 5-year Maintenance Schedule; Approved License (`company@` Assets -> Licensed to Me); Submitted **Assignment** (`applicant@` -> `partner@`) for Staff approval |
| 9 | Minimalist Modular Ceramic Coffee Dripper | `GRANTED` (`3-2021-00774`, Title `VN-3-0031905`) | `company@example.com` | `applicant@` **Assets -> Licensed to Me**; `company@` **Fees Page** (unpaid `RENEWAL` quote `100,000 VND`) |
| 10 | Solar-Powered Ultrasonic Pest Deterrent for Rice Paddies | `COMPLAINING` (`2-2025-00311`) | `applicant@example.com` | Staff Requests (`examiner@`) -> **Resolve Complaint** (`ACCEPTED` / `REJECTED`) |
| 11 | Compact Magnetic Induction Water Descaler | `DECLINED` (`2-2026-00089`, refused 15 days ago) | `applicant@example.com` | Applicant Portal -> Create & submit new **Complaint** within 90-day appeal deadline |
