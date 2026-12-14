# Deliverable 13: Finalized / Pending Decision Register, Pending Mentor Decisions & Clarifying Questions

**Document ID:** `CVMS-P1-DEL-13`  
**Purpose:** Single source of truth distinguishing **(A) Finalized Immutable Decisions**, **(B) Provisional / Configurable Decisions**, **(C) Pending Mentor Decisions**, and **(D) Clarifying Questions (`Q-001`–`Q-054`)** requiring review before Phase 2 starts.

---

## Part A: Finalized Decisions Register (Locked — Cannot Be Altered Without Stakeholder Change Request)

| Decision ID | Topic / Scope | Finalized Requirement | Source Modules |
| :--- | :--- | :--- | :--- |
| **`FD-001`** | Campus-Only Boundary | Tracks campus entry (`IN`) and exit (`OUT`) only; **does not** track movement between individual courtrooms. | `M-1`, `M-10`, `M-11`, `M-15` |
| **`FD-002`** | Approved Stack | Frontend: HTML5, CSS3, Vanilla JS; Backend: PHP; DB: PostgreSQL; Env: Windows 11, XAMPP, PostgreSQL, pgAdmin. No unapproved frameworks/languages. | All (`M-1`–`M-28`) |
| **`FD-003`** | Complete 28-Module Structure | Exactly 28 modules (`M-1` to `M-28`) across Visitor, Police, Admin portals and Backend/Core; none removed or merged. | `M-1`–`M-28` |
| **`FD-004`** | Visitor Categories | Main categories: `Litigant` and `Others`. `Others` strictly includes: `Witness`, `Witness companion`, `Police`, `Court attendee`, `People visiting to observe ongoing court proceedings`. | `M-2`, `M-3`, `M-4` |
| **`FD-005`** | Litigant Self & On-Behalf | `M-3` supports both self-application and on-behalf application (critical for arrested/unable litigants), storing separate records for `Applicant` and `Actual Litigant / Visitor`. | `M-3`, `M-14` |
| **`FD-006`** | CNR Integration & Unverified Fallback | `M-3` requires CNR lookup via `M-24`, displays official info, provides permitted manual fallback only when integration is unavailable, and never treats manual data as officially verified. | `M-3`, `M-24`, `M-14` |
| **`FD-007`** | Litigant Visit Purposes & Hearing Date | Three purposes: `Case hearing`, `Advocate visit`, `Other legitimate court-related visit`. `Case hearing` is permitted **only** on the officially scheduled hearing date from court info—never solely on visitor-entered date. | `M-3`, `M-24` |
| **`FD-008`** | `Others` Registration & Court Observer Gate | `Others` supports manual entry, Masked Aadhaar upload, OCR extraction, and review/correction. Court proceedings observers require compulsory purpose + case details + mandatory Admin verification/approval prior to pass generation; other `Others` categories follow normal validation. | `M-4`, `M-5`, `M-14`, `M-25` |
| **`FD-009`** | Compulsory Supporting Documents | Government-issued supporting document image (Aadhaar, Bank passbook, etc.) is compulsory for both Litigant and Others, with type/size validation, secure non-webroot storage, restricted access, minimal/no full Aadhaar retention, and OCR **never** treated as authenticity proof. | `M-5`, `M-17`, `M-25`, `M-28` |
| **`FD-010`** | Selective Application Tracking | `M-7` applies ONLY to applications requiring Admin approval (not forcing all visitors into approval), showing Reference Number and states: `Submitted`, `Under Verification`, `Approved`, `Rejected`, `Pass Generated`. | `M-7`, `M-14` |
| **`FD-011`** | Staff Registration Verification Gates | Police registrations require Admin verification before activation (`M-8`/`M-19`). Employees must submit the required original organizational authorization document and be manually verified and approved/rejected by Admin (`M-18`). | `M-8`, `M-18`, `M-19` |
| **`FD-012`** | Gate QR Entry & Exit Rules | Police must log in first; same QR is used for `IN` (first scan) and `OUT` (when already inside); identity verified before confirming; duplicates prevented; expired/invalid/cancelled passes rejected; both successful and failed scans recorded. | `M-8`–`M-12`, `M-26` |
| **`FD-013`** | Scan History Access Scoping | Police view **only their own** scan history (`M-12`); Admin views **all officers'** scan histories (`M-16`). | `M-12`, `M-16`, `M-23` |
| **`FD-014`** | Live Occupancy & Zero Auto-Exit | Visitor is inside campus iff successful `IN` exists without matching successful `OUT`. Never automatically assume exit when `OUT` is missing. Any authorized Admin correction must be audit-logged. | `M-13`, `M-15`, `M-21` |

---

## Part B: Provisional / Configurable Decisions Register

| Prov ID | Area | Current Provisional Understanding | Configurable Control | Linked Mentor Decision |
| :--- | :--- | :--- | :--- | :--- |
| **`PD-001`** | `M-6` Pass Generation Trigger | Automatically generates QR pass after successful automated validation (standard flows) or after required Admin approval (approval-gated flows). | `M-22` per-category auto-issue & approval toggles | `PM-001` |
| **`PD-002`** | `M-6` Pass Validity Window | Single calendar day (`requested_visit_date`) during configured campus operating hours (`M-22`). | `M-22` validity window & grace-minute settings | `PM-002` |
| **`PD-003`** | `M-6` / `M-11` Re-Entry Policy | Single visit cycle (`1 IN` + `1 OUT` completes pass). | `M-22` `allow_same_day_reentry` boolean flag | `PM-003` |
| **`PD-004`** | `M-3` Advocate & Other Visit Validation | Automated format/CNR check (configurable Admin approval escalation option in `M-22`). | `M-22` purpose approval flags | `Q-012`, `Q-014` |
| **`PD-005`** | `M-3` Manual Hearing Fallback | Escalates `Case hearing` with `is_officially_verified = false` to Admin approval instead of auto-issuing pass. | `M-22` `manual_fallback_hearing_route` | `Q-013` |

---

## Part C: Pending Mentor Decisions List (`PM-001` through `PM-008`)

> [!IMPORTANT]
> **`M-6` (Visitor Pass Generation)** is explicitly pending mentor discussion. Do NOT freeze Phase 2 pass generation code until the mentor confirms `PM-001` through `PM-008`:

| Pending ID | Decision Question for Mentor | Provisional Placeholder | Impacted Modules |
| :--- | :--- | :--- | :--- |
| **`PM-001`** | **Final Pass Issuance Rule (`M-6`):** Should auto-pass apply to all non-observer categories (`Litigant Hearing`, `Advocate Visit`, `Other Legitimate`, `Witness`, `Witness Companion`, `Police Visitor`, `Court Attendee`), or should any additional category/purpose require Admin pre-approval? | Auto-issue after validation except `COURT_OBSERVER` (and configurable escalations). | `M-3`, `M-4`, `M-6`, `M-7`, `M-14`, `M-22` |
| **`PM-002`** | **Pass Validity Duration & Grace Window:** Is a visitor pass strictly valid for one calendar date (`campus_open_time` to `campus_close_time`), specific morning/afternoon time slots, or multi-day duration for multi-day hearings? What entry grace window applies? | Single calendar date (`09:00`–`18:00` configurable). | `M-6`, `M-9`, `M-22`, `M-26` |
| **`PM-003`** | **Single Visit vs. Same-Day Re-Entry (`IN`/`OUT`):** If a visitor exits for lunch (`M-11` `OUT`) and returns on the same day, should the same QR permit a second `IN` on the valid date, or does the first `OUT` permanently mark the pass `USED`? | Single campus visit (`1 IN` + `1 OUT`), configurable toggle in `M-22`. | `M-6`, `M-9`, `M-10`, `M-11`, `M-22`, `M-26` |
| **`PM-004`** | **Daily Visitor Quota & Duplicate Pass Limits:** Should there be a configurable daily maximum pass limit per campus/category, or a rule blocking the same person/mobile from generating multiple active passes on the same date? | Configurable optional cap in `M-22` (disabled by default). | `M-3`, `M-4`, `M-6`, `M-22` |
| **`PM-005`** | **Downloadable Pass Format:** Must `M-6` generate a downloadable PDF e-pass (requiring an approved pure-PHP PDF library like TCPDF/FPDF/Dompdf), a printable HTML+QR view, and/or downloadable PNG QR card? | Printable HTML + PDF/PNG download abstraction. | `M-6`, `M-7`, `M-27` |
| **`PM-006`** | **Pass Re-Generation / Lost Pass Policy:** Can an approved/validated visitor re-download the same pass via tracking/lookup, or request pass regeneration if lost? What invalidates the old QR? | Re-download existing active pass if verified; Admin revocation invalidates QR. | `M-6`, `M-7`, `M-14`, `M-26` |
| **`PM-007`** | **Visitor Photograph on Pass:** Does the visitor pass (`M-6`) need a live/uploaded passport photograph of the visitor, or is the supporting government ID image inspected at gate sufficient? | No separate photo captured; text + Masked ID + optional `M-17` doc preview at gate. | `M-3`, `M-4`, `M-5`, `M-6`, `M-9`, `M-10` |
| **`PM-008`** | **Witness Companion Pass Structure:** Does a `Witness companion` apply independently and receive their own individual QR pass (`M-4`), or are companions bundled under the primary Witness's pass? | Individual registration and individual QR pass (each person entering gate has own `IN`/`OUT`). | `M-2`, `M-4`, `M-6`, `M-10`, `M-11` |

---

## Part D: Clarifying Questions List (`Q-001` through `Q-054`)

To finalize Phase 1 with zero invented requirements, please review and answer the following questions grouped by portal/domain:

### Group 1: Visitor Portal & Categorization (`M-1` – `M-7`)
- **`Q-001` (`M-1`):** Should Police Login, Police Registration, Employee Registration, and Admin Login links appear visibly on the public Home Page (`M-1`), or should Admin/Employee links be accessed via separate dedicated URLs for operational obscurity?
- **`Q-002` (`M-1`):** Is the user interface English-only, or are regional court languages / Hindi required in Phase 2?
- **`Q-003` (`M-2`):** How should **Advocates** entering the court campus for their own practice be classified — under `Others -> Court attendee`, or are Advocates outside visitor pass scope?
- **`Q-004` (`M-2`/`M-4`):** For `Others -> Police` (visiting police personnel entering campus), are service badge number and station/unit sufficient under normal validation, or do they require an uploaded duty/service ID and/or Admin approval?
- **`Q-005` (`M-18`/`M-23` — CRITICAL):** Once an **Employee** is manually verified and approved by Admin in `M-18`, **what exact portal and modules should an active Employee have access to**? (e.g., assisting Admin with Visitor/Observer approvals, viewing Dashboard/Occupancy, managing internal staff passes, or read-only reporting?)
- **`Q-006` (`M-1`/`M-18`):** Where should the **Employee Registration** page be linked and accessed in the portal structure?
- **`Q-007` (`M-2`):** Can minors (under age 18) apply independently, or must an adult apply `On Behalf` / accompany them?
- **`Q-008` (`M-3` — CRITICAL):** In `On-Behalf` Litigant applications (e.g., when the litigant is **arrested** or hospitalized), **who is the physical QR pass holder entering the campus**? Can the applicant select whether the *Applicant* is visiting on behalf of the arrested litigant OR the *Actual Litigant* is visiting (assisted by applicant during registration)?
- **`Q-009` (`M-3`):** When applying `On Behalf` of an arrested/unavailable litigant, is the **Applicant's** government ID document compulsory, the **Litigant's** document, or both + a relationship/authorization proof?
- **`Q-010` (`M-3`/`M-24`):** Does CNR follow the standard Indian eCourts 16-character alphanumeric format (`^[A-Z]{4}[0-9]{12}$` or state/district/serial variants), or a custom court case format?
- **`Q-011` (`M-3`):** For `Case hearing`, can a litigant register in advance (e.g., 1–7 days before the scheduled hearing date for a pass valid ONLY on that hearing date), or only on the morning of the hearing date?
- **`Q-012` (`M-3`):** What exact "approved rules" govern **Advocate visit** validation? (e.g., valid CNR required + Advocate Name, optional Bar Council ID, and does `Advocate visit` auto-issue or require Admin approval?)
- **`Q-013` (`M-3`/`M-24` — CRITICAL):**
  1. Confirm that if `M-24` is **online** and returns `CNR Not Found`, manual fallback stays **blocked** (manual fallback triggers ONLY when integration is unavailable).
  2. If `M-24` is **unavailable** during a **`Case hearing`** application (so official hearing date cannot be verified), should the application route to **Admin verification (`M-7`/`M-14`)**, or be temporarily disallowed for `Case hearing`?
- **`Q-014` (`M-3`):** Should `Other legitimate court-related visit` follow automatic validation (`M-6` provisional) or require Admin approval (`M-7`/`M-14`)?
- **`Q-015` (`M-4`):** For `Others -> Witness`, is a summons/case reference number mandatory or optional?
- **`Q-016` (`M-4`):** Must a `Witness companion` enter the primary Witness's name/reference number, or register standalone?
- **`Q-017` (`M-4`):** For `Court Proceedings Observer`, should `M-4` also offer optional `M-24` CNR lookup to pre-fill case details, or strictly manual case fields?
- **`Q-018` (`M-4`/`M-5`/`M-25`):** If a visitor accidentally uploads an **unmasked** 12-digit Aadhaar card instead of a Masked Aadhaar, should the system **reject the upload** and instruct them to mask the first 8 digits, OR **automatically mask/redact** the first 8 digits in stored text (and/or image)?
- **`Q-019` (`M-5`/`M-25`):** What is the exact closed list of permitted government-issued documents (e.g., Masked Aadhaar, Bank Passbook, Voter ID, Driving License, Passport, PAN)? And for non-Aadhaar documents like Bank Passbook, which exact fields should OCR attempt to extract?
- **`Q-020` (`M-5`):** Are PDF uploads permitted for visitor supporting documents (e.g., e-Aadhaar PDF / Bank Passbook PDF) or strictly raster images (`JPG`, `PNG`), and what is the maximum file size limit (e.g., 2 MB vs. 5 MB)?
- **`Q-021` (`M-3`/`M-5`):** In `M-3` `On-Behalf` mode, confirm whether one document upload (for the physical campus entrant) suffices or two uploads (Applicant + Litigant) are needed.
- **`Q-022` (`M-7`):** What secondary verification check should secure public `M-7` Application Tracking alongside Reference Number — **Registered Mobile Number match** or **SMS/Email OTP**?
- **`Q-023` (`M-7`):** If a `Court Observer` application is `Rejected`, can the visitor submit a new corrected application immediately, and should `M-7` also display `Cancelled` if an approved pass is later revoked by Admin?

### Group 2: Police Portal & Gate Operations (`M-8` – `M-12`)
- **`Q-024` (`M-8`/`M-19`):** During Police registration (`M-8`), is uploading a Police Service ID / department authorization document mandatory (like Employee `M-18`), optional, or verified solely via Badge/Service Number & Unit metadata?
- **`Q-025` (`M-8`/`M-19`):** Should active Police officers select their campus Gate/Checkpoint at each login/shift (`M-8`), or are fixed gates assigned exclusively by Admin in `M-19`?
- **`Q-026` (`M-8`):** How should Police (and Employee/Admin) forgot-password resets work — self-service email/OTP reset link, or Admin-triggered password reset in `M-19`/`M-18`?
- **`Q-027` (`M-9`):** If a visitor's printed QR code is smudged or phone screen is cracked, should `M-9` allow Police to enter the human-readable **Pass Number** manually as a fallback lookup (still enforcing full server state & physical ID verification)?
- **`Q-028` (`M-9`/`M-10`/`M-17`):** During gate inspection (`M-9`/`M-10`), should the Police officer see **only text + masked ID number** (`XXXX-XXXX-1234`) to verify against the visitor's physical card, OR also view a restricted preview of the uploaded document image?
- **`Q-029` (`M-9`–`M-11`):** What is the operational SOP if the gate Wi-Fi/XAMPP server temporarily goes down — block/wait until restored, or paper log entered later via Admin `M-15`/`M-16`?
- **`Q-030` (`M-10`):** During Entry Verification, if a Police officer notices a minor anomaly or wants to flag a visitor to Admin without blocking entry (or while denying), should a "Flag Incident to Admin" action be available?
- **`Q-031` (`M-11`):** During Exit Verification, what should happen if a person tries to exit using *someone else's* pass (`Identity Mismatch at Exit`) — block exit confirmation and trigger an Admin security alert (`M-13`/`M-21`)?
- **`Q-032` (`M-11`/`M-26`):** If a visitor validly entered (`IN`) during valid campus hours, and returns to the exit gate **after** pass expiry / campus closing hour, should `M-11` still allow Police to scan and confirm `OUT` (flagged as `LATE_EXIT / OVERSTAY`), rather than rejecting the exit scan and leaving them permanently stuck inside?
- **`Q-033` (`M-12`):** Should Police officers be able to print/export their own shift scan summary from `M-12`, or are all exports Admin-only in `M-20`?

### Group 3: Admin Portal (`M-13` – `M-22`)
- **`Q-034` (`M-13`/`M-23`):** Is there a single unified `ADMIN` role, or multiple Admin tiers (e.g., `Super Admin` who manages System Settings/Admins vs. `Approval Officer / Sub-Admin` who only reviews visitors/documents)?
- **`Q-035` (`M-14`):** Do Admins require a **Watchlist / Blacklist** capability to flag specific ID numbers/mobiles so future registration attempts trigger alerts or blocks?
- **`Q-036` (`M-14`):** Should Admins have permission to edit minor typos in a visitor's submitted profile before approving, or strictly `Approve` / `Reject` as submitted?
- **`Q-037` (`M-15`):** If a visitor has an unclosed `IN` (missing `OUT`) from a previous date, should the system block them from obtaining a new pass on a future date until Admin investigates/closes the prior `IN` (`M-15`), or permit with an Admin warning?
- **`Q-038` (`M-16`/`M-21`):** What is the mandatory retention/archival duration for `campus_movements`, `scan_logs`, and immutable `audit_logs` (e.g., 1 year, 3 years, 7 years)?
- **`Q-039` (`M-17`/`M-22`):** What is the retention policy for uploaded **visitor supporting document images** (e.g., auto-purge visitor ID files 30/90 days after visit completion while keeping metadata & Staff/Employee authorization docs indefinitely while active)?
- **`Q-040` (`M-18`):** For Employee registration (`M-18`), does "submit the required original organizational authorization document" mean uploading a clear scan/photo of the original signed/stamped document (with Admin optionally verifying the physical original in person before clicking Approve), or strictly digital upload review?
- **`Q-041` (`M-20`):** What exact export formats are needed in Reports & Analytics (`CSV`, printable HTML-to-PDF, or native server-generated PDF)? And are masked visitor/pass identifiers allowed in exported CSVs?
- **`Q-042` (`M-20`):** Are lightweight native HTML5 Canvas/SVG charts in vanilla JS acceptable for analytics visualization?
- **`Q-043` (`M-21`):** Should `audit_logs` include cryptographic SHA-256 hash-chaining across sequential rows (linking `prev_hash` -> `row_hash`) for extra tamper-detection in PostgreSQL?
- **`Q-044` (`M-22`):** Should external integration credentials (CNR API key, SMTP password, SMS key) be editable in the `M-22` Admin UI (encrypted in DB), or kept strictly in server config/env files outside webroot?

### Group 4: Backend, Integrations, Security & Environment (`M-23` – `M-28`)
- **`Q-045` (`M-23`):** How should the **initial Admin account** be created — secure CLI seed script / PostgreSQL bootstrap migration (recommended), rather than a public Admin self-registration page?
- **`Q-046` (`M-24` — CRITICAL):** What is the exact authorized **Court / CNR Data Integration** source for Phase 2 & Production — an official court REST API (specify URL/auth contract), a local court database sync/feed, or a standardized mock/simulator adapter for academic/prototype testing? Also clarify acceptable cache TTL for CNR responses.
- **`Q-047` (`M-24`/`M-3`):** If a CNR lookup shows a case status of `DISPOSED`, should `Case hearing` be blocked (no active hearing) while still allowing `Advocate visit` or `Other legitimate visit` (e.g., certified copy collection)?
- **`Q-048` (`M-25` — CRITICAL):** Which **OCR Processing Engine** is approved within the project's technology constraints (`HTML5/CSS3/JS + PHP + PostgreSQL` on Windows 11 XAMPP):
  1. Local **Tesseract OCR** Windows binary invoked safely via PHP `proc_open`, OR
  2. An authorized external OCR REST API via PHP `cURL`, OR
  3. Client-side JS/WASM or pure-PHP fallback?
- **`Q-049` (`M-26`/`M-14`):** If an Admin revokes/cancels an active pass (`M-14`) **while the visitor is currently `INSIDE` the campus**, should `M-11` still allow recording their `OUT` exit (with an urgent security alert to Police/Admin) so they are logged exiting campus rather than trapped inside?
- **`Q-050` (`M-26`/`M-9`):** Are standard composer-managed pure-PHP QR libraries (e.g., `chillerlan/php-qrcode`) and a lightweight pure-JS camera QR decoder (e.g., native `BarcodeDetector` API with pure-JS fallback) approved under the HTML/JS/PHP stack policy?
- **`Q-051` (`M-27`):** Which **Notification Channels** must be active in Phase 2 — Email (SMTP), SMS Gateway, or both? And when a pass is generated, should email include a secure download link or a PDF attachment?
- **`Q-052` (`M-28`):** Confirm target campus timezone (e.g., `Asia/Kolkata` IST) and date display format (`DD-MM-YYYY` UI / ISO-8601 DB).th
- **`Q-053` (`M-28`/`M-9`):** Browser camera APIs (`navigator.mediaDevices.getUserMedia`) work over HTTP ONLY on `localhost`, and strictly require **HTTPS** when gate tablets/phones connect over a court LAN IP. Will XAMPP Apache be configured with a local/self-signed/CA SSL certificate for gate devices?
- **`Q-054` (`M-28`):** Who owns scheduled PostgreSQL (`pg_dump`) and file-vault backup execution and retention on Windows 11 (Windows Task Scheduler script vs. manual `pgAdmin` schedule)?

---

## STOP GATE — Phase 1 Complete, Awaiting Stakeholder / Mentor Approval

All **28 modules (`M-1` through `M-28`)** and all **13 Phase 1 deliverables** are now documented.  
Per Phase 1 rules:
- **No application code, UI/UX design, or PostgreSQL DDL/tables have been created.**
- **Implementation (Phase 2) will NOT begin** until you review this specification, confirm the clarifications (`Q-001`–`Q-054`), resolve or confirm provisional deferral for `PM-001`–`PM-008`, and approve proceeding to Phase 2.
