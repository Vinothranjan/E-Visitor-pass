# Deliverable 2C: Admin Portal Modules (`M-13` through `M-22`)

---

## M-13: Admin Dashboard

### 1. Module Objective
Provide Court Administrators with a real-time executive and operational overview of visitor registrations, campus occupancy, entry/exit flow, pending approval queues, and system health/alerts.

### 2. Module Users
- Authenticated Court System Administrators (`ADMIN` role, `ACTIVE` status).
- *(Optional limited visibility for approved Employees — pending `Q-005`)*

### 3. Access Permissions
- Strictly restricted to authenticated `ADMIN` role (`M-23`) until Employee permissions (`Q-005`) or Sub-Admin roles (`Q-034`) are finalized.

### 4. Complete Functionality
- **Live Campus Occupancy KPI:** Exact count of visitors currently inside campus (`IN` record exists without matching `OUT` record), NEVER reduced by automated assumption!
- **Daily Operational Counters:** Today's total applications, total passes generated, total confirmed `IN` entries, total confirmed `OUT` exits, failed QR scans today.
- **Pending Verification Queues Summary (Actionable Badges):**
  - Pending Court Observer / Escalated Visitor Applications (`M-14`).
  - Pending Employee Registrations (`M-18`).
  - Pending Police Registrations (`M-19`).
- **Category & Purpose Breakdown:** Litigants (`Case hearing`, `Advocate visit`, `Other`) vs. Others (`Witness`, `Witness companion`, `Police`, `Court attendee`, `Court observer`).
- **Exception & Alert Feed:**
  - Visitors inside campus past closing hours / missing `OUT` (`M-15`).
  - Repeated failed QR scan alerts (`M-9`/`M-16`).
  - CNR API (`M-24`) or OCR Engine (`M-25`) degradation status.
- **Live Auto-Refresh:** Configurable periodic AJAX/fetch polling (`M-22`) without full page reload.
- Quick navigation cards linking directly to `M-14` through `M-22`.

### 5. Input Fields
- Optional dashboard date selector (default: Today) and quick refresh trigger.

### 6. Output Information
- Real-time KPI summary cards, category distribution metrics, pending queue counts, live alert list, and system integration health indicators (`M-24`, `M-25`, `M-27`).

### 7. Validation Rules
- Validate authenticated `ADMIN` session on initial load and on every background JSON polling request (`M-23`).
- Validate any date filter parameter against `YYYY-MM-DD`.

### 8. Business Logic
1. Calculate `current_campus_occupancy` exclusively via `COUNT(*)` on `campus_movements WHERE exit_at IS NULL AND movement_status = 'INSIDE'`.
2. Aggregate pending approvals across `visitor_applications`, `employee_profiles`, and `police_profiles`.
3. Evaluate integration health indicators from latest `M-24` / `M-25` health/error logs.
4. Surface overstay alerts when `NOW() > campus_close_time` or stay exceeds `overstay_threshold_hours` (`M-22`) for unclosed `IN` records.

### 9. Database Requirements
- **Read-Only Aggregations Across:** `campus_movements`, `visitor_applications`, `visitor_passes`, `employee_profiles`, `police_profiles`, `scan_logs`, `integration_health_logs` / `audit_logs`.
- Optimized PostgreSQL partial/date indexes so live polling adds minimal query overhead (`M-28`).

### 10. Backend Requirements
- `GET /admin/dashboard` (shell view) + `GET /api/admin/dashboard/metrics` (JSON polling endpoint protected by `M-23` RBAC).
- Aggregate query service executing cleanly within single read-consistent transaction snapshot.

### 11. Frontend Requirements
- Clean KPI summary grid, actionable pending queue links, alert ticker/panel, and auto-refresh status indicator ("Last updated at HH:MM:SS" + manual refresh button).
- Visual accessibility and clear warning color coding for overstay/pending counts.

### 12. Dependencies
- Upstream: `M-23` (Auth/RBAC), `M-22` (thresholds & refresh interval), `M-28` (DB).
- Data Providers: `M-10`, `M-11`, `M-14`, `M-15`, `M-16`, `M-18`, `M-19`, `M-24`, `M-25`.

### 13. Error Scenarios
- Session timeout while dashboard sits open polling -> API returns HTTP `401`; frontend pauses polling cleanly and redirects to Admin login.
- Transient DB query error during poll -> show non-intrusive "Refresh failed; retrying..." warning without wiping last valid metrics.

### 14. Security Requirements
- Zero public exposure of occupancy counts or internal alerts (`M-23`).
- Output-encode all dynamic visitor/alert snippets in JSON/DOM rendering to prevent stored XSS from malicious visitor input fields.

### 15. Expected Behaviour
An Administrator logs into the Admin Portal and immediately sees accurate live campus occupancy, daily visitor statistics, actionable pending approval queues for visitors/employees/police, and real-time operational anomalies.

- **Unclear / Pending Items:** `Q-005` (Whether approved Employees share a subset of Admin Dashboard views), `Q-034` (Single `ADMIN` role vs. multiple Admin tiers such as Super Admin / Reviewer Admin).

---

## M-14: Visitor Management

### 1. Module Objective
Enable Administrators to search, inspect, verify, approve, or reject visitor applications (especially Court Proceedings Observers and any manual-fallback/escalated applications), inspect separated Applicant vs. Actual Litigant records, and manage/revoke issued visitor passes.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status).

### 3. Access Permissions
- Restricted to `ADMIN` role (`M-23`).
- Every approval, rejection, status update, or pass revocation writes an immutable entry to `M-21` (Audit Logs).

### 4. Complete Functionality
- **Unified Visitor & Application Directory:** Search/filter by Reference Number, Pass Number, CNR Number, Applicant Name, Actual Litigant/Visitor Name, Mobile, Category/Subcategory, Purpose, Verification Mode (`Officially Verified CNR` vs. `Manual Fallback`), and Workflow Status (`Submitted`, `Under Verification`, `Approved`, `Rejected`, `Pass Generated`, `Cancelled`).
- **Complete Application Dossier View:**
  - Distinct **Applicant Details** and **Actual Litigant / Visitor Details** blocks (`M-3`).
  - **Case Details Block:** Clearly shows `Officially Verified via M-24` snapshot vs. `Manually Entered (Unverified)` fallback data.
  - **Document & OCR Comparison View (`M-5`/`M-17`):** Secure document preview alongside OCR-extracted values AND user-corrected values (highlighting any user edits!).
- **Approval Queue Workflow (for `is_approval_required == true` applications):**
  - Transition `Submitted` -> `Under Verification` (assigning/recording reviewing Admin).
  - `Approve Application`: Triggers `M-6` pass generation (subject to `M-22` provisional rules), updates status to `Approved` -> `Pass Generated`, dispatches `M-27` notification, and logs in `M-21`.
  - `Reject Application`: Requires mandatory rejection reason (`rejection_reason_public` + optional internal remark), updates status to `Rejected`, dispatches `M-27` notification, and logs in `M-21`.
- **Pass Control:** Revoke/Cancel an `ACTIVE` pass with mandatory reason -> immediately blocks gate entry/exit in `M-26` and logs in `M-21`.

### 5. Input Fields
- **Search/Filter:** `query`, `category`, `subcategory`, `workflow_status`, `case_verification_mode`, `date_from`, `date_to`
- **Review Actions:** `application_id`, `action` (`START_VERIFICATION` | `APPROVE` | `REJECT` | `REVOKE_PASS`), `public_rejection_or_revoke_reason` (Required for Reject/Revoke), `internal_admin_notes`

### 6. Output Information
- Paginated application directory with queue tabs (`Pending Approvals`, `Manual Case Fallback Review`, `All Applications`).
- Full structured visitor dossier with verification badges and movement summary.
- Confirmation of approval/pass generation or rejection.

### 7. Validation Rules
- Cannot `APPROVE` or `REJECT` an application that is not in `SUBMITTED` or `UNDER_VERIFICATION` status (prevents double-processing by two concurrent Admins!).
- `REJECT` and `REVOKE_PASS` require non-empty justification reason.
- Cannot revoke an already `EXPIRED` or `CANCELLED` pass (show clear state message).

### 8. Business Logic
1. Enforce PostgreSQL row locking (`FOR UPDATE`) during Admin decision (`APPROVE` / `REJECT`) so two Admins reviewing the same queue item cannot both act simultaneously.
2. When Admin clicks `APPROVE`:
   - Verify supporting document is intact and case/date rules are satisfied (or explicit Admin override logged if manual CNR fallback was used).
   - Transition `visitor_applications` -> `APPROVED` -> invoke `M-6` -> `PASS_GENERATED`.
   - Record transition timestamps in `application_status_history` (powers `M-7` timeline!).
3. When Admin clicks `REJECT`:
   - Transition `visitor_applications` -> `REJECTED`, save public reason for `M-7`, send `M-27` notification.
4. When Admin revokes an active pass:
   - Set `visitor_passes.pass_status = 'CANCELLED'`, immediately enforced by `M-26`.

### 9. Database Requirements
- **Read/Write:** `visitor_applications`, `application_status_history`, `visitor_passes`, `audit_logs` (`M-21`).
- **Read:** `applicants`, `actual_litigants`, `visitor_profiles`, `case_records`, `supporting_documents`, `ocr_extractions`, `campus_movements`.

### 10. Backend Requirements
- Endpoints for listing/searching (`GET /api/admin/visitors`), dossier retrieval (`GET /api/admin/visitors/{id}`), review actions (`POST /api/admin/visitors/{id}/decision`), and pass revocation (`POST /api/admin/passes/{id}/revoke`), all guarded by `M-23` CSRF + `ADMIN` RBAC.

### 11. Frontend Requirements
- Tabbed Admin workspace highlighting `Pending Approvals` count badge.
- Clear visual distinction between Applicant vs. Actual Litigant, Officially Verified vs. Manual Case Data, and OCR vs. User-Corrected fields.
- Confirmation modal requiring reason text before Reject or Pass Revocation executes.

### 12. Dependencies
- Upstream: `M-3`, `M-4`, `M-5`, `M-23`, `M-28`.
- Core Services: `M-6` (Pass Gen on approval), `M-17` (Doc inspection), `M-21` (Audit Logs), `M-26` (Pass revocation), `M-27` (Notifications).
- Downstream: `M-7` (visitor sees updated tracking status), `M-9`/`M-10`/`M-11` (gate honors revoked/new passes).

### 13. Error Scenarios
- Concurrent approval/rejection by two Admins -> second Admin receives HTTP `409 Conflict` ("Application already processed by `<Admin>` at `<time>`").
- Missing rejection reason -> HTTP `400` validation error.
- Pass generation fails after approval -> atomic rollback to `UNDER_VERIFICATION` or clean error recovery without leaving `APPROVED` without pass silently stranded.

### 14. Security Requirements
- Strict `ADMIN` RBAC and CSRF validation.
- Document previews served only via `M-17` authorized endpoints and logged in `M-21`.
- Mandatory audit trail for every status decision and pass revocation (`M-21`).

### 15. Expected Behaviour
Administrators efficiently triage pending Court Observer and escalated applications, verify supporting documents and case data, approve (triggering `M-6` pass generation and `M-7` update) or reject with clear reasons, and cancel/revoke compromised passes immediately.

- **Unclear / Pending Items:** `Q-035` (Should Admins be able to blacklist/watchlist a visitor ID or mobile number across future applications?), `Q-036` (Should Admins be allowed to edit minor typos in a visitor's application or only approve/reject and ask visitor to re-apply?).

---

## M-15: Live Visitor Monitoring

### 1. Module Objective
Monitor real-time campus occupancy—defined strictly as visitors having a successful `IN` record with no matching successful `OUT` record—highlight overstays without ever assuming automatic exit, and allow authorized Admin exit/occupancy corrections with mandatory audit logging.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status).

### 3. Access Permissions
- Read Live Occupancy & Overstays: `ADMIN` role (`M-23`).
- Perform Authorized Exit / Occupancy Correction: Strictly `ADMIN` role with explicit confirmation + mandatory audit trail (`M-21`).

### 4. Complete Functionality
- **Real-Time Occupancy Roster:** Display all visitors currently inside campus (`IN` exists, `OUT` missing), showing Pass Number, Visitor Name, Category/Subcategory, Entry Timestamp, Entry Gate, Entry Police Officer, and Live Elapsed Duration inside campus.
- **Overstay / Missing-OUT Identification:** Visually flag visitors remaining inside beyond configured campus closing time or max stay duration (`M-22`), including multi-day unclosed `IN` records from prior dates.
- **Zero Auto-Exit Guarantee:** System NEVER automatically inserts or assumes an `OUT` record when `OUT` is missing!
- **Authorized Manual Occupancy / Exit Correction:**
  - When a visitor physically exited without scanning (e.g., medical evacuation, gate failure, skipped exit scan), Admin selects the open `IN` record and submits an **Authorized Correction (`MANUALLY_CLOSED` / `ADMIN_CORRECTED_OUT`)**.
  - Captures verified exit date/time, correction reason category + detailed justification notes, and Admin confirmation.
  - Updates `campus_movements` cleanly and writes a mandatory detailed before/after record in **M-21 (Audit Logs)**.
- Filter/search live roster by category, entry gate, entry date, or overstay status.

### 5. Input Fields
- **Filters:** `category`, `gate_id`, `overstay_only` (boolean), `search_query`
- **Authorized Correction Form:**
  - `movement_id` (Target open `IN` record)
  - `corrected_exit_timestamp` (Required, validated `>= entry_at` and `<= NOW()`)
  - `correction_reason_code` (Required: `GATE_POWER_OUTAGE`, `VISITOR_LEFT_WITHOUT_SCAN`, `EMERGENCY_EVACUATION`, `SCANNER_MALFUNCTION`, `OTHER`)
  - `correction_justification` (Required detailed remarks)
  - `admin_confirmation` (Explicit confirmation checkbox)

### 6. Output Information
- Live occupancy count & breakdown by visitor category.
- Paginated/auto-refreshed table of currently inside visitors with elapsed time counters.
- Distinct `OVERSTAY / MISSING OUT` alert badges.
- Correction confirmation referencing generated `M-21` Audit Log ID.

### 7. Validation Rules
- Target `campus_movements` row MUST currently have `exit_at IS NULL` and `movement_status = 'INSIDE'`.
- `corrected_exit_timestamp` MUST be `>= entry_at` and `<= current server timestamp` (cannot enter future exit times or exit before entry!).
- `correction_reason_code` and `correction_justification` cannot be blank.

### 8. Business Logic
1. Live Occupancy query evaluates:
   `EXISTS successful IN AND NOT EXISTS matching successful OUT`.
2. System prohibits any cron job, midnight reset, or batch script from auto-closing missing `OUT` records.
3. On Authorized Correction:
   - Execute inside PostgreSQL transaction (`M-28`) with row lock (`FOR UPDATE`).
   - Update `campus_movements`: set `exit_at = corrected_exit_timestamp`, `movement_status = 'MANUALLY_CLOSED'`, `is_manual_correction = true`, `corrected_by_admin_id`, `correction_reason`, `corrected_at = NOW()`.
   - Update `visitor_passes.pass_status` if needed per `PM-003` so the pass cannot be abused after closure.
   - Write immutable `OCCUPANCY_MANUAL_CORRECTION` entry to `M-21` (`audit_logs`) containing `old_state_json`, `new_state_json`, `reason`, `admin_user_id`, `timestamp`, and `ip_address`.

### 9. Database Requirements
- **Read/Update:** `campus_movements` (strictly preserving `entry_at` untouched while recording `exit_at`, `is_manual_correction`, `corrected_by_admin_id`, `correction_reason`, `corrected_at`), `visitor_passes`.
- **Mandatory Write:** `audit_logs` (`M-21`).

### 10. Backend Requirements
- Endpoints: `GET /api/admin/monitoring/live` (live roster + counts) and `POST /api/admin/monitoring/correct-exit` (transactional manual correction + `M-21` audit write).
- Polling support aligned with `M-13` and `M-22` refresh setting.

### 11. Frontend Requirements
- Real-time monitoring table with live elapsed timer column, filter bar, and prominent red/amber highlighting for overstay/prior-day missing-OUT entries.
- "Record Authorized Exit Correction" modal clearly warning that the action will be permanently audit-logged.

### 12. Dependencies
- Upstream: `M-10` (creates open `IN`), `M-11` (normal `OUT`), `M-22` (closing hours / overstay threshold), `M-23` (Auth).
- Core Services: `M-21` (Mandatory Audit Logging), `M-28` (DB transaction).
- Downstream: `M-13` (occupancy counts), `M-16` (records ledger shows corrected indicator), `M-20` (missing-OUT analytics).

### 13. Error Scenarios
- Visitor scans `OUT` via Police (`M-11`) seconds before Admin submits manual correction -> lock catches already closed row, prevents overwrite, notifies Admin "Visitor exited via Gate at `<time>`."
- Admin attempts `corrected_exit_timestamp < entry_at` -> blocked with HTTP `400`.
- Audit log insert failure -> whole correction transaction rolls back (never allow an unaudited correction!).

### 14. Security Requirements
- Mandatory atomic coupling: manual occupancy correction cannot succeed unless `M-21` audit log succeeds in the same DB transaction (`M-28`).
- Strict `ADMIN` RBAC; Police officers CANNOT perform missing-OUT corrections via this module.

### 15. Expected Behaviour
Administrators see an accurate, un-doctored real-time list of everyone currently inside the court campus, immediately spot missing-OUT overstays without the system faking exits, and when authorized corrections are required, record them cleanly with full immutable audit traceability.

- **Unclear / Pending Items:** `Q-037` (Should a visitor with a prior unclosed `IN` / missing-OUT from an earlier day be blocked from generating a new pass or entering on a new day until resolved, or allowed with an Admin alert?).

---

## M-16: Entry and Exit Records

### 1. Module Objective
Maintain and expose the authoritative, filterable historical ledger of all campus `IN` and `OUT` movements as well as all Police QR scan attempts (both successful and failed) across all officers and gates.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status).

### 3. Access Permissions
- Read-only (`GET`) and Export (`CSV`/print) access strictly restricted to `ADMIN` (`M-23`).
- Immutable historical records; edits are forbidden (corrections to missing `OUT` occur strictly via `M-15` and remain explicitly tagged as manual corrections).

### 4. Complete Functionality
- **View 1 — Campus Movement Pairs Ledger:** Unified view of `IN` -> `OUT` movement sessions (Pass Number, Visitor Name, Category, Entry Time/Gate/Officer, Exit Time/Gate/Officer, Duration, Movement Status [`INSIDE`, `EXITED`, `MANUALLY_CLOSED`]).
- **View 2 — All Police Officers' Scan History Ledger:** Complete cross-officer view of `scan_logs` (fulfilling "Admin can view scan histories of all police officers"), showing every successful and failed scan attempt, officer badge/name, gate, scanned outcome, and failure reason.
- Rich multi-criteria filtering: Date/Time range, Police Officer (`ALL` or specific officer), Gate, Category, Movement Status, Scan Outcome (`SUCCESS`, `FAILED`), Correction Flag (`Normal` vs. `Admin Corrected`), Search by Pass/CNR/Visitor Name.
- Cross-link from any row to Visitor Dossier (`M-14`) or Audit Entry (`M-21` if manually corrected).

### 5. Input Fields
- *(Query Filter Inputs)*: `view_mode` (`MOVEMENTS` | `ALL_SCANS`), `date_from`, `date_to`, `officer_id`, `gate_id`, `category`, `movement_status`, `scan_outcome`, `manual_correction_only`, `search_query`, `page`, `page_size`.

### 6. Output Information
- Paginated Movement Ledger and/or All-Officer Scan Log table.
- Summary metrics for active filter set (Total `IN`, Total `OUT`, Open Missing-OUT, Total Failed Scans).
- Export trigger (`M-20` CSV/Print formatting).

### 7. Validation Rules
- Validate date ranges, valid enum filters, pagination bounds, and sanitized search strings.

### 8. Business Logic
1. `MOVEMENTS` mode queries `campus_movements` joined to passes, applications, and entry/exit officer profiles.
2. `ALL_SCANS` mode queries `scan_logs` across all `officer_user_id` values (unlike `M-12` Police Portal view which restricts to `self`).
3. Explicitly tag `MANUALLY_CLOSED` exits with a badge linking to `M-21` audit details so auditors can immediately distinguish gate-scanned exits from Admin-corrected exits.

### 9. Database Requirements
- **Read:** `campus_movements`, `scan_logs`, `visitor_passes`, `visitor_applications`, `police_profiles`, `gates`, `audit_logs`.
- **Indexes:** Indexes on `(entry_at DESC)`, `(exit_at DESC)`, `(scanned_at DESC)`, `(entry_officer_id)`, `(exit_officer_id)`, `(officer_user_id)` (`M-28`).

### 10. Backend Requirements
- Endpoints `GET /api/admin/records/movements` and `GET /api/admin/records/scans`, protected by `M-23` `ADMIN` RBAC and parameterized SQL (`M-28`).

### 11. Frontend Requirements
- Dual-tab ledger (`Entry/Exit Movements` | `All Police Scan History`) with comprehensive filter panel, clearly distinct visual tags (`IN`, `EXITED`, `STILL INSIDE`, `ADMIN CORRECTED`, `SCAN FAILED`), and export button.

### 12. Dependencies
- Upstream: `M-9`, `M-10`, `M-11`, `M-12`, `M-15`, `M-23`, `M-28`.
- Downstream: `M-20` (Reports & Exports).

### 13. Error Scenarios
- Unbounded date range export causing memory exhaustion -> enforce streaming export / max row/date caps (`M-20`/`M-28`).
- Invalid officer/gate ID filter -> HTTP `400`.

### 14. Security Requirements
- Strictly Admin-only; Police cannot call Admin scan endpoints (`M-23`).
- Log large data exports in `M-21` Audit Logs.

### 15. Expected Behaviour
Administrators inspect complete entry/exit histories and every Police officer's scan log (valid and failed), trace discrepancies or Admin-corrected exits transparently, and export filtered operational records.

- **Unclear / Pending Items:** `Q-038` (Required record retention window for movement & scan logs before archiving — e.g., 1 year, 3 years, 7 years?).

---

## M-17: Document Management

### 1. Module Objective
Govern the secure storage, restricted authorized viewing, manual verification tagging, and lifecycle retention of all uploaded documents (visitor government IDs, Masked Aadhaar images, and employee/police authorization documents) without treating OCR as proof of authenticity.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status).
- *(Restricted indirect read hook for Gate Police `M-9`/`M-10` ONLY if `Q-028` confirms Police document preview)*

### 3. Access Permissions
- Document Listing, Inspection, Verification Status Update, and Retention Actions: Strictly `ADMIN` (`M-23`).
- Direct filesystem/URL access: **Forbidden for everyone** (files stored outside webroot `M-28`).
- Every document view or download MUST write an access record to `M-21`.

### 4. Complete Functionality
- Search/filter document repository across Visitor IDs (`M-5`), Employee Authorization Documents (`M-18`), and Police Verification Documents (`M-8`/`M-19`).
- Display document metadata: Document Type, Linked Entity (Visitor App / Employee / Police), File Format, Size, SHA-256 Hash, Upload Timestamp, OCR Status & Confidence, Unmasked Aadhaar Warning Flag, Verification Status (`PENDING`, `VERIFIED`, `REJECTED_UNCLEAR`).
- **Secure Document Viewer:** Stream original image/PDF cleanly via authenticated PHP controller (`Content-Disposition: inline` with strict `X-Content-Type-Options: nosniff`).
- **Manual Verification Decision:** Admin visually compares uploaded document against submitted data (and OCR vs. user-corrected diff) and marks document `VERIFIED` or `REJECTED_UNCLEAR` (with notes), logged in `M-21`.
- **Retention & Purge Controls:** Identify documents past retention expiry (`M-22`) and execute controlled/audited purge (deleting binary image while retaining audit metadata — subject to `Q-039`).

### 5. Input Fields
- **Filters:** `entity_scope` (`VISITOR` | `EMPLOYEE` | `POLICE`), `doc_type`, `verification_status`, `ocr_status`, `aadhaar_alert_only`, `date_from`, `date_to`
- **Verification Action:** `doc_id`, `verification_status` (`VERIFIED` | `REJECTED_UNCLEAR`), `verification_notes`

### 6. Output Information
- Paginated document inventory table with OCR & security flags.
- Authorized inline document viewer + side-by-side extracted metadata panel.
- Audit confirmation for verification updates and retention purges.

### 7. Validation Rules
- Validate `doc_id` existence and authorization prior to streaming binary content.
- `REJECTED_UNCLEAR` requires mandatory verification notes explaining the issue.
- Confirm file checksum (`SHA-256`) on retrieval if integrity checking is enabled (`M-28`) to detect tampering/corruption.

### 8. Business Logic
1. Enforce strict rule: **OCR output is never treated as proof of authenticity**; Admin visual inspection sets `verification_status = VERIFIED`.
2. Serve files exclusively through PHP byte-streaming controller (`readfile`/chunked stream) setting safe response headers (`Cache-Control: no-store`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`) so sensitive ID images aren't cached on shared browsers.
3. Log `DOCUMENT_VIEWED` / `DOCUMENT_VERIFIED` / `DOCUMENT_PURGED` in `M-21` (`audit_logs`) with Actor ID and `doc_id`.
4. Ensure retention purge never deletes documents attached to active open investigations, active Employee/Police accounts, or unclosed `IN` campus visitors!

### 9. Database Requirements
- **Read/Update:** `supporting_documents` (doc_id, owner_entity_type, owner_entity_id, doc_type, storage_key, sha256_hash, mime_type, file_size, verification_status, verified_by_admin_id, verified_at, verification_notes, purged_at), `ocr_extractions`.
- **Write:** `audit_logs` (`M-21`).

### 10. Backend Requirements
- Endpoints: `GET /api/admin/documents`, `GET /api/admin/documents/{id}/stream` (safe binary stream with `no-store` headers + audit logging), `POST /api/admin/documents/{id}/verify`.
- Safe file path resolution via UUID key lookup in PostgreSQL—never accepting file paths from request parameters!

### 11. Frontend Requirements
- Document inspection table with clear indicators for `OCR Modified by User`, `Low OCR Confidence`, and `Manual Verification Needed`.
- Secure inline modal viewer (zoom/rotate controls in JS) showing OCR vs. Submitted comparison right beside the document image.

### 12. Dependencies
- Upstream: `M-5` (Visitor uploads), `M-8` (Police docs if any), `M-18` (Employee auth docs), `M-22` (retention config), `M-23` (RBAC), `M-25` (OCR metadata).
- Core Services: `M-21` (Audit access logs), `M-28` (Non-webroot vault & checksums).

### 13. Error Scenarios
- File missing on disk or SHA-256 mismatch -> HTTP `500`/`404` critical integrity error logged to `M-21` and Admin alerted immediately.
- Unauthorized role attempting direct document stream -> HTTP `403`, logged as security violation in `M-21`.

### 14. Security Requirements
- Non-webroot filesystem storage (`C:\cvms_vault\...` outside `htdocs`), inaccessible via Apache HTTP direct URLs.
- Browser cache disabled (`Cache-Control: no-store`) on ID document responses.
- Full access audit trail (`M-21`) showing *who* viewed *whose* government document and *when*.
- Prevent SVG/HTML active content uploads from ever rendering inline as executable scripts.

### 15. Expected Behaviour
Administrators safely inspect uploaded government IDs and organizational authorization documents inside an authenticated, audit-logged viewer, verify authenticity manually without blindly trusting OCR, and enforce document retention privacy rules cleanly.

- **Unclear / Pending Items:** `Q-039` (Document image retention period — e.g., delete visitor ID scans 30/90 days post-visit while keeping Employee/Police authorization documents for account lifetime?).

---

## M-18: Employee Management

### 1. Module Objective
Manage court employee registration submissions, require submission of the original organizational authorization document, support mandatory manual Admin verification before account approval or rejection, and manage active employee account lifecycles.

### 2. Module Users
- Prospective Court Employees (submitting registration + authorization document)
- Authenticated Court Administrators (`ADMIN` role, reviewing and approving/rejecting/managing accounts)

### 3. Access Permissions
- Registration Submission Endpoint: Public/dedicated staff registration gateway (CSRF + rate limited).
- Verification, Approval, Rejection, Suspension, Account Management: Strictly `ADMIN` (`M-23`).
- Post-Activation Employee Permissions: **Pending Clarification (`Q-005`)**.

### 4. Complete Functionality
- **Employee Registration Intake:** Collect Employee identity/service info (Full Name, Employee ID, Designation, Department/Court Section, Official Email, Mobile Number, Password) + compulsory upload/submission reference for the **required original organizational authorization document**.
- **Admin Verification Queue:** Display pending employee applications (`PENDING_VERIFICATION`, `UNDER_VERIFICATION`).
- **Mandatory Manual Verification Workflow:**
  - Admin inspects the submitted organizational authorization document via `M-17` (and confirms physical original verification / reference serial if required per `Q-040`).
  - Admin records manual verification checklist/remarks.
  - **Approve:** Activates employee account (`ACTIVE`), assigns configured employee role/permissions (`Q-005`), sends `M-27` notification, logs in `M-21`.
  - **Reject:** Rejects registration with mandatory rejection reason (`REJECTED`), sends `M-27` notification, logs in `M-21`.
- **Lifecycle Management:** Search active/suspended/rejected employees; suspend, reactivate, deactivate, or reset credentials (`M-23`/`M-21`).

### 5. Input Fields
- **Employee Registration Form:** `full_name`, `employee_code` (Unique), `designation`, `department_unit`, `official_email` (Unique), `mobile_number`, `password`, `confirm_password`, `authorization_doc_ref_number` (`Q-040`), `authorization_document_file` (Compulsory)
- **Admin Verification Form:** `employee_id`, `verification_decision` (`APPROVE` | `REJECT`), `original_doc_verified_checkbox` (Required on `APPROVE`), `verification_remarks` (Required on `REJECT`, recommended on `APPROVE`)

### 6. Output Information
- Employee registration confirmation Reference Number & "Pending Manual Admin Verification" notice.
- Admin queue showing pending employee applications with direct link to inspect original organizational authorization document.
- Updated account status (`PENDING_VERIFICATION`, `ACTIVE`, `REJECTED`, `SUSPENDED`, `DEACTIVATED`).

### 7. Validation Rules
- Unique `employee_code` and `official_email`.
- Compulsory organizational authorization document upload (validated via `M-5`/`M-28` file security rules — allowed image/PDF formats, size limits).
- Admin CANNOT approve an employee account without checking `original_doc_verified_checkbox` and having a valid attached document.
- Rejection requires non-empty reason.
- Employee login MUST be blocked until status is `ACTIVE`.

### 8. Business Logic
1. Employee self-registration always initializes `account_status = PENDING_VERIFICATION` (zero portal access prior to approval).
2. Admin must manually inspect the organizational authorization document before choosing Approve or Reject—no automated approval allowed!
3. PostgreSQL transaction locks employee record on decision (`FOR UPDATE`), records `verified_by_admin_id`, `verified_at`, updates `users.account_status`, and writes immutable entry to `M-21` (`audit_logs`).
4. Triggers notification via `M-27`.

### 9. Database Requirements
- **Logical Entities:**
  - `users` (user_id, role=`EMPLOYEE`, email, password_hash, account_status, ...)
  - `employee_profiles` (employee_id, user_id [FK UNIQUE], full_name, employee_code [UNIQUE], designation, department_unit, mobile_number, auth_doc_id [FK to `supporting_documents` NOT NULL], auth_doc_ref_number, verified_by_admin_id, verified_at, verification_remarks, rejection_reason)
- **Write:** `audit_logs` (`M-21`).

### 10. Backend Requirements
- Endpoints for Employee registration (`POST /employee/register`), Admin pending/all employee list (`GET /api/admin/employees`), manual verification decision (`POST /api/admin/employees/{id}/verify`), and account status toggle (`POST /api/admin/employees/{id}/status`).

### 11. Frontend Requirements
- Employee registration page clearly highlighting the compulsory requirement for the original organizational authorization document.
- Admin Employee Management interface displaying pending verification badge, inline/modal document preview (`M-17`), physical/original verification confirmation checkbox, and Approve/Reject action controls.

### 12. Dependencies
- Upstream: `M-1` or dedicated staff portal route (`Q-006`), `M-22`, `M-23`.
- Core Services: `M-17` (Document Storage/Viewer), `M-21` (Audit Logs), `M-27` (Notifications), `M-28` (DB & File Security).

### 13. Error Scenarios
- Registration submitted without organizational authorization document -> hard rejection HTTP `400`.
- Duplicate `employee_code` or `official_email` -> HTTP `409` validation error.
- Attempting employee login prior to Admin approval -> login denied with "Account pending manual Administrator verification."

### 14. Security Requirements
- Authorization documents stored outside webroot (`M-17`/`M-28`), never publicly accessible.
- Mandatory manual Admin sign-off + immutable `M-21` audit log for every activation, rejection, or suspension.
- Password complexity and Argon2id/bcrypt hashing via `M-23`.

### 15. Expected Behaviour
Court employees submit their registration along with their required organizational authorization document; the account stays inactive until an Admin manually inspects and verifies the authorization document and explicitly approves or rejects the registration, with full audit logging.

- **Unclear / Pending Items:** `Q-005` (**CRITICAL**: What modules/actions can an approved Employee access after activation — Admin-assistant subset, Visitor approval helper, View-only dashboard, or internal pass requester?), `Q-006` (Where is Employee registration located in UI navigation?), `Q-040` (Does "original organizational authorization document" require high-res scanned PDF/image upload only, or BOTH upload + physical verification of paper original at Admin desk before clicking Approve?).

---

## M-19: Police Management

### 1. Module Objective
Enable Administrators to review, verify, approve, or reject Police registration requests before account activation, and manage ongoing active/suspended Police accounts, gate assignments, and per-officer scan oversight.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status).

### 3. Access Permissions
- Strictly `ADMIN` role (`M-23`).
- Every approval, rejection, suspension, or reset action writes to `M-21` Audit Logs.

### 4. Complete Functionality
- **Pending Police Registration Queue:** View officers awaiting verification (`PENDING_VERIFICATION`) submitted via `M-8` (Name, Service/Badge Number, Rank, Station/Unit, Contact details, uploaded ID/authorization proof if enabled per `Q-024`).
- **Account Activation Decision:**
  - `Approve & Activate`: Sets status to `ACTIVE`, sends activation notification (`M-27`), enables `M-8` login, logs in `M-21`.
  - `Reject`: Sets status to `REJECTED` with mandatory reason, sends `M-27` notification, logs in `M-21`.
- **Active Police Lifecycle Management:**
  - View all Police officers (`Active`, `Suspended`, `Deactivated`, `Rejected`).
  - `Suspend` / `Deactivate` / `Reactivate` officer account (immediately invalidating active `M-8` sessions!).
  - Unlock brute-force locked Police accounts or trigger password reset (`Q-026`).
  - Manage assigned gate/checkpoint permissions (`Q-025`).
  - Quick shortcut to inspect an officer's scan history in `M-16` / `M-12`.

### 5. Input Fields
- **Search/Filter:** `status_filter`, `station_unit`, `search_query` (Name / Badge Number)
- **Verification / Lifecycle Action:** `police_id`, `action` (`APPROVE` | `REJECT` | `SUSPEND` | `REACTIVATE` | `DEACTIVATE` | `UNLOCK`), `reason` (Required for Reject/Suspend/Deactivate), `assigned_gate_id` *(optional per `Q-025`)*

### 6. Output Information
- Pending & Active Police rosters with status badges, badge IDs, last login timestamps, and scan counts.
- Detailed officer profile view + link to officer's scan history.
- Action confirmation + audit reference.

### 7. Validation Rules
- Cannot approve an already `ACTIVE` or `REJECTED` request unless using explicit reactivation rule.
- Rejection, Suspension, and Deactivation require non-empty reason.
- Admin cannot self-modify if Admin somehow shares identifiers; strictly operates on `POLICE` role accounts.

### 8. Business Logic
1. Police accounts created in `M-8` remain inert until Admin clicks `APPROVE` here (`account_status = ACTIVE`).
2. Suspensions or Deactivations immediately revoke active Police sessions via live session/status check in `M-23` so a suspended officer cannot perform even one more QR scan in `M-9`.
3. All state changes execute inside PostgreSQL transactions and append immutable records to `M-21`.

### 9. Database Requirements
- **Read/Update:** `users` (`account_status`, `locked_until`), `police_profiles` (`verified_by_admin_id`, `verified_at`, `rejection_reason`, `assigned_gate_id`), `user_sessions` (session revocation).
- **Read:** `scan_logs` (officer summary stats), `supporting_documents` (if police doc uploaded).
- **Write:** `audit_logs` (`M-21`).

### 10. Backend Requirements
- Endpoints: `GET /api/admin/police`, `POST /api/admin/police/{id}/verify`, `POST /api/admin/police/{id}/status`, `POST /api/admin/police/{id}/unlock`, guarded by `M-23` `ADMIN` RBAC & CSRF.

### 11. Frontend Requirements
- Clear split between **Pending Activation Requests** and **Active/Managed Officers**.
- One-click link on any officer row to "View Officer's Scan History" (`M-16` filtered by `officer_id`).
- Confirmation modal requiring reason on Reject/Suspend/Deactivate.

### 12. Dependencies
- Upstream: `M-8` (creates pending Police requests), `M-22` (gates), `M-23` (RBAC/session invalidation).
- Core Services: `M-17` (if police ID doc uploaded), `M-21` (Audit Logs), `M-27` (Notifications), `M-28` (DB).
- Downstream: `M-8` (login unblocked), `M-16` (officer scan filtering).

### 13. Error Scenarios
- Approving an officer concurrently processed by another Admin -> HTTP `409 Conflict`.
- Suspending an officer mid-scan -> next `M-9`/`M-10`/`M-11` action fails cleanly with `401/403 Account Suspended`.

### 14. Security Requirements
- Strict `ADMIN` RBAC; Police officers cannot view or approve other Police accounts.
- Immediate session invalidation on Suspend/Deactivate (`M-23`).
- Complete audit logging (`M-21`) of approvals, rejections, suspensions, and gate reassignments.

### 15. Expected Behaviour
Police registration requests wait securely in `M-19` until an Admin verifies officer credentials and activates the account; Admins can monitor, suspend, unlock, and audit every Police officer's account and scan history effortlessly.

- **Unclear / Pending Items:** `Q-024` (Mandatory doc upload vs. badge-only verification for Police registration), `Q-025` (Fixed gate assignment by Admin vs. shift-time gate selection by Police), `Q-026` (Admin password reset vs. self-service OTP).

---

## M-20: Reports and Analytics

### 1. Module Objective
Provide structured operational, compliance, and security analytics—covering visitor footfall, categories, CNR verification vs. manual fallback rates, approval turnaround, campus occupancy trends, overstays, and all Police officers' scan activity—with clean export capabilities.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status).

### 3. Access Permissions
- View & Export Reports: Strictly `ADMIN` (`M-23`).
- Exports containing visitor/officer operational details are logged in `M-21`.

### 4. Complete Functionality
- **Standard Report Suites:**
  1. **Visitor Footfall & Category Summary:** Daily/Weekly/Monthly/Custom range counts split by Litigant (`Case hearing`, `Advocate visit`, `Other`, `Self` vs. `On-Behalf`) and Others (`Witness`, `Witness companion`, `Police`, `Court attendee`, `Court observer`).
  2. **Entry/Exit & Peak Hours Analytics:** Hourly entry/exit volume, gate-wise load distribution, average campus stay duration (`exit_at - entry_at`).
  3. **CNR & OCR Operational Quality Report:** % of Litigant applications verified officially via `M-24` vs. manual fallback; OCR success/manual correction rates (`M-25`).
  4. **Approvals & Rejections Report:** Pending, Approved, Rejected counts and turnaround time for Court Observers, Employees (`M-18`), and Police (`M-19`).
  5. **Overstay / Missing-OUT & Manual Corrections Report:** Unclosed `IN` anomalies and Admin-corrected `OUT` summaries (`M-15`).
  6. **Police Officers Scan Activity Report:** Scans per officer (`IN`, `OUT`, `FAILED`), top failure codes (`EXPIRED`, `DUPLICATE`, `INVALID_QR`, `ID_MISMATCH`).
- **Interactive Filtering & Export:** Date range, category, gate, officer; export as **CSV** and **Printable Report / PDF** (`Q-041`).

### 5. Input Fields
- `report_type` (Enum matching 6 suites above)
- `date_from`, `date_to` (Required bounded range)
- `group_by` (`DAY` | `WEEK` | `MONTH` | `GATE` | `CATEGORY` | `OFFICER`)
- `gate_id`, `category`, `officer_id` (Optional filters)
- `export_format` (`VIEW` | `CSV` | `PRINT_PDF`)

### 6. Output Information
- Structured summary KPIs, analytical tables, and lightweight HTML5/Canvas/SVG charts (`Q-042` confirms zero external paid chart libs or pure Canvas/SVG JS).
- Downloadable CSV / Printable report header showing generation timestamp, filter criteria, and generating Admin ID.

### 7. Validation Rules
- `date_from <= date_to` and span `<= max_report_range_days` (`M-22`, e.g., 365 days) to prevent unbounded table scans.
- Validate enum inputs cleanly.

### 8. Business Logic
1. Derive all movement/occupancy analytics strictly from authoritative `campus_movements` and `scan_logs`—never interpolate missing `OUT` records as inferred exits in duration averages (`MANUALLY_CLOSED` rows flagged separately from normal Police `EXITED` durations!).
2. Neutralize CSV Formula Injection (`=`, `+`, `-`, `@` leading cell prefixes escaped cleanly during CSV generation!).
3. Log every report export event (`REPORT_EXPORTED`) in `M-21` (`audit_logs`).

### 9. Database Requirements
- **Read-Only Analytical Queries:** `visitor_applications`, `case_records`, `ocr_extractions`, `visitor_passes`, `campus_movements`, `scan_logs`, `police_profiles`, `employee_profiles`.
- Use PostgreSQL aggregate functions (`DATE_TRUNC`, `EXTRACT(EPOCH FROM ...)` for stay duration) with covering date indexes (`M-28`).

### 10. Backend Requirements
- `GET /api/admin/reports/{report_type}` (JSON dataset for tables/charts) and `GET /api/admin/reports/{report_type}/export` (streaming CSV / printable view).
- Enforce memory-safe streaming for large CSV exports (`php://output`).

### 11. Frontend Requirements
- Report selector, date-range picker, filter controls, tabular summary, native/vanilla JS chart rendering (HTML5 Canvas/SVG without prohibited external frameworks), and Print/CSV Export buttons.

### 12. Dependencies
- Upstream: `M-13`, `M-14`, `M-15`, `M-16`, `M-18`, `M-19`, `M-22`, `M-23`, `M-28`.
- Core Services: `M-21` (Logs exports), `M-24`/`M-25` (integration metrics).

### 13. Error Scenarios
- Selected range returns zero records -> render clean "No records match filters" state instead of empty broken table/chart.
- Oversized date range -> reject with HTTP `400` requesting smaller interval.

### 14. Security Requirements
- **CSV Injection Prevention:** Escape cells starting with `=`, `+`, `-`, `@`, `\t`, `\r` in CSV exports.
- **No Unmasked Aadhaar / Raw PII Leaks:** Reports show aggregate statistics or masked identifiers only unless explicitly included in authorized operational logs (`Q-041`).
- Export actions audit-logged in `M-21`.

### 15. Expected Behaviour
Administrators generate accurate, date-bounded analytical reports and CSV/printable exports across visitor categories, entry/exit patterns, CNR/OCR usage, overstays, manual corrections, and all Police officers' scan histories.

- **Unclear / Pending Items:** `Q-041` (Exact export formats required—CSV only, browser Print-to-PDF, or server-side PDF library—and whether visitor names/masked IDs are allowed in CSV exports), `Q-042` (Whether lightweight native Canvas/SVG charts suffice or specific visualization requirements exist).

---

## M-21: Audit Logs

### 1. Module Objective
Maintain an immutable, append-only, tamper-evident chronological audit log of all critical security, authentication, approval, document access, system configuration, and campus occupancy correction events.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status — Read-Only viewer).
- System Backend Services (`M-8`..`M-28` — Append-Only Writers).

### 3. Access Permissions
- **Read / Search:** Strictly `ADMIN` (`M-23`) — or dedicated Auditor role if created (`Q-034`).
- **Update / Delete:** **STRICTLY FORBIDDEN FOR ALL USERS** (including Admins via UI and the application PostgreSQL role!).

### 4. Complete Functionality
- Capture standardized audit records across the entire platform:
  - **Authentication & Security:** Login success/failure, lockouts, logouts, password changes, unauthorized access (`403`) attempts (`M-8`, `M-23`).
  - **Account Governance:** Police registration, verification, approval, rejection, suspension (`M-8`/`M-19`); Employee registration, original doc verification, approval, rejection, suspension (`M-18`).
  - **Visitor & Pass Decisions:** Court Observer / escalated application approvals & rejections, pass revocations (`M-14`), entry ID-mismatch rejections (`M-10`), exit discrepancy flags (`M-11`).
  - **Campus Occupancy Corrections (Mandatory):** Every manual `M-15` missing-OUT closure with `old_state_json`, `new_state_json`, correction reason, and Admin identity.
  - **Document Access & Governance:** Every `M-17` document view/stream, verification decision, and retention purge.
  - **Configuration & Reporting:** Every `M-22` System Settings change (`old_value`, `new_value`), `M-20` report exports, and `M-24`/`M-25` critical fallback/error events.
- Provide rich search & filtering UI in Admin Portal: Actor (User ID/Role/Name), Event Category, Action Type, Target Entity Type & ID, Outcome (`SUCCESS` | `FAILURE`), Date/Time range, Source IP.
- Expandable detail drawer showing exact JSON before/after state diffs.

### 5. Input Fields
- *(Admin Viewer Filters)*: `date_from`, `date_to`, `actor_user_id`, `actor_role`, `event_category`, `action_type`, `target_entity_type`, `target_entity_id`, `ip_address`, `search_query`, `page`.

### 6. Output Information
- Chronological immutable audit records: Audit ID, Timestamp (UTC/Server TZ), Actor Name & Role, Action Type, Target Entity & ID, Summary, Before/After JSON Diff, Reason/Remarks, Client IP & User-Agent summary.

### 7. Validation Rules
- Every internal audit write call MUST supply valid `action_type`, `actor_type`, `target_entity_type`, and `outcome`.
- For state-modifying Admin actions (`M-15` corrections, `M-22` settings, `M-14`/`M-18`/`M-19` rejections/revocations), non-empty `reason` or `diff` payload is enforced.
- Reject any HTTP `PUT`/`PATCH`/`DELETE` attempts against audit endpoints with HTTP `405`/`403`.

### 8. Business Logic
1. Provide a central `AuditLogService` (`M-21`/`M-28`) usable inside existing DB transactions (so if an `M-15` correction commits, its audit log commits atomically; if the audit insert fails, the correction rolls back!).
2. For security failures (like failed logins or blocked `403` access), write audit events outside rolled-back business transactions so security failures persist even when the offending request aborts!
3. Never store plaintext passwords, full 12-digit Aadhaar numbers, session IDs, or private HMAC keys inside `old_state_json`/`new_state_json`!

### 9. Database Requirements
- **Logical Entity:** `audit_logs` (audit_id [BIGSERIAL/UUID], occurred_at [TIMESTAMPTZ DEFAULT NOW()], actor_user_id [nullable for anonymous/system], actor_role, actor_identifier_snapshot, event_category, action_type, target_entity_type, target_entity_id, outcome, reason, old_state_jsonb, new_state_jsonb, ip_address, user_agent, request_id).
- **Database Hardening (`M-28`):** Revoke `UPDATE` and `DELETE` privileges on `audit_logs` from the PHP application's PostgreSQL database user! Only `INSERT` and `SELECT` permitted.

### 10. Backend Requirements
- Central `AuditLogger` PHP service with two modes: `logTransactional(...)` (shares active PDO transaction) and `logStandalone(...)` (independent connection/commit for failed auth/errors).
- Read-only paginated API `GET /api/admin/audit-logs`.

### 11. Frontend Requirements
- Clean chronological log table with color-coded event badges (`SECURITY`, `APPROVAL`, `OCCUPANCY_CORRECTION`, `DOCUMENT_ACCESS`, `SETTINGS`).
- Expandable row/modal diff viewer showing clean Before vs. After key-value comparison.
- Prominent banner stating "Audit logs are immutable and cannot be modified or deleted."

### 12. Dependencies
- Upstream: Every operational module (`M-8`..`M-28`) pushes events here.
- Core Services: `M-23` (RBAC), `M-28` (PostgreSQL privilege hardening & security).

### 13. Error Scenarios
- Application attempts audit write with missing mandatory context -> log fallback error to server security log and fail transactional operations (`M-15` correction must never proceed unaudited).
- Audit DB privilege tampering attempt -> PostgreSQL rejects `UPDATE`/`DELETE` at engine level.

### 14. Security Requirements
- **DB-Level Append-Only Enforcement:** PHP DB role has `INSERT, SELECT` only on `audit_logs`.
- **PII Redaction in Logs:** Mask Aadhaar/passwords/secrets prior to serializing audit JSON snapshots.
- Read access strictly limited to `ADMIN` (`M-23`); export of audit logs itself triggers an `AUDIT_LOG_EXPORTED` entry!

### 15. Expected Behaviour
Every sensitive action—especially Admin manual occupancy corrections (`M-15`), approvals/rejections (`M-14`/`M-18`/`M-19`), document views (`M-17`), settings edits (`M-22`), and authentication failures—is immutably recorded and inspectable by authorized Administrators.

- **Unclear / Pending Items:** `Q-038` (Retention/archival policy for audit logs — e.g., minimum 3–7 years legal retention?), `Q-043` (Should cryptographic hash-chaining of `audit_logs` rows be included for extra tamper detection?).

---

## M-22: System Settings

### 1. Module Objective
Provide Administrators with a centralized, validated, audit-logged configuration panel to govern campus operating hours, security thresholds, document/OCR limits, CNR integration settings, notification toggles, and **provisional configurable rules for `M-6` Visitor Pass Generation** until final mentor decisions are locked.

### 2. Module Users
- Authenticated Court Administrators (`ADMIN` role, `ACTIVE` status).

### 3. Access Permissions
- View & Update System Settings: Strictly `ADMIN` (`M-23`).
- *(Public-safe read subset exposed cleanly to `M-1` Home Page; internal modules read typed config values directly.)*

### 4. Complete Functionality
Organize configurable parameters into clean domains:
1. **Provisional Pass Generation Rules (`M-6` Configurable Hooks):**
   - Auto-generate pass after validation (per category/purpose toggle).
   - Require Admin approval overrides per category/purpose (Court Observer locked `true` per finalized rule!).
   - Pass validity window mode (`VISIT_DATE_CAMPUS_HOURS` | `CUSTOM_HOURS`), grace period minutes, advance booking days allowed for hearings.
   - Single-visit (`1 IN + 1 OUT`) vs. Same-day multi-entry toggle (`PM-003`).
   - Daily pass cap / per-mobile rate threshold (`PM-004`).
2. **Campus Operations & Gates:**
   - Court Name & Maintenance Mode toggle (`M-1`).
   - Campus opening time & closing time (`M-1`, `M-13`, `M-15`).
   - Overstay alert threshold (minutes past closing time or max hours inside).
   - Gate Registry management (Add/Enable/Disable Gate names & codes used by `M-8`/`M-9`/`M-10`/`M-11`).
3. **Document & OCR Rules (`M-5`, `M-17`, `M-25`):**
   - Max upload file size (MB), allowed document MIME types.
   - Unmasked Aadhaar policy (`REJECT_UNMASKED` | `AUTO_MASK` — default per `Q-018`).
   - OCR engine enabled/timeout/confidence warning threshold.
   - Document retention days (`Q-039`).
4. **CNR Integration (`M-24`):**
   - Integration enabled flag, endpoint URL/timeout/retries, manual fallback permission toggle (`M-3`), manual fallback routing rule (`REQUIRE_ADMIN_APPROVAL` vs. provisional handling).
5. **Security & Session Policy (`M-23`):**
   - Max failed login attempts before lockout, lockout duration (minutes), session idle timeout (minutes), rate-limit thresholds.
6. **Notifications (`M-27`):**
   - Enable/disable Email/SMS channels, SMTP/gateway configuration references (secrets managed securely via env/encrypted config, never echoed back in plaintext!).

### 5. Input Fields
- Typed configuration key-value groups across the 6 domains above + Gate CRUD inputs (`gate_code`, `gate_name`, `gate_status`) + `change_reason` (optional/recommended note for audit).

### 6. Output Information
- Categorized configuration form showing current values, validation bounds, last updated timestamp & Admin actor.
- Masking of sensitive credentials (e.g., SMTP password / API keys shown as `********` once saved).

### 7. Validation Rules
- Strict server-side type & boundary validation per setting key (e.g., `max_file_size_mb` between 1 and 10; `campus_open_time < campus_close_time`; `failed_login_limit >= 3`; `session_idle_timeout >= 5`).
- **Immutable Finalized Rule Guard:** Settings CANNOT allow disabling mandatory rules finalized in SRS (e.g., Admin CANNOT toggle off `court_observer_requires_approval` or `audit_logging_enabled` or `auto_close_missing_out`!).

### 8. Business Logic
1. Store settings with explicit metadata (`setting_key`, `setting_value`, `data_type`, `is_public_safe`, `is_locked_finalized`, `updated_by`, `updated_at`).
2. Any update compares old vs. new values, updates PostgreSQL inside transaction, invalidates settings cache (if any), and writes a detailed `SETTINGS_UPDATED` record to `M-21` (`audit_logs`)!
3. Secrets (API keys, SMTP credentials) are masked in UI responses and encrypted at rest (`M-28`) or sourced from protected environment config outside DB UI.

### 9. Database Requirements
- **Logical Entities:**
  - `system_settings` (setting_key [PK], category, setting_value, value_type [`STRING` | `INT` | `BOOL` | `JSON` | `TIME`], is_public_safe, is_sensitive, description, updated_by_admin_id, updated_at)
  - `gates` (gate_id [PK], gate_code [UNIQUE], gate_name, location_notes, is_active, created_at, updated_at)
- **Write:** `audit_logs` (`M-21`).

### 10. Backend Requirements
- Central `SettingsService` providing typed getters (`getInt`, `getBool`, `getString`) with safe fallback defaults for all 28 modules.
- Admin API `GET /api/admin/settings`, `PUT /api/admin/settings`, and `POST/PATCH /api/admin/gates` protected by `M-23` RBAC + CSRF.

### 11. Frontend Requirements
- Tabbed settings workspace separated cleanly into the 6 policy domains, showing helper text explaining each setting's impact (especially highlighting `Provisional M-6 Pass Rules pending Mentor Decision`).
- Unsaved changes warning and confirmation feedback on save.

### 12. Dependencies
- Upstream: `M-23` (Auth/RBAC), `M-28` (DB & Encryption).
- Core Services: `M-21` (Audit Logs).
- Downstream Consumers: `M-1`, `M-2`, `M-3`, `M-4`, `M-5`, `M-6`, `M-8`, `M-9`, `M-13`, `M-15`, `M-17`, `M-23`, `M-24`, `M-25`, `M-26`, `M-27`.

### 13. Error Scenarios
- Admin submits `campus_open_time >= campus_close_time` -> HTTP `400` validation error; no settings modified.
- Attempt to edit a finalized-locked policy key -> HTTP `403/400` ("Locked by finalized system policy").
- Invalid numeric range -> HTTP `400` highlighting exact field.

### 14. Security Requirements
- Never return plaintext API secrets or SMTP passwords back to the browser (`GET /api/admin/settings` masks secrets; empty password input preserves existing secret).
- Prevent modifying finalized security/compliance rules (`court_observer_requires_approval`, `never_auto_close_out`) via Admin UI tampering.
- All configuration changes audit-logged (`M-21`).

### 15. Expected Behaviour
Administrators safely tune operational hours, security lockouts, gate lists, OCR/document rules, and provisional `M-6` pass generation rules through a validated, audit-logged configuration panel, while finalized core compliance rules remain protected against accidental misconfiguration.

- **Unclear / Pending Items:** `Q-044` (Should an Admin be able to bootstrap/edit API credentials for `M-24`/`M-25`/`M-27` in `M-22` UI or strictly via server `.env` config files outside webroot?), `PM-001`..`PM-008` (Mentor decisions that will convert provisional `M-6` toggles into finalized rules).
