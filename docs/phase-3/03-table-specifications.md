# Deliverable 3: Complete Table and Column Specifications (`evisitor_db`)

**Document ID:** `CVMS-P3-DEL-03`  
**Total Tables Documented:** 34 Tables (100% alignment with `database/schema.sql`)

---

## Domain A: Identity, RBAC & Sessions (`M-8`, `M-18`, `M-19`, `M-23`)

### 1. `roles`
**Why Needed:** Defines configurable staff roles (`ADMIN`, `POLICE`, `EMPLOYEE`, and extensible tiers per `Q-005`/`Q-034`) without rigid database enums.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `role_id` | `SMALLSERIAL` | `NOT NULL` | Auto-inc | `PK` | Surrogate primary key |
| `role_code` | `VARCHAR(40)` | `NOT NULL` | — | `UNIQUE` | Stable machine code (`ADMIN`, `POLICE`, `EMPLOYEE`) |
| `role_name` | `VARCHAR(100)` | `NOT NULL` | — | — | Human-readable role title |
| `description` | `TEXT` | `NULL` | — | — | Scope and operational role summary |
| `is_system_locked` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Prevents accidental deletion of core roles |
| `is_active` | `BOOLEAN` | `NOT NULL` | `TRUE` | — | Controls role availability |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Creation timestamp |

### 2. `permissions`
**Why Needed:** Granular capability registry mapped to modules `M-1`–`M-28` so fine-grained employee/admin privileges (`Q-005`, `Q-034`) can be granted cleanly.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `permission_id` | `SERIAL` | `NOT NULL` | Auto-inc | `PK` | Surrogate primary key |
| `permission_code` | `VARCHAR(80)` | `NOT NULL` | — | `UNIQUE` | Capability key (e.g., `gate.scan.execute`, `occupancy.correct`) |
| `module_code` | `VARCHAR(10)` | `NOT NULL` | — | — | Owning module (`M-9`, `M-15`, etc.) |
| `description` | `TEXT` | `NOT NULL` | — | — | Permission description |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Creation timestamp |

### 3. `role_permissions`
**Why Needed:** Resolves many-to-many assignment between `roles` and `permissions`.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `role_id` | `SMALLINT` | `NOT NULL` | — | `PK (1)`, `FK -> roles(role_id) ON DELETE CASCADE` | Target role |
| `permission_id` | `INTEGER` | `NOT NULL` | — | `PK (2)`, `FK -> permissions(permission_id) ON DELETE CASCADE` | Granted permission |
| `granted_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Assignment timestamp |

### 4. `users`
**Why Needed:** Central staff authentication store (`Admin`, `Police`, `Employee`), maintaining hashed credentials, account activation status, brute-force locks, and `session_version` for immediate mid-shift session revocation.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `user_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Non-enumerable staff user ID |
| `email` | `VARCHAR(255)` | `NOT NULL` | — | `UNIQUE` | Official email address |
| `login_identifier` | `VARCHAR(100)` | `NOT NULL` | — | `UNIQUE` | Badge number, Employee code, or Admin username |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | — | `CHECK (length(password_hash) >= 40)` | Argon2id/bcrypt hash (`M-23`); never plaintext |
| `full_name` | `VARCHAR(150)` | `NOT NULL` | — | — | Staff member full legal name |
| `mobile_number` | `VARCHAR(20)` | `NULL` | — | — | Contact phone number |
| `account_status` | `VARCHAR(30)` | `NOT NULL` | `'PENDING_VERIFICATION'` | `CHECK IN ('PENDING_VERIFICATION','ACTIVE','REJECTED','SUSPENDED','DEACTIVATED')` | Governs login eligibility (`ACTIVE` required) |
| `failed_login_attempts` | `SMALLINT` | `NOT NULL` | `0` | `CHECK (failed_login_attempts >= 0)` | Brute-force counter (`M-23`) |
| `locked_until` | `TIMESTAMPTZ` | `NULL` | — | — | Temporary lockout expiry |
| `session_version` | `INTEGER` | `NOT NULL` | `1` | `CHECK (session_version >= 1)` | Incremented on suspend/password change to kill active sessions |
| `password_changed_at` | `TIMESTAMPTZ` | `NULL` | — | — | Last password update timestamp |
| `last_login_at` | `TIMESTAMPTZ` | `NULL` | — | — | Last successful authentication timestamp |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Registration timestamp |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Auto-updated modification timestamp |

### 5. `user_roles`
**Why Needed:** Bridges `users` and `roles` cleanly, enabling multi-role or future tiered Admin/Employee privileges without modifying `users`.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `user_id` | `UUID` | `NOT NULL` | — | `PK (1)`, `FK -> users(user_id) ON DELETE CASCADE` | Target staff user |
| `role_id` | `SMALLINT` | `NOT NULL` | — | `PK (2)`, `FK -> roles(role_id) ON DELETE RESTRICT` | Assigned role |
| `is_primary` | `BOOLEAN` | `NOT NULL` | `TRUE` | — | Marks primary portal role |
| `assigned_by_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Admin who assigned role (NULL on seed/self-reg) |
| `assigned_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Assignment timestamp |

### 6. `campus_gates` *(Reference Entity Created Before `user_sessions`)*
**Why Needed:** Stores Admin-configured physical campus perimeter gates used by Police shift terminals (`M-8`–`M-11`) and reporting (`M-16`, `M-20`).

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `gate_id` | `SERIAL` | `NOT NULL` | Auto-inc | `PK` | Gate identifier |
| `gate_code` | `VARCHAR(30)` | `NOT NULL` | — | `UNIQUE` | Short code (e.g., `GATE_MAIN_1`) |
| `gate_name` | `VARCHAR(100)` | `NOT NULL` | — | — | Human-readable gate title |
| `location_description` | `VARCHAR(255)` | `NULL` | — | — | Physical perimeter checkpoint description |
| `is_active` | `BOOLEAN` | `NOT NULL` | `TRUE` | — | Whether gate can be selected for scans |
| `created_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Creating Administrator |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Creation timestamp |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Modification timestamp |

### 7. `user_sessions`
**Why Needed:** Persists authenticated session digests, idle timeouts, Police active shift gate selection (`M-8`), and instant server-side revocation (`M-19`, `M-23`).

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `session_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Session identifier |
| `session_token_hash` | `CHAR(64)` | `NOT NULL` | — | `UNIQUE` | SHA-256 digest of session token |
| `user_id` | `UUID` | `NOT NULL` | — | `FK -> users(user_id) ON DELETE CASCADE` | Authenticated user |
| `active_gate_id` | `INTEGER` | `NULL` | — | `FK -> campus_gates(gate_id) ON DELETE SET NULL` | Active checkpoint chosen by Police officer (`M-8`) |
| `ip_address` | `INET` | `NULL` | — | — | Client IP at login |
| `user_agent_hash` | `CHAR(64)` | `NULL` | — | — | Hashed browser User-Agent fingerprint |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Login timestamp |
| `last_activity_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Updated per request for idle timeout |
| `expires_at` | `TIMESTAMPTZ` | `NOT NULL` | — | `CHECK (expires_at > created_at)` | Absolute session expiration |
| `revoked_at` | `TIMESTAMPTZ` | `NULL` | — | — | Explicit logout or Admin suspension kill timestamp |
| `revocation_reason` | `VARCHAR(100)` | `NULL` | — | — | `USER_LOGOUT`, `ADMIN_SUSPENDED`, `IDLE_TIMEOUT`, `PASSWORD_RESET` |

### 8. `account_verifications`
**Why Needed:** Stores every Admin verification, approval, rejection, suspension, or reactivation decision for both Police (`M-8`/`M-19`) and Employee (`M-18`) accounts without losing historical review cycles.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `verification_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Decision record key |
| `target_user_id` | `UUID` | `NOT NULL` | — | `FK -> users(user_id) ON DELETE CASCADE` | Officer or Employee account under review |
| `account_type` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('POLICE','EMPLOYEE')` | Staff account category |
| `decision_status` | `VARCHAR(30)` | `NOT NULL` | — | `CHECK IN ('SUBMITTED','UNDER_VERIFICATION','APPROVED','REJECTED','SUSPENDED','REACTIVATED','DEACTIVATED')` | Lifecycle state transition |
| `reviewed_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Reviewing Admin (`NULL` only for initial `SUBMITTED` entry) |
| `original_doc_verified` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Admin confirmation of original organizational doc (`M-18`) |
| `decision_reason` | `TEXT` | `NULL` | — | — | Mandatory justification for Reject/Suspend/Deactivate |
| `internal_notes` | `TEXT` | `NULL` | — | — | Internal Admin notes |
| `decided_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Authoritative decision timestamp |

---

## Domain B: Configurable Reference Lookup Tables (`M-2`–`M-5`, `M-22`)

### 9. `visitor_categories`
**Why Needed:** Replaces rigid DB enums for visitor primary categories and `Others` subcategories, carrying configurable approval and CNR flags.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `category_id` | `SMALLSERIAL` | `NOT NULL` | Auto-inc | `PK` | Surrogate key |
| `category_code` | `VARCHAR(40)` | `NOT NULL` | — | `UNIQUE` | `LITIGANT`, `OTHERS_WITNESS`, `OTHERS_WITNESS_COMPANION`, `OTHERS_POLICE`, `OTHERS_COURT_ATTENDEE`, `OTHERS_COURT_OBSERVER` |
| `primary_group` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('LITIGANT','OTHERS')` | Primary classification (`M-2`) |
| `display_name` | `VARCHAR(120)` | `NOT NULL` | — | — | UI display title |
| `requires_admin_approval` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | `TRUE` for `OTHERS_COURT_OBSERVER`; configurable for others |
| `requires_case_details` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | `TRUE` for `LITIGANT` and `OTHERS_COURT_OBSERVER` |
| `requires_cnr` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | `TRUE` for `LITIGANT` (`M-3`) |
| `is_active` | `BOOLEAN` | `NOT NULL` | `TRUE` | — | Toggle availability on `M-2` |
| `sort_order` | `SMALLINT` | `NOT NULL` | `0` | — | UI ordering |

### 10. `visit_purposes`
**Why Needed:** Configures `Litigant` (`Case Hearing`, `Advocate Visit`, `Other Legitimate`) and `Others` visit purposes alongside official hearing-date validation flags.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `purpose_id` | `SMALLSERIAL` | `NOT NULL` | Auto-inc | `PK` | Surrogate key |
| `purpose_code` | `VARCHAR(40)` | `NOT NULL` | — | `UNIQUE` | `CASE_HEARING`, `ADVOCATE_VISIT`, `OTHER_LEGITIMATE`, `COURT_OBSERVATION`, etc. |
| `applicable_group` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('LITIGANT','OTHERS','BOTH')` | Category applicability |
| `display_name` | `VARCHAR(120)` | `NOT NULL` | — | — | UI label |
| `requires_official_hearing_date_match` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Enforces official CNR date lock (`TRUE` for `CASE_HEARING`) |
| `requires_admin_approval` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Configurable rule override (`Q-012`, `Q-014`) |
| `is_active` | `BOOLEAN` | `NOT NULL` | `TRUE` | — | Enables/disables option |

### 11. `document_types`
**Why Needed:** Governs accepted government IDs (`Masked Aadhaar`, `Bank Passbook`, etc.) and staff authorization docs without DB enum locks.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `doc_type_id` | `SMALLSERIAL` | `NOT NULL` | Auto-inc | `PK` | Surrogate key |
| `doc_type_code` | `VARCHAR(40)` | `NOT NULL` | — | `UNIQUE` | `MASKED_AADHAAR`, `BANK_PASSBOOK`, `VOTER_ID`, `DRIVING_LICENSE`, `PASSPORT`, `PAN_CARD`, `OTHER_GOV_ID`, `ORG_AUTHORIZATION_DOC`, `POLICE_SERVICE_ID` |
| `display_name` | `VARCHAR(120)` | `NOT NULL` | — | — | UI dropdown label |
| `doc_scope` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('VISITOR','EMPLOYEE','POLICE','ANY')` | Portal context scope |
| `supports_ocr` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Triggers `M-25` OCR extraction when uploaded |
| `aadhaar_masking_required` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Enforces 12-digit unmasked Aadhaar safeguard |
| `is_active` | `BOOLEAN` | `NOT NULL` | `TRUE` | — | Active availability |

---

## Domain C: Visitor Registration, Person Separation & Case Data (`M-3`, `M-4`, `M-7`, `M-24`)

### 12. `visitor_persons`
**Why Needed:** Stores individual personal identity records once per role (`Applicant`, `Actual Litigant`, `Others Visitor`, `Witness Companion`), avoiding duplicate columns across separate applicant/litigant/visitor tables while ensuring full identity separation.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `person_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Unique person identity instance |
| `full_name` | `VARCHAR(150)` | `NOT NULL` | — | — | Person full name |
| `mobile_number` | `VARCHAR(20)` | `NULL` | — | — | Nullable only when actual arrested/incapacitated litigant lacks personal phone |
| `email` | `VARCHAR(255)` | `NULL` | — | — | Optional email for notifications |
| `gender` | `VARCHAR(30)` | `NULL` | — | — | Gender |
| `date_of_birth` | `DATE` | `NULL` | — | — | Calendar date of birth |
| `age_years` | `SMALLINT` | `NULL` | — | `CHECK (age_years IS NULL OR (age_years >= 0 AND age_years <= 125))` | Age when exact DOB not given |
| `address_text` | `TEXT` | `NULL` | — | — | Residential/custody address |
| `doc_type_id` | `SMALLINT` | `NULL` | — | `FK -> document_types(doc_type_id) ON DELETE RESTRICT` | Presented ID document classification |
| `gov_id_masked_number` | `VARCHAR(40)` | `NULL` | — | Trigger-checked against raw Aadhaar | Masked ID representation (`XXXX-XXXX-4821`); **never raw 12-digit Aadhaar** |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Record creation timestamp |

### 13. `visitor_applications`
**Why Needed:** Core registration entity linking category, purpose, `Applicant`, `Actual Visitor`, `Pass Holder`, approval requirement, and `M-7` status tracking.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `application_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Application UUID |
| `reference_number` | `VARCHAR(40)` | `NOT NULL` | — | `UNIQUE` | Non-sequential random tracking reference (`CVMS-REF-...`) |
| `category_id` | `SMALLINT` | `NOT NULL` | — | `FK -> visitor_categories(category_id) ON DELETE RESTRICT` | Selected category/subcategory |
| `purpose_id` | `SMALLINT` | `NOT NULL` | — | `FK -> visit_purposes(purpose_id) ON DELETE RESTRICT` | Visit purpose |
| `application_mode` | `VARCHAR(20)` | `NOT NULL` | `'SELF'` | `CHECK IN ('SELF','ON_BEHALF')` | Personal vs. proxy submission (`M-3`) |
| `applicant_person_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_persons(person_id) ON DELETE RESTRICT` | Person submitting application |
| `actual_visitor_person_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_persons(person_id) ON DELETE RESTRICT` | Actual litigant or visitor (`<> applicant` when `ON_BEHALF`) |
| `pass_holder_person_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_persons(person_id) ON DELETE RESTRICT` | Physical campus entrant carrying QR (`Q-008`) |
| `requested_visit_date` | `DATE` | `NOT NULL` | — | — | Requested calendar visit date |
| `purpose_description` | `TEXT` | `NULL` | — | — | Detailed purpose statement (compulsory for Observer & Other Legitimate) |
| `requires_admin_approval` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Determines whether `M-7` / `M-14` Admin gate applies |
| `workflow_status` | `VARCHAR(30)` | `NOT NULL` | `'SUBMITTED'` | `CHECK IN ('SUBMITTED','UNDER_VERIFICATION','APPROVED','REJECTED','PASS_GENERATED')` | Exact 5-state lifecycle (`M-7`) |
| `declaration_accepted` | `BOOLEAN` | `NOT NULL` | `FALSE` | `CHECK (declaration_accepted = TRUE)` | Confirms visitor declaration acceptance (`VP-12`) |
| `reviewed_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Reviewing Admin |
| `reviewed_at` | `TIMESTAMPTZ` | `NULL` | — | — | Decision timestamp |
| `public_rejection_reason` | `TEXT` | `NULL` | — | — | Non-sensitive rejection reason visible in `M-7` |
| `internal_admin_notes` | `TEXT` | `NULL` | — | — | Confidential Admin notes (never shown in `M-7`) |
| `submitted_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Submission timestamp |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Auto-updated timestamp |
| *(Table Constraints)* | — | — | — | `CHECK` mode vs person IDs; `CHECK (pass_holder_person_id IN (applicant_person_id, actual_visitor_person_id))` | Guarantees `ON_BEHALF` separation & valid pass holder |

### 14. `litigant_application_details`
**Why Needed:** `1:0..1` subtype extension holding Litigant-specific (`M-3`) proxy relationship, custody flag, party role, and Advocate Visit attributes cleanly off `visitor_applications`.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `application_id` | `UUID` | `NOT NULL` | — | `PK`, `FK -> visitor_applications(application_id) ON DELETE CASCADE` | Parent litigant application |
| `relationship_to_litigant` | `VARCHAR(80)` | `NULL` | — | — | Required when `ON_BEHALF` (`Spouse`, `Legal Guardian`, etc.) |
| `on_behalf_reason` | `VARCHAR(50)` | `NULL` | — | `CHECK (on_behalf_reason IS NULL OR on_behalf_reason IN ('ARRESTED_IN_CUSTODY','HOSPITALIZED_INCAPACITATED','ELDERLY_MINOR_UNABLE','OTHER'))` | Proxy reason (`M-3`) |
| `on_behalf_notes` | `TEXT` | `NULL` | — | — | Additional context when `OTHER` |
| `is_litigant_in_custody` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Marks arrested/custody litigant scenario |
| `litigant_party_role` | `VARCHAR(40)` | `NOT NULL` | — | `CHECK IN ('PETITIONER','RESPONDENT','COMPLAINANT','ACCUSED','OTHER')` | Case party position |
| `advocate_name` | `VARCHAR(150)` | `NULL` | — | — | Required for `ADVOCATE_VISIT` |
| `advocate_bar_id` | `VARCHAR(60)` | `NULL` | — | — | Optional Bar Council enrollment ID |
| `meeting_purpose_notes` | `TEXT` | `NULL` | — | — | Advocate consultation notes |

### 15. `others_application_details`
**Why Needed:** `1:0..1` subtype extension capturing subcategory-specific metadata (`M-4`) for Court Observers, Witnesses, Companions, and Visiting Police without polluting Litigant rows.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `application_id` | `UUID` | `NOT NULL` | — | `PK`, `FK -> visitor_applications(application_id) ON DELETE CASCADE` | Parent Others application |
| `observer_case_ref` | `VARCHAR(100)` | `NULL` | — | — | Compulsory case reference for Court Proceedings Observers |
| `observer_court_name` | `VARCHAR(150)` | `NULL` | — | — | Compulsory court/hall for Observers |
| `observer_party_context` | `TEXT` | `NULL` | — | — | Party/case context for Observers |
| `witness_summons_ref` | `VARCHAR(100)` | `NULL` | — | — | Summons reference for Witness (`Q-015`) |
| `witness_court_name` | `VARCHAR(150)` | `NULL` | — | — | Court summoning witness |
| `primary_witness_name` | `VARCHAR(150)` | `NULL` | — | — | Linked witness name for Witness Companion (`Q-016`) |
| `primary_witness_ref` | `VARCHAR(80)` | `NULL` | — | — | Primary witness mobile/pass ref |
| `companion_relationship` | `VARCHAR(80)` | `NULL` | — | — | Relationship of companion to witness |
| `visiting_police_badge_no` | `VARCHAR(60)` | `NULL` | — | — | Badge ID for `Others -> Police` visitor |
| `visiting_police_unit` | `VARCHAR(150)` | `NULL` | — | — | Police station/unit of visiting officer |
| `visiting_police_duty_ref` | `VARCHAR(100)` | `NULL` | — | — | Duty/escort/warrant ref (`Q-004`) |

### 16. `application_status_history`
**Why Needed:** Immutable timeline of application transitions (`Submitted` -> `Under Verification` -> `Approved` / `Rejected` -> `Pass Generated`) powering `M-7` and `M-14`.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `status_history_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | History entry UUID |
| `application_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_applications(application_id) ON DELETE CASCADE` | Target application |
| `from_status` | `VARCHAR(30)` | `NULL` | — | — | Previous workflow status (`NULL` on initial submission) |
| `to_status` | `VARCHAR(30)` | `NOT NULL` | — | `CHECK IN ('SUBMITTED','UNDER_VERIFICATION','APPROVED','REJECTED','PASS_GENERATED')` | New workflow status |
| `changed_by_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Acting Admin (`NULL` for system/visitor submission) |
| `change_note` | `TEXT` | `NULL` | — | — | Reason/comment attached to transition |
| `changed_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Exact transition timestamp |

### 17. `case_records`
**Why Needed:** Preserves authoritative CNR verification snapshots (`M-24`) separately from manual fallback inputs (`M-3`), enforcing at the database layer that manually entered cases can **never** carry `is_officially_verified = TRUE`.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `case_record_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Case verification record UUID |
| `application_id` | `UUID` | `NOT NULL` | — | `UNIQUE`, `FK -> visitor_applications(application_id) ON DELETE CASCADE` | `1:0..1` linked application |
| `cnr_number` | `VARCHAR(20)` | `NULL` | — | — | Case Number Record (`M-3`, optional Observer `Q-017`) |
| `lookup_outcome` | `VARCHAR(30)` | `NOT NULL` | — | `CHECK IN ('FOUND_VERIFIED','MANUAL_FALLBACK_UNAVAILABLE','OBSERVER_MANUAL')` | Distinguishes official retrieval vs. fallback |
| `is_officially_verified` | `BOOLEAN` | `NOT NULL` | `FALSE` | `CHECK` paired with `lookup_outcome` | **Always `FALSE` unless `FOUND_VERIFIED`** |
| `official_case_number` | `VARCHAR(100)` | `NULL` | — | — | Official case number from `M-24` |
| `official_case_title` | `VARCHAR(255)` | `NULL` | — | — | Official petitioner vs. respondent title |
| `official_court_name` | `VARCHAR(200)` | `NULL` | — | — | Official court establishment name |
| `official_petitioner` | `TEXT` | `NULL` | — | — | Official petitioner(s) |
| `official_respondent` | `TEXT` | `NULL` | — | — | Official respondent(s) |
| `official_case_stage` | `VARCHAR(120)` | `NULL` | — | — | Official case stage |
| `official_case_status` | `VARCHAR(60)` | `NULL` | — | — | `PENDING`, `DISPOSED`, etc. |
| `official_hearing_date` | `DATE` | `NULL` | — | — | Authoritative scheduled hearing date (`BR-008`) |
| `official_snapshot_jsonb` | `JSONB` | `NULL` | — | — | Raw verified court response snapshot at submission |
| `official_fetched_at` | `TIMESTAMPTZ` | `NULL` | — | — | Timestamp of `M-24` fetch |
| `manual_case_number` | `VARCHAR(100)` | `NULL` | — | — | Manual fallback case number |
| `manual_court_name` | `VARCHAR(200)` | `NULL` | — | — | Manual fallback court name |
| `manual_party_names` | `TEXT` | `NULL` | — | — | Manual fallback party names |
| `manual_case_stage` | `VARCHAR(120)` | `NULL` | — | — | Manual fallback stage |
| `manual_hearing_date` | `DATE` | `NULL` | — | — | Visitor-entered hearing date (unverified) |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Creation timestamp |

---

## Domain D: Supporting Documents, OCR & Staff Profiles (`M-5`, `M-8`, `M-17`, `M-18`, `M-19`, `M-25`)

### 18. `documents`
**Why Needed:** Stores non-webroot file-vault paths, SHA-256 checksums, verification status, and purge lifecycle for Visitor government IDs, Employee original authorization documents (`M-18`), and optional Police service documents without storing raw binaries in PostgreSQL.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `document_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Document metadata UUID |
| `application_id` | `UUID` | `NULL` | — | `FK -> visitor_applications(application_id) ON DELETE CASCADE` | Linked visitor application (NULL for staff docs) |
| `person_id` | `UUID` | `NULL` | — | `FK -> visitor_persons(person_id) ON DELETE RESTRICT` | Person whose ID is uploaded (`Applicant` vs `Litigant`) |
| `uploaded_by_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Linked staff registrant if uploaded by Police/Employee |
| `doc_type_id` | `SMALLINT` | `NOT NULL` | — | `FK -> document_types(doc_type_id) ON DELETE RESTRICT` | Document type lookup |
| `original_filename_sanitized` | `VARCHAR(255)` | `NOT NULL` | — | — | Sanitized display filename only (never used on disk) |
| `storage_relative_path` | `VARCHAR(500)` | `NOT NULL` | — | `UNIQUE` | Relative UUID path inside non-webroot vault |
| `mime_type` | `VARCHAR(100)` | `NOT NULL` | — | — | Server-verified magic-byte MIME type |
| `file_size_bytes` | `INTEGER` | `NOT NULL` | — | `CHECK (file_size_bytes > 0)` | File byte length |
| `sha256_checksum` | `CHAR(64)` | `NOT NULL` | — | — | Integrity digest verified on stream (`M-17`) |
| `verification_status` | `VARCHAR(30)` | `NOT NULL` | `'PENDING'` | `CHECK IN ('PENDING','VERIFIED','REJECTED_UNCLEAR')` | Admin manual verification outcome |
| `verified_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Admin who manually inspected document |
| `verified_at` | `TIMESTAMPTZ` | `NULL` | — | — | Verification timestamp |
| `verification_notes` | `TEXT` | `NULL` | — | — | Admin inspection remarks |
| `is_purged` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Indicates binary deleted per retention rule (`Q-039`) |
| `purged_at` | `TIMESTAMPTZ` | `NULL` | — | — | Retention purge timestamp |
| `uploaded_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Upload timestamp |

### 19. `police_profiles`
**Why Needed:** `1:1` domain profile extending `users` for Police officers (`M-8`, `M-19`), storing badge number, rank, unit, gate assignment, and optional service document FK.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `police_profile_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Profile UUID |
| `user_id` | `UUID` | `NOT NULL` | — | `UNIQUE`, `FK -> users(user_id) ON DELETE CASCADE` | Linked `users` record |
| `service_badge_number` | `VARCHAR(60)` | `NOT NULL` | — | `UNIQUE` | Official Police service/buckle number |
| `rank_title` | `VARCHAR(80)` | `NOT NULL` | — | — | Officer rank |
| `station_or_unit` | `VARCHAR(150)` | `NOT NULL` | — | — | Police station or court security platoon |
| `assigned_gate_id` | `INTEGER` | `NULL` | — | `FK -> campus_gates(gate_id) ON DELETE SET NULL` | Admin-assigned gate (`Q-025`) |
| `service_doc_id` | `UUID` | `NULL` | — | `FK -> documents(document_id) ON DELETE SET NULL` | Optional service ID document (`Q-024`) |
| `verification_status` | `VARCHAR(30)` | `NOT NULL` | `'PENDING_VERIFICATION'` | `CHECK IN ('PENDING_VERIFICATION','APPROVED','REJECTED')` | Latest Admin verification summary |
| `verified_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Approving/rejecting Admin |
| `verified_at` | `TIMESTAMPTZ` | `NULL` | — | — | Latest verification timestamp |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Creation timestamp |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Modification timestamp |

### 20. `employee_profiles`
**Why Needed:** `1:1` domain profile extending `users` for Court Employees (`M-18`), strictly mandating `auth_document_id` (original organizational authorization document) and Admin manual verification tracking.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `employee_profile_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Profile UUID |
| `user_id` | `UUID` | `NOT NULL` | — | `UNIQUE`, `FK -> users(user_id) ON DELETE CASCADE` | Linked `users` record |
| `employee_code` | `VARCHAR(60)` | `NOT NULL` | — | `UNIQUE` | Organizational Employee ID |
| `designation` | `VARCHAR(100)` | `NOT NULL` | — | — | Official job title/designation |
| `department_unit` | `VARCHAR(150)` | `NOT NULL` | — | — | Court section/department |
| `auth_doc_ref_number` | `VARCHAR(100)` | `NOT NULL` | — | — | Authorization letter reference number |
| `auth_document_id` | `UUID` | `NOT NULL` | — | `FK -> documents(document_id) ON DELETE RESTRICT` | Compulsory original organizational authorization doc (`M-18`) |
| `original_doc_verified` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Checked manually by Admin prior to approval |
| `verification_status` | `VARCHAR(30)` | `NOT NULL` | `'PENDING_VERIFICATION'` | `CHECK IN ('PENDING_VERIFICATION','APPROVED','REJECTED')` | Verification outcome |
| `verified_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Verifying Admin |
| `verified_at` | `TIMESTAMPTZ` | `NULL` | — | — | Verification timestamp |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Creation timestamp |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Modification timestamp |

### 21. `document_access_logs`
**Why Needed:** Dedicated `M-17` access log tracking every secure stream view, download, verification, and retention purge per document.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `access_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Access log UUID |
| `document_id` | `UUID` | `NOT NULL` | — | `FK -> documents(document_id) ON DELETE RESTRICT` | Accessed document |
| `accessed_by_user_id` | `UUID` | `NOT NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Staff member accessing file |
| `access_action` | `VARCHAR(30)` | `NOT NULL` | — | `CHECK IN ('VIEW_STREAM','DOWNLOAD_STREAM','VERIFY','REJECT_UNCLEAR','PURGE')` | Action performed |
| `ip_address` | `INET` | `NULL` | — | — | Client IP |
| `accessed_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Access timestamp |

### 22. `ocr_jobs`
**Why Needed:** Captures OCR engine runs (`M-25`), masked extracted identity convenience fields, confidence score, raw-Aadhaar detection alert, and explicit `is_authenticity_proof = FALSE` invariant.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `ocr_job_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | OCR job UUID |
| `document_id` | `UUID` | `NOT NULL` | — | `FK -> documents(document_id) ON DELETE CASCADE` | Source uploaded document |
| `engine_name` | `VARCHAR(60)` | `NOT NULL` | — | — | Adapter identifier (e.g., `TESSERACT_WIN`, `CLOUD_OCR`) |
| `ocr_status` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('QUEUED','SUCCESS','PARTIAL','FAILED','SKIPPED')` | Extraction status |
| `confidence_score` | `NUMERIC(5,2)` | `NULL` | — | `CHECK (confidence_score IS NULL OR (confidence_score >= 0 AND confidence_score <= 100))` | Average extraction confidence percentage |
| `unmasked_aadhaar_detected` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Flags if raw 12-digit Aadhaar was encountered & masked |
| `is_authenticity_proof` | `BOOLEAN` | `NOT NULL` | `FALSE` | `CHECK (is_authenticity_proof = FALSE)` | Enforces OCR is never proof of document authenticity |
| `extracted_name` | `VARCHAR(150)` | `NULL` | — | — | Extracted full name |
| `extracted_masked_id` | `VARCHAR(40)` | `NULL` | — | Trigger-checked | Masked ID only (e.g., `XXXX-XXXX-7791`) |
| `extracted_dob_or_yob` | `VARCHAR(30)` | `NULL` | — | — | Extracted DOB / Year of Birth |
| `extracted_gender` | `VARCHAR(30)` | `NULL` | — | — | Extracted gender |
| `extracted_address` | `TEXT` | `NULL` | — | — | Extracted address (masked/sanitized) |
| `extracted_payload_jsonb` | `JSONB` | `NULL` | — | — | Sanitized structured parser payload |
| `processing_duration_ms` | `INTEGER` | `NULL` | — | — | Engine latency telemetry |
| `error_message` | `TEXT` | `NULL` | — | — | Non-PII technical failure reason |
| `processed_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Completion timestamp |

### 23. `ocr_reviews`
**Why Needed:** Tracks visitor verification and manual corrections of OCR-extracted values (`M-5`, `M-14`) so Admins compare OCR output vs. final submitted fields.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `ocr_review_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Review UUID |
| `ocr_job_id` | `UUID` | `NULL` | — | `UNIQUE`, `FK -> ocr_jobs(ocr_job_id) ON DELETE SET NULL` | Linked OCR run (`NULL` if skipped) |
| `application_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_applications(application_id) ON DELETE CASCADE` | Linked application |
| `reviewed_by_visitor` | `BOOLEAN` | `NOT NULL` | `TRUE` | `CHECK (reviewed_by_visitor = TRUE)` | Explicit visitor confirmation (`VP-11`) |
| `was_manually_corrected` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | `TRUE` if visitor altered any OCR-populated field |
| `corrected_fields_jsonb` | `JSONB` | `NULL` | — | — | Array of altered field keys |
| `final_confirmed_values_jsonb` | `JSONB` | `NOT NULL` | — | — | Final visitor-confirmed values (masked) |
| `reviewed_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Review timestamp |

---

## Domain E: Visitor Passes & Downloads (`M-6`, `M-14`, `M-26`)

### 24. `visitor_passes`
**Why Needed:** Authoritative pass lifecycle table storing unique pass references, opaque zero-PII QR token hashes, configurable validity windows, and revocation state—with a partial unique index blocking duplicate `ACTIVE` passes per application.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `pass_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Pass UUID |
| `application_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_applications(application_id) ON DELETE RESTRICT` | Partial unique index `WHERE pass_status = 'ACTIVE'` |
| `pass_holder_person_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_persons(person_id) ON DELETE RESTRICT` | Individual pass holder |
| `pass_number` | `VARCHAR(40)` | `NOT NULL` | — | `UNIQUE` | Human-readable pass ID (`CVP-YYYYMMDD-XXXXXX`) |
| `qr_token_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `UNIQUE` | Opaque non-PII QR token ID |
| `qr_token_hash` | `CHAR(64)` | `NOT NULL` | — | `UNIQUE` | SHA-256 of signed QR payload (`M-26`) |
| `qr_key_version` | `VARCHAR(16)` | `NOT NULL` | `'CVMS1'` | — | HMAC signing key generation tag |
| `issuance_mode` | `VARCHAR(30)` | `NOT NULL` | — | `CHECK IN ('AUTO_VALIDATED','ADMIN_APPROVED','ADMIN_REISSUED')` | Reflects `M-6` generation trigger |
| `valid_from_date` | `DATE` | `NOT NULL` | — | — | Start calendar date |
| `valid_until_date` | `DATE` | `NOT NULL` | — | `CHECK (valid_until_date >= valid_from_date)` | End calendar date |
| `valid_from_time` | `TIME` | `NOT NULL` | — | — | Daily entry window start |
| `valid_until_time` | `TIME` | `NOT NULL` | — | `CHECK (valid_until_time > valid_from_time)` | Daily exit/entry window end |
| `allow_reentry` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Configurable policy snapshot (`PM-003`) |
| `validity_metadata_jsonb` | `JSONB` | `NULL` | — | — | Extensible mentor policy hooks (e.g., time-slot `PM-002`) |
| `pass_status` | `VARCHAR(20)` | `NOT NULL` | `'ACTIVE'` | `CHECK IN ('ACTIVE','USED','EXPIRED','REVOKED','CANCELLED')` | Lifecycle state |
| `issued_by_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Approving Admin (`NULL` when auto-issued) |
| `issued_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Issuance timestamp |
| `revoked_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Revoking Admin |
| `revoked_at` | `TIMESTAMPTZ` | `NULL` | — | — | Revocation timestamp |
| `revocation_reason` | `TEXT` | `NULL` | — | — | Mandatory revocation explanation |

### 25. `pass_status_history`
**Why Needed:** Records all lifecycle transitions of a pass (`ACTIVE` -> `USED`, `EXPIRED`, `REVOKED`, `CANCELLED`).

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `pass_history_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | History UUID |
| `pass_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_passes(pass_id) ON DELETE CASCADE` | Target pass |
| `from_status` | `VARCHAR(20)` | `NULL` | — | — | Prior pass status (`NULL` at creation) |
| `to_status` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('ACTIVE','USED','EXPIRED','REVOKED','CANCELLED')` | Updated status |
| `changed_by_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Acting staff user (`NULL` if system/gate) |
| `reason` | `TEXT` | `NULL` | — | — | Reason for transition |
| `changed_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Timestamp |

### 26. `pass_downloads`
**Why Needed:** Tracks visitor pass downloads/prints (`M-6`, `M-7`) without creating duplicate passes on re-download.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `download_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Download event UUID |
| `pass_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_passes(pass_id) ON DELETE CASCADE` | Downloaded pass |
| `download_format` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('PDF','PNG_QR','PRINT_HTML')` | Export format (`PM-005`) |
| `access_channel` | `VARCHAR(30)` | `NOT NULL` | — | `CHECK IN ('SUBMISSION_SESSION','TRACKING_M7','ADMIN_PORTAL','EMAIL_LINK')` | Source portal flow |
| `ip_address` | `INET` | `NULL` | — | — | Client IP |
| `downloaded_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Download timestamp |

---

## Domain F: Gate Scanning, Campus Movements & Occupancy Corrections (`M-9`–`M-12`, `M-15`, `M-16`, `M-26`)

### 27. `campus_movements`
**Why Needed:** Authoritative campus-level `IN` / `OUT` occupancy ledger (`M-10`, `M-11`, `M-15`, `M-16`). Enforces zero concurrent duplicate open `IN` records via partial unique indexes and never auto-closes missing `OUT` rows.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `movement_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Movement session UUID |
| `pass_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_passes(pass_id) ON DELETE RESTRICT` | Unique partial index `WHERE exit_at IS NULL` |
| `application_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_applications(application_id) ON DELETE RESTRICT` | Linked visitor application |
| `pass_holder_person_id` | `UUID` | `NOT NULL` | — | `FK -> visitor_persons(person_id) ON DELETE RESTRICT` | Unique partial index `WHERE exit_at IS NULL` |
| `movement_status` | `VARCHAR(25)` | `NOT NULL` | `'INSIDE'` | `CHECK IN ('INSIDE','EXITED','MANUALLY_CLOSED')` | Campus occupancy state |
| `entry_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Confirmed campus `IN` timestamp |
| `entry_gate_id` | `INTEGER` | `NOT NULL` | — | `FK -> campus_gates(gate_id) ON DELETE RESTRICT` | Gate of entry |
| `entry_officer_user_id` | `UUID` | `NOT NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Police officer confirming `IN` |
| `entry_identity_verified` | `BOOLEAN` | `NOT NULL` | — | `CHECK (entry_identity_verified = TRUE)` | Physical ID verification gate (`M-10`) |
| `entry_remarks` | `TEXT` | `NULL` | — | — | Optional gate notes |
| `exit_at` | `TIMESTAMPTZ` | `NULL` | — | `CHECK (exit_at IS NULL OR exit_at >= entry_at)` | Confirmed campus `OUT` timestamp (`NULL` = still inside!) |
| `exit_gate_id` | `INTEGER` | `NULL` | — | `FK -> campus_gates(gate_id) ON DELETE RESTRICT` | Gate of exit (`NULL` if manual Admin close) |
| `exit_officer_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Police officer confirming `OUT` |
| `exit_identity_verified` | `BOOLEAN` | `NULL` | — | — | Physical ID verification at `OUT` (`M-11`) |
| `exit_remarks` | `TEXT` | `NULL` | — | — | Optional exit notes |
| `is_late_exit` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Flags post-closing/overstay exit (`Q-032`) |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Creation timestamp |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Last update timestamp |

### 28. `scan_logs`
**Why Needed:** Immutable log of **every** Police gate scan attempt—successful `IN`/`OUT` and rejected/failed scans—enabling personal Police scan history (`M-12`) and cross-officer Admin oversight (`M-16`). Failed scans never create `campus_movements` rows.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `scan_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Scan attempt UUID |
| `pass_id` | `UUID` | `NULL` | — | `FK -> visitor_passes(pass_id) ON DELETE RESTRICT` | Resolved pass (`NULL` if forged/unknown QR) |
| `movement_id` | `UUID` | `NULL` | — | `FK -> campus_movements(movement_id) ON DELETE RESTRICT` | Created/closed movement (`NULL` on failed/inspect) |
| `officer_user_id` | `UUID` | `NOT NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Scanning Police officer (`M-12` filter key) |
| `gate_id` | `INTEGER` | `NOT NULL` | — | `FK -> campus_gates(gate_id) ON DELETE RESTRICT` | Gate where scan occurred |
| `scan_input_mode` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('CAMERA','USB_SCANNER','MANUAL_PASS_NO')` | Capture method (`M-9`) |
| `scanned_token_digest` | `CHAR(64)` | `NOT NULL` | — | — | SHA-256 digest of scanned payload |
| `attempted_action` | `VARCHAR(25)` | `NOT NULL` | — | `CHECK IN ('INSPECT','ENTRY_IN','EXIT_OUT','IDENTITY_REJECT','EXIT_DISCREPANCY')` | Gate verification action |
| `scan_outcome` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('SUCCESS','FAILED')` | Outcome classification |
| `failure_reason_code` | `VARCHAR(50)` | `NULL` | — | `CHECK (scan_outcome = 'SUCCESS' OR failure_reason_code IS NOT NULL)` | Mandatory failure code when `FAILED` |
| `failure_detail` | `TEXT` | `NULL` | — | — | Additional context/officer rejection reason |
| `scanned_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Event timestamp |

### 29. `occupancy_corrections`
**Why Needed:** Preserves full original entry history while recording authorized Admin missing-`OUT` closures (`M-15`)—who, when, verified exit time, and reason.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `correction_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Correction UUID |
| `movement_id` | `UUID` | `NOT NULL` | — | `UNIQUE`, `FK -> campus_movements(movement_id) ON DELETE RESTRICT` | Target unclosed `IN` record |
| `corrected_by_admin_id` | `UUID` | `NOT NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Authorizing Administrator |
| `reason_code` | `VARCHAR(50)` | `NOT NULL` | — | `CHECK IN ('VISITOR_LEFT_WITHOUT_SCAN','GATE_POWER_OUTAGE','SCANNER_MALFUNCTION','EMERGENCY_EVACUATION','OTHER')` | Standardized reason |
| `justification_notes` | `TEXT` | `NOT NULL` | — | `CHECK (length(trim(justification_notes)) > 0)` | Mandatory detailed justification |
| `corrected_exit_at` | `TIMESTAMPTZ` | `NOT NULL` | — | — | Verified exit time applied to `campus_movements` |
| `previous_movement_status` | `VARCHAR(25)` | `NOT NULL` | — | — | Original state prior to correction (`INSIDE`) |
| `corrected_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Correction execution timestamp |

---

## Domain G: Administration, Configuration & Append-Only Audit Logs (`M-21`, `M-22`)

### 30. `system_settings`
**Why Needed:** Stores configurable operational thresholds, campus hours, OCR/CNR settings, and provisional `M-6` pass generation rules (`M-22`) while guarding finalized policy invariants (`is_locked_finalized`).

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `setting_key` | `VARCHAR(80)` | `NOT NULL` | — | `PK` | Setting identifier |
| `setting_group` | `VARCHAR(40)` | `NOT NULL` | — | `CHECK IN ('PASS_RULES','CAMPUS_OPS','DOCUMENTS_OCR','CNR_INTEGRATION','SECURITY_AUTH','NOTIFICATIONS')` | Settings UI tab grouping |
| `setting_value` | `TEXT` | `NOT NULL` | — | — | Typed string/JSON value |
| `value_type` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('STRING','INTEGER','BOOLEAN','TIME','JSON')` | Validation parser hint |
| `is_public_safe` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Safe for public `M-1` home page display |
| `is_sensitive` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Masked in Admin UI (`M-22`) |
| `is_locked_finalized` | `BOOLEAN` | `NOT NULL` | `FALSE` | — | Blocks modification of finalized SRS rules |
| `description` | `TEXT` | `NOT NULL` | — | — | Policy explanation |
| `updated_by_admin_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Last modifying Admin |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Last update timestamp |

### 31. `system_setting_history`
**Why Needed:** Preserves historical settings edits (`old_value` vs `new_value`) for `M-22` change auditability.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `setting_history_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | History UUID |
| `setting_key` | `VARCHAR(80)` | `NOT NULL` | — | `FK -> system_settings(setting_key) ON DELETE RESTRICT` | Changed key |
| `old_value` | `TEXT` | `NULL` | — | — | Prior setting value |
| `new_value` | `TEXT` | `NOT NULL` | — | — | Applied setting value |
| `change_reason` | `TEXT` | `NULL` | — | — | Optional Admin justification |
| `changed_by_admin_id` | `UUID` | `NOT NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Modifying Admin |
| `changed_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Timestamp |

### 32. `audit_logs`
**Why Needed:** Immutable, append-only enterprise security and compliance ledger (`M-21`) capturing auth events, approvals, pass lifecycles, `M-15` manual occupancy corrections, document views, settings diffs, and report exports. `UPDATE` and `DELETE` are blocked by both DB privileges and triggers.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `audit_id` | `BIGSERIAL` | `NOT NULL` | Auto-inc | `PK` | Fast chronological sequence PK |
| `event_uuid` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `UNIQUE` | External immutable correlation ID |
| `occurred_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Authoritative event timestamp |
| `actor_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE RESTRICT` | Acting user (`NULL` for anonymous/system) |
| `actor_role_code` | `VARCHAR(40)` | `NOT NULL` | — | — | `ADMIN`, `POLICE`, `VISITOR`, `SYSTEM`, `ANONYMOUS` |
| `actor_identifier_snapshot` | `VARCHAR(150)` | `NULL` | — | — | Immutable actor name/email snapshot |
| `event_category` | `VARCHAR(40)` | `NOT NULL` | — | `CHECK IN ('AUTHENTICATION','ACCOUNT_GOVERNANCE','VISITOR_APPLICATION','PASS_LIFECYCLE','OCCUPANCY_CORRECTION','DOCUMENT_ACCESS','SYSTEM_SETTINGS','SECURITY_EVENT','REPORT_EXPORT')` | High-level audit domain |
| `action_type` | `VARCHAR(60)` | `NOT NULL` | — | — | Specific action verb (`LOGIN_FAILED`, `OCCUPANCY_MANUAL_OUT`, etc.) |
| `target_entity_type` | `VARCHAR(50)` | `NOT NULL` | — | — | Affected domain table/resource |
| `target_entity_id` | `VARCHAR(100)` | `NOT NULL` | — | — | Affected record identifier |
| `outcome` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('SUCCESS','FAILURE','DENIED')` | Result of action |
| `reason` | `TEXT` | `NULL` | — | — | Explanation / correction justification |
| `old_state_jsonb` | `JSONB` | `NULL` | — | — | Masked before-state diff |
| `new_state_jsonb` | `JSONB` | `NULL` | — | — | Masked after-state diff |
| `ip_address` | `INET` | `NULL` | — | — | Client IP address |
| `user_agent_summary` | `VARCHAR(255)` | `NULL` | — | — | Truncated User-Agent |
| `request_id` | `VARCHAR(64)` | `NULL` | — | — | Request trace identifier |

---

## Domain H: Supporting Backend Services (`M-23`, `M-24`, `M-27`, `M-28`)

### 33. `notifications`
**Why Needed:** Decouples notification intent from transactional commits (`M-27`) so email/SMS gateway downtime never blocks visitor passes or staff approvals.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `notification_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Notification message UUID |
| `event_type` | `VARCHAR(60)` | `NOT NULL` | — | — | `VISITOR_APP_SUBMITTED`, `PASS_READY`, `POLICE_APPROVED`, etc. |
| `channel` | `VARCHAR(20)` | `NOT NULL` | — | `CHECK IN ('EMAIL','SMS','IN_PORTAL')` | Delivery channel |
| `recipient_user_id` | `UUID` | `NULL` | — | `FK -> users(user_id) ON DELETE SET NULL` | Target staff user if applicable |
| `recipient_contact_masked` | `VARCHAR(150)` | `NOT NULL` | — | — | Masked target contact for auditability (`98******44`) |
| `subject_summary` | `VARCHAR(255)` | `NOT NULL` | — | — | Sanitized message subject |
| `template_data_jsonb` | `JSONB` | `NULL` | — | — | Non-PII template variables (Ref No, Pass No) |
| `related_entity_type` | `VARCHAR(50)` | `NULL` | — | — | Linked entity type |
| `related_entity_id` | `UUID` | `NULL` | — | — | Linked entity ID |
| `current_status` | `VARCHAR(25)` | `NOT NULL` | `'QUEUED'` | `CHECK IN ('QUEUED','SENT','FAILED','SKIPPED_DISABLED')` | Current dispatch state |
| `attempt_count` | `SMALLINT` | `NOT NULL` | `0` | — | Retry counter |
| `next_retry_at` | `TIMESTAMPTZ` | `NULL` | — | — | Scheduled retry time |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Enqueue timestamp |
| `sent_at` | `TIMESTAMPTZ` | `NULL` | — | — | Final successful send timestamp |

### 34. `notification_attempts`
**Why Needed:** Tracks per-attempt gateway status codes and errors for diagnostics (`AP-15`, `M-27`).

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `attempt_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Attempt UUID |
| `notification_id` | `UUID` | `NOT NULL` | — | `FK -> notifications(notification_id) ON DELETE CASCADE` | Parent notification |
| `attempt_number` | `SMALLINT` | `NOT NULL` | — | `CHECK (attempt_number >= 1)` | Sequential attempt # |
| `attempt_status` | `VARCHAR(25)` | `NOT NULL` | — | `CHECK IN ('SENT','FAILED','SKIPPED_DISABLED')` | Outcome |
| `gateway_response_code` | `VARCHAR(50)` | `NULL` | — | — | SMTP/SMS status code |
| `error_detail` | `TEXT` | `NULL` | — | — | Diagnostic error message |
| `attempted_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Timestamp |

### 35. `integration_logs`
**Why Needed:** Monitors external CNR API (`M-24`), OCR Engine (`M-25`), and Notification Gateway health/outages for Admin dashboard (`M-13`/`AP-15`) and analytics (`M-20`).

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `integration_log_id` | `UUID` | `NOT NULL` | `gen_random_uuid()` | `PK` | Log UUID |
| `service_name` | `VARCHAR(40)` | `NOT NULL` | — | `CHECK IN ('CNR_CASE_API','OCR_ENGINE','NOTIFICATION_GATEWAY')` | External integration source |
| `operation_name` | `VARCHAR(60)` | `NOT NULL` | — | — | `LOOKUP_BY_CNR`, `EXTRACT_ID_TEXT`, etc. |
| `request_reference` | `VARCHAR(100)` | `NULL` | — | — | CNR number or Document ID |
| `outcome_status` | `VARCHAR(30)` | `NOT NULL` | — | `CHECK IN ('SUCCESS','NOT_FOUND','TIMEOUT','UNAVAILABLE','ERROR')` | Execution result |
| `http_status_code` | `SMALLINT` | `NULL` | — | — | External HTTP code if applicable |
| `latency_ms` | `INTEGER` | `NULL` | — | `CHECK (latency_ms IS NULL OR latency_ms >= 0)` | Response latency |
| `error_summary` | `TEXT` | `NULL` | — | — | Safe error message (never exposes API keys) |
| `logged_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Timestamp |

### 36. `security_rate_limits`
**Why Needed:** Persistent anti-brute-force and endpoint throttling counters across login (`M-23`), `M-7` tracking lookups, `M-24` CNR lookups, and `M-5` document uploads.

| Column | PostgreSQL Type | Null | Default | Keys / Constraints | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `bucket_key` | `VARCHAR(128)` | `NOT NULL` | — | `PK` | Key e.g. `track:ip:203.0.113.5` |
| `scope_type` | `VARCHAR(40)` | `NOT NULL` | — | — | `LOGIN`, `TRACKING_M7`, `CNR_LOOKUP`, `DOC_UPLOAD` |
| `hit_count` | `INTEGER` | `NOT NULL` | `1` | `CHECK (hit_count >= 0)` | Hits in current window |
| `window_started_at` | `TIMESTAMPTZ` | `NOT NULL` | `NOW()` | — | Window start |
| `window_expires_at` | `TIMESTAMPTZ` | `NOT NULL` | — | — | Window reset |
| `blocked_until` | `TIMESTAMPTZ` | `NULL` | — | — | Cooldown expiry if threshold exceeded |
