# IPMS Full-System Technical & Business Logic Audit Report

**Date:** 2026-12-05  
**Branch:** `fix/business-logic-audit-gaps`  
**Scope Audited:**
- **Backend (`backend/`):** 46 database migrations, 38 Eloquent models, 12 PHP enums, 7 seeders, 6 factories, routes, policies, controllers, services, repositories, and API resources.
- **Frontend (`frontend/`):** Routing, auth, Redux Toolkit store, Axios client, shared UI/PDF components, 4-step Application Wizard, Applicant pages, Edit-Mode Amendment Editor, all 8 Request modules, Payments/Fees flow, Staff Portal, and `en`/`vi` translation locales.

---

## Executive Summary

Following the resolution of initial business-logic gaps (`GAP-01` through `GAP-15`, plus `GAP-17` through `GAP-21`), a line-by-line audit of the full codebase uncovered remaining defects across database migrations/seeders, workflow state machines, authorization boundaries, API contracts, edit-mode amendments, payment processing, and i18n parity.

| Layer | Critical | High | Medium | Low | Total Grouped Findings |
|---|---|---|---|---|---|
| **Backend (`backend/`)** | 13 | 17 | 15 | 8 | 53 |
| **Frontend (`frontend/`)** | 13 | 21 | 12 | 9 | 55 |

*(Counts reflect distinct audit findings across sub-modules; several API contract mismatches appear in both layers from their respective sides. Frontend build diagnostics were executed directly on Node `v24.21.0`: `tsc -b` reported 44 errors across 9 files, `vite build` failed on missing `react-is`, and `eslint . --quiet` reported 82 errors across 12 files.)*

---

## Part 1 — Backend (BE) Audit Findings

### 1.1 Schema & Migrations

#### `BE-SCH-01` [Critical] CHECK Constraint Updated *After* Data Migration (`up()` & `down()`)
- **File:** `backend/database/migrations/2026_01_04_100000_update_application_statuses_for_srs_compliance.php` (`L19-L77`, `L86-L114`)
- **Evidence:** `up()` executes `UPDATE applications SET status = 'DECLINED' / 'COMPLAINING' / 'CHECKING_COMPLAINT'` (`L20-L32`) *before* dropping `chk_applications_status` (`L38`). `down()` has the exact same reversed order (`L87-L114`). Lines `L63-L77` also replace `chk_application_requests_type` removing `'APPEAL'` without migrating or removing existing `'APPEAL'` rows first.
- **Impact:** Any non-empty PostgreSQL database with `REFUSED`, `APPEAL_PENDING`, or `APPEAL_EXAMINING` rows fails the migration with SQLSTATE `23514` (CHECK violation).

#### `BE-SCH-02` [Critical] Unconditional PostgreSQL-Only Raw SQL in Migrations
- **Files:**
  - `backend/database/migrations/2026_01_04_202719_convert_amendment_section_to_json_array.php` (`L16`, `L24-L27`, `L40-L44`, `L58-L61`, `L72-L75`)
  - `backend/database/migrations/2026_01_04_211440_update_application_status_constraint.php` (`L15-L20`, `L28-L33`)
- **Evidence:** Both run `ALTER TABLE ... DROP CONSTRAINT IF EXISTS`, `json_build_array(section::text)`, and `::json` casts without checking `DB::getDriverName() !== 'sqlite'`. In `down()` (`2026_01_04_202719:60`), `section->0` returns JSON-quoted text (e.g., `"BIBLIOGRAPHY"`) instead of `->>0`, and `chk_request_amendments_section` is never recreated despite the comment on `L71`.
- **Impact:** Crashes on SQLite/MySQL test or dev databases and corrupts rolled-back amendment section strings.

#### `BE-SCH-03` [Critical] `files` Storage/Bucket Schema vs `FileService` Crash on Local Disk
- **Files:**
  - `backend/database/migrations/2025_11_16_154356_create_forms_and_files.php` (`L17-L18`, `L52`)
  - `backend/config/filesystems.php` (`L16`, `L31-L63`)
  - `backend/app/Services/File/FileService.php` (`L32-L46`)
  - `backend/app/Models/File.php` (`L32-L50`)
  - `backend/app/Services/File/FileMetricService.php` (`L68`, `L149-L157`)
- **Evidence:** `files.bucket` is `NOT NULL`, `chk_files_storage` only allows `('S3','R2')`, and `config/filesystems.php` defaults to `'local'` with only `local`, `public`, and `s3` disks defined (no `r2` disk). `FileService` uploads to `$disk` (default `'local'`), writes `'storage' => $disk === 's3' ? 'S3' : 'R2'` and `'bucket' => config('filesystems.disks.s3.bucket')`. Meanwhile `FileMetricService` checks `$file->storage === 'local'` (impossible under CHECK).
- **Impact:** Uploading when `FILESYSTEM_DISK=local` violates `NOT NULL` on `bucket` (if `AWS_BUCKET` is unset) or persists `'R2'`, causing every subsequent `Storage::disk(strtolower($file->storage))` call in `File`, preview, download, delete, and PDF analysis to crash with `Disk [r2] does not have a configured driver`.

#### `BE-SCH-04` [High] `fee_catalog.code` Retains Standalone `->unique()` Alongside Composite Uniques
- **File:** `backend/database/migrations/2025_11_16_154434_create_metrics_and_fees.php` (`L28`, `L38-L39`, `L82`)
- **Evidence:** `$table->string('code', 50)->unique();` was left alongside composite uniques `(code, app_type, law_version)` and `(code, law_version)`, with `fee_quote_lines.fee_code` FK referencing `code`.
- **Impact:** Prevents seeding future `law_version` rows with the same fee codes and breaks `upsert()` across different `law_version`s or `app_type`s.

#### `BE-SCH-05` [High] `'WITHDRAWAL'` CHECK Update Tied to `config('database.default') === 'pgsql'` + Incompatible Rollback
- **Files:**
  - `backend/database/migrations/2026_01_11_100000_create_request_withdrawals_table.php`
  - `backend/database/migrations/2026_01_21_182105_drop_request_appeals_table.php` (`L22-L51`)
- **Evidence:** `'WITHDRAWAL'` is added to `chk_application_requests_type` only when `config('database.default') === 'pgsql'` rather than checking `DB::getDriverName() !== 'sqlite'`. Additionally, `down()` recreates `request_appeals` with an incompatible schema (`id()` PK instead of `request_id` PK, adds `notice_date` & `timestamps()`, omits `appeal_number`, drops FKs to `decision_records`/`application_events`).
- **Impact:** Non-default PostgreSQL connections or MySQL miss `'WITHDRAWAL'` in the CHECK constraint, failing withdrawal inserts; rolling back corrupts `request_appeals`.

#### `BE-SCH-06` [High] Broken Migration `down()` Rollbacks
- **Files:**
  - `backend/database/migrations/2025_11_16_154356_create_forms_and_files.php` (`L48`, `L80-L82`) — drops `files` before `form_answers`, violating `form_answers.signature_file_id` FK.
  - `backend/database/migrations/2025_11_11_224050_create_users_and_authorities.php` (`L15`, `L75`) — drops & replaces `users`, and `down()` drops `users` without restoring Laravel's original `users` table.
  - `backend/database/migrations/2025_12_16_200154_make_user_id_nullable_in_application_parties_table.php` (`L25`) — forces `user_id` NOT NULL without handling existing `NULL` rows.
  - `backend/database/migrations/2026_01_15_000000_create_request_license_licensees_table.php` (`L52-L66`) — re-adds `licensee_user_id` nullable and uses PostgreSQL-only `UPDATE table alias` syntax.

#### `BE-SCH-07` [Medium/Low] Missing Constraints, Cascade Rules, Indexes & Orphaned Tables
- **Files:** `2025_11_11_224220_create_applications_core.php` (`L48`, `L50`), `2025_11_11_224256_create_origins_priority.php` (`L31`), `2025_11_16_154356` (`L24`), `2025_11_16_154434` (`L72`, `L88-L89`, `L99`), `2025_11_24_*`, `2025_12_22_100001` (`L20`, `L32`).
- **Evidence:**
  - Missing `unique` constraints on `protection_titles.application_id` (modeled as `HasOne`) and `maintenance_schedules(protection_title_id, year)`.
  - `payments.fee_quote_id` and `split_info.parent_internal_id` default to RESTRICT on delete, blocking cleanup/deletions.
  - Missing DB CHECK constraints on `fee_quotes.status`, `payments.status`/`method`, `formality_exam_records.result`, `substantive_exam_records.result`, `decision_records.type`, `protection_titles.status`, `maintenance_schedules.status`, `request_complaints.resolution`, and `applications.previous_status`.
  - Missing indexes on FK columns: `fee_quotes.request_id`, `application_attachments.request_id`, `application_parties(application_id, user_id)`, `payments(application_id, fee_quote_id)`, `fee_quote_lines.fee_quote_id`, `formality_exam_records.application_id`, `substantive_exam_records.application_id`, `decision_records.application_id`, `protection_titles.application_id`, `maintenance_schedules.protection_title_id`.
  - 7 orphaned/unused tables with no models or active references: `conversion_info`, `form_answers`, `application_events`, `user_reminders`, `renewals`, `validations`, `audit_logs`.

---

### 1.2 Data, Models, Enums & Seeders

#### `BE-DAT-01` [Critical] `StaffSeeder` Passes Boolean `true` as `org_id`
- **File:** `backend/database/seeders/StaffSeeder.php` (`L29-L33`)
- **Evidence:** `$id = DB::table('authority_orgs')->insert($org);` returns `bool` (`true`), not the inserted ID (`insertGetId()` required). Binding boolean `true` into `BIGINT authority_staff.org_id` fails on PostgreSQL.

#### `BE-DAT-02` [Critical] Priority Claims Column Mismatch (`number` vs `app_no`) Corrupts Versions & Amendments
- **Files:**
  - `backend/database/migrations/2025_11_11_224256_create_origins_priority.php` (`L58`)
  - `backend/app/Models/PriorityClaim.php` (`L15`)
  - `backend/app/Services/Application/VersioningService.php` (`L120-L125`)
  - `backend/app/Services/Application/AmendmentVersionService.php` (`L422-L460`, `L552-L565`)
- **Evidence:** DB column and `PriorityClaim::$fillable` use `number` (`['application_id', 'kind', 'number', 'filing_date', 'country_code', 'agreement_name']`). `VersioningService` reads `$claim->app_no` (always `null`), and `AmendmentVersionService` compares `$claim['app_no']` (`Undefined array key` crash or key collision) and creates replacement records with `'app_no'` (silently dropped by `$fillable`), wiping `priority_claims.number` to `NULL` and omitting `kind` and `agreement_name` upon approval.

#### `BE-DAT-03` [Critical] `AmendmentService` Inserts `authority_staff.id` Into `application_versions.created_by` (FK to `users.id`)
- **Files:**
  - `backend/app/Services/Request/AmendmentService.php` (`L279-L283`)
  - `backend/app/Services/Application/VersioningService.php` (`L51`)
  - `backend/database/migrations/2026_01_01_100000_create_application_versions_table.php` (`L38-L40`)
- **Evidence:** Passes `$request->processed_by` (`authority_staff.id`) into `application_versions.created_by`, which references `users(id)` — causing FK violation or attributing the version to a random user with matching numeric ID.

#### `BE-DAT-04` [High] Non-Idempotent Seeders
- **Files:** `backend/database/seeders/StaffSeeder.php` (`L29-L33`), `ApplicantSeeder.php` (`L40`), `TestDataSeeder.php` (`L17`, `L38`)
- **Evidence:** Use plain `insert()` / `create()` without `upsert()` / `firstOrCreate()`, failing on unique constraints (`email`, `app_no`) and duplicating `authority_orgs` if re-run.

#### `BE-DAT-05` [High] Non-Existent `ApplicationAttachment` Columns Accessed in Snapshots
- **Files:** `backend/app/Services/Application/VersioningService.php` (`L116`), `backend/app/Services/Request/AmendmentService.php` (`L145-L146`)
- **Evidence:** Access `$att->page_count` and `$a->original_filename` on `ApplicationAttachment`; those columns live on `$att->file` (`filename`, `page_count`), so snapshots always store `null`.

#### `BE-DAT-06` [Medium] Fee Seeder Conflicts & Gaps
- **Files:** `backend/database/seeders/FeeCatalogSeeder.php` (`L35-L57`), `FeeRulesSeeder.php` (`L32-L42`), `RequestFeeCatalogSeeder.php` (`L32-L64`), `backend/app/Enums/RequestType.php` (`L27-L29`)
- **Evidence:**
  - Duplicate conflicting `ID-REQ-RENEWAL` in both `FeeCatalogSeeder` (`PER_UNIT`, label `Lệ phí gia hạn hiệu lực`) and `RequestFeeCatalogSeeder` (`PER_CLASS`, label `Phí gia hạn hiệu lực văn bằng`); running `FeeCatalogSeeder` overwrites `RequestFeeCatalogSeeder`.
  - `UTL-EXAM-FORMALITY-SURCHARGE` and `UTL-EXAM-SUBSTANTIVE-SURCHARGE` are omitted from `FeeCatalogSeeder`/`FeeRulesSeeder` despite utility model surcharge policy matching patent rules.
  - `RequestType::CONVERSION->getFeeCodeSuffix()` returns `'REQ-CONVERT'`, which has no seeded rows.

#### `BE-DAT-07` [Medium] PHP Enum vs DB CHECK Mismatches
- **Files:**
  - `backend/app/Enums/DocType.php` (`L7-L31`) vs `2025_12_22_100001_add_request_module_columns.php` (`L27`) & `ApplicationAttachmentController.php` (`L43`) — `DocType` misses 7 DB values (`FORM`, `POA`, `PAYMENT_RECEIPT`, `ASSIGNMENT_CONTRACT`, `LICENSE_CONTRACT`, `AMENDMENT_DOC`, `APPEAL_EVIDENCE`), and upload validation allows a mismatched 12-value subset.
  - `backend/app/Enums/LicenseType.php` (`L7-L10`) vs `2025_12_22_100000_create_application_requests_module.php` (`L97`) — DB allows `'COMPULSORY'`, missing from `LicenseType` enum (`RequestLicense` cast throws `ValueError` on hydration).
  - `backend/app/Enums/AmendmentSection.php` (`L7-L13`) vs `AmendmentService::deriveSectionsFromChangedFields()` (`L412-L423`) — enum has `BIBLIOGRAPHY/SPECIFICATION/...`, while edit-mode writes `BASIC_INFO/PARTIES/DOCUMENTS/PRIORITY/CLASSIFICATION/METRICS`.

#### `BE-DAT-08` [Low] Model, Factory, & Dead Repository Issues
- `backend/app/Repositories/Application/ApplicationRepository.php` (`L30-L45`): `createDraft()` and `findByIdForUser()` reference non-existent `user_id` instead of `created_by`.
- `backend/app/Services/Fee/FeeService.php` (`L5`) implements `FeeServiceInterface` without defining `calculateForApplication()` (fatal error if instantiated).
- `backend/app/Models/ProtectionTitle.php`: missing `maintenanceSchedules(): HasMany`.
- `backend/app/Models/Application.php` (`L171-L175`): `latestVersion()` uses `orderByDesc()` instead of `ofMany('version_number', 'max')`; missing `splitInfo(): HasOne`.
- `backend/database/factories/UserFactory.php` (`L37-L42`): `unverified()` sets dropped column `email_verified_at`. `FeeQuoteFactory.php` (`L22`) defaults `law_version` to `'2022'` instead of `'TT263-2016'`.
- Minor `$casts` inconsistencies in `Application` (`filing_date`/`expiry_date` cast as `datetime` instead of `date`), `FeeCatalog`, `FeeQuote`, `MaintenanceSchedule` (`decimal(15,2)` vs `(18,2)`), `AuthorityStaff` (`role` not cast to `StaffRole`), and `users.phone` (`50`) vs `application_parties.phone` (`20`).

---

### 1.3 Core Processes, State Machine & Lifecycle

#### `BE-PRO-01` [Critical] Post-Submission Tampering: Missing `DRAFT` Status Checks on All Mutation Endpoints
- **Files:**
  - `backend/app/Http/Controllers/Application/ApplicationController.php` (`L198-L248`, `L264-L322`, `L420-L458`)
  - `backend/app/Services/Application/ApplicationService.php` (`L114-L187`)
  - `backend/app/Http/Controllers/Application/ApplicationPartyController.php` (`L23-L100`)
  - `backend/app/Http/Controllers/Application/ApplicationAttachmentController.php` (`L36-L103`)
  - `backend/app/Http/Controllers/Application/ApplicationClassificationController.php` (`L61-L151`)
  - `backend/app/Http/Controllers/Application/PriorityClaimController.php` (`L31-L96`)
  - `backend/app/Http/Controllers/Application/SntcInfoController.php` (`L31-L65`)
- **Impact:** Only `destroy()` and `submit()` require `status === DRAFT`. Applicants can modify `app_type`, `title`, metrics, parties, priority claims, SNTC info, classifications (including staff-assigned classes), and upload/overwrite/delete files on `SUBMITTED`, `PUBLISHED`, or `GRANTED` applications, bypassing the Amendment workflow.

#### `BE-PRO-02` [Critical] Missing State-Machine Guards in Examination & Decision Services
- **Files:**
  - `backend/app/Services/Examination/FormalityExamService.php` (`L36-L78`)
  - `backend/app/Services/Examination/SubstantiveExamService.php` (`L30-L80`)
  - `backend/app/Services/Decision/DecisionService.php` (`L36-L93`)
  - `backend/app/Http/Controllers/Application/ApplicationController.php` (`L503-L520`)
- **Impact:** Services only block `UNDER_AMENDMENT`. Calling Formality `PASS` twice overwrites `app_no`; calling Substantive `ACCEPTABLE` on `DRAFT`/`DECLINED`/`WITHDRAWN`/`TERMINATED` grants it directly; calling Decision `GRANT` repeatedly creates duplicate `ProtectionTitle` and 20-year `MaintenanceSchedule` sets. `startFormalityExamination` also never verifies the filing fee is `PAID`.

#### `BE-PRO-03` [Critical] No Status or Payment Guards on Request `approve()`, `refuse()`, & `resolveComplaint()`
- **Files:**
  - `backend/app/Http/Controllers/Staff/RequestExaminationController.php` (`L174-L364`)
  - `backend/app/Services/Request/BaseRequestService.php` (`L102-L145`)
  - `backend/app/Services/Request/ComplaintService.php` (`L156-L190`)
- **Impact:** Staff can approve/refuse `DRAFT` or **unpaid** requests (`startExamination` checks `SUBMITTED` only, `approve`/`refuse` check nothing). Calling `approve()` repeatedly duplicates Split child apps, licensees, or applicant parties, and on 2nd Amendment approval downgrades `GRANTED` apps to `FORMALITY_EXAM`. Calling `refuse()` on an already `APPROVED` Renewal overwrites it to `REFUSED`. `RequestExaminationRecord::create()` executes outside `DB::transaction()`.

#### `BE-PRO-04` [Critical] Ownership Transfer Never Updates `applications.created_by` & Expired Parties Retain Access
- **Files:**
  - `backend/app/Services/Request/AssignmentService.php` (`L93-L127`)
  - `backend/app/Policies/ApplicationPolicy.php` (`L23-L42`)
  - `backend/app/Http/Controllers/Application/ApplicationController.php` (`L52`, `L90`)
  - `backend/app/Http/Controllers/Payment/PaymentController.php` (`L58`, `L103`, `L149`, `L170`, `L194`)
- **Impact:** After an Assignment is approved, `applications.created_by` stays set to the assignor. The new owner is locked out (`403`, missing from lists, cannot pay), while the old owner retains full update/delete/termination control. Furthermore, `->whereNull('valid_to')` is commented out in `ApplicationPolicy::view()`, granting permanent read access to old assignors and expired licensees.

#### `BE-PRO-05` [High] Broken Staff Assignment & Role Enforcement
- **Files:**
  - `backend/app/Policies/ApplicationPolicy.php` (`L44-L50`)
  - `backend/app/Services/Assignment/AssignmentService.php` (`L12-L38`)
  - `backend/app/Repositories/Assignment/AssignmentRepository.php` (`L9-L18`)
  - `backend/app/Services/Examination/FormalityExamService.php` (`L74`)
  - `backend/app/Http/Controllers/Staff/RequestExaminationController.php` (`L62-L74`)
- **Impact:** `AssignmentService` only assigns a `FORMALITY_OFFICER` once on submit; after `AssignmentRepository::completeAssignment()`, `current_assignee_id` remains stuck on that officer and is never reassigned to an `EXAMINER`. If no active `FORMALITY_OFFICER` exists at submit, `current_assignee_id` is `NULL` and nobody (not even `AUTH_ADMIN`) can examine. `RequestExaminationController` and `issueDecision` perform zero role checks (any active `CASHIER`/`CLERK` can approve/refuse or grant). No endpoint transitions applications to `SUB_EXAM_REQ` or `SUB_EXAM`.

#### `BE-PRO-06` [High] Grant, Expiry, Renewal & Termination Inconsistencies
- **Files:**
  - `backend/app/Services/Examination/SubstantiveExamService.php` (`L50-L73`)
  - `backend/app/Services/Decision/DecisionService.php` (`L55-L84`)
  - `backend/app/Services/Request/RenewalService.php` (`L52-L96`, `L130-L135`, `L220-L253`)
  - `backend/app/Services/Request/TerminationService.php` (`L78-L84`)
- **Evidence:**
  1. `SubstantiveExamService` (`ACCEPTABLE`) sets `GRANTED` and `applications.expiry_date` with no `DecisionRecord`, `ProtectionTitle`, or `MaintenanceSchedule`.
  2. `DecisionService` (`GRANT`) creates `ProtectionTitle` + `MaintenanceSchedule` without setting `applications.expiry_date` (causing `RenewalService` to fall back to `now()`).
  3. `RenewalService` updates `applications.expiry_date` without updating `protection_titles.expiry_date` and does not validate the 6-month renewal window.
  4. `TerminationService` marks `applications.status = TERMINATED`, leaving `protection_titles.status = 'ACTIVE'`, `MaintenanceSchedule` rows `PENDING` (still payable), and active `LICENSEE` parties untouched.

#### `BE-PRO-07` [High] Submission Transaction Gap & Generation Race Conditions
- **Files:**
  - `backend/app/Http/Controllers/Application/ApplicationController.php` (`L324-L336`)
  - `backend/app/Services/Application/ApplicationService.php` (`L189-L235`)
  - `backend/app/Services/Examination/FormalityExamService.php` (`L85-L108`)
  - `backend/app/Services/Decision/DecisionService.php` (`L99-L112`)
  - `backend/app/Services/Fee/QuoteGenerator.php` (`L40`), `BaseRequestService.php` (`L191`), `LicenseService.php` (`L96`), `RenewalService.php` (`L189`)
- **Impact:** `submitApplication()` calls `QuoteGenerator::generate()` outside `DB::transaction()` and without row locks (rolling back leaves committed `PENDING` quotes; concurrent submits fail on `application_versions` unique constraint). `app_no` generation and `fee_quotes.version` increments lack locks/sequences, and `generateRegistrationNumber()` uses `Str::random(6)` without uniqueness checks.

#### `BE-PRO-08` [Medium] `ApplicationResource` Virtual `WAITING_FOR_PAYMENT` Hijacks Non-Draft Applications
- **File:** `backend/app/Http/Resources/ApplicationResource.php` (`L52-L70`)
- **Impact:** Unpaid-quote scan lacks `->whereNull('request_id')`, so any unpaid request fee quote (Renewal, License, Amendment, etc.) flips a `GRANTED` or `UNDER_AMENDMENT` application's serialized `status` to `'WAITING_FOR_PAYMENT'`.

#### `BE-PRO-09` [Medium] `ClassificationService` Wrongly Bills Self-Classified Applicants
- **File:** `backend/app/Services/Examination/ClassificationService.php` (`L81-L166`)
- **Impact:** Staff IPC/Locarno edits unconditionally set `is_user_classified = false`, charging 100,000 VND even when the applicant already self-classified. Recalculation also runs outside the classification transaction.

#### `BE-PRO-10` [Medium] `MaintenanceService` Scheduling & Checkout Gaps
- **Files:** `backend/app/Services/Maintenance/MaintenanceService.php` (`L20-L96`), `backend/routes/console.php` (`L1-L8`), `backend/app/Http/Controllers/Payment/PaymentController.php` (`L92-L108`)
- **Impact:** Computes `due_date` from `issue_date + (year - 1)` instead of `filing_date` (Year 1 is due immediately on grant day; later years fall past `expiry_date`), has no duplicate guard, `updateOverdueFees()` is not scheduled in `routes/console.php`, and `createMaintenanceCheckout()` doesn't block `TERMINATED`/`EXPIRED`/`CANCELLED` titles.

---

### 1.4 Request Modules, Payments & Security Logic

#### Request Modules (`BE-REQ-01`..`BE-REQ-06`)
- **`BE-REQ-01` [Critical] `ComplaintController` Fatal Errors & Lifecycle Bugs** (`ComplaintController.php:38-153`, `ComplaintService.php:98-217`):
  - `destroy()` calls undefined `$this->complaintService->deleteComplaint()` (500).
  - `createComplaint()` sets `applications.status = COMPLAINING` immediately on `DRAFT` creation, permanently locking the app if abandoned.
  - `ComplaintController` returns raw models instead of `ApplicationRequestResource` (dropping `can_edit`/`can_submit`), skips `$applicationId` scoping, and `submit()` bypasses `submitRequest()` (never sets `request_date`).
  - `ComplaintService::getPreviousExamStage()` reverts formality failures to `FORMALITY_PASSED` with no `app_no` and Decision refusals without substantive records to `FORMALITY_PASSED`.
  - 90-day statutory complaint limit only checks `decisionRecords` (`REFUSE`), so formality/substantive exam rejections always bypass the 90-day check.
  - Generic `/staff/requests/{id}/approve` and `/refuse` call `BaseRequestService` (bypassing `resolveComplaint()`), leaving `applications.status` stuck.
- **`BE-REQ-02` [Critical] Legacy Amendment Approval Always Throws `TypeError`** (`AmendmentService.php:3,266,367`, `RequestAmendment.php:27`): `RequestAmendment::$section` is cast to `array`, while `sectionToDocType(AmendmentSection $section)` requires an enum under `strict_types=1`.
- **`BE-REQ-03` [High] Edit-Mode Amendment Deadlock, Attachment Leak & Silent Drops** (`AmendmentService.php:115-193,345-423`, `AmendmentVersionService.php:44-248,472-572`, `AmendmentController.php:213-236`):
  - Sets `request.status = SUBMITTED` & `application.status = UNDER_AMENDMENT` *before* payment; unpaid requests are invisible to staff and undeletable by applicants → permanent deadlock.
  - Pre-grant attachments set `is_current = true` immediately (duplicating them in `proposed_data` and never cleaning them up on refusal).
  - `ipc_classes` and `locarno_classes` edits are completely omitted from `detectChanges()` and `applyPendingVersion()`; `metricsAreDifferent()` omits `abstract_pages`; `version_number` is pre-computed at creation time; `storeEditMode` lacks nested validation (allowing empty changes/parties or invalid `doc_type` values).
- **`BE-REQ-04` [High] Missing Request Status Eligibility Guards** (`BaseRequestService.php:41-56`, `AmendmentService.php:52-322`, `AssignmentService.php:39-87`, `SplitService.php:37-47`, `WithdrawalService.php:23-75`):
  - Amendments allowed on `DECLINED`/`WITHDRAWN`/`TERMINATED` (content approval resurrects them to `FORMALITY_EXAM`, legacy approval on `GRANTED` downgrades to `FORMALITY_EXAM`); Assignment allows terminal apps and self-assignment; Split allows `WITHDRAWN`/`TERMINATED`/`UNDER_AMENDMENT`; Withdrawal blacklist omits `UNDER_AMENDMENT`/`COMPLAINING`/`CHECKING_COMPLAINT`.
- **`BE-REQ-05` [High] Direct `/applications/{id}/split` Bypass, Split `processing_notes` Overwrite & Cross-Type Controller Deletion**:
  - `POST /applications/{id}/split` (`ApplicationController.php:341-370`, `ApplicationService.php:339-399`) bypasses the 300k VND `SplitService` workflow and allows `DRAFT`/`WITHDRAWN`/`TERMINATED` apps without syncing `metrics.priority_count`.
  - `SplitService` (`L58-L128`) stores `split_description` in `processing_notes`, which `BaseRequestService::approveRequest()` (`L110`) overwrites with staff notes; copied `priorityClaims` don't sync `metrics.priority_count`.
  - `AmendmentController`, `AssignmentController`, `LicenseController`, and `SplitController` do not filter by `type` on `show`/`destroy`/`submit`, allowing cross-type request deletion or null-deref 500s.
- **`BE-REQ-06` [Medium/Low] `LicenseService` & `TerminationService` & `WithdrawalService` Logic Gaps**:
  - `LicenseService` (`L130-L274`) lacks exclusive-license conflict checks, `valid_to <= expiry_date` check, and explicit `licensees` cleanup on delete; `ApplicationController::licensedToMe()` ignores expired dates & terminated titles.
  - `TerminationService::createTermination()` (`L58-L62`) sets `status = SUBMITTED`, making `destroy()`/`submit()` permanently return 422.
  - `WithdrawalService::applyApprovalChanges()` ignores future `effective_date` and leaves assignments active.

#### Payments & Fee Engine (`BE-PAY-01`..`BE-PAY-05`)
- **`BE-PAY-01` [Critical] Unsafe `eval()` in `QuoteGenerator::evalUnits()`** (`QuoteGenerator.php:93-128`): Regex `/[^0-9\+\-\*\/\(\)\.,a-z\?\:]/i` permits *all* ASCII letters `a-z`, allowing arbitrary PHP function calls inside `eval()` instead of restricting strictly to `max|min|ceil|floor`.
- **`BE-PAY-02` [High] `FeeQuoteController::generate()` Policy & Billing Flaws** (`FeeQuoteController.php:95-112`, `PaymentService.php:276-293`): Checks `authorize('view', $app)` instead of `'update'`, accepts arbitrary `currency` (passing VND figures to Stripe without `* 100` scaling for non-zero-decimal currencies), and lets callers regenerate unpaid `PENDING` quotes on `PAID`/`GRANTED` apps.
- **`BE-PAY-03` [High] Paying a `DRAFT` or `REFUSED` Renewal Auto-Approves It** (`PaymentController.php:64-68`, `PaymentService.php:329-335`, `RenewalService.php:138-147,220-237`): `createCheckout()` does not reject `DRAFT`/`REFUSED` `$feeQuote->request`, and completion invokes `approveRenewalAfterPayment()`, approving unsubmitted/refused renewals and extending `expiry_date`.
- **`BE-PAY-04` [High] Double Checkout, Webhook Race, & `SUPERSEDED` Quote Resurrection** (`PaymentController.php:27-119`, `PaymentService.php:29-181,310-336`, `StripeWebhookHandler.php:40-137`):
  - No lock or pending-payment guard prevents multiple concurrent Stripe Checkout sessions for one quote/schedule.
  - `handlePaymentSuccess()` has no `lockForUpdate()` or terminal-status idempotency guard and can overwrite a `SUPERSEDED` quote back to `'PAID'`.
  - `StripeWebhookHandler::handleEvent()` checks `isDuplicate()` for `PROCESSED` only, then inserts into `stripe_webhook_logs` (unique `event_id`), causing all retries of `FAILED` events to crash on DB unique constraint. `payment_intent.payment_failed` queries `stripe_payment_intent_id` (always `NULL` before completion). Out-of-order `failed`/`expired` events overwrite `COMPLETED` payments; nullable `$session->payment_intent` triggers `TypeError`.
  - Stripe `success_url` appends `?session_id=` blindly; decimal `units` are cast via `(int)`; `Session::create()` network I/O runs inside `DB::transaction()`.
- **`BE-PAY-05` [High] Stripe Refund Crashes & Incomplete Reverts** (`PaymentController.php:217-239`, `PaymentService.php:186-224`): Passes free-text `reason` directly to Stripe (`InvalidRequestException` 500 because Stripe only accepts 3 enum strings), never reverts `FeeQuote`/`MaintenanceSchedule` from `PAID`, and compares single `$amount < $payment->amount` on cumulative partial refunds.

#### Security & Validation (`BE-SEC-01`..`BE-SEC-06`)
- **`BE-SEC-01` [Critical] Unauthenticated `/api/coze-token` Endpoint** (`routes/api.php:249`, `CozeAuthController.php:21-78`): Anyone can mint 24-hour signed Coze OAuth tokens with no auth/throttling; uses `env()` directly (`base_path(null)` crash when config cached).
- **`BE-SEC-02` [Critical] IDOR on `GET /api/payments/status/{sessionId}`** (`PaymentController.php:125-139`): Zero ownership or authorization check exposes any user's payment/quote info and triggers Stripe sync.
- **`BE-SEC-03` [Critical] Unrestricted Upload + Inline Stored XSS + Header Injection** (`ApplicationAttachmentController.php:41-45,155-159`): No MIME/extension whitelist on upload; preview streams inline on backend origin with unescaped `$file->filename` in `Content-Disposition`.
- **`BE-SEC-04` [High] Staff vs Applicant Numeric ID Collision** (`ApplicationController.php:52,90,105`, `ApplicationService.php:44-50`, `FeeQuoteController.php:24-27`, `PaymentController.php:58,103,149`): Compares `Auth::id()` against `created_by` (`users.id`) without verifying `$user instanceof User`, letting Staff `#1` access/pay as User `#1`.
- **`BE-SEC-05` [Medium] User PII Search & File Deduplication Leaks** (`AuthController.php:142-158`, `FileService.php:13-21`): `searchByEmail` does not escape `%`/`_` SQL wildcards (`email=%%%` dumps user PII); `FileService` deduplicates globally by `sha256` across users (`filename`/`uploaded_by` exposure) and typehints `User $uploader` (incompatible with staff).
- **`BE-SEC-06` [Medium/Low] Other Validation & Auth Hardening Gaps**: `ApplicationController::updateMetrics()` bypasses `claims_independent <= claims_total` when `claims_total` is omitted; `updateApplication()` resets `ipc_groups`/`is_user_classified` if empty `locarno_classes` is sent alongside `ipc_classes`; `validateFiles()` misses `is_current` and checks `metrics.priority_count` instead of `priorityClaims()->exists()`; `ApplicationController::show()` loads `parties` instead of `activeParties`; `ApplicationClassificationController::destroy()` checks `IpcClass` before `LocarnoClass` by ID (wrong deletion on ID collision); `StaffController` uses `has()` instead of `filled()`, case-sensitive `LIKE`, and counts `DRAFT`s in dashboard stats; auth routes have no `throttle:` middleware, `sanctum.expiration` is `null`, and `cors.allowed_origins` is `['*']`.

---

## Part 2 — Frontend (FE) Audit Findings

### 2.1 API Contract Mismatches & Compile/Runtime Crashes

- **`FE-API-01` [Critical] `submitApplication` Double `.data` Crash** (`applicationSlice.ts:124-135,463-470`, `applicationService.ts:83-86`, `ApplicationController.php:324-336`): Backend returns bare JSON (no `{ data }` wrapper); slice unwraps `.data` -> `undefined` and throws `TypeError` in `.fulfilled`.
- **`FE-API-02` [Critical] Staff Login Empty `auth.user`** (`authService.ts:27-36`, `AuthController.php:101-105`): Backend returns `{ type, staff, token }`; `authService` spreads `response.data.user` (`undefined`), leaving `{ role: 'staff' }` with undefined `id`/`email`/`full_name` until full reload.
- **`FE-API-03` [Critical] `ClassificationAssignmentModal` Corrupts IPC Codes** (`ClassificationAssignmentModal.tsx:67-140,419-435`, `staffService.ts:112-131`): Backend returns `{ id, ipc_code, ... }`; modal expects decomposed `section/class_code/subclass/group/subgroup` (all `undefined`), rendering blank badges and submitting `"undefinedundefined /"` (plus trailing `/` when subgroup omitted).
- **`FE-API-04` [Critical] Edit-Mode Amendment Data Loss & Priority Claim 500** (`useAmendmentTracking.ts:48-69`): Omits `applicant_is_inventor`, `publication_early_requested`, `pub_delay_months` (overwritten to `false`/`null` on approval) and sends missing `app_no` key on priority claims (`500` in BE).
- **`FE-API-05` [Critical] `AmendmentEditor` Invalid DB `doc_type` & `role`** (`AmendmentEditor.tsx:287,471-473`): Permits `ASSIGNMENT`, `DECLARATION`, and `PartyType.ASSIGNEE`, all rejected by PostgreSQL CHECK constraints (`500`).
- **`FE-API-06` [Critical] `downloadAttachment` Requests `blob` From JSON Endpoint** (`applicationService.ts:152-157`, `ApplicationAttachmentController.php:105-129`): Saves JSON response text as corrupted binary file.
- **`FE-API-07` [Critical] TypeScript Strict Compile Errors (`tsc -b`: 44 errors across 9 files)**:
  - `ApplicationFormWizard.tsx` (`L59`, `L126`, `L129`, `L130` — 4 errors: `applicant_is_inventor`, `ipc_classification`, `locarno_classification`, `field_of_use` missing on `Partial<Application>`).
  - `VersionHistory.tsx` (`L96`, `L416`, `L486-L606` — 31 errors: unused `onViewVersion` `TS6133` + 30 `TS2339` errors accessing `.added`/`.removed`/`.modified`/`.replaced` on `FieldChange`).
  - `PartiesStep.tsx` (`L433`, `L494` — 2 errors: `TS2345` because `appendApplicant` expects required `email: string` and `phone: string`, incompatible with optional `string | null | undefined` after splitting `partySchema` vs `inventorSchema`).
  - `ClassificationAssignmentModal.tsx` (`L50`, `L233` — 2 errors: unused `setRecalculateFees` `TS6133` and `ipc_code` missing on `IpcClassInfo` `TS2339`).
  - `DashboardPage.tsx` (`L28` — 1 error: `inProgressStatuses` inferred as a narrow tuple without `: ApplicationStatus[]`, failing `.includes(app.status)` `TS2345`).
  - `RequestTypeBadge.tsx` (`L10` — 1 error: `WITHDRAWAL` missing in `Record<RequestType, string>` `TS2741`).
  - `RenewalForm.tsx` (`L17` — 1 error: unused `defaultValues` `TS6133`).
  - `FeesPage.tsx` (`L38` — 1 error: unused `quotesError` `TS6133`).
  - `CreateWithdrawalPage.tsx` (`L133` — 1 error: `string | null` not assignable to `string | undefined` `TS2322`).
- **`FE-BLD-01` [Critical] Vite Production Bundle Fails on Unresolved `react-is` (`vite build`)** (`frontend/package.json`): Even when skipping `tsc -b`, `vite build` fails during Rollup bundling with `[vite]: Rollup failed to resolve import "react-is" from ".../node_modules/recharts/es6/util/ReactUtils.js"`. `recharts@3.7.0` imports `react-is`, which is missing from `frontend/package.json` under React 19 (and `npm ci` currently requires `--legacy-peer-deps` due to React 19 peer dependency conflicts).
- **`FE-BLD-02` [Medium] ESLint Fails With 82 Errors Across 12 Files** (`npm run lint -- --quiet`): 73 `@typescript-eslint/no-explicit-any` errors (`VersionHistory.tsx`, `FormCombobox.tsx`, `authSlice.ts`, `RequestDetail.tsx`, `PendingVersionComparison.tsx`, `staffService.ts`, `staffSlice.ts`), 8 `@typescript-eslint/no-unused-vars` errors (`AmendmentEditor.tsx`, `AttachmentsStep.tsx`, `VersionHistory.tsx`, `RenewalForm.tsx`, `ClassificationAssignmentModal.tsx`, `PendingVersionComparison.tsx`, `FeesPage.tsx`), and 1 `@typescript-eslint/no-empty-object-type` error (`requestTypes.ts:173`).

### 2.2 Auth, Routing, Redux Store & Shared Infrastructure

- **`FE-INF-01` [Critical] Redux Store Never Resets on Logout** (`store.ts:9-18`, `authSlice.ts:153-164`): Logging out clears only `auth`; `application`, `title`, `request`, `payment`, and `staff` states leak across consecutive logins.
- **`FE-INF-02` [High] `axiosClient` Drops Backend HTTP 400 Messages & Aggressively Redirects on 401** (`axiosClient.ts:39-73`): `if (data.message && !error.message)` never runs because Axios sets `error.message` on HTTP errors, hiding messages like `"Publication fee must be paid."`; 401 handler redirects even on `/login` or `/staff-login`.
- **`FE-INF-03` [Medium] `PublicRoute` Staff Reload Bounce & Stale `auth.error`** (`AuthRoutes.tsx:50-64`, `ClientLoginPage.tsx`, `StaffLoginPage.tsx`, `RegisterPage.tsx`): When `user === null` with token on reload, `PublicRoute` bounces staff through `/app/dashboard`; auth pages don't dispatch `reset()`; `RegisterPage` leaves unmounted `citizen_id`/`org_name` values and CSS-only `uppercase` on `country`.
- **`FE-INF-04` [Medium] Document Viewer Bugs (`PDFViewer`, `PDFPreviewModal`, Document Viewers)**: `PDFViewer.tsx:58-60` calls `setError(true)` during render and doesn't reset on URL change; `PDFPreviewModal.tsx:123` disables fallback Download button when `!fileUrl`; `ApplicantDocumentViewer` and `ApplicationDocumentViewer` leak Blob URLs and race on rapid selection; `ApplicationDocumentViewer` crashes on null `file_name` and clips 600px `PDFViewer` inside 400px box.
- **`FE-INF-05` [Medium/Low] Navigation & Download Gaps**: `TopNavBar.tsx:21-27` & `StaffDashboardPage.tsx:197-220` use full-reload `<a href>` instead of `<Link>`; `NewApplicationPage` allows `/edit` on non-`DRAFT` and passes `NaN` on bad `:id`; `utils/fileDownload.ts` fails for cross-origin/auth-protected URLs; `router.tsx` has no 404 route; unused dead files (`PatentsPage.tsx`, `CozeChat.tsx`, `FormCombobox.tsx`).

### 2.3 4-Step Application Wizard & Applicant Core Pages

- **`FE-WIZ-01` [High] Wizard Edit-Mode Hydration & `handleSaveDraft` Bugs** (`ApplicationFormWizard.tsx:58-130,566-580`): `ApplicationResource` doesn't return `applicant_is_inventor` (resets to `false`); null Locarno `subclass_no` builds `"01-null"`; `handleSaveDraft` navigates away even when Step 1 fails validation/API and silently discards Steps 2–3 edits.
- **`FE-WIZ-02` [High] Step 1 Validation Trap, Missing `UTILITY` & Split Input Quirks** (`BasicInfoStep.tsx:41-141,208-490`, `applicationSchemas.ts:92-113`): Checking `is_pct` or `is_state_budget_task` then switching `app_type` leaves the hidden boolean `true` and traps Step 1 on unrendered required fields; `buildBasicInfoPayload` leaves stale opposite-type classifications on backend; `AppType.UTILITY` omitted from options; `priority_type` radio doesn't sync existing rows; clearing split IPC/Locarno parts shifts characters across inputs.
- **`FE-WIZ-03` [High] Step 2 Invisible Array Errors & Toggle Desync** (`PartiesStep.tsx:512-514,631-633,675`, locales `L258-L261`): Array-level `.min(1)` errors live at `errors.inventors?.root?.message`, not `.message`; locale descriptions falsely claim inventors are `(optional)`; removing the primary applicant's inventor row doesn't uncheck `applicantIsInventor`.
- **`FE-WIZ-04` [High] Step 3 Swallowed Upload Errors & Duplicate Replaced Files** (`ApplicationFormWizard.tsx:534-550`, `applicationSlice.ts:527-536`): `handleUploadAttachment` lacks `.unwrap()`, suppressing backend errors; `uploadAttachment.fulfilled` appends without removing replaced `doc_type` items.
- **`FE-WIZ-05` [High] `ReviewStep` String Decimal Formatting** (`ReviewStep.tsx:480-498`): Calls `.toLocaleString()` on string decimals (`"150000.00"`), skipping formatting.
- **`FE-WIZ-06` [High] `VersionHistory` Contract Mismatch** (`VersionHistory.tsx:302-416`, `ApplicationVersionResource.php:19-34`): Reads missing `created_by_user` and `field_changes` (BE returns `creator` and omits `field_changes`).
- **`FE-WIZ-07` [High/Medium] Applicant Pages Bugs**:
  - `ApplicationsPage`: offers unqueryable virtual `WAITING_FOR_PAYMENT` filter; un-debounced search; `applicationSlice` leaks `protectionTitles` and doesn't decrement `pagination.total` on delete.
  - `ApplicationDetailPage`: omits `TERMINATED` from `terminalStates`; virtual `WAITING_FOR_PAYMENT` disables Renew/Terminate and enables Split on `GRANTED` apps; uses broken `vnfirst` i18n key; leaves `console.log`.
  - `AssetsPage`: always displays green `"ACTIVE"` even when expired (doesn't load `protectionTitle`); shared `titleSlice.loading` races between owned & licensed tabs.
  - `DashboardPage`: `inProgressStatuses` omits 5 active statuses; total counts only loaded page (`per_page: 100`).

### 2.4 Amendment Editor, Request Modules & Payment/Fees Flow

- **`FE-REQ-01` [Critical] Complaint UI Broken by Raw Backend Responses** (`RequestDetail.tsx:998-1029`, `RequestList.tsx:134,144`, `ComplaintController.php:38-153`): Missing `can_edit`/`can_submit` hides Submit/Delete buttons; `destroy()` 500s; `submit()` drops `feeQuote`.
- **`FE-REQ-02` [High] Virtual `WAITING_FOR_PAYMENT` Breaks `RequestsSection` & `Create*Page` Gating** (`RequestsSection.tsx:97-146`): Unpaid request fees override `GRANTED`/`DECLINED` to `WAITING_FOR_PAYMENT`, hiding post-grant requests and falsely enabling Split/Amend/Assignment; `nonAssignableStatuses` omits `DECLINED`/`TERMINATED`; wrong `draftNotice` shown on `GRANTED` non-owner views.
- **`FE-REQ-03` [High] Amendment Tracking & Editor UX Bugs** (`useAmendmentTracking.ts:17-96`, `AmendmentEditor.tsx:110-632`, `AmendApplicationPage.tsx:63-105`): `null` vs `''` flags every existing party as modified; party `role` edits dropped by BE; attachment dirty state never clears & double-counts; metrics `(modified)` badge checks `'metrics'` instead of `'metrics.*'`; missing UI for priority claims, classifications, and publication/inventor flags; `AmendApplicationPage` unmounts editor on submit error (wiping all edits) and misses Laravel `data.message`/`data.errors`.
- **`FE-REQ-04` [High] Payment & Fees Flow Bugs** (`PaymentButton.tsx:27-47`, `FeesPage.tsx:32-281`, `PaymentSuccessPage.tsx:16-159`): `PaymentButton` only `console.error`s failures and never resets `redirecting`; `FeesPage` ignores `quotesError` (shows green "No unpaid fees" on fetch failure) and unmounts the entire table when `paymentLoading` starts; `PaymentSuccessPage` unconditionally renders green success even for `PENDING`/`FAILED`/`EXPIRED` with no polling; both `FeesPage` and `RequestDetail` allow paying `DRAFT` or `REFUSED` request quotes.
- **`FE-REQ-05` [High] Request Forms, Schemas & Slice Bugs**:
  - `LicenseForm.tsx:28-56`: locks `licensor_user_id` to `0` if `auth.user` loads after mount; `handleLicenseeAdd` misses `{ shouldValidate: true }`.
  - `requestSlice.ts:770-1106`: lacks `.pending`/`.rejected` reducers for fetch/delete of 7 of 8 request types; `RequestsSection` ignores `state.request.error`.
  - `CreateLicensePage` navigates on `submitLicense` error; `CreateLicensePage`/`CreateComplaintPage` check `loading` instead of `loading || submitting`; `CreateAssignmentPage`/`CreateSplitPage` lack eligibility guards; `CreateRenewalPage` lacks `INDUSTRIAL_DESIGN`/max-2 checks; request pages don't call `resetError()`.
  - `requestSchemas.ts:122-152` vs BE: `Complaint.grounds` (`max 10k` vs `5k`), `Termination.reason` (`max 5k` vs `2k`), `WithdrawalForm` UTC `effective_date` fails `after_or_equal:today` between 00:00–06:59 `UTC+7`.
- **`FE-REQ-06` [High/Medium] `RequestDetail` Rendering Gaps** (`RequestDetail.tsx:290-1010`): Reads `filename` instead of `original_filename` (`"Unknown file"`/`"DESCRIPTION (DESCRIPTION)"`); dumps raw JSON for `metrics`; drops `priority_claims`; duplicates Split `processing_notes`; omits `fee_quote.lines` and `attachments`; Delete button missing `disabled` state.
- **`FE-REQ-07` [Medium] Missing Maintenance Payment UI** (`FeesPage.tsx:161`, `paymentService.ts:23-32`): Copy and service exist for maintenance fees, but zero UI exists to view or pay `MaintenanceSchedule` rows.
- **`FE-REQ-08` [Medium/Low] Miscellaneous Request Issues**: `LicenseeSearch` re-fires `/users/search` on parent re-renders due to unmemoized `excludedUserIds`; `requestService.getAllRequests()` silently swallows all errors; `RenewalForm` mislabels fee as `"per year"`; `WithdrawalForm` label contradicts pre-filled date; `AssignmentForm` registers `assignor_user_id` twice when `!user`; dead `CreateAmendmentPage.tsx`.

### 2.5 Staff Portal

- **`FE-STF-01` [Critical] Examination State Machine Mismatch** (`ExaminationPanel.tsx:65-78`, `SubstantiveExamService.php:50-73`, `DecisionService.php:55-84`): Routes `SUB_EXAM_REQ` to `issueDecision` (skipping Substantive Exam), while Substantive `ACCEPTABLE` jumps straight to `GRANTED` (skipping `DecisionService`, leaving `issueDecision` unreachable and creating no `ProtectionTitle` or `MaintenanceSchedule`).
- **`FE-STF-02` [Critical] `PendingVersionComparison` Diff Gaps** (`PendingVersionComparison.tsx:58-495`, `StaffRequestDetailPage.tsx:222-224`): Hides `priority_claims` (`Before: -` / `After: -`); omits 6 metric labels; renders boolean metrics blank; typos `PRIORITY_DOCS`/`PHOTOS`; lacks classification & publication labels; fetches `/pending-version` so diffs disappear after approval.
- **`FE-STF-03` [Critical] `StaffRequestDetailPage` Swallows Decision Errors** (`StaffRequestDetailPage.tsx:22-71`): Never renders `examinationError` and unconditionally closes modals & redirects to `/staff/requests` even if `approve`, `refuse`, or `resolveComplaint` fails; `!notes` accepts whitespace-only refusal notes.
- **`FE-STF-04` [High] Staff List Filter & Pagination Bugs** (`StaffApplicationsPage.tsx`, `StaffPublishedApplicationsPage.tsx`, `StaffRequestsPage.tsx`, `staffSlice.ts`, `StaffController.php:179-208`):
  - On `/staff/applications/assigned`, search and app-type filters are silently ignored by `StaffController::getMyApplications`.
  - Status dropdown offers unqueryable `DRAFT` and virtual `WAITING_FOR_PAYMENT`.
  - All 3 pages double-fetch on page changes, fail to reset `page = 1` on filter changes, and share `state.staff.currentPage` across pages.
- **`FE-STF-05` [High] Missing Classification & Request Detail Controls**: `ClassificationAssignmentModal` lacks `recalculate_fees` toggle UI (always `true`, triggering virtual `WAITING_FOR_PAYMENT` lockout) and blocks multi-class assignment; `ExaminationPanel` hides `examinationError` on Start Formality; `StaffRequestDetailPage` ignores request `attachments` and `license.contract_number`.
- **`FE-STF-06` [Medium/Low] Staff Data & Nav Mismatches**: `ContentCheckPanel` labels `pct_publication_date`/`pct_number` as national publication info; `StaffPublishedApplicationsPage` displays `filing_date` under "Published Date"; `StaffApplicationDetailPage` gives no explanation/link when locked in `UNDER_AMENDMENT` (plus stray `console.log`); `StaffLayout` labels `/staff/dashboard` as "Reports & Statistics" and omits links to `/staff/applications` & `/staff/reports`; `StaffRequestDetailPage` duplicates `SPLIT` `processing_notes` and formats `total_amount` strings without `Number()`.

### 2.6 i18n & Localization (`en` / `vi`)

- **`FE-I18N-01` [High] Object-Key Collision**: `t('request.amendment.sections', ...)` in `StaffRequestDetailPage.tsx:180` and `RequestDetail.tsx:429` resolves to a nested object in both `en` (`L807-L813`) and `vi` (`L772-L778`), printing `"returned an object instead of string."`.
- **`FE-I18N-02` [High] Missing Active Status & Staff Translations**:
  - `CHECKING_COMPLAINT` missing from both `en` and `vi` (`application.statuses.*`).
  - `vi/translation.json` lacks 4 active statuses (`FORMALITY_EXAM`, `SUB_EXAM_REQ`, `SUB_EXAM`, `WAITING_RESPONSE`, retaining 4 dead keys), all 30 `staff.documentViewer.*` keys, and `application.detail.noNumber`.
  - `en/translation.json` lacks `staff.documentViewer.docTypes.{POA,FORM,PAYMENT_RECEIPT}`.
- **`FE-I18N-03` [High] 13 Un-Fallbacked Missing Keys + ~218 Missing Fallback Keys**: Raw keys render in `StepIndicator`, `AmendmentForm`, `AssignmentForm`, `LicenseForm`, `SplitForm`, `RequestDetail` (Renewal/Termination), and `CreateComplaintPage`; ~218 fallback keys remain English-only in Vietnamese mode across `PendingVersionComparison`, `ExaminationPanel`, `AttachmentsStep`, `PartiesStep`, `AmendmentEditor`, `VersionHistory`, and request forms.
- **`FE-I18N-04` [Low] Hardcoded Labels, Locale Tags & Debug Mode**: Hardcoded Vietnamese label maps (`AppTypeLabels`, `RequestTypeLabels`, etc.) bypass `i18n`; `i18n.language === 'en'` fails on `en-US`/`vi-VN`; `PaymentStatusBadge` uses invalid `'partial_refund'` icon; `i18n.ts:20` leaves `debug: true`.

---

## Part 3 — Verified Clean Areas

- `applications.status` final CHECK constraint (`2026_01_04_211440`) matches all 15 `ApplicationStatus` enum cases 1:1.
- `application_requests.status`, `applications.app_type`, `authority_staff.role`, and `request_assignments.transfer_type` CHECK constraints match their PHP enums 1:1.
- All 29 `fee_code`s in `FeeRulesSeeder` exist in `FeeCatalogSeeder` (`TT263-2016`), and all fee codes queried by the 8 active request services exist in `RequestFeeCatalogSeeder` for `PAT`, `UTL`, and `ID`.
- All 38 Eloquent models' `$fillable` arrays align with existing DB columns.
- Both `en/translation.json` and `vi/translation.json` parse as valid JSON with zero duplicate keys and matching `{{...}}` placeholders on shared keys.
- Staff complaint resolution (`StaffRequestDetailPage`) properly routes `COMPLAINT` requests to `POST /staff/requests/{id}/resolve-complaint`.

---

## Part 4 — Prioritized Remediation Roadmap

1. **Phase 1 — Critical Crashes, Schema/Seeders & Security**
   - Fix migration CHECK ordering, SQLite/PostgreSQL driver guards, `StaffSeeder::insertGetId()` & seeder idempotency, `files` local/S3/R2 configuration, `priority_claims.number` vs `app_no`, `application_versions.created_by`, and legacy `AmendmentService` `TypeError`.
   - Protect `/api/coze-token` and `GET /payments/status/{sessionId}`, sanitize file upload/preview (`Content-Disposition` & MIME whitelist), replace `eval()` in `QuoteGenerator::evalUnits()` with a safe parser, and fix Staff vs Applicant `Auth::id()` collision.
   - Fix FE critical crashes & compile/bundle errors: fix `submitApplication`, `authService.loginStaff`, `ClassificationAssignmentModal`, `downloadAttachment`, and Redux store reset on logout; resolve all 44 `tsc -b` errors across all 9 files (`ApplicationFormWizard`, `VersionHistory`, `PartiesStep`, `ClassificationAssignmentModal`, `DashboardPage`, `RequestTypeBadge`, `RenewalForm`, `FeesPage`, `CreateWithdrawalPage`) and add `react-is` to `frontend/package.json` so `npm run build` (`tsc -b && vite build`) passes cleanly with full type checking enabled.
2. **Phase 2 — State Machine, Ownership & Workflow Integrity**
   - Enforce `status === DRAFT` across all applicant draft mutation endpoints; enforce state/payment guards across Examination, Decision, and Request approval endpoints (wrapping `RequestExaminationRecord` in transactions).
   - Sync `applications.created_by` in `AssignmentService::applyApprovalChanges()` and restore `whereNull('valid_to')` in `ApplicationPolicy::view()`.
   - Align `SubstantiveExamService` / `DecisionService` / `ExaminationPanel` / `RenewalService` / `TerminationService` (`ProtectionTitle`, `expiry_date`, `MaintenanceSchedule`).
   - Scope `ApplicationResource` `WAITING_FOR_PAYMENT` (`whereNull('request_id')`), fix `AssignmentService` examiner handoff, and fix `ClassificationService` `is_user_classified`.
3. **Phase 3 — Amendment, Requests, Payments & Wizard Fixes**
   - Unify `ComplaintController` with `ApplicationRequestResource`, implement `deleteComplaint()`, defer `COMPLAINING` transition until submission, and fix complaint 90-day & revert logic.
   - Fix edit-mode amendment unpaid `UNDER_AMENDMENT` deadlock, pre-grant `is_current` leaks, classification & metric diffs, `useAmendmentTracking` data loss, and `AmendApplicationPage` error handling.
   - Fix Stripe webhook retry crashes (`event_id`), `payment_intent.payment_failed`, idempotent payment completion, refund validation/reverts, checkout guards (`DRAFT`/`REFUSED` requests), and `FeesPage`/`PaymentButton`/`PaymentSuccessPage` + Maintenance fee UI.
   - Fix Wizard Steps 1–3 (`handleSaveDraft`, `app_type` switching, array `.root` errors, `applicant_is_inventor` hydration, `.unwrap()` error handling, `ReviewStep` number formatting).
4. **Phase 4 — Staff Portal Polish, i18n Parity & Cleanup**
   - Fix `axiosClient` HTTP 400 error propagation, staff pagination double-fetches & filter queries, document viewer Blob leaks/clipping, and `PendingVersionComparison` / `RequestDetail` displays.
   - Resolve `request.amendment.sections` collision, complete `en` & `vi` translations across all statuses and components, resolve all 82 ESLint errors so `npm run lint` exits cleanly with 0 errors, and remove debug logs/dead files.
