# Deliverable 2 & 3: All Three Portal Designs & Page-by-Page Layouts

**Document ID:** `CVMS-P2-DEL-02-03`  
**Scope:** Structural shell architecture and page-by-page layout blueprints for **Visitor Portal**, **Police Portal**, and **Admin Portal**, covering every screen associated with `M-1` through `M-28`.

---

## 1. Three-Portal Shell Differentiation

| Dimension | Visitor Portal (`M-1`–`M-7` + `M-18` Reg) | Police Portal (`M-8`–`M-12`) | Admin Portal (`M-13`–`M-22`) |
| :--- | :--- | :--- | :--- |
| **Shell Pattern** | Clean Top Institutional Bar + Centered Guided Container (`max-width: 860px`, Home `max-width: 1120px`) | High-Contrast Gate Header (`64px`) + Zero-Sidebar Focus Canvas (`max-width: 1080px`) | Fixed Left Sidebar (`260px`, collapsible `< 1024px`) + Top Utility Header (`64px`) + Fluid Main Workspace |
| **Ergonomic Priority** | Low-cognitive-load progressive guidance for citizens on mobile or kiosk | Arm's-length readability, `48px+` gate confirmation buttons, instant USB/Camera QR readiness | High-density scannable grids, sticky filters, slide-over dossier/audit drawers |
| **Navigation Chrome** | Breadcrumb + Stepper bar during registration | 3-Tab Top Switcher (`Dashboard`, `QR Scanner`, `My Scan History`) + Active Gate Badge | Categorized Left Rail (`Monitoring`, `Operations & Records`, `Staff Accounts`, `Governance`) |

---

## 2. Visitor Portal — Page-by-Page Layouts (`VP-01` to `VP-17`)

### `VP-01` Home Page (`M-1`)
```text
+-------------------------------------------------------------------------+
| [Brass 3px Top Line]                                                    |
| [Crest] Court Campus Visitor Management System     [Track] [Staff Menu] |
+-------------------------------------------------------------------------+
| [Notice Banner - Configurable from M-22: Campus Hours 09:00 - 18:00]    |
|                                                                         |
| +-----------------------------------+ +-------------------------------+ |
| | HERO BLOCK                        | | PREREQUISITE CHECKLIST CARD   | |
| | Digital Campus Entry Pass         | | - Campus Entry/Exit Only      | |
| | [Apply for Visitor Pass ->] (Pri) | | - Mandatory Gov ID Image      | |
| | [Track Approval App ->]     (Sec) | | - Masked Aadhaar Recommended  | |
| +-----------------------------------+ +-------------------------------+ |
|                                                                         |
| [Card 1: Litigant Visits]   [Card 2: Others]   [Card 3: Tracking Scope] |
|                                                                         |
| Portal Access Strip: [Police Portal Login] [Police Reg] [Employee Reg]  |
+-------------------------------------------------------------------------+
```

### `VP-02` Visitor Category Selection (`M-2`)
- **Top Stepper:** `1. Category` *(Active)* -> `2. Details & Case` -> `3. Document & OCR` -> `4. Review / Pass`
- **Two Equal Selection Cards:** `Litigant` *(routes to `M-3`)* vs. `Others` *(dynamically expands 5 structured radio tiles below: `Witness`, `Witness Companion`, `Police (Campus Visitor)`, `Court Attendee`, `Ongoing Court Proceedings Observer` — Observer tile displays explicit Amber badge: `"Requires Compulsory Purpose, Case Info & Admin Approval"`).*
- **Footer Bar:** `[Back to Home]` (left) · `[Continue ->]` (right, disabled until valid selection).

### `VP-03` & `VP-04` Litigant Registration — Self & Applicant-on-Behalf (`M-3`)
- **Top Stepper:** Step `2. Details & Case` *(Active)*
- **Section A — Application Mode Switcher:** Two prominent segmented cards:
  - `Applying Personally (Self)` -> Renders single **Litigant / Applicant Details** card.
  - `Applying on Behalf of Litigant` (`VP-04`) -> Splits cleanly into two side-by-side/stacked visibly labeled panels:
    - **Panel 1: Applicant Details** (Name, Mobile, Email, Relationship to Litigant, Reason Litigant Cannot Apply e.g. `Arrested / In Custody`, `Hospitalized / Incapacitated`) + configurable Pass-Holder clarification tag (`Q-008`).
    - **Panel 2: Actual Litigant Details** (Litigant Full Name, Party Role, Address/Custody Status, Mobile optional if arrested).
- **Section B — CNR Lookup (`VP-05`) & Case Review / Manual Fallback (`VP-06`):**
  - Inline CNR input (`16-char uppercase monospace`) + `[Verify Case via CNR]` primary action.
  - *Verified State (`VP-06a`):* Green-bordered **Officially Verified Court Record Card** displaying Case Title, Court Establishment, Parties, Case Status, and highlighted **Officially Scheduled Hearing Date**.
  - *Unavailable Fallback State (`VP-06b`):* Amber warning banner (`"Official Court Integration Unavailable — Permitted Manual Entry"`) revealing editable manual case fields with prominent `"Not Officially Verified"` tag + notice for `Case Hearing` approval check.
- **Section C — Visit Purpose Selection (`VP-07`):**
  - Three radio-card tabs:
    1. `Case Hearing`: Date picker locked/validated strictly to **Official Scheduled Hearing Date** (shows lock notice preventing arbitrary date entry).
    2. `Advocate Visit`: Reveals Advocate Name, Bar ID (optional), Meeting Reason, Requested Date.
    3. `Other Legitimate Court-Related Visit`: Reveals Purpose Category, Justification textarea, Requested Date.
- **Sticky Bottom Action:** `[<- Category]` · `[Continue to Document Upload ->]`.

### `VP-08` Others Registration (`M-4`)
- **Top Context Banner:** Displays locked subcategory badge from `M-2`. If `Court Proceedings Observer`, prominent **Amber Institutional Banner**: `"Admin Verification Mandatory — A Reference Number will be issued for Application Tracking (M-7) before any pass is generated."`
- **Layout Order:**
  1. **Embedded Document Upload & OCR Assist (`VP-09`–`VP-11`):** Encourages uploading Masked Aadhaar upfront so fields auto-populate cleanly (while preserving full manual typing).
  2. **Personal Identity Fields:** Full Name, Mobile, Email, Gender, DOB/Age, Address, Gov ID Type & Masked ID Number (`XXXX-XXXX-1234`) with `"OCR Pre-filled — Verify Accuracy"` micro-tags where applicable.
  3. **Subcategory-Specific Block:**
     - *Court Observer:* Compulsory Detailed Visit Purpose + Compulsory Case Details (Case No / CNR optional lookup / Courtroom / Parties / Date).
     - *Witness:* Summons/Case Reference, Court Name.
     - *Witness Companion:* Primary Witness Name, Reference/Mobile, Relationship.
     - *Police Visitor:* Service Badge No, Station/Unit, Official Duty Ref.
     - *Court Attendee:* Specific Visit Purpose & Date.

### `VP-09`, `VP-10`, `VP-11` Document Upload, OCR Processing & OCR Review (`M-5` / `M-25`)
- **Upload Card (`VP-09`):** Clear accepted-documents strip (`Masked Aadhaar`, `Bank Passbook`, `Other Gov ID`), visual Masked Aadhaar masking guide (`XXXX XXXX 1234`), file size/format bounds (`JPG/PNG/PDF`), drag-and-drop zone with `[Choose File]` / camera capture trigger.
- **OCR Processing State (`VP-10`):** Inline progress bar + skeleton placeholders inside the extracted-fields column (`"Extracting permitted identity fields..."`) with non-blocking timeout protection.
- **OCR Review Split View (`VP-11`):**
  - **Left Column (`45%`):** Uploaded Document Image Preview (with zoom/replace controls).
  - **Right Column (`55%`):** Editable Extracted Data Form (`Name`, `Masked ID Last 4`, `DOB/YOB`, `Gender`, `Address`) + Amber compliance notice: `"OCR assists data entry only and is NOT proof of document authenticity. Please verify and correct any errors."` + Red alert if unmasked 12-digit Aadhaar is detected (`Q-018`).

### `VP-12` Review & Submission Confirmation (`M-3`/`M-4`/`M-27`)
- Clean grouped read-only summary: Category, Applicant vs. Actual Litigant (if applicable), Case Status Badge (`Verified` vs. `Manual Fallback`), Visit Purpose & Date, Document Summary, Declaration Checkbox -> `[Submit Application]`.
- Transitions either directly to **Pass Display (`VP-14`)** (for validated non-approval categories under provisional `M-6`) OR **Submitted Confirmation Card** showing large monospace **Reference Number** + `[Track Application Status ->]` (`VP-13`) for approval-gated submissions.

### `VP-13` Application Tracking (`M-7`)
- **Clarification Banner:** `"For applications requiring Administrative Verification (e.g., Court Proceedings Observers). Standard passes are issued directly upon registration."`
- **Lookup Card:** Monospace `Reference Number` + Secondary Verification input (`Registered Mobile` / OTP per `Q-022`) + `[Check Status]`.
- **Result Card:**
  - Horizontal/Vertical **5-Step Status Tracker**: `1. Submitted` -> `2. Under Verification` -> `3. Approved` *(or branch `Rejected` with non-sensitive Admin reason)* -> `4. Pass Generated`.
  - When `Pass Generated`, prominent green action bar: `[View & Download Visitor Pass ->]` (`VP-14`/`VP-15`).

### `VP-14` & `VP-15` Visitor Pass Display & Download (`M-6` / `M-26`)
- **Provisional Rule Flexibility Banner (Admin-Configurable):** Displays issuance mode badge (`Provisional Auto-Issued` vs. `Admin Verified & Approved`) and configurable validity rule text without hardcoding frozen mentor rules (`PM-001`–`PM-008`).
- **Official Pass Card Layout:**
  - Top Crest Strip: Court Name + `PASS ID: CVP-20261212-8F3K9` (Monospace) + Status Pill (`ACTIVE`).
  - Left (`65%`): Pass Holder Name, Category/Subcategory badge, Masked ID Ref, Visit Date & Configurable Time Window, Case/Purpose Ref, Gate Instructions (`"Present original Gov ID at campus entry and exit. Valid for campus perimeter IN/OUT."`).
  - Right (`35%`): High-contrast `220×220px` QR Code + `"Single QR for Entry & Exit"` caption.
- **Action Strip (`VP-15`):** `[Download PDF / Pass Card]`, `[Download QR Image]`, `[Print Pass]` (triggers clean `@media print` pass-only sheet hiding site navigation).

### `VP-16` Employee Self-Registration (`M-18` Public Intake) & `VP-17` Maintenance / Error State (`M-1`/`M-28`)
- **`VP-16`:** Clean single-card form capturing Employee Name, Employee Code, Designation, Department/Section, Official Email, Mobile, Password, Authorization Document Reference, and **Compulsory Original Organizational Authorization Document Upload** (`M-18`), explicitly advising that Admin manual inspection is required before activation.
- **`VP-17`:** Clean institutional maintenance / HTTP `503` recovery card showing notice banner, emergency helpdesk message, and `[Retry / Return Home]`.

---

## 3. Police Portal — Page-by-Page Layouts (`PP-01` to `PP-14`)

### `PP-01` Police Login & `PP-02` Officer Registration (`M-8` / `M-23`)
- Centered `440px` institutional authentication card with Shield/Crest mark, Service Badge / Email input, Password reveal toggle, and `[Sign In to Gate Terminal]`.
- Clear status banner if account is `Pending Admin Verification`, `Rejected`, or `Suspended`.
- Secondary tab/link to **`PP-02` Police Registration Request** (`Name`, `Service/Badge ID`, `Rank`, `Station/Unit`, `Contact`, `Password`, conditional Service ID doc per `Q-024`) with explicit Admin-approval requirement callout.

### `PP-03` Police Dashboard & `PP-04` Profile/Password (`M-8`)
- **Top Gate Terminal Bar:** Officer Name & Badge ID · **Active Gate Selector Dropdown/Badge** (`Main Gate 1`, `East Gate`, etc.) · Quick Tabs (`Dashboard`, `QR Scanner`, `My Scan History`) · `[Profile]` · `[Logout]`.
- **Dashboard Body (`PP-03`):**
  - Giant primary launch card: **`[Open QR Gate Scanner ->]`** (`PP-05`).
  - Personal Shift KPI Row (strictly for this officer): `My Scans Today`, `Entries Confirmed (IN)`, `Exits Confirmed (OUT)`, `Rejected / Failed Scans`.
  - Compact "My Last 5 Scans" quick preview linking to `PP-14`.
- **`PP-04` Profile:** View badge/rank/station, update contact, change password form.

### `PP-05`, `PP-06`, `PP-07` QR Scanner Workspace (`M-9`)
```text
+-------------------------------------------------------------------------+
| [Police Crest] Gate Terminal | Active: Main Gate 1 | Officer: SI Verma  |
+-------------------------------------------------------------------------+
| [Dashboard]  [* QR Scanner *]  [My Scan History]                        |
+-------------------------------------------------------------------------+
| +-----------------------------------+ +-------------------------------+ |
| | SCANNER PANEL (50%)               | | QUICK STATUS / HARDWARE INPUT | |
| | [Camera Viewfinder / Permission   | | [USB Scanner Auto-Focus Box ] | |
| |  Screen PP-06 / Active Frame PP-07| | [Optional Manual Pass ID Box] | |
| | ]                                 | |                               | |
| | [Switch Camera] [Torch/Pause]     | | Last Scan: CVP-8F3K9 (IN OK)  | |
| +-----------------------------------+ +-------------------------------+ |
+-------------------------------------------------------------------------+
```
- **`PP-06` Camera Permission Screen:** Centered prompt inside viewfinder frame explaining why camera access is needed + `[Allow Camera Access]` + fallback banner `"Camera unavailable? Use USB QR scanner box on right."`
- **`PP-07` Active Scanning State:** Crisp corner-bracket viewfinder overlay, subtle scanning indicator line (`250ms` pulse on detection), camera selector dropdown, instant decode feedback without locking UI.

### `PP-08`, `PP-09`, `PP-10`, `PP-11` Visitor Dossier, Identity Verification & IN/OUT Confirmation (`M-9`, `M-10`, `M-11`)
- **Split Verification Screen (Replaces/Expands below Scanner upon decode):**
  - **Full-Width Top Direction Banner:**
    - Green Banner (`ELIGIBLE FOR ENTRY — IN`) when no open `IN` exists (`PP-10`).
    - Blue Banner (`VISITOR ALREADY INSIDE — ELIGIBLE FOR EXIT — OUT`) when open `IN` exists (`PP-11`), showing Entry Timestamp, Entry Gate, and Elapsed Stay Duration.
  - **Left Card — Visitor Identity Dossier (`PP-08`):** Pass Holder Name, Category & Subcategory Badge, Masked Gov ID (`XXXX-XXXX-1234` + ID Type), Optional Document Thumbnail (`Q-028`), Case/CNR Badge (`Officially Verified` vs `Manual Unverified`), Applicant-vs-Litigant separation if `On-Behalf`.
  - **Right Card — Physical Identity Verification & Action (`PP-09`):**
    - Mandatory large tap-target checklist box: `[ ] I have physically verified the visitor's original government ID matches the pass details`.
    - Optional Gate Remarks input.
    - Primary `48px` CTA: **`[CONFIRM ENTRY (IN)]`** (Green solid on `PP-10`) or **`[CONFIRM EXIT (OUT)]`** (Blue solid on `PP-11`).
    - Distinct Secondary Danger Action: `[Reject — Identity Mismatch / Security Denial]` (opens required reason selector).

### `PP-12` Invalid Pass Screen & `PP-13` Scan Failure Screen (`M-9`–`M-11`)
- **`PP-12` Invalid/Expired/Cancelled/Duplicate Pass:** Full-width **Red Alert Panel** (`ACCESS DENIED — INVALID PASS`), specific large-type failure code (`EXPIRED PASS`, `CANCELLED BY ADMIN`, `UNRECOGNIZED / TAMPERED QR`, `ALREADY EXITED`, `DUPLICATE SCAN DETECTED`), recorded scan confirmation (`"Failed attempt logged"`), and giant `[Scan Next Visitor]` button.
- **`PP-13` Scan Failure / Identity Rejection / Network Error:** Explicit diagnostic banner explaining whether identity was rejected by officer (`ENTRY DENIED — RECORDED`) or gate connectivity dropped (`SERVER UNREACHABLE — DO NOT ADMIT WITHOUT VERIFICATION`), plus retry/reset controls.

### `PP-14` Personal Scan History (`M-12`)
- **Explicit Scope Header:** `"Personal Scan History — Showing scans recorded by <Officer Name & Badge> only."`
- **Filter Strip:** Date Range, Outcome (`All` | `Success` | `Failed`), Direction (`IN` | `OUT` | `Rejected`), Search Pass/Visitor.
- **Chronological Table:** Timestamp (`tabular-nums`), Pass ID, Visitor Name, Category, Direction Badge, Outcome Badge (`CONFIRMED` vs. `FAILED + Reason`), Gate. Zero officer-switcher dropdown!

---

## 4. Admin Portal — Page-by-Page Layouts (`AP-01` to `AP-15`)

### `AP-01` Admin Login (`M-23`)
- Dedicated institutional Admin authentication portal (`440px` card), explicit `"Authorized Court Administrators Only"` notice, Email/Admin ID + Password + CSRF + lockout feedback.

### Global Admin Shell (`AP-02` to `AP-15`)
```text
+-------------------------------------------------------------------------+
| [Crest] CVMS Admin Console | Search / Quick Status | [Live] [Admin User]|
+------------------+------------------------------------------------------+
| SIDEBAR (260px)  | MAIN CONTENT WORKSPACE                               |
|                  |                                                      |
| OVERVIEW         | [Page Title + Breadcrumb + Primary Page Actions]     |
|  - Dashboard     |                                                      |
|  - Live Monitor  | [KPI / Filter Strip]                                 |
|                  |                                                      |
| OPERATIONS       | [Structured Data Table / Split Detail / Settings]    |
|  - Visitors (14) |                                                      |
|  - In/Out (16)   |                                                      |
|  - Documents(17) |                                                      |
|                  |                                                      |
| ACCOUNTS         |                                                      |
|  - Employees(18) |                                                      |
|  - Police (19)   |                                                      |
|                  |                                                      |
| GOVERNANCE       |                                                      |
|  - Reports (20)  |                                                      |
|  - Audit (21)    |                                                      |
|  - Settings (22) |                                                      |
+------------------+------------------------------------------------------+
```

### Page-by-Page Admin Screen Summaries (`AP-02`–`AP-15`)
- **`AP-02` Admin Dashboard (`M-13`):** 4 Top KPI Cards (`Currently Inside Campus`, `Total Visitors Today`, `Confirmed Entries / Exits`, `Pending Approvals Total`); 2-Column Middle Grid (Left: Category/Purpose breakdown bar list; Right: Actionable Pending Queues `[Court Observers | Employees | Police]` + Overstay & Integration Alerts); Auto-refresh indicator badge (`"Live · Refreshes every 15s"`).
- **`AP-03` Visitor Management (`M-14`):** Queue Tabs (`Pending Approvals [Badge]`, `Manual CNR Fallbacks`, `All Applications`), multi-filter toolbar (Date, Category, Status, Verification Badge), scannable table displaying both Applicant & Actual Litigant where different, clicking row opens `AP-04`.
- **`AP-04` Visitor Detail Page (`M-14`):** 2-Column Dossier Layout: Left (`60%`) displays Applicant Card, Actual Litigant Card (if separate), Case/CNR Card (`Officially Verified` green vs `Manual Fallback` amber), Purpose & Visit Date, and 5-Step Status History; Right (`40%`) displays `M-17` Supporting Document Inline Preview + OCR vs. User-Edited Comparison Table + Decision Panel (`Start Verification`, `Approve & Issue Pass`, `Reject with Mandatory Reason`, or `Revoke Active Pass`).
- **`AP-05` Live Campus Occupancy (`M-15`):** Prominent banner: `"Occupancy includes all visitors with confirmed IN and no matching OUT. Exits are never assumed automatically."` Live KPI (`Total Inside`, `Overstay / Prior-Day Open IN`), Filter bar (Category, Gate, Overstay Only), Table with live ticking duration counter. Every row has `[Record Authorized Exit Correction]` opening a dedicated Modal with `Verified Exit Date/Time`, `Reason Code`, `Detailed Justification`, and red-bordered warning: `"This correction permanently writes a before/after entry to Audit Logs (M-21)."`
- **`AP-06` Entry/Exit Records (`M-16`):** Dual View Tabs: `Tab 1: Entry & Exit Movement Pairs` (highlighting `EXITED` vs `INSIDE` vs `ADMIN CORRECTED` badges) and `Tab 2: All Police Officers' Scan History` (filterable by **Any Police Officer**, Gate, Outcome `Success`/`Failed`, Reason Code) + `[Export CSV]` (`M-20`).
- **`AP-07` Document Management (`M-17`):** Filterable repository (`Visitor IDs`, `Employee Auth Docs`, `Police Docs`), Metadata + SHA-256 + OCR/Aadhaar flags table, clicking `[Inspect]` opens Secure Stream Modal (`no-store`) showing document side-by-side with OCR diff and `[Verify Document]` / `[Mark Unclear/Rejected]` controls + Retention Purge banner (`Q-039`).
- **`AP-08` & `AP-09` Employee Management & Employee Verification (`M-18`):** Directory tabs (`Pending Verification`, `Active`, `Rejected`, `Suspended`) -> Verification page (`AP-09`) embeds Employee credentials, Reference No, **Mandatory Inline Viewer of Original Organizational Authorization Document**, Physical/Original Document Verified checkbox, Remarks input, `[Approve & Activate Account]` / `[Reject with Reason]`.
- **`AP-10` & `AP-11` Police Management & Police Approval (`M-19`):** Directory tabs (`Pending Approval`, `Active`, `Suspended`, `Rejected`) + quick link `[View Officer Scans]` -> Approval/Management screen (`AP-11`) shows Badge No, Rank, Station, Contact, Optional ID Doc, Gate assignment (`Q-025`), `[Activate Officer]`, `[Reject]`, `[Suspend Immediately]` (with active-session termination warning), and `[Unlock Account]`.
- **`AP-12` Reports and Analytics (`M-20`):** Report Type selector (`Footfall & Categories`, `Peak Hours & Stay Duration`, `CNR/OCR Quality`, `Approvals`, `Missing-OUT Corrections`, `Police Scan Activity`), Date Range & Filters, lightweight SVG/Canvas charts + summary tables + `[Export CSV]` / `[Print Report]`.
- **`AP-13` Audit Logs (`M-21`):** Immutable notice strip (`"Append-only ledger — Edit and Delete are disabled at application and database level"`), multi-filter search (Actor, Role, Event Category, Target ID, IP, Date Range), clickable rows expanding a clean **Before vs. After JSON Diff Drawer**.
- **`AP-14` System Settings (`M-22`):** Tabbed configuration workspace (`Provisional M-6 Pass Rules [Pending Mentor]`, `Campus Hours & Gates`, `Documents & OCR`, `CNR Integration`, `Security & Sessions`, `Notifications`). Finalized compliance toggles appear with a subtle Lock icon (`"Locked by Finalized SRS Policy"`). Save action shows summary confirmation and records settings diff in `M-21`.
- **`AP-15` Integration & Notification Health Drawer (`M-24`/`M-25`/`M-27`/`M-28`):** Accessible from Admin header/dashboard alert link; shows live service statuses (`PostgreSQL`, `Document Vault Disk`, `CNR API`, `OCR Engine`, `Notification Queue`), retry queue counts, and recent delivery logs.
