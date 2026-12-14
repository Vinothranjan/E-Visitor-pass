# Deliverable 8 & 9 (Part C): Admin Portal Screen Inventory & UX Specifications (`AP-01` to `AP-15`)

**Document ID:** `CVMS-P2-DEL-08-09C`  
**Modules Covered:** `M-13`, `M-14`, `M-15`, `M-16`, `M-17`, `M-18`, `M-19`, `M-20`, `M-21`, `M-22`, `M-23`–`M-28`

---

## Admin Portal Master Screen Index

| Screen ID | Prompt Task Mapping | Module | Screen Name |
| :--- | :--- | :--- | :--- |
| `AP-01` | C.1 | `M-23` | Admin Login |
| `AP-02` | C.2 | `M-13` | Admin Dashboard |
| `AP-03` | C.3 | `M-14` | Visitor Management Directory & Approval Queue |
| `AP-04` | C.4 | `M-14` | Visitor Detail & Decision Page |
| `AP-05` | C.5 | `M-15` | Live Campus Occupancy & Authorized Exit Correction |
| `AP-06` | C.6 | `M-16`/`M-12` | Entry/Exit Records & All Police Scan History |
| `AP-07` | C.7 | `M-17`/`M-25` | Document Management & Secure Viewer |
| `AP-08` | C.8 | `M-18` | Employee Management Directory |
| `AP-09` | C.9 | `M-18` | Employee Verification (Original Authorization Doc) |
| `AP-10` | C.10 | `M-19` | Police Management Directory |
| `AP-11` | C.11 | `M-19` | Police Approval & Lifecycle Page |
| `AP-12` | C.12 | `M-20` | Reports and Analytics |
| `AP-13` | C.13 | `M-21` | Audit Logs (Immutable + JSON Diff Drawer) |
| `AP-14` | C.14 | `M-22` | System Settings (Configurable `M-6` Rules & Policies) |
| `AP-15` | 28-Mod Completeness | `M-24`/`M-25`/`M-27`/`M-28` | Integration & Notification Health Monitor |

---

## Detailed UX Specifications (`AP-01` to `AP-15`)

### `AP-01`: Admin Login (`M-23`)
1. **User objective:** Authenticate securely into the Court Admin Console.
2. **Main action:** Enter Admin Username/Email + Password and click `Sign In` (`-> AP-02`).
3. **Secondary action:** Return to Public Home (`VP-01`).
4. **Navigation path:** Dedicated Admin URL -> `AP-01` -> `AP-02`.
5. **Input requirements:** `identifier`, `password`, `csrf_token`.
6. **Validation behaviour:** Rejects non-`ADMIN` roles (even valid Police credentials cannot log in here!) and enforces brute-force lockout (`M-22`/`M-23`).
7. **Loading state:** Spinner inside `Sign In` button (`"Verifying Credentials..."`).
8. **Success state:** Creates hardened session and opens `AP-02` Admin Dashboard.
9. **Error state:** Generic credential failure (`"Invalid Admin credentials"`) or lockout countdown banner (`423`).
10. **Empty state:** Clean institutional authentication card (`440px`) with `"Restricted Administrative Portal"` notice.

### `AP-02`: Admin Dashboard (`M-13`)
1. **User objective:** Monitor real-time campus occupancy, daily statistics, pending approval queues, and system alerts at a glance.
2. **Main action:** Triage pending queues or click directly into `Live Campus Occupancy` (`-> AP-05`), `Pending Visitors` (`-> AP-03`), `Pending Employees` (`-> AP-08`), or `Pending Police` (`-> AP-10`).
3. **Secondary action:** Trigger manual refresh or open `AP-15` System Health Drawer.
4. **Navigation path:** `AP-01` -> `AP-02` -> Any Admin module via sidebar or KPI cards.
5. **Input requirements:** Optional date selector (defaults to Today).
6. **Validation behaviour:** Every background JSON poll (`15s` configurable) validates `ADMIN` session and redirects cleanly to `AP-01` on expiration.
7. **Loading state:** Subtle KPI card shimmer on initial load; silent non-jarring background dot pulse during periodic polling.
8. **Success state:** Displays 4 primary KPIs (`Currently Inside Campus`, `Total Visitors Today`, `Confirmed IN / OUT`, `Pending Approvals`), Category breakdown bars, Actionable Pending Queues, and Overstay/Integration Alerts.
9. **Error state:** Transient poll error shows compact amber status chip (`"Live update paused — Retry"`) without wiping existing visible numbers.
10. **Empty state:** Early-morning zero-visitor state displays `0` metrics cleanly and `"No pending approvals or active alerts"` positive confirmation.

### `AP-03`: Visitor Management (`M-14`)
1. **User objective:** Browse, filter, and triage visitor applications, prioritizing Court Proceedings Observers and manual-fallback reviews.
2. **Main action:** Click any application row to inspect and decide (`-> AP-04`).
3. **Secondary action:** Switch queue tabs (`Pending Approvals`, `Manual CNR Fallbacks`, `All Applications`), filter/search, or reset filters.
4. **Navigation path:** Sidebar `Visitor Management` / `AP-02` -> `AP-03` -> `AP-04`.
5. **Input requirements:** Search string (Ref No, Pass No, CNR, Name, Mobile), Date range, Category, Workflow Status, Verification Mode.
6. **Validation behaviour:** Validates bounded pagination and date ranges.
7. **Loading state:** 8-row skeleton table on tab/filter change.
8. **Success state:** Scannable table showing Reference/Pass ID, Visitor & Applicant (distinctly tagged if `On-Behalf`), Category/Purpose, Case Status pill (`Officially Verified` vs `Manual Fallback`), Application Status (`Submitted`, `Under Verification`, `Approved`, `Rejected`, `Pass Generated`), and Action link.
9. **Error state:** Invalid filter alert or query timeout banner with `[Retry]`.
10. **Empty state:** When Pending Approvals queue is clear, shows check icon and `"All approval-gated visitor requests have been processed"` + link to `All Applications`.

### `AP-04`: Visitor Detail Page (`M-14`)
1. **User objective:** Verify a visitor dossier (separated Applicant vs. Actual Litigant, Case/CNR authenticity, Supporting Document & OCR diff) and approve, reject, or revoke a pass.
2. **Main action:** Click `Mark Under Verification`, `Approve & Generate Pass`, `Reject Application`, or `Revoke Active Pass`.
3. **Secondary action:** Open full document modal (`M-17`), inspect `M-7` status history timeline, or return to `AP-03`.
4. **Navigation path:** `AP-03` -> `AP-04` (decision updates `AP-03` & `M-7`).
5. **Input requirements:** Decision action + mandatory reason text when `Reject` or `Revoke Pass` is selected; optional internal notes.
6. **Validation behaviour:** Rejects empty rejection/revocation reasons; server locks row (`FOR UPDATE`) to block concurrent double-decisions.
7. **Loading state:** Decision action button spinner + modal disable during commit.
8. **Success state:** Status pill updates cleanly (e.g., `Pass Generated` via provisional `M-6`), `M-27` notification dispatched, `M-21` audit logged, toast confirms outcome.
9. **Error state:** Concurrent Admin conflict shows HTTP `409` warning (`"Application already processed by <Admin>"`); pass generation error preserves state safely.
10. **Empty state:** Optional fields (e.g., Secondary Applicant when `SELF`) collapse/label `"Same as Actual Litigant (Self Application)"`.

### `AP-05`: Live Campus Occupancy (`M-15`)
1. **User objective:** Track every visitor currently inside campus (`IN` exists without matching `OUT`), spot overstays without auto-assuming exit, and execute audit-logged manual exit corrections when authorized.
2. **Main action:** Inspect live roster or click `Record Authorized Exit Correction` on a missing-OUT row (opens Correction Modal).
3. **Secondary action:** Filter by `Overstay / Prior-Day Only`, Gate, or Category; refresh roster.
4. **Navigation path:** `AP-02` / Sidebar `Live Monitoring` -> `AP-05` -> Modal Correction (`M-15` + `M-21`).
5. **Input requirements:** Filters + Correction Modal inputs (`corrected_exit_timestamp >= entry_at`, `reason_code`, `justification`, `confirm_audit_checkbox`).
6. **Validation behaviour:** Modal blocks future exit timestamps or timestamps earlier than `entry_at`; requires non-empty justification; **zero "Bulk Auto-Close" option exists** (`BR-026`).
7. **Loading state:** Modal submit spinner (`"Recording Audited Correction..."`); subtle live duration tick.
8. **Success state:** Row closes cleanly (`MANUALLY_CLOSED`), live occupancy count decrements, toast shows generated `M-21` Audit Log ID.
9. **Error state:** If Police scanned visitor `OUT` seconds before Admin confirmed correction, displays `409 Conflict` (`"Visitor already exited via Gate"`).
10. **Empty state:** `"Campus is currently clear — 0 visitors with open IN records."`

### `AP-06`: Entry/Exit Records & All Police Scan History (`M-16` / `M-12`)
1. **User objective:** Audit historical campus movement pairs (`IN`/`OUT`) and inspect **all Police officers'** scan histories (valid and failed).
2. **Main action:** Filter records across `Entry & Exit Movements` tab or `All Police Scan History` tab.
3. **Secondary action:** Export filtered dataset (`-> M-20` CSV/Print) or jump to Visitor Dossier (`-> AP-04`) / Audit Entry (`-> AP-13`).
4. **Navigation path:** Sidebar `Entry & Exit Records` (or `AP-10` `"View Officer Scans"`) -> `AP-06`.
5. **Input requirements:** Date range, Officer dropdown (`All Officers` or specific officer), Gate, Direction, Scan Outcome (`Success`/`Failed`), Correction Flag (`Normal` vs `Admin Corrected`), Search.
6. **Validation behaviour:** Bounded date span (`<= M-22` max range); server verifies `ADMIN` role.
7. **Loading state:** Table skeleton during tab switch or filter execution.
8. **Success state:** Tab 1 displays `IN`/`OUT` pairs distinctly tagging `ADMIN CORRECTED` exits; Tab 2 displays every officer's valid & failed QR scans with failure reason codes.
9. **Error state:** Invalid date order or export timeout alert.
10. **Empty state:** `"No movement or scan records found for the selected filter criteria."`

### `AP-07`: Document Management (`M-17` / `M-25`)
1. **User objective:** Inspect supporting government IDs and staff authorization documents via restricted secure streaming, verify authenticity visually against OCR diffs, and govern retention.
2. **Main action:** Click `Inspect Document` to open secure modal viewer and mark `Verified` or `Rejected / Unclear`.
3. **Secondary action:** Filter by Aadhaar alert flags, verification status, or entity scope; trigger eligible retention cleanup (`Q-039`).
4. **Navigation path:** Sidebar `Document Management` (or linked from `AP-04` / `AP-09`) -> `AP-07`.
5. **Input requirements:** Filters + Verification form (`status`: `VERIFIED` | `REJECTED_UNCLEAR`, `notes` mandatory on rejection).
6. **Validation behaviour:** Every document view writes `DOCUMENT_VIEWED` to `M-21`; streams exclusively via `no-store` PHP controller (never public URLs); highlights OCR non-authenticity rule.
7. **Loading state:** Document viewer modal displays spinner until secure image/PDF stream loads.
8. **Success state:** Secure side-by-side preview (Zoom/Rotate controls) + OCR vs. User-Edited comparison + Verification badge updated and logged.
9. **Error state:** File missing or SHA-256 checksum mismatch raises critical red integrity alert (`EX-016`) logged in `M-21`.
10. **Empty state:** `"No documents match your filter criteria."`

### `AP-08`: Employee Management Directory (`M-18`)
1. **User objective:** View and manage court employee registration requests (`Pending Verification`) and active/suspended employee accounts.
2. **Main action:** Click `Verify Document & Review` on a pending employee (`-> AP-09`) or manage active status (`Suspend`/`Reactivate`).
3. **Secondary action:** Search by Employee Code, Name, Department, or Status tab.
4. **Navigation path:** Sidebar `Employee Management` -> `AP-08` -> `AP-09`.
5. **Input requirements:** Tab/status filter + search query.
6. **Validation behaviour:** Server validates `ADMIN` RBAC.
7. **Loading state:** Table skeleton rows.
8. **Success state:** Displays Pending count badge, Employee Code, Name, Designation, Department, Authorization Doc Ref, Status pill, and Review action.
9. **Error state:** Load failure banner with `[Retry]`.
10. **Empty state:** `"No pending employee verification requests"` when queue is empty.

### `AP-09`: Employee Verification Page (`M-18`)
1. **User objective:** Manually inspect an employee's required original organizational authorization document and approve or reject registration.
2. **Main action:** Inspect embedded authorization document (`M-17`), check `[ ] Original organizational authorization document manually verified`, and click `Approve & Activate` or `Reject`.
3. **Secondary action:** Return to directory (`-> AP-08`).
4. **Navigation path:** `AP-08` -> `AP-09` -> `AP-08`.
5. **Input requirements:** `original_doc_verified_checkbox` (Required for Approve), `verification_remarks` (Mandatory for Reject).
6. **Validation behaviour:** `Approve` button stays locked until original-document verification checkbox is checked; automated approval strictly impossible!
7. **Loading state:** Submit spinner during DB commit + `M-27` notification + `M-21` audit write.
8. **Success state:** Account status changes to `ACTIVE` (or `REJECTED`), notification sent, audit entry logged.
9. **Error state:** Concurrent approval `409 Conflict` or missing authorization document warning.
10. **Empty state:** N/A (tied to selected employee record).

### `AP-10`: Police Management Directory (`M-19`)
1. **User objective:** Manage pending Police registration requests, active gate officers, suspended officers, and jump directly to an officer's scan history.
2. **Main action:** Click `Review & Activate` on pending officer (`-> AP-11`) or `Manage Account`.
3. **Secondary action:** Click `View Scan History` (`-> AP-06` pre-filtered by `officer_id`), unlock brute-force locked accounts, or filter status tabs.
4. **Navigation path:** Sidebar `Police Management` -> `AP-10` -> (`AP-11` or `AP-06`).
5. **Input requirements:** Status tab (`Pending Verification`, `Active`, `Suspended`, `Rejected`), Station/Unit filter, search query.
6. **Validation behaviour:** Server enforces `ADMIN` RBAC.
7. **Loading state:** Table row skeleton shimmer.
8. **Success state:** Lists Service/Badge No, Officer Name, Rank, Station, Assigned Gate, Status pill, Total Scans count, and action buttons.
9. **Error state:** Load error banner with `[Retry]`.
10. **Empty state:** `"No pending police account requests awaiting verification."`

### `AP-11`: Police Approval & Lifecycle Page (`M-19`)
1. **User objective:** Verify a Police officer's credentials before account activation, assign gate (`Q-025`), or suspend/deactivate an active officer.
2. **Main action:** Click `Approve & Activate Officer` or `Reject Request` (or `Suspend Account` / `Reactivate` for existing accounts).
3. **Secondary action:** Unlock locked account, trigger password reset (`Q-026`), or jump to officer's scan history (`AP-06`).
4. **Navigation path:** `AP-10` -> `AP-11` -> `AP-10`.
5. **Input requirements:** Verification decision + mandatory `reason` on Reject/Suspend/Deactivate + optional `assigned_gate_id`.
6. **Validation behaviour:** Reject/Suspend requires explicit reason; Suspending an active officer displays warning: `"Active gate session will terminate immediately on next scan/request."`
7. **Loading state:** Action spinner during commit + `M-21` audit log.
8. **Success state:** Officer account updated (`ACTIVE` / `REJECTED` / `SUSPENDED`), `M-27` notification sent, live session killed if suspended.
9. **Error state:** Concurrent processing `409 Conflict` or invalid gate error.
10. **Empty state:** N/A (tied to selected officer).

### `AP-12`: Reports and Analytics (`M-20`)
1. **User objective:** Analyze visitor traffic, category trends, CNR/OCR quality, overstays, and all-officer scan metrics, and export formatted reports.
2. **Main action:** Select report suite + date range and click `Generate Report` or `Export CSV / Print PDF`.
3. **Secondary action:** Switch visualization view (`Charts + Summary` vs `Detailed Table`) or reset date filters.
4. **Navigation path:** Sidebar `Reports & Analytics` -> `AP-12`.
5. **Input requirements:** `report_type` (6 suites), `date_from`, `date_to`, optional `gate_id`, `category`, `officer_id`.
6. **Validation behaviour:** Validates `date_from <= date_to` and bounded date range (`M-22`); CSV export applies formula-injection escaping (`M-20`) and writes `REPORT_EXPORTED` to `M-21`.
7. **Loading state:** Chart/table skeleton placeholders (`"Aggregating Report Data..."`).
8. **Success state:** Renders native HTML5 Canvas/SVG charts + clean tabular metrics (separating `EXITED` vs `ADMIN MANUALLY CLOSED` visits cleanly) + triggers clean CSV download or `@media print` view.
9. **Error state:** Oversized range error (`"Please select a range of 365 days or fewer"`) or export stream error.
10. **Empty state:** Clean `"No records found in selected date range"` panel with `[Adjust Dates]`.

### `AP-13`: Audit Logs (`M-21`)
1. **User objective:** Inspect immutable, append-only security, approval, document-access, settings, and manual occupancy correction logs.
2. **Main action:** Filter logs and click any row to inspect the **Before / After JSON Diff Drawer**.
3. **Secondary action:** Export filtered audit trail (logged in `M-21`) or copy Audit ID.
4. **Navigation path:** Sidebar `Audit Logs` -> `AP-13` (Slide-over Diff Drawer).
5. **Input requirements:** Actor filter, Role, Event Category (`SECURITY`, `APPROVAL`, `OCCUPANCY_CORRECTION`, `DOCUMENT_ACCESS`, `SETTINGS`), Target Entity/ID, IP, Date range.
6. **Validation behaviour:** **Zero edit or delete controls rendered anywhere**; read-only queries strictly parameterized.
7. **Loading state:** Chronological table skeleton (`10 rows`).
8. **Success state:** High-clarity immutable ledger showing Timestamp, Actor, Action Badge, Target, Reason, IP, and expandable Before (Red) vs After (Green) JSON key-value diff drawer.
9. **Error state:** Date validation error or timeout retry alert.
10. **Empty state:** `"No audit events match the applied filters."`

### `AP-14`: System Settings (`M-22`)
1. **User objective:** Configure campus hours, gates, security thresholds, OCR/document rules, CNR integration settings, notification toggles, and **provisional `M-6` pass generation rules**.
2. **Main action:** Switch category tabs, modify editable settings, and click `Save Settings`.
3. **Secondary action:** Add/Enable/Disable Campus Gates, discard unsaved edits, or view locked finalized compliance rules.
4. **Navigation path:** Sidebar `System Settings` -> `AP-14`.
5. **Input requirements:** Validated configuration values across 6 tabs + optional `change_reason` for audit clarity.
6. **Validation behaviour:** Enforces type/range constraints (`open_time < close_time`, `max_file_size 1–10MB`, `failed_login >= 3`), preserves masked secrets when password input left blank, and locks finalized SRS rules (`court_observer_requires_approval`, `never_auto_close_out`) as non-editable switches with lock badges.
7. **Loading state:** Save button spinner + tab lock during transactional save & `M-21` audit write.
8. **Success state:** Toast confirmation (`"Settings updated and recorded in Audit Logs"`), dirty-state cleared.
9. **Error state:** Inline field validation errors (e.g., `"Closing time must be after opening time"`) without saving partial invalid values.
10. **Empty state:** Gate registry displays `"No active gates configured — Add at least one gate for Police terminals"` if uninitialized.

### `AP-15`: Integration & Notification Health Monitor (`M-24` / `M-25` / `M-27` / `M-28`)
1. **User objective:** Diagnose external service outages (CNR API, OCR Engine, Notification Delivery Queue, PostgreSQL/Disk Vault health) without SSH/log diving.
2. **Main action:** View service health statuses and retry failed queued notifications (`M-27`) or trigger CNR connectivity test (`M-24`).
3. **Secondary action:** Close drawer (`-> AP-02`).
4. **Navigation path:** Header Health Indicator / `AP-02` Alert Link -> `AP-15` Slide-Over View.
5. **Input requirements:** Manual retry / health check trigger (`POST`).
6. **Validation behaviour:** `ADMIN` RBAC + CSRF checked on manual retry/ping.
7. **Loading state:** Spinner on specific service health card during live ping.
8. **Success state:** Clean status cards (`HEALTHY` green / `DEGRADED` amber / `OFFLINE` red) with latency metrics and recent notification queue statuses (`SENT` / `FAILED` / `SKIPPED_DISABLED`).
9. **Error state:** Clear diagnostic error summary (never exposing raw API keys or DB passwords!).
10. **Empty state:** `"All integrations operational — 0 failed notifications in queue."`
