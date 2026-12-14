# Deliverable 8 & 9 (Part A): Visitor Portal Screen Inventory & UX Specifications (`VP-01` to `VP-17`)

**Document ID:** `CVMS-P2-DEL-08-09A`  
**Modules Covered:** `M-1`, `M-2`, `M-3`, `M-4`, `M-5`, `M-6` *(Provisional)*, `M-7`, `M-18` (Public Intake), `M-24`, `M-25`, `M-26`, `M-27`, `M-28`

---

## Visitor Portal Master Screen Index

| Screen ID | Prompt Task Mapping | Module | Screen Name |
| :--- | :--- | :--- | :--- |
| `VP-01` | A.1 | `M-1` | Home Page |
| `VP-02` | A.2 | `M-2` | Visitor Category Selection |
| `VP-03` | A.3 | `M-3` | Litigant Registration (Personal / Self) |
| `VP-04` | A.4 | `M-3` | Applicant-on-Behalf Flow (Separated Applicant & Actual Litigant) |
| `VP-05` | A.5 | `M-3`/`M-24` | CNR Lookup State |
| `VP-06` | A.6 | `M-3`/`M-24` | Case Information Review & Manual Fallback |
| `VP-07` | A.7 | `M-3` | Visit Purpose Selection & Hearing Date Lock |
| `VP-08` | A.8 | `M-4` | Others Registration (All 5 Subcategories) |
| `VP-09` | A.9 | `M-5` | Supporting Document Upload |
| `VP-10` | A.10 | `M-5`/`M-25` | OCR Processing State |
| `VP-11` | A.11 | `M-5`/`M-25` | OCR Review & Manual Correction |
| `VP-12` | A.12 | `M-3`/`M-4`/`M-27` | Application Review & Submission |
| `VP-13` | A.13 | `M-7` | Applicable Application Tracking |
| `VP-14` | A.14 | `M-6`/`M-26` | Visitor Pass Display *(Configurable/Provisional)* |
| `VP-15` | A.15 | `M-6` | Visitor Pass Download & Print View |
| `VP-16` | 28-Mod Completeness | `M-18` | Employee Registration Intake (Original Auth Doc) |
| `VP-17` | 28-Mod Completeness | `M-1`/`M-28` | Maintenance / Service Unavailable Screen |

---

## Detailed UX Specifications (`VP-01` to `VP-17`)

### `VP-01`: Home Page (`M-1`)
1. **User objective:** Understand campus-level visitor rules, document prerequisites, and launch either pass registration or approval tracking.
2. **Main action:** Click `Apply for Visitor Pass` (`-> VP-02`).
3. **Secondary action:** Click `Track Approval Application` (`-> VP-13`) or navigate to Staff Portal entry (`PP-01`, `PP-02`, `VP-16`, `AP-01`).
4. **Navigation path:** Root entry `/` -> `VP-02` / `VP-13` / Staff login portals.
5. **Input requirements:** None (optional language/accessibility toggle if enabled per `Q-002`).
6. **Validation behaviour:** Ignores/sanitizes unexpected URL parameters; checks `maintenance_mode` flag (`M-22`).
7. **Loading state:** Instant SSR/HTML render; lightweight skeleton strip only if public notice banner is fetched asynchronously.
8. **Success state:** Displays court banner, campus visiting hours (`M-22`), campus-only scope notice, and clear primary/secondary action cards.
9. **Error state:** If public settings fail to load, renders safe static fallback text with `"Registration status unavailable"` notice (`-> VP-17` if DB offline).
10. **Empty state:** When no active public announcement exists in `M-22`, notice strip collapses cleanly without leaving blank white box.

### `VP-02`: Visitor Category Selection (`M-2`)
1. **User objective:** Select the exact legal visitor classification (`Litigant` or one of 5 `Others` subcategories).
2. **Main action:** Select `Litigant` or `Others (+ Subcategory)` and click `Continue` (`-> VP-03` or `VP-08`).
3. **Secondary action:** Click `Back to Home` (`-> VP-01`).
4. **Navigation path:** `VP-01` -> `VP-02` -> (`VP-03`/`VP-04` OR `VP-08`).
5. **Input requirements:** Primary category (`LITIGANT` | `OTHERS`); mandatory subcategory if `OTHERS` (`Witness`, `Witness Companion`, `Police`, `Court Attendee`, `Ongoing Court Proceedings Observer`).
6. **Validation behaviour:** `Continue` remains disabled or displays inline prompt if `Others` is selected without picking a subcategory; server re-validates enum values on transition.
7. **Loading state:** Brief button spinner (`"Preparing Form..."`) on submission.
8. **Success state:** Highlights selected category card with Navy check border, reveals contextual checklist (CNR for Litigant; Admin approval warning for Court Observer), and navigates smoothly.
9. **Error state:** Invalid/tampered category parameter shows dismissible top danger alert prompting re-selection.
10. **Empty state:** Initial unselected state showing equal neutral cards and instructional subtitle (`"Choose one option to begin"`).

### `VP-03`: Litigant Registration — Personal / Self (`M-3`)
1. **User objective:** Register personally as a litigant for a court campus visit.
2. **Main action:** Complete personal identity, CNR verification (`VP-05`), purpose (`VP-07`), and continue to document upload (`VP-09`).
3. **Secondary action:** Switch mode to `Applying on Behalf of Litigant` (`-> VP-04`) or click `Back to Category` (`-> VP-02`).
4. **Navigation path:** `VP-02 (Litigant)` -> `VP-03` -> `VP-05`/`VP-06`/`VP-07` -> `VP-09`.
5. **Input requirements:** Full Name, Mobile, Gender, DOB/Age, Address, Party Role (`Petitioner`/`Respondent`/`Other`), Email (optional), CNR (`VP-05`), Visit Purpose (`VP-07`).
6. **Validation behaviour:** Blur + submit validation on mobile format, required personal fields, valid CNR/case block, and hearing date lock.
7. **Loading state:** Inline spinners during CNR verification (`VP-05`) and form step continuation.
8. **Success state:** All section checkmarks turn green and user proceeds cleanly to `VP-09` (or `VP-12` if upload inline).
9. **Error state:** Field-level red messages + clickable top error summary box jumping to first invalid control.
10. **Empty state:** Clean pre-labeled empty inputs with format hints (e.g., `"10-digit mobile number"`).

### `VP-04`: Applicant-on-Behalf Flow (`M-3`)
1. **User objective:** Submit a registration on behalf of an arrested, hospitalized, or otherwise unable litigant while keeping Applicant and Actual Litigant records strictly separate.
2. **Main action:** Fill distinct **Applicant Details** and **Actual Litigant Details** cards, complete case/purpose sections, and proceed (`-> VP-09`).
3. **Secondary action:** Switch back to `Applying Personally (Self)` (`-> VP-03`).
4. **Navigation path:** `VP-03` (Mode toggle) -> `VP-04` -> `VP-05`/`VP-06`/`VP-07` -> `VP-09`.
5. **Input requirements:** Applicant block (Full Name, Mobile, Relationship, On-Behalf Reason e.g. `Arrested/In Custody`, Pass-holder role per `Q-008`) + Actual Litigant block (Litigant Full Name, Party Role, Custody/Address details, Mobile optional if arrested).
6. **Validation behaviour:** Both Applicant and Actual Litigant blocks validate independently; prevents identical unexplained contradictions and requires On-Behalf reason.
7. **Loading state:** Smooth `180ms` panel expansion revealing separated Applicant & Actual Litigant fieldsets.
8. **Success state:** Both Applicant and Actual Litigant records visibly confirmed as separate entities in review (`VP-12`).
9. **Error state:** Clearly flags which specific panel (`Applicant` vs `Actual Litigant`) contains missing fields.
10. **Empty state:** Newly expanded `On-Behalf` panels render clean distinct badges (`"Person Applying"` vs `"Actual Litigant"`).

### `VP-05`: CNR Lookup State (`M-3` / `M-24`)
1. **User objective:** Enter a Case Number Record (CNR) to retrieve official case and hearing details from authorized court records.
2. **Main action:** Enter 16-character CNR and click `Verify Case via CNR` (`-> VP-06`).
3. **Secondary action:** Edit CNR and re-verify.
4. **Navigation path:** Embedded step inside `VP-03` / `VP-04` -> transitions to `VP-06`.
5. **Input requirements:** `cnr_number` (Required, uppercase alphanumeric).
6. **Validation behaviour:** Auto-strips spaces, converts lowercase to uppercase, validates 16-char syntax (`Q-010`) before firing lookup call.
7. **Loading state:** Lookup button disables with `"Querying Court Records..."` spinner; case preview area displays 3-line skeleton loader (`max 5s` timeout).
8. **Success state:** Transitions smoothly to `VP-06` displaying read-only `Officially Verified` court record card.
9. **Error state:** Two distinct states:
   - *Case Not Found (API online):* Red inline error `"CNR not found in official records. Verify the 16-character number."` (Manual fallback remains locked!).
   - *Integration Unavailable (Timeout/5xx):* Amber warning `"Official court integration is currently unavailable"` activating Permitted Manual-Entry Fallback (`VP-06`).
10. **Empty state:** Clean monospace CNR input with helper caption (`"Example: MHAU010012342024"`).

### `VP-06`: Case Information Review & Manual-Entry Fallback (`M-3` / `M-24`)
1. **User objective:** Confirm retrieved official case data or, strictly if integration is unavailable, enter fallback case details transparently marked as unverified.
2. **Main action:** Confirm case context and proceed to Visit Purpose (`-> VP-07`).
3. **Secondary action:** Click `Change CNR` (`-> VP-05`) to re-query another case.
4. **Navigation path:** `VP-05` -> `VP-06` -> `VP-07`.
5. **Input requirements:** Read-only confirmation in Verified Mode; in Fallback Mode ONLY: `Manual Case Number`, `Court Name`, `Party Names`, `Case Stage`, `Expected Hearing Date`.
6. **Validation behaviour:** Verified official fields are strictly non-editable (`readonly` + server-enforced). Manual fallback fields require non-empty entries and force persistent amber badge `"Manually Entered — Not Officially Verified"`.
7. **Loading state:** Inherited from `VP-05` lookup.
8. **Success state:** Displays structured Case Title, Court, Parties, Status, and highlighted **Officially Scheduled Hearing Date** (or unverified fallback summary).
9. **Error state:** If user attempts submitting `Case Hearing` when case is `DISPOSED` (`Q-047`) or fallback unavailable, displays clear eligibility guidance.
10. **Empty state:** Hidden until `VP-05` lookup executes or triggers unavailability fallback.

### `VP-07`: Visit Purpose Selection & Hearing Date Lock (`M-3`)
1. **User objective:** Select the purpose of visit and an authorized visit date.
2. **Main action:** Choose `Case Hearing`, `Advocate Visit`, or `Other Legitimate Court-Related Visit`, complete required fields, and proceed (`-> VP-09`).
3. **Secondary action:** Edit previous case/personal blocks.
4. **Navigation path:** `VP-06` -> `VP-07` -> `VP-09`.
5. **Input requirements:** `visit_purpose` enum; if `Case Hearing`: date auto-bound to official scheduled hearing date; if `Advocate Visit`: Advocate Name, Bar ID (optional), Meeting Notes, Requested Date; if `Other Legitimate`: Specific Purpose Category & Detailed Description, Requested Date.
6. **Validation behaviour:** **Critical Rule:** Under `Case Hearing`, UI locks the date selector to the official hearing date returned by `M-24` (showing explicit `"Date locked to official court hearing schedule"` message) and rejects any non-matching date! If `M-24` was in manual fallback, shows amber notice routing `Case Hearing` to verification (`Q-013`).
7. **Loading state:** Instant dynamic reveal (`180ms`) of purpose-specific fields.
8. **Success state:** Selected purpose card highlights cleanly with valid date confirmation badge.
9. **Error state:** Selecting `Case Hearing` when no valid scheduled date exists blocks continuation with explanation suggesting `Advocate Visit` or `Other Legitimate Visit`.
10. **Empty state:** Unselected purpose cards with brief descriptions under each option.

### `VP-08`: Others Registration (`M-4`)
1. **User objective:** Complete registration under one of the 5 `Others` subcategories (`Witness`, `Witness Companion`, `Police`, `Court Attendee`, or `Court Proceedings Observer`).
2. **Main action:** Upload Masked Aadhaar / Gov ID (`VP-09`–`VP-11`), review/complete personal & subcategory fields, and proceed to submission (`-> VP-12`).
3. **Secondary action:** Change category (`-> VP-02`).
4. **Navigation path:** `VP-02 (Others + Subcategory)` -> `VP-08` (embeds/links `VP-09`–`VP-11`) -> `VP-12`.
5. **Input requirements:** Full Name, Mobile, Gender, DOB/Age, Address, Gov ID Type & Masked Number, Visit Date, Purpose; plus **Compulsory Purpose & Case Details** for `Court Proceedings Observer`, or subcategory context (`Witness` summons, `Companion` witness ref, `Police` badge/unit).
6. **Validation behaviour:** `Court Proceedings Observer` enforces detailed purpose and case details and locks an un-skippable notice: `"Requires Admin Verification & Approval before Pass Generation"`. Standard subcategories validate normally.
7. **Loading state:** Skeleton/progress state during embedded `M-5` OCR extraction.
8. **Success state:** Subcategory fields + verified/corrected personal data pass validation ready for `VP-12`.
9. **Error state:** Inline red errors on missing compulsory Observer case/purpose fields or missing Gov ID upload.
10. **Empty state:** Clean pre-tagged form displaying `"Category: <Selected Subcategory>"` and OCR-assist upload prompt at top.

### `VP-09`: Supporting Document Upload (`M-5`)
1. **User objective:** Upload a compulsory government-issued supporting document image (Masked Aadhaar, Bank Passbook, or permitted Gov ID).
2. **Main action:** Select/drop valid document image (`-> VP-10`).
3. **Secondary action:** Remove/replace chosen file or view masking instructions (`"How to mask first 8 digits of Aadhaar"`).
4. **Navigation path:** `VP-07` / `VP-08` -> `VP-09` -> `VP-10`.
5. **Input requirements:** `document_type` dropdown (`Masked Aadhaar` prioritized for `Others`, `Bank Passbook`, `Other Gov ID`) + compulsory file binary.
6. **Validation behaviour:** Client-side pre-check + server magic-byte validation for file type (`JPG/PNG/PDF` per `Q-020`) and max size (`M-22`).
7. **Loading state:** Upload progress bar (`0–100%`) with `"Uploading & Checking File Integrity..."`.
8. **Success state:** File validated, securely staged outside webroot, transitions immediately to `VP-10` OCR processing.
9. **Error state:** Clear red dropzone alert on invalid file type, oversized file, or corrupt file (`"Only valid JPG/PNG/PDF files under 5MB are accepted"`).
10. **Empty state:** Dashed interactive upload dropzone with document icon, Masked Aadhaar diagram, and `Choose Document` button.

### `VP-10`: OCR Processing State (`M-5` / `M-25`)
1. **User objective:** Wait briefly while the system extracts permitted convenience fields from the uploaded document.
2. **Main action:** Passive wait (`<= 15s` timeout) -> auto-advances to `VP-11`.
3. **Secondary action:** Click `Skip OCR & Enter Manually` (only if taking > 5s or user prefers).
4. **Navigation path:** `VP-09` -> `VP-10` -> `VP-11`.
5. **Input requirements:** System-internal staged document key.
6. **Validation behaviour:** Backend runs unmasked 12-digit Aadhaar detection & masking prior to returning any text (`M-25`).
7. **Loading state:** Animated subtle progress strip inside the OCR Review panel (`"Reading permitted fields from document..."`) alongside immediate local preview of uploaded image.
8. **Success state:** Smoothly populates `VP-11` inputs with extracted masked fields.
9. **Error state:** On OCR timeout or unreadable scan, displays non-blocking amber banner: `"Could not extract text automatically. Your document is saved—please verify or type details manually."`
10. **Empty state:** Not applicable (transient active state between `VP-09` and `VP-11`).

### `VP-11`: OCR Review & Manual Correction (`M-5` / `M-25`)
1. **User objective:** Inspect extracted fields side-by-side with the uploaded document image, correct any OCR errors, and confirm accuracy.
2. **Main action:** Edit/confirm extracted fields, check confirmation checkbox, and proceed to final review (`-> VP-12`).
3. **Secondary action:** Click `Replace Document` (`-> VP-09`).
4. **Navigation path:** `VP-10` -> `VP-11` -> `VP-12`.
5. **Input requirements:** Editable fields (`Name`, `Masked ID Last 4 / Ref`, `DOB/YOB`, `Gender`, `Address` where applicable) + mandatory checkbox `[ ] I confirm these details match my original government ID`.
6. **Validation behaviour:** Rejects submission if confirmation checkbox is unchecked or unmasked 12-digit Aadhaar is manually typed into masked ID field; displays permanent amber notice: `"OCR does not certify document authenticity; carry your original ID to the court campus."`
7. **Loading state:** Instant inline validation; spinner on continue.
8. **Success state:** Records user-edited corrections alongside OCR snapshot and advances to `VP-12`.
9. **Error state:** If unmasked Aadhaar is detected (`Q-018`), displays red compliance prompt enforcing masking before proceeding.
10. **Empty state:** When OCR returned zero fields (`FAILED`), all editable inputs render empty cleanly with `"Enter details matching uploaded document"` prompt.

### `VP-12`: Application Review & Submission (`M-3` / `M-4` / `M-27`)
1. **User objective:** Perform final verification of all entered information before official submission.
2. **Main action:** Click `Submit Application` (`-> VP-14` for standard validated passes under provisional `M-6` OR `-> Confirmation + VP-13` for approval-gated flows).
3. **Secondary action:** Click `Edit Section` to return to registration fields.
4. **Navigation path:** `VP-11` -> `VP-12` -> (`VP-14` OR `VP-13`).
5. **Input requirements:** Declaration checkbox (`"I declare all information is accurate and understand campus-only pass rules"`).
6. **Validation behaviour:** Re-verifies full session integrity, CSRF token, compulsory document, and hearing date match on server.
7. **Loading state:** Disabled submit button with `"Submitting Application..."` spinner preventing double-submission.
8. **Success state:**
   - *Standard Non-Approval Flow (Provisional `M-6`):* Transitions directly to `VP-14` Pass Display.
   - *Approval-Gated Flow (`Court Observer` / Escalated):* Displays green Confirmation Card with large copyable **Reference Number**, `"Status: Submitted"`, notification confirmation (`M-27`), and `[Track Application Status -> VP-13]`.
9. **Error state:** Displays transactional failure banner without losing entered form state; allows safe retry.
10. **Empty state:** Not applicable (always populated from active wizard session).

### `VP-13`: Applicable Application Tracking (`M-7`)
1. **User objective:** Track progress of an application requiring Admin approval and download the pass once generated.
2. **Main action:** Enter `Reference Number` + secondary verification (`Mobile Number` / OTP per `Q-022`) and click `Track Status`.
3. **Secondary action:** Click `View & Download Visitor Pass` (`-> VP-14`/`VP-15` when `Pass Generated`) or `Return Home` (`-> VP-01`).
4. **Navigation path:** `VP-01` or `VP-12` -> `VP-13` -> (`VP-14`/`VP-15` when approved & generated).
5. **Input requirements:** `reference_number` + `verification_credential`.
6. **Validation behaviour:** Validates format and secondary verification factor; enforces rate-limiting (`M-23`) against brute-force guessing.
7. **Loading state:** Lookup button spinner (`"Checking Application Status..."`).
8. **Success state:** Displays clear 5-step progress tracker (`Submitted` -> `Under Verification` -> `Approved` -> `Pass Generated`, or `Rejected` with non-sensitive Admin reason), timestamps, and pass download trigger if `Pass Generated`.
9. **Error state:** Generic non-enumerating alert (`"No matching approval application found for these details"`) or rate-limit cooldown alert (`429`).
10. **Empty state:** Clean tracking lookup card explaining scope (`"Applies only to applications requiring Admin approval such as Court Proceedings Observers"`).

### `VP-14`: Visitor Pass Display (`M-6` / `M-26`)
*(Designed flexibly pending Mentor Decisions `PM-001`–`PM-008`)*
1. **User objective:** View the generated digital Visitor Pass and QR code required for gate entry and exit.
2. **Main action:** View pass & QR code or proceed to download/print (`VP-15`).
3. **Secondary action:** Copy Pass Number, open campus gate instructions, or return home (`VP-01`).
4. **Navigation path:** `VP-12` or `VP-13` -> `VP-14` -> `VP-15`.
5. **Input requirements:** Validated session ownership or verified `M-7` tracking token.
6. **Validation behaviour:** Server checks pass existence and `pass_status` (`ACTIVE` vs `CANCELLED`/`EXPIRED`) before rendering QR.
7. **Loading state:** Skeleton pass card while QR graphic renders.
8. **Success state:** Renders authoritative Institutional Pass Card with Pass Number, Pass Holder Name, Category, Visit Date & Configurable Validity Window, Issuance Mode pill (`Provisional Auto-Issued` or `Admin Approved`), Single-QR `IN/OUT` rule reminder, and crisp QR code.
9. **Error state:** If pass was revoked (`CANCELLED`) or expired, replaces QR graphic with red stamped status notice (`"PASS CANCELLED / EXPIRED — NOT VALID FOR ENTRY"`).
10. **Empty state:** If accessed directly without valid pass token, redirects safely with message `"No active pass selected. Track via M-7 or submit a new registration."`

### `VP-15`: Visitor Pass Download & Print View (`M-6`)
1. **User objective:** Save an offline copy (PDF/PNG/Print sheet per `PM-005`) of the visitor pass for gate presentation.
2. **Main action:** Click `Download Pass (PDF / Printable Card)` or `Download QR Image`.
3. **Secondary action:** Click `Print Pass` (triggers clean `@media print` sheet).
4. **Navigation path:** `VP-14` -> `VP-15` (action modal/format sheet or print view).
5. **Input requirements:** Format selection (`Pass PDF` / `QR PNG` / `Browser Print` configurable per `PM-005`).
6. **Validation behaviour:** Verifies active pass status before generating download stream.
7. **Loading state:** Brief button indicator (`"Generating Download..."`).
8. **Success state:** File downloads cleanly with descriptive filename (`CVMS-Pass-<PassNumber>.pdf/png`) + toast confirmation.
9. **Error state:** `"Unable to generate download right now. Please use Browser Print or screenshot the QR above."`
10. **Empty state:** N/A (always tied to `VP-14`).

### `VP-16`: Employee Registration Intake (`M-18` Public Submission)
1. **User objective:** Submit court employee registration with the mandatory original organizational authorization document for manual Admin verification.
2. **Main action:** Complete employee details, upload authorization document, and submit (`-> Pending Verification confirmation`).
3. **Secondary action:** Return Home (`VP-01`).
4. **Navigation path:** `VP-01` (or Staff Portal link `Q-006`) -> `VP-16`.
5. **Input requirements:** Full Name, Employee Code, Designation, Department/Unit, Official Email, Mobile, Password, Confirm Password, Authorization Doc Ref, Compulsory Organizational Authorization Document Upload.
6. **Validation behaviour:** Enforces password strength (`M-23`), unique ID/email checks, and mandatory safe document upload (`M-5`/`M-28`).
7. **Loading state:** Upload & submission spinner (`"Submitting for Admin Verification..."`).
8. **Success state:** Shows confirmation card (`"Registration Submitted — Pending Manual Verification of Original Authorization Document by Admin"`).
9. **Error state:** Highlights missing document, duplicate Employee Code/Email, or password mismatch.
10. **Empty state:** Clean registration card with clear document requirements banner.

### `VP-17`: Maintenance / Service Unavailable Screen (`M-1` / `M-28`)
1. **User objective:** Understand why registration/portal actions are temporarily paused and know what to do next.
2. **Main action:** Click `Retry / Refresh Status`.
3. **Secondary action:** View campus helpdesk contact info.
4. **Navigation path:** Any portal route during maintenance mode or DB/503 outage -> `VP-17`.
5. **Input requirements:** None.
6. **Validation behaviour:** Returns clean HTTP `503` without exposing stack traces or DB errors (`M-28`).
7. **Loading state:** Spinner on `Retry`.
8. **Success state:** Once restored, `Retry` redirects cleanly back to `VP-01`.
9. **Error state:** Persists clean institutional maintenance message cleanly on repeated outage.
10. **Empty state:** Minimal clean single-card institutional notice.
