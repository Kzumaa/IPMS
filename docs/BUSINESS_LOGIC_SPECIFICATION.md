# IPMS — Business Logic Specification (As-Is Baseline)

## 1. Document Control & Executive Summary

### 1.1 Document Metadata
| Attribute | Value |
|---|---|
| **System Name** | IPMS — Intellectual Property Management System |
| **Document Type** | Business Logic & Functional Specification (BA Baseline) |
| **Version / Status** | 1.0 — As-Is Baseline (extracted from Backend & Frontend codebase) |
| **Last Updated** | 2026-12-04 |
| **Regulatory Basis** | Circular 263/2016/TT-BTC (`TT263-2016`, effective `2017-01-01`) & IP Vietnam (NOIP) examination procedures |
| **System Scope** | Backend: Laravel 12 / PHP 8.2 / PostgreSQL (`backend/`) <br> Frontend: React 19 / TypeScript / Vite / Redux Toolkit (`frontend/`) |
| **Currency & Localization** | `VND` (Vietnamese Dong); Bilingual UI (`en` / `vi`) via `i18next` |

### 1.2 Purpose & System Overview
IPMS digitizes the end-to-end lifecycle of Intellectual Property (IP) registration, examination, fee management, and post-filing/post-grant administration in Vietnam. The platform serves two primary user groups through dedicated portal experiences:
1. **Applicant Portal (`/app/*`)**: Enables individuals and organizations to draft, validate, calculate fees for, pay, submit, amend, split, license, transfer, renew, terminate, withdraw, and complain about IP applications and granted protection titles.
2. **Authority Staff Portal (`/staff/*`)**: Enables examiners and officers to manage assigned queues, perform formality and substantive examinations, assign IPC/Locarno classifications, publish applications, issue grant/refusal decisions, examine post-filing/post-grant requests, and monitor workload analytics.

### 1.3 Supported IP Object Types
Defined in `backend/app/Enums/AppType.php` and `frontend/src/features/application/types/enums.ts`:

| Code | Vietnamese Label | Number Prefix | Registration Prefix | Fee Code Prefix | Protection Term (from Filing Date) | FE Creation UI Status |
|---|---|---|---|---|---|---|
| `PATENT` | Sáng chế | `1` | `PAT` | `PAT` | 20 years (annual maintenance) | Exposed in Wizard |
| `UTILITY` | Giải pháp hữu ích | `2` | `UTL` | `UTL` | 10 years (annual maintenance) | Hidden/merged under `PATENT` in `BasicInfoStep.tsx` dropdown, supported in BE & enums |
| `INDUSTRIAL_DESIGN` | Kiểu dáng công nghiệp | `3` | `ID` | `ID` | 5 years initial (renewable 2×5 yrs = max 15 yrs) | Exposed in Wizard |

---

## 2. Glossary & Domain Terminology

| Term | Definition |
|---|---|
| **IP Application** | A formal filing (`applications`) seeking legal protection for a Patent, Utility Solution, or Industrial Design. |
| **Protection Title (VBBH)** | *Văn bằng bảo hộ* (`protection_titles`) — the official granted certificate issued when an application reaches `GRANTED` via a `GRANT` decision. |
| **Formality Examination** | Initial administrative & completeness check (`FORMALITY_EXAM`) verifying mandatory documents, parties, and classification before assigning an official application number (`app_no`). |
| **Substantive Examination** | Technical examination (`SUB_EXAM`) assessing patentability/registrability, resulting in `ACCEPTABLE`, `OBJECTION`, or `REJECTED`. |
| **Publication (Gazette)** | Official publication (`PUBLISHED`) after passing formality examination and paying publication fees. |
| **IPC Classification** | International Patent Classification (`ipc_classes`), applicable to `PATENT` and `UTILITY` applications. |
| **Locarno Classification** | International Classification for Industrial Designs (`locarno_classes`), applicable to `INDUSTRIAL_DESIGN` applications. |
| **Priority Claim** | Claiming an earlier filing date under `VN_FIRST`, `PARIS`, or `OTHER` conventions (`priority_claims`). |
| **PCT** | Patent Cooperation Treaty international application metadata (`pct_info`) for `PATENT` / `UTILITY` national phase entry. |
| **SNTC** | State Budget Science & Technology Task (*Nhiệm vụ KH&CN sử dụng ngân sách nhà nước*, `sntc_info`) metadata for `INDUSTRIAL_DESIGN`. |
| **Fee Quote** | Itemized, versioned fee calculation (`fee_quotes` + `fee_quote_lines`) evaluated under `TT263-2016` rules. |
| **Annual Maintenance Schedule** | Yearly annuity schedule (`maintenance_schedules`) generated for granted `PATENT` (20 yrs) and `UTILITY` (10 yrs) titles. |
| **Renewal** | 5-year term extension request (`RENEWAL`) exclusive to `GRANTED` `INDUSTRIAL_DESIGN` titles (max 2 renewals). |
| **Split / Divisional Application** | Splitting an existing non-terminal application into a new `DRAFT` child application (`origin_application_id`). |
| **Pending Version (Edit-Mode)** | Staged snapshot (`application_pending_versions`) holding proposed scalar, party, attachment, classification, priority, and metric diffs during an `AMENDMENT` request. |

---

## 3. Stakeholders, Actors & RBAC Matrix

### 3.1 Actor & System Definitions
1. **Applicant (`User` — `users` table)**
   - **Account Types**: Individual (`is_org = false`) or Organization (`is_org = true`).
   - **Application Party Roles (`application_parties.role`)**: `APPLICANT`, `INVENTOR`, `REPRESENTATIVE`, `LICENSEE` (plus `ASSIGNEE` in FE enum).
   - **Relationship to Application**: A creator (`created_by`) or any user linked as an active party on `application_parties` can view the application. Only `created_by` may update drafts or initiate checkout payments.
2. **Authority Staff (`AuthorityStaff` — `authority_staff` table)**
   - Belongs to a hierarchical `AuthorityOrg` (`authority_orgs` via `parent_id`).
   - **Staff Roles (`StaffRole.php`)**: `AUTH_ADMIN`, `AUTH_MANAGER`, `FORMALITY_OFFICER`, `EXAMINER`, `CASHIER`, `CLERK`.
   - **Assignment Model**: Upon application submission, `AssignmentService` auto-assigns a random active `FORMALITY_OFFICER` (`current_assignee_id` + `application_assignments` record).
3. **External Integrations**
   - **Stripe**: Hosted Checkout sessions (`VND`, card payments), signed webhooks (`POST /api/webhooks/stripe`), and refunds.
   - **AWS S3 / Cloudflare R2**: Object storage for uploaded documents with 20-minute presigned download/preview URLs.
   - **Coze AI**: JWT OAuth (`RS256`) token exchange (`GET /api/coze-token`) for frontend AI assistant widget (`CozeChat.tsx`, currently unmounted).

### 3.2 Role & Permission Matrix

| Capability / Action | Guest | Applicant (Creator) | Applicant (Party / Licensee) | Authority Staff (Assigned) | Authority Staff (Other Active) | Authority / Enforcement Notes |
|---|---|---|---|---|---|---|
| Register / Login (Applicant) | Allow | — | — | — | — | `POST /api/auth/register`, `/login` |
| Login (Staff) | Allow | — | — | — | — | `POST /api/auth/staff/login`; requires `is_active = true` |
| Create / Edit / Delete `DRAFT` App | Deny | Allow | Deny | Deny | Deny | `ApplicationPolicy::update` strictly requires `User` (`created_by`) |
| Submit Application & Analyze PDFs | Deny | Allow | Deny | Deny | Deny | Creator (`created_by`) |
| View Application & Attachments | Deny | Allow | Allow | Allow | Allow | `ApplicationPolicy::view` allows any active `AuthorityStaff` or party member |
| View Granted / Licensed Titles | Deny | Allow (`granted`) | Allow (`licensed`) | — | — | Scoped to `created_by` / `licensee_user_id` |
| Create / Submit / Delete Post-Filing Request | Deny | Allow | Partial* | — | — | *`Assignment` requires active `APPLICANT` party; `License` requires active `APPLICANT` licensor |
| Pay Application / Request / Maintenance Fee | Deny | Allow | Deny | Deny | Deny | `PaymentController` checks `application.created_by === user.id` |
| View Staff Queues & Dashboard Stats | Deny | Deny | Deny | Allow | Allow | `StaffController` verifies `AuthorityStaff && is_active` |
| Start / Complete Formality & Substantive Exam | Deny | Deny | Deny | Allow | Deny | `ApplicationPolicy::examine` requires `current_assignee_id === staff.id` |
| Assign IPC / Locarno Classification | Deny | Deny | Deny | Allow | Deny | Requires `FORMALITY_EXAM` + `examine` policy |
| Publish Application & Issue Decision | Deny | Deny | Deny | Allow | Deny | Requires `examine` policy (`current_assignee_id === staff.id`) |
| Examine / Approve / Refuse / Resolve Requests | Deny | Deny | Deny | Allow | Allow | `RequestExaminationController` verifies `AuthorityStaff && is_active` |
| Issue Stripe Payment Refund | Deny | Deny | Deny | Allow | Allow | `PaymentController` verifies `$user->isStaff()` (`AuthorityStaff && is_active`) |

> **As-Is RBAC Caveats:**
> - **No Granular `StaffRole` Enforcement**: Apart from `AssignmentService` filtering `role = 'FORMALITY_OFFICER'` during initial auto-assignment, `ApplicationPolicy` and controllers do not enforce `EXAMINER`, `CASHIER`, `CLERK`, `AUTH_MANAGER`, or `AUTH_ADMIN` permissions.
> - **Frontend Route Role Guard**: `ProtectedRoute` in `frontend/src/components/AuthRoutes.tsx` enforces `allowedRole="applicant"` for `/app/*` and `allowedRole="staff"` for `/staff/*`.

---

## 4. Domain Data Model & Entity Rules

### 4.1 Conceptual Entity-Relationship Diagram

```mermaid
erDiagram
    USER ||--o{ APPLICATION : "creates (created_by)"
    USER ||--o{ APPLICATION_PARTY : "linked via user_id"
    AUTHORITY_ORG ||--o{ AUTHORITY_STAFF : "employs"
    AUTHORITY_STAFF ||--o{ APPLICATION_ASSIGNMENT : "assigned to"
    AUTHORITY_STAFF ||--o{ FORMALITY_EXAM_RECORD : "examines"
    AUTHORITY_STAFF ||--o{ SUBSTANTIVE_EXAM_RECORD : "examines"

    APPLICATION ||--|| APPLICATION_METRIC : "has 1:1"
    APPLICATION ||--o| PCT_INFO : "has 0..1"
    APPLICATION ||--o| SNTC_INFO : "has 0..1"
    APPLICATION ||--o| PROTECTION_TITLE : "grants 0..1"
    APPLICATION ||--o{ APPLICATION_PARTY : "has parties"
    APPLICATION ||--o{ APPLICATION_ATTACHMENT : "has attachments"
    APPLICATION ||--o{ PRIORITY_CLAIM : "claims"
    APPLICATION ||--o{ IPC_CLASS : "classified (Patent/Util)"
    APPLICATION ||--o{ LOCARNO_CLASS : "classified (ID)"
    APPLICATION ||--o{ APPLICATION_VERSION : "immutable snapshots"
    APPLICATION ||--o{ APPLICATION_PENDING_VERSION : "staged amendment"
    APPLICATION ||--o{ APPLICATION_ASSIGNMENT : "staff history"
    APPLICATION ||--o{ FORMALITY_EXAM_RECORD : "formality logs"
    APPLICATION ||--o{ SUBSTANTIVE_EXAM_RECORD : "substantive logs"
    APPLICATION ||--o{ DECISION_RECORD : "decisions"
    APPLICATION ||--o{ FEE_QUOTE : "quoted"
    APPLICATION ||--o{ PAYMENT : "paid"
    APPLICATION ||--o{ APPLICATION_REQUEST : "post-filing requests"
    APPLICATION o|--o{ APPLICATION : "splits into (origin_application_id)"

    FILE ||--o{ APPLICATION_ATTACHMENT : "stored binary"
    PROTECTION_TITLE ||--o{ MAINTENANCE_SCHEDULE : "annual fees (Patent/Util)"
    FEE_QUOTE ||--o{ FEE_QUOTE_LINE : "itemized lines"
    FEE_QUOTE ||--o{ PAYMENT : "settled via"
    FEE_CATALOG ||--o{ FEE_RULE : "evaluated by"

    APPLICATION_REQUEST ||--o| FEE_QUOTE : "generates"
    APPLICATION_REQUEST ||--o| REQUEST_AMENDMENT : "1:1 detail"
    APPLICATION_REQUEST ||--o| REQUEST_COMPLAINT : "1:1 detail"
    APPLICATION_REQUEST ||--o| REQUEST_LICENSE : "1:1 detail"
    APPLICATION_REQUEST ||--o| REQUEST_RENEWAL : "1:1 detail"
    APPLICATION_REQUEST ||--o| REQUEST_TERMINATION : "1:1 detail"
    APPLICATION_REQUEST ||--o| REQUEST_WITHDRAWAL : "1:1 detail"
    APPLICATION_REQUEST ||--o{ REQUEST_EXAMINATION_RECORD : "audit trail"
    REQUEST_LICENSE ||--o{ REQUEST_LICENSE_LICENSEE : "1..10 licensees"
```

### 4.2 Core Data Integrity Rules
1. **Immutable Post-Submission Fields (`AmendmentVersionService`)**: Once an application is submitted (`status != DRAFT`), the following fields are strictly read-only: `app_type`, `filing_number` (`app_no`), `filing_date`, `is_pct`, `pct_number`, `pct_filing_date`, and direct `status` tampering.
2. **Temporal Party History (`application_parties`)**: Parties are never hard-deleted after submission; ownership transfers (`ASSIGNMENT`) and approved party amendments soft-close previous party rows by setting `valid_to = now()` and insert new active rows (`valid_to = null`) linked via `source_request_id`.
3. **File Deduplication (`FileService`)**: Uploaded files are hashed (`sha256`). If a matching `File` record already exists in `files`, storage upload is skipped and the existing `File` record is reused.
4. **Attachment Version Flag (`is_current`)**: Active attachments have `is_current = true`. When an edit-mode amendment replaces or removes a document, old attachments are flagged `is_current = false` rather than deleted, preserving historical version fidelity.
5. **Immutable Version Snapshots (`application_versions`)**: Version `1` is captured at submission (`VersioningService::createInitialVersion`). Each approved amendment creates `current_version + 1` with complete JSON snapshot + `field_changes`.

---

## 5. Application Lifecycle & State Machine

### 5.1 Application Status State Diagram

```mermaid
stateDiagram-v2
    [*] --> DRAFT: Create Application

    DRAFT --> SUBMITTED: Submit (Valid Files + FeeQuote)
    DRAFT --> [*]: Delete Draft

    SUBMITTED --> FORMALITY_EXAM: Start Formality Exam
    FORMALITY_EXAM --> FORMALITY_PASSED: Formality PASS (Assign app_no)
    FORMALITY_EXAM --> DECLINED: Formality FAIL

    FORMALITY_PASSED --> PUBLISHED: Publish (Pub Fee PAID)
    PUBLISHED --> SUB_EXAM: Substantive Exam In-Progress
    PUBLISHED --> GRANTED: Substantive ACCEPTABLE
    PUBLISHED --> WAITING_RESPONSE: Substantive OBJECTION
    PUBLISHED --> DECLINED: Substantive REJECTED

    SUB_EXAM --> GRANTED: Substantive ACCEPTABLE
    SUB_EXAM --> WAITING_RESPONSE: Substantive OBJECTION
    SUB_EXAM --> DECLINED: Substantive REJECTED

    SUB_EXAM_REQ --> GRANTED: Decision GRANT
    SUB_EXAM_REQ --> DECLINED: Decision REFUSE
    WAITING_RESPONSE --> GRANTED: Decision GRANT
    WAITING_RESPONSE --> DECLINED: Decision REFUSE

    DECLINED --> COMPLAINING: File Complaint (<=3, <=90d)
    COMPLAINING --> CHECKING_COMPLAINT: Staff Start Complaint Check
    CHECKING_COMPLAINT --> FORMALITY_PASSED: Complaint ACCEPTED (Formality Fail)
    CHECKING_COMPLAINT --> PUBLISHED: Complaint ACCEPTED (Substantive Reject)
    CHECKING_COMPLAINT --> DECLINED: Complaint REJECTED

    GRANTED --> TERMINATED: Approve TERMINATION Request

    SUBMITTED --> UNDER_AMENDMENT: Submit Edit-Mode Amendment
    FORMALITY_EXAM --> UNDER_AMENDMENT: Submit Edit-Mode Amendment
    FORMALITY_PASSED --> UNDER_AMENDMENT: Submit Edit-Mode Amendment
    PUBLISHED --> UNDER_AMENDMENT: Submit Edit-Mode Amendment
    SUB_EXAM --> UNDER_AMENDMENT: Submit Edit-Mode Amendment
    WAITING_RESPONSE --> UNDER_AMENDMENT: Submit Edit-Mode Amendment
    GRANTED --> UNDER_AMENDMENT: Submit Edit-Mode Amendment

    UNDER_AMENDMENT --> FORMALITY_EXAM: Approve Pre-Grant Content Change
    UNDER_AMENDMENT --> GRANTED: Approve Post-Grant Amendment
    UNDER_AMENDMENT --> SUBMITTED: Approve/Refuse Non-Content (Restores previous_status)

    SUBMITTED --> WITHDRAWN: Approve WITHDRAWAL
    FORMALITY_EXAM --> WITHDRAWN: Approve WITHDRAWAL
    FORMALITY_PASSED --> WITHDRAWN: Approve WITHDRAWAL
    PUBLISHED --> WITHDRAWN: Approve WITHDRAWAL
    SUB_EXAM_REQ --> WITHDRAWN: Approve WITHDRAWAL
    SUB_EXAM --> WITHDRAWN: Approve WITHDRAWAL
    WAITING_RESPONSE --> WITHDRAWN: Approve WITHDRAWAL
```

> **Virtual Status `WAITING_FOR_PAYMENT`:** Not stored in `applications.status`. `ApplicationResource` dynamically overrides the serialized `status` to `'WAITING_FOR_PAYMENT'` for **non-`DRAFT`** applications whenever the `feeQuotes` relationship is loaded and contains at least one active unpaid quote (`status` in `['DRAFT', 'PENDING', 'FINAL']`, excluding `SUPERSEDED`) with `total_amount > 0`.

### 5.2 State Transition Matrix

| From Status | Trigger / Action | Actor | Preconditions / Business Guards | To Status | Side Effects |
|---|---|---|---|---|---|
| *(None)* | Create Application | Applicant | Valid `app_type` & `title` | `DRAFT` | Creates `ApplicationMetric`, optional `PctInfo`/`SntcInfo`/`PriorityClaim`/classifications (`is_user_classified = true` if provided) |
| `DRAFT` | Submit Application | Applicant (Creator) | Required docs present (`validateFiles`), optional `PRIORITY_DOC` if `priority_count > 0` | `SUBMITTED` | Generates `FeeQuote` (`TT263-2016`), sets `filing_date` & `submitted_at`, computes `deadlines`, creates Version `1`, assigns active `FORMALITY_OFFICER` |
| `SUBMITTED` | Start Formality Exam | Assigned Staff | `current_assignee_id === staff.id` | `FORMALITY_EXAM` | Opens formality check stage |
| `FORMALITY_EXAM` | Complete Formality (`PASS`) | Assigned Staff | Not `UNDER_AMENDMENT`; FE requires >=1 IPC/Locarno class | `FORMALITY_PASSED` | Generates `app_no` (`{1\|2\|3}-{YYYY}-{00001}`), logs `FormalityExamRecord`, completes `ApplicationAssignment`, recalculates ID deadlines |
| `FORMALITY_EXAM` | Complete Formality (`FAIL`) | Assigned Staff | Not `UNDER_AMENDMENT` | `DECLINED` | Logs `FormalityExamRecord`, completes `ApplicationAssignment` |
| `FORMALITY_PASSED` | Publish Application | Assigned Staff | Paid `FeeQuote` with publication fee line (`%PUB%`/`Publication`/`Công bố`) | `PUBLISHED` | Makes application eligible for substantive examination |
| `PUBLISHED` / `SUB_EXAM` | Substantive Exam (`ACCEPTABLE`) | Assigned Staff | Not `UNDER_AMENDMENT` | `GRANTED` | Logs `SubstantiveExamRecord`, sets `expiry_date` (`+20y`/`+10y`/`+5y`), completes assignment |
| `PUBLISHED` / `SUB_EXAM` | Substantive Exam (`OBJECTION`) | Assigned Staff | Not `UNDER_AMENDMENT` | `WAITING_RESPONSE` | Logs `SubstantiveExamRecord`, completes assignment |
| `PUBLISHED` / `SUB_EXAM` | Substantive Exam (`REJECTED`) | Assigned Staff | Not `UNDER_AMENDMENT` | `DECLINED` | Logs `SubstantiveExamRecord`, completes assignment |
| `SUB_EXAM_REQ` / `WAITING_RESPONSE` | Issue Decision (`GRANT`) | Assigned Staff | Not `UNDER_AMENDMENT` | `GRANTED` | Logs `DecisionRecord`, sets `expiry_date`, creates `ProtectionTitle` (`{PAT\|UTL\|ID}-VN-{YYYY}-{6-char}`), generates `MaintenanceSchedule` (Patent/Utility) |
| `SUB_EXAM_REQ` / `WAITING_RESPONSE` | Issue Decision (`REFUSE`) | Assigned Staff | Not `UNDER_AMENDMENT` | `DECLINED` | Logs `DecisionRecord` |
| `DECLINED` | Create Complaint Request | Applicant | `complaints < 3`, within 90 days of `REFUSE` decision | `COMPLAINING` | Creates `RequestComplaint` (`complaint_number = 1..3`) + 500k VND `FeeQuote` |
| `COMPLAINING` | Start Complaint Check | Staff | Complaint fee paid | `CHECKING_COMPLAINT` | `ComplaintService::startExamination` transitions request to `EXAMINING` and app to `CHECKING_COMPLAINT` |
| `CHECKING_COMPLAINT` | Resolve Complaint (`ACCEPTED`) | Staff | Complaint in `EXAMINING` | `PUBLISHED` or `FORMALITY_PASSED` | Reverts to `PUBLISHED` if latest substantive `REJECTED` > latest formality `FAIL`, else `FORMALITY_PASSED` |
| `CHECKING_COMPLAINT` | Resolve Complaint (`REJECTED`) | Staff | Complaint in `EXAMINING` | `DECLINED` | Upholds refusal decision |
| Any non-`DRAFT` / non-`DECLINED` / non-`WITHDRAWN` | Submit Edit-Mode Amendment | Applicant | No other pending `AMENDMENT` request | `UNDER_AMENDMENT` | Saves `previous_status`, creates `ApplicationPendingVersion`, generates 160k VND `FeeQuote` |
| `UNDER_AMENDMENT` | Approve Amendment | Staff | Amendment fee `PAID`, request `EXAMINING` | `GRANTED` / `FORMALITY_EXAM` / `previous_status` | Applies pending version, increments `current_version`, creates `ApplicationVersion` |
| Pre-grant statuses | Approve Withdrawal | Staff | Withdrawal fee paid, request `EXAMINING` | `WITHDRAWN` | Terminal state |
| `GRANTED` | Approve Termination | Staff | Termination fee paid, request `EXAMINING` | `TERMINATED` | Terminal state |

### 5.3 Numbering & Statutory Deadlines

#### Numbering Conventions
- **Official Application Number (`app_no`)**: Assigned on Formality Exam `PASS` via `{typePrefix}-{YYYY}-{seq:05d}` (`1` = `PATENT`, `2` = `UTILITY`, `3` = `INDUSTRIAL_DESIGN`), incrementing sequentially per `app_type` and year.
- **Protection Title Registration Number (`registration_number`)**: Assigned on `GRANT` decision via `{PAT|UTL|ID}-VN-{YYYY}-{6-char alphanumeric}`.

#### Statutory Deadlines & Protection Terms
| IP Type | Formality Exam Deadline | Publication Deadline | Substantive Exam Deadline | Protection Term (Expiry Date) |
|---|---|---|---|---|
| `PATENT` | `filing_date + 1 month` | `earliest_priority_or_filing + 19 months` | `filing_date + 42 months` (exam request) | `filing_date + 20 years` |
| `UTILITY` | `filing_date + 1 month` | `earliest_priority_or_filing + 19 months` | `filing_date + 36 months` (exam request) | `filing_date + 10 years` |
| `INDUSTRIAL_DESIGN` | `filing_date + 1 month` | Initially `null`; on Formality `PASS`: `acceptance_date + 2 months` | Initially `null`; on Formality `PASS`: `acceptance_date + 9 months` (7 months post-publication) | `filing_date + 5 years` (extendable twice by +5 yrs via Renewal) |

---

## 6. Detailed Business Rules by Functional Module

### 6.1 Authentication & Account Registration
- **`BR-AUTH-01` (Dual-Principal Authentication)**: Applicants (`User`) and Authority Staff (`AuthorityStaff`) authenticate against separate endpoints (`/api/auth/login` vs `/api/auth/staff/login`) and receive Sanctum personal access tokens (`applicant-token` / `staff-token`). Inactive staff accounts (`is_active = false`) are denied login and API access.
- **`BR-AUTH-02` (Registration Rules)**: Applicant registration requires `full_name` (min 2 chars in FE), unique `email`, `password` (min 8 chars + confirmation), and `is_org` flag (Individual vs Organization), with optional `phone`, `citizen_id`, `org_name`, `address`, and 2-char `country`.
- **`BR-AUTH-03` (User Email Lookup)**: Authenticated users may search co-applicants/inventors/licensees via `GET /api/users/search?email=...` (minimum 3 characters, excludes the requesting user, max 5 results).

### 6.2 Application Drafting, 4-Step Filing Wizard & Document Validation
- **`BR-APP-01` (Step 1 — Basic & Technical Metadata)**:
  - `title` is required (max 500 chars FE / 1000 chars BE).
  - `PATENT` / `UTILITY` applications support 5-part **IPC Classification** (`section`-`class`-`subclass`-`group`/`subgroup`) and optional **PCT Info** (`pct_number`, `pct_filing_date`, optional `pct_publication_date`).
  - `INDUSTRIAL_DESIGN` applications support 2-part **Locarno Classification** (`class_no`-`subclass_no` + `field_of_use`) and optional **SNTC / State Budget Task** info (`managing_agency_name`, `task_name`, `task_code`).
- **`BR-APP-02` (Step 1 — Priority Claims)**: Users may attach zero or more priority claims (`kind`: `VN_FIRST`, `PARIS`, `OTHER`; `number`, `filing_date`, 2-char `country_code`, optional `agreement_name`). In the FE (`basicInfoSchema`), checking `has_priority_claim` requires at least 1 valid priority claim; saving syncs `metrics.priority_count` and `metrics.has_priority`.
- **`BR-APP-03` (Step 1 — Self-Classification Flag)**: Whenever an applicant supplies at least one IPC or Locarno class during creation or update, the backend sets `metrics.ipc_groups = count` and `metrics.is_user_classified = true`, waiving the 100,000 VND classification fee. `ApplicationController::updateMetrics()` also derives `ipc_groups` and `is_user_classified` authoritatively from persisted classifications so client payloads cannot spoof self-classification status.
- **`BR-APP-04` (Step 2 — Party Rules)**:
  - Each application requires **1 to 3 Applicants** and **1 to 3 Inventors**.
  - The primary applicant is auto-populated from the logged-in user (preserving `user_id`), cannot be removed in the wizard, and can be copied into the Inventors list via the `"Primary Applicant is also an Inventor/Author"` (`applicant_is_inventor`) toggle; Step 2 syncs DB-returned party `id`s after saving and filters duplicate selections in `UserSearch`.
  - Required per **Applicant** (`partySchema`): `name`, `address`, `nationality`, `email`, `phone`; for **Inventors** (`inventorSchema`), `email` and `phone` are **optional**. Optional fields for both: `country_code`, `id_number`, `id_type` (`CMND`, `CCCD`, `PASSPORT`, `OTHER`).
- **`BR-APP-05` (Step 3 — Mandatory & Conditional Attachments & Metrics Validation)**:
  - `PATENT` / `UTILITY`: Must include at least one `DESCRIPTION`, `CLAIMS`, and `ABSTRACT` (optional `DRAWINGS`).
  - `INDUSTRIAL_DESIGN`: Must include at least one `ID_DESCRIPTION` and `ID_PHOTOS_SET`.
  - **Conditional Priority Document**: If `metrics.priority_count > 0`, at least one `PRIORITY_DOC` attachment is mandatory before advancing or submitting.
  - Step 3 enforces inline validation (no browser `alert()`): required files must be uploaded and required metrics must be valid (`description_pages >= 1`, `claims_total >= 1`, `claims_independent >= 1`, `claims_independent <= claims_total`, `abstract_pages >= 1` for Patent/Utility; `id_variants >= 1`, `id_images_per_variant >= 1` for Industrial Design). Clicking `Next` auto-saves metrics before entering Step 4. Client-side upload limit is **10 MB** per file (`AttachmentsStep.tsx`).
- **`BR-APP-06` (Automated PDF Metric Analysis)**: `POST /api/applications/{id}/analyze` (triggered from Step 3's `"Auto-Analyze PDFs"` button) inspects current `application/pdf` attachments using `Imagick` (page count) and `Ghostscript` (regex `/^\s*\d+\./m` on `CLAIMS` text) to populate `description_pages`, `abstract_pages`, `drawings_images`, `id_images_per_variant`, and `claims_total` (defaulting `claims_independent = 1`), and cleans up temporary files afterward.
- **`BR-APP-07` (Fee Calculation & Submission Transaction)**: Step 4 (`ReviewStep.tsx`) blocks fee calculation until pre-fee validations pass and automatically generates an active draft quote once on entry. `POST /api/applications/{id}/submit` validates required files (persisting failures to `file_validation_results` on error), generates a finalized `PENDING` `TT263-2016` fee quote (superseding any prior unpaid `DRAFT`/`FINAL` application quote if no `PAID` application quote exists), transitions status `DRAFT -> SUBMITTED`, sets `filing_date`/`submitted_at`, records statutory `deadlines`, creates Version `1`, and auto-assigns an active `FORMALITY_OFFICER`.

### 6.3 Examination, Classification, Publication & Granting
- **`BR-EXAM-01` (Amendment Freeze Lock)**: While `status === UNDER_AMENDMENT`, staff cannot complete formality examination, complete substantive examination, or issue a decision.
- **`BR-EXAM-02` (Formality Examination)**: Only the `current_assignee_id` staff member may start (`SUBMITTED -> FORMALITY_EXAM`) and complete (`PASS` / `FAIL`) formality examination. In FE `FormCheckPanel.tsx`, `PASS` is blocked unless the application has at least one IPC/Locarno classification, and `FAIL` requires non-empty `notes`.
- **`BR-EXAM-03` (Staff Classification Assignment)**: Staff may assign IPC (`PATENT`/`UTILITY`) or Locarno (`INDUSTRIAL_DESIGN`) codes **only while `status === FORMALITY_EXAM`**. Assigning classification marks `assigned_by_type = 'STAFF'`, sets `metrics.is_user_classified = false`, and regenerates any unpaid fee quote to include the 100,000 VND classification fee.
- **`BR-EXAM-04` (Publication Payment Gate)**: Transitioning `FORMALITY_PASSED -> PUBLISHED` requires at least one `PAID` `FeeQuote` containing a line whose `fee_code` matches `%PUB%` or `label` matches `%Publication%` / `%Công bố%`.
- **`BR-EXAM-05` (Substantive Examination)**: Staff records `ACCEPTABLE` (`-> GRANTED`), `OBJECTION` (`-> WAITING_RESPONSE`), or `REJECTED` (`-> DECLINED`). In FE `ContentCheckPanel.tsx`, `notes` are mandatory for `OBJECTION` and `REJECTED`.
- **`BR-EXAM-06` (Decision & Protection Title Issuance)**: Recording a `GRANT` decision sets `expiry_date`, issues a `ProtectionTitle` (`status = ACTIVE`), and triggers `MaintenanceService::generateSchedule()` for `PATENT` and `UTILITY`.

### 6.4 Versioning & Edit-Mode Amendment Engine
- **`BR-VER-01` (Single Active Amendment)**: Only one pending `AMENDMENT` request (`DRAFT`, `SUBMITTED`, or `EXAMINING`) may exist per application at any time.
- **`BR-VER-02` (Edit-Mode Diffing)**: `POST /api/applications/{id}/amendments/edit-mode` uploads any new files, compares proposed data against current live data (`title`, `applicant_is_inventor`, `publication_early_requested`, `pub_delay_months`, `parties`, `attachments`, `priority_claims`, `ipc_classes`, `locarno_classes`, `metrics`), stores `ApplicationPendingVersion`, auto-submits the request (`SUBMITTED`), and sets `previous_status = status`, `status = UNDER_AMENDMENT`.
- **`BR-VER-03` (Post-Approval Status Restoration)**:
  - If `previous_status === GRANTED`, status returns to `GRANTED`.
  - If pre-grant and the amendment modified **content** (`attachments`, `title`, `ipc_classes`, `locarno_classes`, `priority_claims`, or legacy `SPECIFICATION`/`CLAIMS`/`DRAWINGS`), the application resets to `FORMALITY_EXAM` for re-examination.
  - Otherwise, it restores `previous_status`.

### 6.5 Protection Titles & Post-Grant Maintenance
- **`BR-MNT-01` (IP Asset Views)**: `GET /api/applications/granted` returns `GRANTED` applications created by the user ("My Titles"); `GET /api/applications/licensed` returns applications where the user is an approved licensee ("Licensed to Me").
- **`BR-MNT-02` (Annual Maintenance Generation)**: On `GRANT`, `PATENT` receives 20 annual `MaintenanceSchedule` rows and `UTILITY` receives 10 rows (`due_date = issue_date + (year - 1) years`, `status = PENDING`). `INDUSTRIAL_DESIGN` does not generate annual schedules.
- **`BR-MNT-03` (Industrial Design Renewal Window)**: In the FE (`ApplicationDetailPage.tsx`), the Renew button for `GRANTED` `INDUSTRIAL_DESIGN` titles is displayed only within the **6-month window prior to `expiry_date`** (`now >= expiry_date - 6 months && now <= expiry_date`).

---

## 7. Fee Calculation Engine & Payment Processing

### 7.1 Quote Engine Mechanics (`QuoteGenerator`)
- **Law Version & Currency**: `TT263-2016`, currency `VND`.
- **Evaluation**: `QuoteGenerator` runs inside `DB::transaction`, excludes request-only fee codes (`*-REQ-*`), iterates `fee_rules` for `TT263-2016`, matches `fee_catalog` by `(fee_code, app_type)`, and safely evaluates `expression` (supporting `max`, `min`, `ceil`, `floor`, arithmetic, and ternary `?:`) using `application_metrics`:
  `description_pages`, `claims_independent`, `claims_total`, `drawings_images`, `ipc_groups`, `id_variants`, `id_images_per_variant`, `priority_count`, `is_user_classified`.
- **Single Active Unpaid Quote (`SUPERSEDED`)**: Whenever `QuoteGenerator::generate()` generates a new application quote (`request_id IS NULL`), any prior unpaid application quotes (`status` in `['DRAFT', 'PENDING', 'FINAL']`) are transitioned to `'SUPERSEDED'` and excluded from active payment lists.
- Lines with `units > 0` are persisted as `FeeQuoteLine` entries on an incrementing-version `FeeQuote` (`DRAFT` during pre-submission drafting, or `PENDING` when finalized upon submission or post-classification recalculation).

### 7.2 Application Fee Schedule (`TT263-2016`)

| App Type | Fee Code | Description (Catalog Label) | Unit Price (VND) | Rule Expression (`fee_rules`) |
|---|---|---|---|---|
| `PATENT` | `PAT-FILING` | Lệ phí nộp đơn | 150,000 | `1` |
| `PATENT` | `PAT-EXAM-FORMALITY-BASE` | Phí thẩm định hình thức (20% mức thu 900k) | 180,000 | `1` |
| `PATENT` | `PAT-EXAM-FORMALITY-SURCHARGE` | Phí thẩm định hình thức (điểm độc lập > 1) | 36,000 | `max(0, claims_independent-1)` |
| `PATENT` | `PAT-EXAM-SUBSTANTIVE-BASE` | Phí thẩm định nội dung (80% mức thu 900k) | 720,000 | `1` |
| `PATENT` | `PAT-EXAM-SUBSTANTIVE-SURCHARGE` | Phí thẩm định nội dung (điểm độc lập > 1) | 144,000 | `max(0, claims_independent-1)` |
| `PATENT` | `PAT-EXAM-PAGE-SURCHARGE` | Phí trang bản mô tả từ trang 7 trở đi | 32,000 | `max(0, description_pages-6)` |
| `PATENT` | `PAT-CLASSIFICATION-IPC` | Phí phân loại quốc tế (IPC) mỗi phân nhóm | 100,000 | `is_user_classified ? 0 : 1` |
| `PATENT` | `PAT-PRIORITY-EXAM` | Phí thẩm định yêu cầu hưởng quyền ưu tiên | 600,000 | `priority_count` |
| `PATENT` | `PAT-GRANT-CERT-BASE` | Lệ phí cấp VBBH (cho điểm độc lập đầu tiên) | 120,000 | `1` |
| `PATENT` | `PAT-GRANT-CERT-ADD-INDEP` | Lệ phí cấp VBBH từ điểm độc lập thứ 2 trở đi | 100,000 | `max(0, claims_independent-1)` |
| `PATENT` | `PAT-PUBLICATION-GRANT-BASE` | Phí công bố QĐ cấp VBBH (hình đầu tiên) | 120,000 | `1` |
| `PATENT` | `PAT-PUBLICATION-GRANT-ADDL-IMAGE` | Phí công bố QĐ cấp VBBH từ hình thứ 2 trở đi | 60,000 | `max(0, drawings_images-1)` |
| `UTILITY` | `UTL-*` (10 rules) | Same unit prices as Patent **except** no Formality or Substantive independent-claim surcharges (`UTL-EXAM-*-SURCHARGE` not seeded) | Same as `PAT-*` | Same expressions as `PAT-*` |
| `INDUSTRIAL_DESIGN` | `ID-FILING` | Lệ phí nộp đơn | 150,000 | `1` |
| `INDUSTRIAL_DESIGN` | `ID-EXAM-BASE` | Phí thẩm định đơn | 700,000 | `max(1, id_variants)` |
| `INDUSTRIAL_DESIGN` | `ID-CLASSIFICATION-LOCARNO` | Phí phân loại quốc tế (Locarno) mỗi phân nhóm | 100,000 | `is_user_classified ? 0 : 1` |
| `INDUSTRIAL_DESIGN` | `ID-GRANT-CERT-BASE` | Lệ phí cấp VBBH (cho 01 phương án) | 120,000 | `1` |
| `INDUSTRIAL_DESIGN` | `ID-GRANT-CERT-ADD-VARIANT` | Lệ phí cấp VBBH từ phương án thứ 2 trở đi | 100,000 | `max(0, id_variants-1)` |
| `INDUSTRIAL_DESIGN` | `ID-PUBLICATION-GRANT-BASE` | Phí công bố QĐ cấp VBBH (hình đầu tiên) | 120,000 | `1` |
| `INDUSTRIAL_DESIGN` | `ID-PUBLICATION-GRANT-ADDL-IMAGE` | Phí công bố QĐ cấp VBBH từ hình thứ 2 trở đi | 60,000 | `max(0, id_variants*id_images_per_variant - 1)` |

> **Note:** `ID-REQ-RENEWAL` was removed from `FeeRulesSeeder` (and `QuoteGenerator` skips `*-REQ-*` rules) so renewal fees are only billed on explicit `RENEWAL` requests.

### 7.3 Post-Filing & Post-Grant Request Fee Schedule (`RequestFeeCatalogSeeder`)
All codes exist per IP prefix (`PAT-`, `UTL-`, `ID-`) under `TT263-2016`:

| Request Type | Fee Code Pattern | Description | Unit Price (VND) | Basis |
|---|---|---|---|---|
| `AMENDMENT` | `{PREFIX}-REQ-AMEND` | Phí thẩm định yêu cầu sửa đổi đơn | 160,000 | `FIXED` |
| `ASSIGNMENT` | `{PREFIX}-REQ-ASSIGN` | Phí ghi nhận chuyển nhượng quyền sở hữu | 160,000 | `FIXED` |
| `LICENSE` | `{PREFIX}-LICENSE-CERT` | Lệ phí cấp Giấy chứng nhận đăng ký hợp đồng | 120,000 | `FIXED` |
| `LICENSE` | `{PREFIX}-LICENSE-EXAM` | Phí thẩm định hồ sơ đăng ký hợp đồng | 230,000 | `FIXED` |
| `LICENSE` | `{PREFIX}-LICENSE-PUB` | Phí công bố QĐ ghi nhận chuyển quyền sử dụng | 120,000 | `FIXED` |
| `LICENSE` | `{PREFIX}-LICENSE-REG` | Phí đăng bạ QĐ ghi nhận chuyển quyền sử dụng | 120,000 | `FIXED` |
| *(License Total)* | — | *Combined License Request Quote* | **590,000** | 4 lines |
| `SPLIT` | `{PREFIX}-REQ-SPLIT` | Phí thẩm định yêu cầu tách đơn | 300,000 | `FIXED` |
| `COMPLAINT` | `{PREFIX}-REQ-COMPLAINT` | Phí thẩm định khiếu nại | 500,000 | `FIXED` |
| `RENEWAL` | `{PREFIX}-REQ-RENEWAL` | Phí gia hạn hiệu lực văn bằng | 100,000 | `PER_CLASS` (× Locarno classes, min 1) |
| `TERMINATION` | `{PREFIX}-REQ-TERMINATE` | Phí yêu cầu chấm dứt hiệu lực văn bằng | 50,000 | `FIXED` |
| `WITHDRAWAL` | `{PREFIX}-REQ-WITHDRAW` | Yêu cầu rút đơn | 0 | `FIXED` (auto-marked `PAID`) |

### 7.4 Annual Maintenance Fee Escalation (`MaintenanceService`, Patent & Utility)
Base fee = **100,000 VND**:

| Validity Year Range | Multiplier | Annual Amount (VND) | Applicable IP Types |
|---|---|---|---|
| Years 1 – 5 | `1.0x` | 100,000 | `PATENT`, `UTILITY` |
| Years 6 – 10 | `1.5x` | 150,000 | `PATENT`, `UTILITY` |
| Years 11 – 15 | `2.0x` | 200,000 | `PATENT` only |
| Years 16 – 20 | `2.5x` | 250,000 | `PATENT` only |

### 7.5 Payment Lifecycle Business Rules
- **`BR-PAY-01` (Checkout Creation)**: `POST /api/payments/checkout` (for `FeeQuote`) and `POST /api/payments/maintenance/{scheduleId}/checkout` (for `MaintenanceSchedule`) require `application.created_by === user.id`, reject `SUPERSEDED`/`CANCELLED` quotes, reject `<= 0` amounts, reject unsubmitted `DRAFT` applications (`422`), create a `PENDING` `Payment` (`method = STRIPE`, `expires_at = now + 30 minutes`), and redirect to Stripe Hosted Checkout (`currency = vnd`, `payment_method_types = ['card']`).
- **`BR-PAY-02` (Idempotent Webhook Processing)**: `POST /api/webhooks/stripe` verifies `Stripe-Signature` and deduplicates by `event_id` in `stripe_webhook_logs`. Handled events:
  - `checkout.session.completed` (when `payment_status === 'paid'`) -> marks `Payment` `COMPLETED`, sets `paid_at`, and executes side effects.
  - `checkout.session.expired` -> marks `Payment` `EXPIRED`.
  - `payment_intent.payment_failed` -> marks `Payment` `FAILED`.
- **`BR-PAY-03` (Fallback Status Synchronization)**: When the applicant returns to `/app/payments/success?session_id=...`, `GET /api/payments/status/{sessionId}` queries Stripe directly if the `Payment` is not yet terminal (`COMPLETED`, `FAILED`, `CANCELLED`, `REFUNDED`, `EXPIRED`) and executes completion/expiration side effects synchronously.
- **`BR-PAY-04` (Post-Payment Entity Side Effects)**:
  1. Sets `FeeQuote.status = 'PAID'`.
  2. If `metadata.maintenance_schedule_id` exists, marks `MaintenanceSchedule.status = 'PAID'` and `paid_at = now()`.
  3. If the `FeeQuote` belongs to a `RENEWAL` `ApplicationRequest`, automatically invokes `RenewalService::approveRenewalAfterPayment()`, setting the request to `APPROVED` and updating `application.expiry_date`.
- **`BR-PAY-05` (Refunds)**: `POST /api/payments/{id}/refund` issues full or partial Stripe refunds for `COMPLETED` or `PARTIALLY_REFUNDED` payments (`PaymentStatus::canRefund()`), updating status to `REFUNDED` or `PARTIALLY_REFUNDED`.

---

## 8. Post-Filing & Post-Grant Requests Specification

### 8.1 Common Request Lifecycle & Rules
- **`BR-REQ-01` (Eligibility Gate)**: `DRAFT` applications cannot receive any request (`BaseRequestService::validateCanCreateRequest()`).
- **`BR-REQ-02` (Concurrency Cap)**: An application may have **at most 1 pending request** (`DRAFT`, `SUBMITTED`, or `EXAMINING`) per `RequestType`.
- **`BR-REQ-03` (Request Status Machine)**: `DRAFT -> SUBMITTED -> EXAMINING -> APPROVED | REFUSED | RECORDED`. Editing (`canEdit`) and manual submission (`canSubmit`) are permitted only in `DRAFT`.
- **`BR-REQ-04` (Staff Queue Payment Gate)**: `RequestExaminationController::index` lists only non-`DRAFT` requests whose linked `FeeQuote` has `status === 'PAID'`.
- **`BR-REQ-05` (Request Examination Audit)**: Staff actions (`start-examination`, `approve`, `refuse`) record `RequestExaminationRecord` rows (`STARTED`, `APPROVED`, `REFUSED`) with examiner ID, notes, and timestamp.

### 8.2 Request Type Specifications

> Note: `RequestType::CONVERSION` exists in `app/Enums/RequestType.php` and FE enums (`CONVERSION`), but no controller, service, database child table, or UI is implemented.

#### 1. Amendment (`AMENDMENT` — 160,000 VND)
- **Eligibility**: Submitted through `GRANTED` (FE disables for `DRAFT`, `DECLINED`, `WITHDRAWN`).
- **Modes**:
  - **Edit-Mode (Primary)**: `/app/applications/:id/amend` -> `POST /applications/{id}/amendments/edit-mode`. Computes pending version diff, auto-submits (`SUBMITTED`), locks app to `UNDER_AMENDMENT`.
  - **Legacy Form-Based**: `POST /applications/{id}/requests/amendments` with `section[]` (`BIBLIOGRAPHY`, `SPECIFICATION`, `CLAIMS`, `DRAWINGS`, `REPRESENTATIVE`), `change_summary` (10–5000 chars), optional `field_name`, `old_value`, `new_value`.
- **Approval Effect**: Commits `ApplicationPendingVersion` -> new `ApplicationVersion`; restores `GRANTED` (post-grant), resets to `FORMALITY_EXAM` (pre-grant content change), or restores `previous_status` (pre-grant non-content change).

#### 2. Assignment / Ownership Transfer (`ASSIGNMENT` — 160,000 VND)
- **Eligibility**: Non-`DRAFT` applications.
- **Validation**: `transfer_type` (`CONTRACT`, `INHERITANCE`, `MERGER`, `COURT_DECISION`); `assignor_user_id` must be an active `APPLICANT` party; `assignee_user_id` must exist and differ from assignor; optional `contract_number`, `contract_date`.
- **Approval Effect**: Soft-closes assignor's `APPLICANT` party (`valid_to = now()`) and creates a new active `APPLICANT` party for assignee (`source_request_id = request.id`).

#### 3. License Registration (`LICENSE` — 590,000 VND)
- **Eligibility**: `GRANTED` applications only.
- **Validation**: `licensor_user_id` must be an active `APPLICANT`; `licensee_user_ids` requires 1–10 unique existing users excluding the licensor; `license_type` (`EXCLUSIVE` or `NON_EXCLUSIVE`); `valid_to > valid_from`; optional `scope_territory`, `scope_products`, `contract_number`. FE auto-submits immediately after creation.
- **Approval Effect**: Inserts each licensee into `application_parties` with `role = 'LICENSEE'`, `valid_from`, `valid_to`, and `source_request_id`.

#### 4. Split / Divisional Application (`SPLIT` — 300,000 VND)
- **Eligibility**: Pre-grant, non-`DECLINED` applications.
- **Two Paths**:
  1. **Request Workflow**: `POST /applications/{id}/requests/splits` (`split_description`, 10–5000 chars). On approval, creates a `DRAFT` child application (`origin_application_id = original.id`) copying active parties and priority claims.
  2. **Direct Split Endpoint/Modal**: `POST /applications/{id}/split` (`SplitApplicationModal.tsx`, `{ title }`) immediately creates the `DRAFT` divisional application without a fee/approval flow.

#### 5. Complaint / Appeal (`COMPLAINT` — 500,000 VND)
- **Eligibility**: `DECLINED` applications only; **maximum 3 complaints** per application; must be filed within **90 days** of the latest `REFUSE` `DecisionRecord`.
- **Creation Side Effect**: Transitions application `DECLINED -> COMPLAINING`, assigns `complaint_number` (1–3), sets `deadline` (+90 days from refusal), requires `grounds` (min 50 chars in FE). FE auto-submits on creation.
- **Resolution (`POST /staff/requests/{requestId}/resolve-complaint`)**:
  - `ACCEPTED`: Marks request `APPROVED`, records `resolved_at` & `resolution`, and reverts application to `PUBLISHED` (if latest `SubstantiveExamRecord` `REJECTED` is newer than latest `FormalityExamRecord` `FAIL`) or `FORMALITY_PASSED` (otherwise).
  - `REJECTED`: Marks request `REFUSED` and returns application to `DECLINED`.

#### 6. Renewal (`RENEWAL` — 100,000 VND × Locarno class count)
- **Eligibility**: `GRANTED` + `INDUSTRIAL_DESIGN` only; **maximum 2 approved renewals** (5 years each = max 15 years total protection). FE restricts creation to within 6 months prior to `expiry_date`.
- **Approval Effect**: **Auto-approved upon Stripe payment completion** (`PaymentService` -> `RenewalService::approveRenewalAfterPayment()`), updating `application.expiry_date` to `new_expiration_date` (`+5 years`).

#### 7. Termination (`TERMINATION` — 50,000 VND)
- **Eligibility**: `GRANTED` applications only; optional `reason`. Auto-submits (`SUBMITTED`) on creation in BE.
- **Approval Effect**: Irreversibly transitions `application.status` to `TERMINATED`.

#### 8. Withdrawal (`WITHDRAWAL` — 0 VND)
- **Eligibility**: Pre-grant statuses (`SUBMITTED`, `FORMALITY_EXAM`, `FORMALITY_PASSED`, `PUBLISHED`, `SUB_EXAM_REQ`, `SUB_EXAM`, `WAITING_RESPONSE`; `DRAFT` is blocked by `BaseRequestService`); optional `effective_date` and `reason`.
- **Approval Effect**: Irreversibly transitions `application.status` to `WITHDRAWN`.

---

## 9. Portal Architecture, User Journeys & Supporting Capabilities

### 9.1 Applicant Portal (`/app/*`)
| Route | Page / Component | Business Purpose |
|---|---|---|
| `/app/dashboard` | `DashboardPage.tsx` | KPI summary (in-progress, granted, total, unpaid fees sum) + 5 recent applications |
| `/app/applications` | `ApplicationsPage.tsx` | Searchable, filterable, paginated application list; Edit/Delete for `DRAFT` |
| `/app/applications/new`, `.../edit` | `NewApplicationPage.tsx` | 4-step `ApplicationFormWizard` (Basic Info, Parties, Attachments/Metrics, Review/Quote/Submit) |
| `/app/applications/:id` | `ApplicationDetailPage.tsx` | Metadata, classifications, timeline, version history, requests section, Stripe fee payment, document preview/download, action buttons (Amend, Split, Renew, Terminate) |
| `/app/applications/:id/amend` | `AmendApplicationPage.tsx` | Edit-mode amendment workspace with change tracking & confirmation |
| `/app/applications/:id/requests/*/new` | `Create*Page.tsx` | Dedicated request creation pages (`assignments`, `licenses`, `splits`, `complaints`, `renewals`, `terminations`, `withdrawals`) |
| `/app/applications/:id/requests/:type/:requestId` | `RequestDetailPage.tsx` | Request details, diff view (amendment), submit/delete actions |
| `/app/assets` | `AssetsPage.tsx` | "My Titles" (`GRANTED` owned) & "Licensed to Me" (`LICENSE` approved), expiry warnings (`<=180` days), quick License action |
| `/app/fees` | `FeesPage.tsx` | Consumes `GET /api/fee-quotes`; 3 tabs: Unpaid Fees (`Pay` button, hidden on `DRAFT` apps/`0 VND`), Paid Fees, and Stripe Payment History, with request labels/links & expandable fee lines |
| `/app/payments/success`, `.../cancel` | `PaymentSuccessPage.tsx`, `PaymentCancelPage.tsx` | Stripe Checkout return handlers + synchronous payment status check |

### 9.2 Staff Portal (`/staff/*`)
| Route | Page / Component | Business Purpose |
|---|---|---|
| `/staff/dashboard` | `StaffDashboardPage.tsx` | KPI cards + Recharts breakdown by status, IP type, and top IPC/Locarno classes |
| `/staff/published` | `StaffPublishedApplicationsPage.tsx` | Queue of published / post-publication applications |
| `/staff/applications`, `.../assigned` | `StaffApplicationsPage.tsx` | Full application queue or `assigned_to_me` queue with filters |
| `/staff/applications/:id` | `StaffApplicationDetailPage.tsx` | Split-pane document viewer + stage-gated `ExaminationPanel` (Start/Complete Formality, Classification Modal, Publish, Substantive Exam, Decision) + Timeline |
| `/staff/requests` | `StaffRequestsPage.tsx` | Paid request queue filtered by type & status, inline Start Examination |
| `/staff/requests/:requestId` | `StaffRequestDetailPage.tsx` | Request review, `PendingVersionComparison` side-by-side diffs, Approve / Refuse / Resolve Complaint modals |
| `/staff/reports` | `StaffReportsPage.tsx` | Placeholder ("Coming Soon") |

### 9.3 Supporting Capabilities
- **Unified Timeline (`ApplicationTimelineController.php`)**: Aggregates `APPLICATION_CREATED`, `APPLICATION_SUBMITTED`, `FORMALITY_EXAM`, `SUBSTANTIVE_EXAM`, `GRANT`/`REFUSAL` decisions, and all `REQUEST_*` events sorted newest-first.
- **Bilingual Support**: Full `en` and `vi` translation dictionaries under `frontend/public/locales/{en,vi}/translation.json` switched via `LanguageSwitcher.tsx`.
- **Coze AI Chat**: Backend exposes `GET /api/coze-token` (`CozeAuthController.php`); frontend implements `CozeChat.tsx` (currently not mounted in any layout).

---

## 10. As-Is Audit — Gap, Bug & Discrepancy Register

The following discrepancies between intended business logic and current implementation were audited across Backend and Frontend (`GAP-01` through `GAP-15` and `GAP-17` through `GAP-21` resolved; `GAP-16` remains open for product roadmap prioritization):

| ID | Layer | Severity | Status | Summary of Defect / Gap & Resolution | Code Reference |
|---|---|---|---|---|---|
| `GAP-01` | BE | **Critical** | **Resolved** | Added `RequestAssignment` and `SplitInfo` models, wired `ApplicationRequest::assignment()` and `ApplicationRequestRepository::findWithDetails()`, and set `origin_application_id` + default `ApplicationMetric` on split child apps. | `Models/RequestAssignment.php`, `Models/SplitInfo.php`, `Models/ApplicationRequest.php`, `Services/Request/SplitService.php` |
| `GAP-02` | BE | **Critical** | **Resolved** | Added `isStaff(): bool` on `User` (`false`) and `AuthorityStaff` (`(bool) $this->is_active`) and cleaned up `PaymentController`. | `Models/User.php`, `Models/AuthorityStaff.php`, `Payment/PaymentController.php` |
| `GAP-03` | BE | **High** | **Resolved** | Added `applyRefusalChanges()` hook to `BaseRequestService::refuseRequest()` inside `DB::transaction`, so refusing an edit-mode amendment invokes `AmendmentService::applyRefusalChanges()` to discard the pending version and restore `previous_status`. | `Services/Request/BaseRequestService.php`, `AmendmentService.php` |
| `GAP-04` | BE | **High** | **Resolved** | Seeded `{PAT,UTL,ID}-REQ-WITHDRAW` (`unit_price = 0`), auto-marked zero-fee quotes `PAID` in `BaseRequestService::generateFeeQuote()`, aligned `WithdrawalService::WITHDRAWABLE_STATUSES`, and wired `WithdrawalService` in `RequestExaminationController::getServiceForType()`. | `RequestFeeCatalogSeeder.php`, `BaseRequestService.php`, `WithdrawalService.php`, `RequestExaminationController.php` |
| `GAP-05` | FE | **High** | **Resolved** | Added `PaymentButton` for unpaid non-zero request `fee_quote` records on `RequestDetail.tsx` (`DRAFT`/`PENDING`/`FINAL`). | `RequestDetail.tsx`, `FeesPage.tsx` |
| `GAP-06` | FE | **High** | **Resolved** | Standardized unpaid `FeeQuote` filtering across `DashboardPage.tsx`, `FeesPage.tsx`, and `ApplicationDetailPage.tsx` to include `DRAFT`, `PENDING`, and `FINAL`. | `DashboardPage.tsx`, `FeesPage.tsx`, `ApplicationDetailPage.tsx` |
| `GAP-07` | BE/FE | **High** | **Resolved** | Replaced legacy status strings (`FORMALITY_CHECKING`, `SUBSTANTIVE_CHECKING`, `CHANGE_REQUEST`, `CHANGE_CHECKING`, `REFUSED`) with `ApplicationStatus` enum values (`FORMALITY_EXAM`, `SUB_EXAM`, `SUB_EXAM_REQ`, `WAITING_RESPONSE`, `UNDER_AMENDMENT`, `DECLINED`, `TERMINATED`). | `StaffController.php`, `RequestsSection.tsx`, `CreateWithdrawalPage.tsx`, `StaffPublishedApplicationsPage.tsx` |
| `GAP-08` | BE | **High** | **Resolved** | Fixed route parameter order in `RenewalController`, `TerminationController`, and `WithdrawalController` (`int $applicationId, int $requestId`), scoped queries to `application_id`, and returned `ApplicationRequestResource`. | `RenewalController.php`, `TerminationController.php`, `WithdrawalController.php` |
| `GAP-09` | BE | **High** | **Resolved** | Added active `AuthorityStaff` checks to all `RequestExaminationController` endpoints (`403` for non-staff/inactive) and `$this->authorize('view', $application)` to `ApplicationTimelineController::index()`. | `Staff/RequestExaminationController.php`, `ApplicationTimelineController.php` |
| `GAP-10` | BE | **Medium** | **Resolved** | Standardized `->full_name` across `AssignmentService`, `LicenseService`, `ApplicationRequestResource`, and `PendingVersionResource`, fixed broken nested `whenLoaded('a.b')` checks in `ApplicationRequestResource`, added `application_id`/`request_id` on `ApplicationResource::fee_quotes`, and fixed `PriorityClaim::number` in `ApplicationService::splitApplication()`. | `AssignmentService.php`, `LicenseService.php`, `ApplicationRequestResource.php`, `PendingVersionResource.php`, `ApplicationResource.php`, `ApplicationService.php` |
| `GAP-11` | FE | **Medium** | **Resolved** | Added `allowedRole` enforcement (`applicant` / `staff`) to `ProtectedRoute` in `AuthRoutes.tsx` and `router.tsx`, and made `axiosClient.ts` `401` redirects portal-aware (`/staff-login` vs `/login`). | `AuthRoutes.tsx`, `router.tsx`, `axiosClient.ts` |
| `GAP-12` | FE | **Medium** | **Resolved** | Fixed broken redirects (`/app/patents` -> `/app/dashboard` or `/register`, `SplitApplicationModal` -> `/app/applications/:id`, `RequestsSection` amendment -> `/app/applications/:id/amend`, removed broken `/edit` link in `RequestList`). | `ClientLoginPage.tsx`, `RegisterPage.tsx`, `LandingPage.tsx`, `SplitApplicationModal.tsx`, `RequestsSection.tsx`, `RequestList.tsx` |
| `GAP-13` | FE | **Medium** | **Resolved** | Extracted shared `buildBasicInfoPayload()` in `ApplicationFormWizard.tsx` for both `handleNext` and `handleSaveDraft`, passed `appType` to `PartiesStep`, and fixed `hasPriorityClaim` in Step 3. | `ApplicationFormWizard.tsx` |
| `GAP-14` | BE | **Medium** | **Resolved** | Delegated `COMPLAINT` examination start in `RequestExaminationController::startExamination()` to `ComplaintService::startExamination()` so application status transitions to `CHECKING_COMPLAINT`, and logged `RequestExaminationRecord` in `resolveComplaint()`. | `Staff/RequestExaminationController.php`, `ComplaintService.php` |
| `GAP-15` | FE | **Medium** | **Resolved** | Fixed `expiry_date` in `CreateRenewalPage`, Locarno fields (`class_no`/`subclass_no`/`field_of_use`) in `ClassificationAssignmentModal`, added `SPLIT`/`WITHDRAWAL`/`RENEWAL`/`TERMINATION`/`COMPLAINT` support across `RequestDetailPage`, `RequestDetail`, `RequestList`, `RequestsSection`, and `StaffRequestDetailPage`, and upgraded `AssignmentForm` with auto-filled assignor + `LicenseeSearch`. | `CreateRenewalPage.tsx`, `ClassificationAssignmentModal.tsx`, `RequestDetailPage.tsx`, `RequestDetail.tsx`, `StaffRequestDetailPage.tsx`, `AssignmentForm.tsx` |
| `GAP-16` | FE/BE | **Low** | **Open (Roadmap)** | Dormant / incomplete features: `UTILITY` hidden in wizard dropdown; `CONVERSION` request enum unimplemented; `CozeChat.tsx`, `CreateAmendmentPage.tsx`, `StaffReportsPage.tsx`, `MaintenanceCheckout` UI, `Refund` UI, and `compareVersions` UI are built partially or unmounted; `MaintenanceService::updateOverdueFees()` is not scheduled in `routes/console.php`. | `BasicInfoStep.tsx`, `CozeChat.tsx`, `StaffReportsPage.tsx`, `paymentService.ts`, `routes/console.php` |
| `GAP-17` | BE/FE | **Critical** | **Resolved** | Fixed duplicate fee quotes and invalid billing: `QuoteGenerator` supersedes prior unpaid application quotes (`SUPERSEDED`) inside `DB::transaction`, excludes `*-REQ-*` (and removed `ID-REQ-RENEWAL` from `FeeRulesSeeder`), finalizes quote to `PENDING` on submit, stops `ApplicationResource` from turning `DRAFT` apps into `WAITING_FOR_PAYMENT`, and guards `PaymentController::createCheckout()`. | `QuoteGenerator.php`, `FeeRulesSeeder.php`, `ApplicationService.php`, `ApplicationResource.php`, `PaymentController.php` |
| `GAP-18` | FE | **High** | **Resolved** | Added strict per-step wizard validation: required `priority_claims` when `has_priority_claim` is checked, inline Step 3 validation blocking `Next` (replacing `alert()`), auto-save metrics on Step 3 `Next`, and Step 4 pre-fee validation gating before `Calculate Fees`. | `applicationSchemas.ts`, `BasicInfoStep.tsx`, `AttachmentsStep.tsx`, `ApplicationFormWizard.tsx`, `ReviewStep.tsx` |
| `GAP-19` | BE/FE | **High** | **Resolved** | Fixed metrics corruption and PDF analysis wiring: `ApplicationController::updateMetrics()` validates nullable fields (`abstract_pages`, `claims_independent <= claims_total`) and derives `ipc_groups`/`is_user_classified` from persisted classes; `FileMetricService` populates `abstract_pages` and cleans up temp PDFs; Step 3 wires `POST /applications/{id}/analyze` (`Auto-Analyze PDFs`) and displays Step 1 classification read-only. | `ApplicationController.php`, `FileMetricService.php`, `applicationService.ts`, `AttachmentsStep.tsx` |
| `GAP-20` | BE/FE | **Medium** | **Resolved** | Improved Parties UX & ID handling: preserved `user_id` on primary applicant and updates (`ApplicationPartyController`), reset `partiesMethods` with DB IDs after Step 2 saves, added `applicant_is_inventor` toggle, filtered duplicate selections in `UserSearch`, improved `PartyCard` summaries/error auto-expand, and made `email`/`phone` optional for Inventors. | `ApplicationPartyController.php`, `applicationSchemas.ts`, `PartiesStep.tsx`, `ApplicationFormWizard.tsx` |
| `GAP-21` | BE/FE | **High** | **Resolved** | Overhauled Fee listing and display: added `GET /api/fee-quotes` (`FeeQuoteController::myFeeQuotes`) excluding `SUPERSEDED` quotes and `DRAFT` quotes on `DRAFT` apps, updated `FeesPage.tsx`, `DashboardPage.tsx`, and `ApplicationDetailPage.tsx` with request labels/links, itemized `lines`, and `0 VND`/`DRAFT`-app payment guards. | `FeeQuoteController.php`, `routes/api.php`, `FeesPage.tsx`, `DashboardPage.tsx`, `ApplicationDetailPage.tsx` |
