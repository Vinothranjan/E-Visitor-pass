# Deliverable 1: Database Architecture Document
## Court Visitor Management System (`evisitor_db`) — Phase 3

**Document ID:** `CVMS-P3-DEL-01`  
**Target RDBMS:** PostgreSQL (13+ compatible; administered via pgAdmin on Windows 11)  
**Database Name:** `evisitor_db`  
**Total Entities:** 36 Normalized Tables across 9 Functional Domains  

---

## 1. Overall Database Architecture

The `evisitor_db` database serves as the single authoritative transactional persistence layer for all three CVMS portals (**Visitor**, **Police**, and **Admin**) and all six backend engines (`M-23` through `M-28`). It is engineered around three core guarantees:

1. **Campus-Perimeter Movement Integrity:** Entry (`IN`) and exit (`OUT`) records track perimeter transitions only (`campus_movements`)—never intra-campus courtroom routing.
2. **ACID Concurrency & Tamper Resistance:** Gate validations (`M-9`–`M-11`), approval transitions (`M-14`, `M-18`, `M-19`), and manual occupancy corrections (`M-15`) execute inside PostgreSQL ACID transactions protected by row-level locking (`FOR UPDATE`), partial unique indexes, and an append-only `audit_logs` table enforced by both database privilege revocation and protective triggers.
3. **Zero-Trust Privacy & Configurability:** Uploaded files live strictly outside Apache `htdocs` with vault paths/checksums stored in `documents`; full 12-digit Aadhaar numbers are prohibited by masking constraints/triggers; QR payloads contain opaque UUID/HMAC digests rather than PII; and configurable business classifications use lookup tables (`visitor_categories`, `visit_purposes`, `document_types`, `campus_gates`, `system_settings`) rather than rigid PostgreSQL `ENUM` types.

---

## 2. Database Design Principles

| Principle | Implementation in `evisitor_db` |
| :--- | :--- |
| **3NF / BCNF Normalization** | Eliminates transitive dependencies and column duplication (e.g., unifying `Applicant`, `Actual Litigant`, and `Others` identities in `visitor_persons` with distinct role FKs on `visitor_applications`, and isolating category-specific attributes in `litigant_application_details` and `others_application_details`). |
| **Lookup Tables Over Rigid DB Enums** | Business-configurable categories, purposes, permitted document types, gates, roles, and permissions live in normalized reference tables so Admins/Mentors can evolve rules safely without `ALTER TYPE` DDL migrations. Fixed technical state machines use narrow `CHECK` constraints. |
| **UUID + Bigserial Hybrid Keys** | Operational/external-facing entities (`users`, `visitor_applications`, `visitor_passes`, `campus_movements`, `documents`) use `UUID` (`gen_random_uuid()`) to prevent enumeration/IDOR guessing. High-volume append-only audit trails (`audit_logs`) use `BIGSERIAL` PK for compact chronological B-tree clustering alongside a `UUID` external reference. |
| **Explicit Date vs. Timestamp Separation** | Calendar business dates (`requested_visit_date`, `official_hearing_date`, `valid_from_date`) use `DATE`; wall-clock gate schedule limits use `TIME`; real operational events (`entry_at`, `exit_at`, `scanned_at`, `occurred_at`) use `TIMESTAMPTZ`. |
| **Strict Referential Integrity** | All cross-entity references enforce explicit `FOREIGN KEY` constraints (`ON DELETE RESTRICT` by default on transactional/audit data to prevent accidental history loss). |
| **Restrained JSONB Usage** | JSONB is restricted strictly to genuinely variable snapshots/diffs (`official_snapshot_jsonb`, `extracted_payload_jsonb`, `old_state_jsonb`, `new_state_jsonb`, `template_data_jsonb`), never replacing relational keys or queried operational fields. |

---

## 3. Entity Identification & 9 Domain Architecture

### Domain A: Identity, RBAC & Session Security (`M-8`, `M-18`, `M-19`, `M-23`)
- **`roles`**, **`permissions`**, **`role_permissions`**: Extensible Role-Based Access Control supporting `ADMIN`, `POLICE`, `EMPLOYEE`, and future Admin/Employee tiers (`Q-005`, `Q-034`).
- **`users`**: Unified authentication credentials, lockouts, `session_version` for immediate session invalidation, and `account_status`.
- **`user_roles`**: Maps users to roles cleanly (many-to-many).
- **`user_sessions`**: Tracks active hashed session tokens and Police officer active shift gate (`active_gate_id`).
- **`account_verifications`**: Immutable approval/rejection/suspension decision trail for both Police (`M-19`) and Employee (`M-18`) accounts.

### Domain B: Staff Profiles (`M-8`, `M-18`, `M-19`)
- **`police_profiles`**: Officer badge number, rank, station/unit, assigned gate, optional service document FK, and verification summary.
- **`employee_profiles`**: Employee code, designation, department, authorization doc reference, mandatory `auth_document_id` FK (`M-18`), and manual original-document verification flag.

### Domain C: Configurable Business Reference Tables (`M-2`–`M-5`, `M-22`)
- **`visitor_categories`**: Primary groups (`LITIGANT`, `OTHERS`) and 5 `Others` subcategories, driving approval gating (`requires_admin_approval`), CNR requirements, and active flags.
- **`visit_purposes`**: `Case Hearing`, `Advocate Visit`, `Other Legitimate`, plus `Others` visit purposes, driving official hearing-date matching rules.
- **`document_types`**: Permitted government IDs (`Masked Aadhaar`, `Bank Passbook`, etc.) and staff authorization docs, capturing OCR & Aadhaar-masking policies.
- **`campus_gates`**: Authoritative registry of physical campus gates managed in `M-22`.

### Domain D: Visitor Registration, Person Separation & Case Data (`M-3`, `M-4`, `M-7`, `M-14`, `M-24`)
- **`visitor_persons`**: Normalized identity entity storing personal attributes (`full_name`, `mobile_number`, `email`, `gender`, `dob`, `address`, masked ID) **once per person role** without duplicating columns.
- **`visitor_applications`**: Central intake record carrying `reference_number`, category/purpose FKs, `application_mode` (`SELF` vs. `ON_BEHALF`), **three distinct FKs to `visitor_persons`**: `applicant_person_id`, `actual_visitor_person_id`, and `pass_holder_person_id`, plus approval status (`SUBMITTED`, `UNDER_VERIFICATION`, `APPROVED`, `REJECTED`, `PASS_GENERATED`).
- **`litigant_application_details`**: 1:0..1 subtype extension for `M-3` (`relationship_to_litigant`, `on_behalf_reason`, `is_litigant_in_custody`, `advocate_name`, `advocate_bar_id`).
- **`others_application_details`**: 1:0..1 subtype extension for `M-4` (Observer case/court details, Witness summons, Companion primary witness link, Visiting Police badge/unit).
- **`application_status_history`**: Full chronological status transition log powering `M-7` timelines.
- **`case_records`**: Stores CNR lookup snapshots (`M-24`) vs. unverified manual fallback fields, enforcing `is_officially_verified = FALSE` via DB `CHECK` constraint whenever manual fallback is used.

### Domain E: Supporting Documents & OCR Governance (`M-5`, `M-17`, `M-18`, `M-25`)
- **`documents`**: Non-webroot file-vault metadata (`storage_relative_path`, `mime_type`, `file_size_bytes`, `sha256_checksum`, `verification_status`, purge state), linked via real nullable FKs to `visitor_applications` and `visitor_persons` (plus referenced by `employee_profiles` and `police_profiles`).
- **`document_access_logs`**: Restricted access audit trail recording every stream view, verification, or purge (`M-17`).
- **`ocr_jobs`**: Extracted masked fields, confidence score, raw-Aadhaar detection alert, and DB-enforced `is_authenticity_proof = FALSE`.
- **`ocr_reviews`**: Records visitor review & manual corrections of OCR values (`M-5`).

### Domain F: Pass Generation & Lifecycle (`M-6`, `M-14`, `M-26`)
- **`visitor_passes`**: Unique `pass_number`, opaque `qr_token_id` + `qr_token_hash` (zero PII), configurable validity date/time window, `allow_reentry` snapshot, `pass_status`, revocation fields, and a **partial unique index allowing at most one `ACTIVE` pass per application**.
- **`pass_status_history`**: Tracks pass creation, activation, usage, expiry, cancellation, and revocation.
- **`pass_downloads`**: Tracks visitor downloads/prints without regenerating duplicate passes.

### Domain G: Gate Verification, Campus Occupancy & Corrections (`M-9`–`M-12`, `M-15`, `M-16`, `M-26`)
- **`campus_movements`**: Tracks confirmed campus stays (`INSIDE` -> `EXITED` or `MANUALLY_CLOSED`). A visitor is inside campus iff `exit_at IS NULL`. **Partial unique indexes** prevent simultaneous conflicting active `IN` rows for the same pass or pass holder.
- **`scan_logs`**: Immutable ledger of **all** gate scan attempts (both `SUCCESS` and `FAILED` + exact failure code), tightly scoped per officer (`M-12`) or viewable globally by Admin (`M-16`).
- **`occupancy_corrections`**: Dedicated Admin manual exit correction record (`M-15`) preserving the original `entry_at` and enforcing mandatory reason code and justification.

### Domain H: Governance, Settings & Immutable Audit Trail (`M-21`, `M-22`)
- **`system_settings`** & **`system_setting_history`**: Configurable `M-6` pass rules, campus hours, security/OCR/CNR policies, locked invariants, and change history.
- **`audit_logs`**: Platform-wide append-only immutable security & compliance ledger.

### Domain I: Supporting Core Services (`M-23`, `M-24`, `M-27`, `M-28`)
- **`notifications`** & **`notification_attempts`**: Decoupled non-blocking notification dispatch and retry logs.
- **`integration_logs`**: Latency/error/outage logs for CNR (`M-24`), OCR (`M-25`), and notification gateways (`M-27`).
- **`security_rate_limits`**: Persistent brute-force and public endpoint throttling buckets.

---

## 4. Key Relationship & Normalization Decisions

1. **Separated Applicant vs. Actual Litigant Without Duplication:**  
   Instead of duplicating `full_name`, `mobile`, `gender`, `dob`, `address`, and `gov_id_masked_number` across separate `applicants`, `actual_litigants`, and `visitor_profiles` tables, **`visitor_persons`** normalizes all person attributes once, while **`visitor_applications`** holds explicit FKs (`applicant_person_id`, `actual_visitor_person_id`, `pass_holder_person_id`). A `CHECK` constraint guarantees `applicant_person_id <> actual_visitor_person_id` in `ON_BEHALF` mode and `applicant_person_id = actual_visitor_person_id` in `SELF` mode.
2. **Subtype Extension Tables (`1:0..1`):**  
   Litigant-specific fields (`advocate_name`, `on_behalf_reason`, `is_litigant_in_custody`) live in `litigant_application_details`, and Others-specific fields (Observer courtroom, Witness summons, Companion primary witness, Police visitor badge) live in `others_application_details`. This eliminates dozens of nullable unrelated columns on `visitor_applications`.
3. **Individual Companion Passes:**  
   Each `Witness Companion` receives their own `visitor_persons` row, `visitor_applications` row, `visitor_passes` row, and `campus_movements` row so perimeter occupancy counts every physical entrant accurately.
4. **Data Ownership Summary:**
   - **Public Visitor Sessions (`M-2`–`M-7`):** Create `visitor_persons`, `visitor_applications`, subtype details, `case_records`, `documents`, `ocr_jobs`, `ocr_reviews`, `pass_downloads`. Read-only access to `visitor_categories`, `visit_purposes`, `document_types`, public-safe `system_settings`, and own `M-7` tracking rows.
   - **Police Role (`M-8`–`M-12`):** Manages own `user_sessions`/`police_profiles` password/gate selection; inserts `campus_movements` (`IN`), updates `campus_movements` (`OUT`), inserts `scan_logs`; reads `scan_logs` strictly filtered by `officer_user_id = current_user_id`.
   - **Admin Role (`M-13`–`M-22`):** Manages approvals (`visitor_applications`, `account_verifications`, `documents`), pass revocations (`visitor_passes`), manual occupancy corrections (`occupancy_corrections` + `campus_movements`), `campus_gates`, `system_settings`; read-only access to `audit_logs`, `scan_logs` (all officers), and `integration_logs`.
   - **Database Core (`M-28`):** Enforces `audit_logs` immutability via `REVOKE UPDATE, DELETE` and protective triggers.
