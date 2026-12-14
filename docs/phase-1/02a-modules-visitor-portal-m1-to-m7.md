# Deliverable 2A: Visitor Portal Modules (`M-1` through `M-7`)

---

## M-1: Home Page

### 1. Module Objective
Provide the public entry point to the Court Visitor Management System, communicate campus-level pass rules and mandatory document prerequisites, and route visitors and portal staff to their respective workflows.

### 2. Module Users
- Unauthenticated Public Visitors (Litigants, On-Behalf Applicants, Others)
- Returning Approval-Gated Applicants (checking `M-7` status)
- Prospective Police / Employee Registrants *(pending placement confirmation — see `Q-006`)*
- Gate Police Officers and Administrators (navigating to staff login entry points)

### 3. Access Permissions
- Public anonymous read-only access (HTTP `GET`).
- No authentication required.
- Restricted operational links (`Admin`, `Police`) lead only to authentication gates (`M-8`, `M-23`), never directly to protected resources.

### 4. Complete Functionality
- Display official Court Campus Visitor Management System overview and campus-only tracking disclosure (pass covers campus entry/exit, not individual courtroom tracking).
- Display compulsory supporting government-issued ID notice and Aadhaar masking advisory.
- Present primary call-to-action: **Apply for Visitor Pass** (`M-2`).
- Present secondary call-to-action: **Track Application Status** (`M-7`), explicitly stating it applies to applications requiring Admin verification/approval (e.g., Court Proceedings Observers).
- Present staff portal links: **Police Portal Login/Register** (`M-8`) and **Admin Login** (`M-23`) *(and Employee Registration entry point — pending `Q-006`)*.
- Display dynamically configured campus visiting hours, helpdesk/contact info, and active public notices fetched from System Settings (`M-22`).

### 5. Input Fields
- None (navigation/action triggers only; optional language selector if multilingual support is approved — see `Q-002`).

### 6. Output Information
- Court campus title and system identification.
- Campus visiting hours and operational rules sourced from `M-22`.
- Step-by-step registration overview and eligible government document summary.
- Active public notice banner (if enabled in `M-22`).
- Navigation links/actions to `M-2`, `M-7`, `M-8`, `M-23`.

### 7. Validation Rules
- Validate that any query parameters passed to the home route are sanitized/ignored to prevent reflected XSS.
- Verify public system availability status (`maintenance_mode` flag in `M-22`); if maintenance mode is active, display maintenance notice instead of registration CTAs.

### 8. Business Logic
- On page load, read non-sensitive public configuration flags from `M-22` (court name, campus hours, maintenance banner, accepted document notice).
- Never expose internal statistics, live campus occupancy counts, or admin URLs beyond explicitly allowed navigation routes (`Q-001`).

### 9. Database Requirements
- **Read-Only Access to Logical Entity:** `system_settings` (public-safe subset keys only: `court_name`, `campus_open_time`, `campus_close_time`, `public_notice_banner`, `maintenance_mode`).
- No write operations performed on `M-1` visit unless optional anonymous page-error diagnostics are logged.

### 10. Backend Requirements
- Lightweight PHP controller fetching cached/safe public settings via `M-22` / `M-28`.
- Enforce global HTTP security headers (`M-28`).
- Handle maintenance mode HTTP `503` or informational banner behavior cleanly.

### 11. Frontend Requirements
- Semantic HTML5 landmark structure (`header`, `nav`, `main`, `section`, `footer`).
- Clear visual distinction between **Apply for Pass (`M-2`)**, **Track Approval Application (`M-7`)**, and **Staff Portals**.
- Responsive layout usable on mobile phones (visitors) and desktop kiosks.
- Accessible navigation, ARIA labels, high-contrast typography, and zero-JS core navigation fallback (standard anchor links).

### 12. Dependencies
- Upstream: `M-22` (public configuration), `M-28` (security headers & DB read).
- Downstream: `M-2`, `M-7`, `M-8`, `M-23` (navigation targets).

### 13. Error Scenarios
- **Database / Settings Unavailable:** Fall back gracefully to static safe default court header and display "System temporarily unavailable" if registration backend is down.
- **Maintenance Mode Enabled:** Disable registration CTAs and display scheduled maintenance message.

### 14. Security Requirements
- Apply Content Security Policy (CSP), `X-Frame-Options: DENY/SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy` via `M-28`.
- Escape all dynamic configuration text with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- No sensitive cookies, tokens, or PII returned on `M-1`.

### 15. Expected Behaviour
A visitor opens the home page, immediately understands whether they need to apply for a pass or track an approval-gated application, sees clear document requirements (compulsory government ID / Masked Aadhaar), and navigates cleanly to `M-2` in one click.

- **Unclear / Pending Items:** `Q-001` (visibility of Staff/Admin login links on public home page), `Q-002` (multi-language UI), `Q-006` (placement of Employee Registration entry point).

---

## M-2: Visitor Category Selection

### 1. Module Objective
Guide the visitor/applicant to select the exact visitor classification (`Litigant` vs. `Others` and its five subcategories) so the system enforces the correct registration form, case requirement, and approval workflow.

### 2. Module Users
- Unauthenticated Public Visitors and On-Behalf Applicants.

### 3. Access Permissions
- Public anonymous access (`GET` selection screen, `POST` or query-routed selection submission).

### 4. Complete Functionality
- Present two primary mutually exclusive categories:
  1. **Litigant** -> routes to `M-3` (Litigant Registration).
  2. **Others** -> requires selection of one of five mandatory subcategories before routing to `M-4` (Others Registration):
     - `Witness`
     - `Witness Companion`
     - `Police` *(visiting officer on case/official visit)*
     - `Court Attendee`
     - `People visiting to observe ongoing court proceedings` *(Court Proceedings Observer)*
- Display clear guidance for each category/subcategory (e.g., advising Court Proceedings Observers that purpose, case details, and Admin approval are mandatory before pass issuance; advising Litigants that CNR is required).
- Preserve/initialize clean registration wizard state when moving to `M-3` or `M-4`.

### 5. Input Fields
- `primary_category` (Required, Enum: `LITIGANT`, `OTHERS`)
- `others_subcategory` (Required iff `primary_category == OTHERS`; Enum: `WITNESS`, `WITNESS_COMPANION`, `POLICE_VISITOR`, `COURT_ATTENDEE`, `COURT_OBSERVER`)

### 6. Output Information
- Category definitions and prerequisite checklists (CNR needed for Litigant; Masked Aadhaar/Gov ID needed for all; Admin approval notice for Court Observer).
- Routing redirect to `M-3` or `M-4` with initialized category context.

### 7. Validation Rules
- `primary_category` must be strictly one of `{LITIGANT, OTHERS}`.
- If `primary_category == LITIGANT`, `others_subcategory` must be empty/ignored.
- If `primary_category == OTHERS`, `others_subcategory` must be present and strictly one of the 5 allowed enums.
- Server-side re-validation of category/subcategory on entry to `M-3` / `M-4` (cannot tamper URL/form parameters to switch rules mid-flow).

### 8. Business Logic
- Selection determines the downstream workflow branch:
  - `LITIGANT` -> `M-3` (Self vs. On-Behalf + CNR lookup + 3 visit purposes).
  - `OTHERS` (`WITNESS`, `WITNESS_COMPANION`, `POLICE_VISITOR`, `COURT_ATTENDEE`) -> `M-4` normal validation branch.
  - `OTHERS` (`COURT_OBSERVER`) -> `M-4` compulsory purpose + case details + mandatory Admin approval branch (`M-14` + `M-7`).
- Also enforce any category-level availability toggles if configured in `M-22` (e.g., temporary suspension of Court Observer entries).

### 9. Database Requirements
- **Read:** `visitor_categories` / `system_settings` (active category/subcategory definitions and approval-gate flags).
- No permanent visitor record is persisted until form submission in `M-3`/`M-4` (temporary selection state stored in signed session or POST transition).

### 10. Backend Requirements
- Controller validating category selection and setting verified wizard session state (`selected_category`, `selected_subcategory`, CSRF token initialization via `M-23`/`M-28`).
- Reject tampered category values with HTTP `400` and reset flow cleanly.

### 11. Frontend Requirements
- Clear two-tier radio/card selection UI: Primary selection reveals subcategory choices dynamically for `Others` without page reload via progressive-enhancement JS (still works with standard form submission).
- Inline contextual requirements banner shown immediately upon highlighting a category/subcategory.
- "Back to Home" and "Continue" actions.

### 12. Dependencies
- Upstream: `M-1`, `M-22`, `M-28`.
- Downstream: `M-3` (if Litigant), `M-4` (if Others).

### 13. Error Scenarios
- Submitting without selecting a primary category -> inline validation prompt.
- Selecting `Others` without picking a subcategory -> prevent continuation, highlight missing subcategory.
- Manipulating query/POST parameters to an invalid subcategory -> server rejects and returns to `M-2` with error banner.
- Session timeout mid-selection -> prompt user to re-select category cleanly.

### 14. Security Requirements
- Whitelist validation against server-side enum constants (prevent parameter injection).
- CSRF protection token bound to browser session if state is stored in PHP session.

### 15. Expected Behaviour
The user picks either Litigant or one of the 5 Others subcategories, receives immediate clarity on required documents and whether Admin approval applies, and proceeds seamlessly to `M-3` or `M-4`.

- **Unclear / Pending Items:** `Q-003` (How Advocates entering on their own legal business are categorized — Court Attendee vs. exempt), `Q-004` (Whether outside Police visitors require additional service verification or approval), `Q-007` (Whether minors under 18 can apply independently or must use `On-Behalf` / guardian accompaniment).

---

## M-3: Litigant Registration

### 1. Module Objective
Enable registration of court campus visits for Litigants—both when applying personally and when another person applies on their behalf—integrating official CNR case validation (`M-24`), purpose-specific validation (`Case hearing`, `Advocate visit`, `Other legitimate court-related visit`), and compulsory document upload/OCR (`M-5`).

### 2. Module Users
- Litigant applying personally (`SELF`).
- Authorized Applicant / Family Member / Representative applying on behalf of an arrested, incapacitated, or unavailable Litigant (`ON_BEHALF`).

### 3. Access Permissions
- Public anonymous write/submit access gated by validated `M-2` selection (`LITIGANT`), CSRF token, and rate-limiting (`M-23`/`M-28`).

### 4. Complete Functionality
- Capture **Application Mode**: `Applying Personally (Self)` vs. `Applying on Behalf of Litigant`.
- Maintain **separate data sections** for:
  - **Applicant Details** (mandatory for `ON_BEHALF`; auto-mirrored/linked or explicitly confirmed for `SELF`).
  - **Actual Litigant Details** (always captured separately in schema; in `ON_BEHALF` mode, capture relationship to litigant and reason litigant cannot apply—e.g., Arrested/In Custody, Hospitalized, Elderly/Minor/Other; clarify pass-holder assignment per `Q-008`).
- Capture **CNR Number** and invoke `M-24` (Case Information Integration) to fetch official case details:
  - Display fetched case info read-only with an `Officially Verified` badge (Case Title, Court/Establishment, Case Type/Number/Year, Petitioner/Respondent names, Case Status, Scheduled Hearing Date).
  - If `M-24` integration is **unavailable**, activate **Permitted Manual-Entry Fallback** fields, visibly labelled `Manual Entry — Not Officially Verified`.
- Capture **Purpose of Visit**:
  1. `Case hearing`
  2. `Advocate visit`
  3. `Other legitimate court-related visit`
- Collect purpose-specific fields (scheduled hearing date verification for `Case hearing`; advocate details for `Advocate visit`; purpose description & justification for `Other legitimate visit`).
- Integrate `M-5` (Compulsory supporting government-issued document upload + OCR review/correction).
- Validate complete payload, persist visitor application, and route to `M-6` (Pass Generation — provisional auto-issue if validated and eligible) OR `M-7` (Application Tracking — if escalated to Admin approval, e.g., manual fallback / pending rules).

### 5. Input Fields
- **Application Mode Block:**
  - `application_mode` (`SELF` | `ON_BEHALF`, Required)
  - `pass_holder_role` (`ACTUAL_LITIGANT` | `APPLICANT` — *conditional/pending `Q-008`*)
  - `relationship_to_litigant` (Required if `ON_BEHALF`, text/enum)
  - `on_behalf_reason` (Required if `ON_BEHALF`, e.g., `ARRESTED_IN_CUSTODY`, `INCAPACITATED`, `OTHER` + notes)
- **Applicant Block** *(if `ON_BEHALF`, distinct fields; if `SELF`, shares visitor identity)*:
  - `applicant_full_name`, `applicant_mobile`, `applicant_email` (optional/conditional), `applicant_gender`, `applicant_dob_or_age`, `applicant_address`, `applicant_gov_id_type`, `applicant_gov_id_masked_number`
- **Actual Litigant Block:**
  - `litigant_full_name`, `litigant_mobile` (optional if arrested/unavailable), `litigant_email` (optional), `litigant_gender`, `litigant_dob_or_age`, `litigant_address`, `litigant_party_role` (`PETITIONER` | `RESPONDENT` | `ACCUSED` | `OTHER`), `litigant_gov_id_type` (conditional if arrested — see `Q-009`), `litigant_gov_id_masked_number`
- **Case & CNR Block:**
  - `cnr_number` (Required, 16-char alphanumeric standard — confirm format `Q-010`)
  - `case_lookup_status` (System-set: `VERIFIED` | `MANUAL_FALLBACK`)
  - *Manual Fallback Fields (enabled ONLY when `M-24` is unavailable):* `manual_case_number`, `manual_court_name`, `manual_party_names`, `manual_scheduled_hearing_date`, `manual_case_stage`
- **Visit & Purpose Block:**
  - `visit_purpose` (`CASE_HEARING` | `ADVOCATE_VISIT` | `OTHER_LEGITIMATE`, Required)
  - `requested_visit_date` (Required; for `CASE_HEARING`, validated strictly against official scheduled hearing date!)
  - *If `ADVOCATE_VISIT`:* `advocate_name` (Required), `advocate_bar_id` (Optional/Recommended — `Q-012`), `meeting_purpose_notes`
  - *If `OTHER_LEGITIMATE`:* `other_purpose_category` / `purpose_description` (Required, detailed justification)
- **Supporting Document Block (via `M-5`):**
  - `supporting_doc_type` (Required), `supporting_doc_file` (Compulsory), OCR-extracted fields + user-corrected confirmation fields, optional secondary authorization/custody reference document (`Q-009`).

### 6. Output Information
- Live retrieved CNR case summary panel (clearly distinguishing `Officially Verified` vs. `Manual Entry — Unverified`).
- OCR extracted fields comparison view (via `M-5`).
- Validation warnings/errors (e.g., requested date does not match official scheduled hearing date).
- Submission confirmation:
  - If auto-approved/validated (provisional `M-6`): redirect/display Visitor Pass (`M-6`).
  - If routed to Admin verification (e.g., manual fallback / pending rules): Reference Number + redirect/link to `M-7`.

### 7. Validation Rules
- **CNR Format:** Must match authorized CNR syntax (e.g., 16 alphanumeric characters, uppercase normalized) before calling `M-24`.
- **Applicant vs. Actual Litigant:** Both blocks must be populated cleanly when `ON_BEHALF` is chosen; duplicate/identical mobile or inconsistent relationship flagged if contradictory.
- **Case Hearing Date Enforcement (CRITICAL):**
  - When `visit_purpose == CASE_HEARING` and `M-24` succeeded: `requested_visit_date` **must equal** the officially scheduled hearing date returned by `M-24` (and must satisfy advance-window rules in `M-22`, e.g., today or upcoming valid hearing window — see `Q-011`). Visitor-entered dates that conflict with official court schedule **must be rejected**.
  - When `M-24` is unavailable (manual fallback): Do NOT mark case verified (`is_case_officially_verified = false`); do NOT allow unverified auto-pass for `CASE_HEARING` — must escalate to Admin verification or block per `M-22` policy (`Q-013`).
- **Compulsory Document:** Registration cannot be submitted without an accepted, validated government-issued supporting document (`M-5`).
- **Standard Field Validations:** Valid phone number (10 digits / E.164), valid email if entered, non-empty required purpose descriptions, anti-HTML/script sanitization.

### 8. Business Logic
1. Enforce separate persistence of `Applicant` and `Actual Litigant` records even if `SELF` (or link cleanly via normalized person/role records so reporting never conflates proxy applicants with litigants).
2. Execute `M-24` lookup via server-side PHP call (never trusting client-submitted hidden fields for official case data; backend caches/re-verifies the official CNR snapshot at final submission!).
3. Enforce purpose-specific workflow rules:
   - `CASE_HEARING`: Validated against official `M-24` hearing date; permitted **only** on the officially scheduled hearing date.
   - `ADVOCATE_VISIT`: Collects advocate details; validated against configured approved rules in `M-22` (`Q-012` clarifies whether valid CNR or Admin check is required).
   - `OTHER_LEGITIMATE`: Collects detailed purpose and validates before proceeding (`Q-014` clarifies auto vs. Admin approval).
4. Execute `M-5` upload and OCR extraction; store `is_ocr_assisted` metadata without treating OCR as authenticity proof.
5. Pass final application state to provisional `M-6` pass generator or Admin approval queue (`M-14` / `M-7`).

### 9. Database Requirements
- **Logical Entities Created/Referenced:**
  - `visitor_applications` (application_id, reference_no, primary_category=`LITIGANT`, application_mode, pass_holder_role, visit_purpose, requested_visit_date, purpose_details, workflow_status, is_approval_required, created_at)
  - `applicants` (applicant_id, application_id, full_name, mobile, email, dob_or_age, gender, address, relationship_to_litigant, on_behalf_reason)
  - `actual_litigants` (litigant_id, application_id, full_name, mobile, party_role, address, custody_flag)
  - `case_records` (case_record_id, application_id, cnr_number, is_officially_verified, official_case_title, official_court_name, official_parties, official_hearing_date, official_snapshot_json, manual_case_details_json, integration_status_at_submit)
  - `supporting_documents` (via `M-5`/`M-17`)
- **Integrity Constraints:** Unique `reference_no`; `is_officially_verified` defaults to `false` and can only be set `true` by `M-24` backend response.

### 10. Backend Requirements
- REST/AJAX endpoint for CNR lookup (`POST /api/case/lookup`) invoking `M-24` and returning sanitized official case payload + `lookup_token` / server-session cached snapshot (so visitor cannot spoof official hearing dates between lookup and final submit).
- Form submission endpoint (`POST /api/applications/litigant`) performing full server-side validation, transactionally saving `applicant`, `actual_litigant`, `case_records`, `supporting_documents`, and `visitor_applications` (`M-28`), and invoking provisional `M-6` or `M-7`/`M-27`.

### 11. Frontend Requirements
- Multi-step or dynamically sectioned HTML5 form:
  1. Mode (`Self` vs. `On Behalf`) -> toggles Applicant section dynamically.
  2. CNR Lookup bar -> shows loading indicator, then renders read-only official case summary OR reveals Manual Fallback section ONLY when backend signals `M-24` unavailability.
  3. Purpose selector -> dynamically displays Hearing Date validation info / Advocate Visit inputs / Other Purpose inputs.
  4. Document Upload & OCR review panel (`M-5`).
  5. Final review & declaration checkbox before submission.
- Clear badge warnings whenever Manual Fallback is used ("Case details manually entered; subject to verification").

### 12. Dependencies
- Upstream: `M-2`, `M-22`, `M-23`, `M-28`.
- Core Services: `M-24` (CNR Lookup), `M-5`/`M-25` (Doc Upload & OCR), `M-6`/`M-26` (Provisional Pass Generation), `M-27` (Notifications).
- Downstream: `M-7` (if Admin approval required), `M-14` (Admin review).

### 13. Error Scenarios
- **CNR Not Found (valid API response, non-existent CNR):** Reject CNR and do NOT unlock manual fallback (manual fallback is for *integration unavailability*, not invalid CNRs — confirm in `Q-013`).
- **CNR Service Unavailable / Timeout:** Show unavailable notice, activate Permitted Manual-Entry Fallback, tag application `is_officially_verified = false`, route `CASE_HEARING` per fallback rule.
- **Hearing Date Mismatch:** Visitor chooses a date not matching official scheduled hearing date -> hard validation error explaining official date.
- **Tampered Official Case Payload on Submit:** Backend ignores client case text when `VERIFIED` and re-uses server-verified `M-24` snapshot.
- **Document Upload / OCR Failure:** Document validation failure blocks submission; OCR timeout allows manual field entry while preserving uploaded image (`M-5`).

### 14. Security Requirements
- Never trust client-supplied `is_officially_verified` or `official_hearing_date` fields.
- Protect CNR lookup endpoint against automated scraping/enumeration via rate limiting (`M-23`/`M-28`) and CSRF token.
- Mask/minimize Aadhaar numbers in applicant/litigant fields (`M-5`/`M-28`).
- Server-side input sanitization and parameterized PostgreSQL statements (`M-28`).

### 15. Expected Behaviour
A litigant (or proxy applicant) fills separated Applicant and Actual Litigant forms, verifies the case via CNR (or uses clearly flagged manual fallback if `M-24` is down), picks a valid purpose (with hearing dates strictly checked against official court data), uploads a mandatory government ID with OCR review, and either receives an auto-generated pass (`M-6`, provisional) or a tracking Reference Number (`M-7`) if Admin verification is required.

- **Unclear / Pending Items:** `Q-008` (Who is the physical QR pass holder in `ON_BEHALF` / arrested litigant cases), `Q-009` (Mandatory ID/authorization proof for `ON_BEHALF`), `Q-010` (Exact CNR format & validation pattern), `Q-011` (Same-day vs. advance registration window for hearings), `Q-012` (Approved validation rules for `Advocate visit`), `Q-013` (Fallback behavior when `M-24` is unavailable during `Case hearing` vs. invalid CNR), `Q-014` (Auto vs. Admin approval for `Other legitimate court-related visit`).

---

## M-4: Others Registration

### 1. Module Objective
Register visitors under the `Others` category (`Witness`, `Witness companion`, `Police`, `Court attendee`, and `People visiting to observe ongoing court proceedings`), supporting manual entry, Masked Aadhaar upload with OCR extraction/review (`M-5`/`M-25`), and mandatory Admin approval gating for Court Proceedings Observers.

### 2. Module Users
- Witnesses
- Witness Companions
- Visiting Police Personnel (non-gate-duty visitors)
- Court Attendees
- Court Proceedings Observers

### 3. Access Permissions
- Public anonymous write/submit access gated by validated `M-2` selection (`OTHERS` + valid subcategory), CSRF token, and rate-limiting (`M-23`/`M-28`).

### 4. Complete Functionality
- Display subcategory-tailored registration form pre-bound to the `M-2` subcategory.
- Integrate `M-5` upfront or inline for **Masked Aadhaar / Compulsory Government Document Upload**:
  - Run `M-25` OCR extraction on permitted fields.
  - Populate editable form fields for user review and correction of OCR-extracted values.
- Support full manual registration entry (whether OCR succeeds, returns partial fields, or user enters manually alongside mandatory document upload).
- **Special Mandatory Workflow for `People visiting to observe ongoing court proceedings` (`COURT_OBSERVER`):**
  - Enforce compulsory **Purpose of Visit** (detailed statement).
  - Enforce compulsory **Relevant Case Details** (Case Number / CNR if available / Courtroom or Court Name / Party Names / Hearing Date).
  - Route application strictly to **Admin Verification & Approval (`M-14`)**; generate Reference Number and redirect to `M-7` (Application Tracking); **never** auto-generate a pass directly.
- **Standard Workflow for Other Subcategories (`WITNESS`, `WITNESS_COMPANION`, `POLICE_VISITOR`, `COURT_ATTENDEE`):**
  - Collect personal, visit date, purpose, and subcategory-specific context (e.g., Witness summons/case ref; Witness companion primary witness link; Visiting Police badge/station details — see `Q-004`, `Q-015`, `Q-016`).
  - Execute normal validation process -> route to provisional `M-6` pass generation (pending mentor decision).

### 5. Input Fields
- **Pre-bound Classification:** `others_subcategory` (Read-only from `M-2`)
- **Identity & Contact Fields (OCR-assisted + manual editable):**
  - `full_name` (Required)
  - `mobile` (Required)
  - `email` (Optional/Recommended for notifications)
  - `dob_or_age` (Required)
  - `gender` (Required)
  - `address` (Required/Configurable)
  - `gov_id_type` (Required, e.g., `MASKED_AADHAAR`, `BANK_PASSBOOK`, `OTHER_GOV_ID`)
  - `gov_id_masked_number` (Required, masked representation e.g. `XXXX-XXXX-1234` for Aadhaar)
- **Visit Details:**
  - `requested_visit_date` (Required)
  - `purpose_of_visit` (Compulsory for `COURT_OBSERVER`; required/structured for others)
- **Subcategory-Specific Context:**
  - *For `COURT_OBSERVER`:* `observer_case_number_or_cnr` (Required), `observer_court_name` (Required), `observer_case_parties` (Optional/Required per `Q-017`), `observer_detailed_reason` (Required)
  - *For `WITNESS`:* `summons_or_case_reference` (Optional/Required — `Q-015`), `court_name`
  - *For `WITNESS_COMPANION`:* `primary_witness_name` (Required), `primary_witness_ref_or_mobile` (`Q-016`), `relationship`
  - *For `POLICE_VISITOR`:* `service_badge_number`, `police_station_unit`, `duty_case_reference` (`Q-004`)
  - *For `COURT_ATTENDEE`:* `attendee_role_or_reason`
- **Supporting Document (via `M-5`):**
  - `supporting_doc_file` (Compulsory Masked Aadhaar or other permitted government-issued ID)
  - `ocr_review_confirmed` (Boolean confirmation checkbox)

### 6. Output Information
- Pre-populated editable registration fields from `M-5`/`M-25` OCR extraction, clearly marked as extracted and requiring user verification.
- Explicit notice for `COURT_OBSERVER` indicating mandatory Admin approval before pass issuance.
- On Submit:
  - `COURT_OBSERVER` -> Reference Number, status `Submitted`, tracking instructions & link to `M-7`.
  - Other 4 subcategories -> Provisional `M-6` pass output after passing normal validation.

### 7. Validation Rules
- Subcategory must match one of the 5 allowed `Others` subcategories.
- Compulsory government-issued document uploaded and verified for format/size/safety via `M-5`.
- Masked Aadhaar compliance: full 12-digit unmasked Aadhaar number rejected or masked per `M-5`/`M-22` policy (`Q-018`).
- `COURT_OBSERVER`: `purpose_of_visit` (min meaningful length) and relevant case details cannot be blank; `is_approval_required` forced `true` server-side regardless of client input.
- `requested_visit_date` must be >= current date and within allowed booking window (`M-22`).

### 8. Business Logic
1. Allow OCR pre-fill from uploaded Masked Aadhaar (`M-5`/`M-25`), always permitting manual correction by the visitor, and recording a comparison diff (`ocr_extracted` vs. `user_submitted`) for Admin audit visibility.
2. Enforce strict branching:
   - `others_subcategory == COURT_OBSERVER`: Force `workflow_status = SUBMITTED`, `is_approval_required = true`, do NOT invoke `M-6` yet; notify visitor with Reference Number for `M-7` tracking and alert Admin queue (`M-14`).
   - Other `Others` subcategories: Execute standard validation checks -> invoke provisional `M-6` (unless configured otherwise in `M-22`).
3. Never treat OCR output as proof of document authenticity; preserve document for Police gate verification (`M-10`) and Admin inspection (`M-17`).

### 9. Database Requirements
- **Logical Entities Created/Referenced:**
  - `visitor_applications` (`primary_category = OTHERS`, `others_subcategory`, `visit_purpose`, `requested_visit_date`, `is_approval_required`, `workflow_status`, `reference_no`)
  - `visitor_profiles` (full_name, mobile, email, dob_or_age, gender, address, gov_id_type, gov_id_masked_number)
  - `others_visit_context` (application_id, subcategory_specific_json / normalized columns for observer case details, witness/companion/police-visitor metadata)
  - `supporting_documents` & `ocr_extractions` (via `M-5`)

### 10. Backend Requirements
- Controller handling upload + OCR preview step (`M-5`) and final `POST /api/applications/others` persistence inside a PostgreSQL transaction (`M-28`).
- Server-side rule enforcement guaranteeing `COURT_OBSERVER` can never bypass `M-14` Admin approval.
- Integration with `M-27` to send Reference Number upon `COURT_OBSERVER` submission (or Pass upon provisional `M-6`).

### 11. Frontend Requirements
- Dynamic subcategory-aware HTML5 form displaying only relevant subcategory fields.
- Dedicated Masked Aadhaar / Document upload widget (`M-5`) that triggers async OCR extraction (`fetch`), populates inputs with an "OCR Pre-filled — Please Verify & Correct" banner, and preserves user edits cleanly.
- Clear status notice differentiating immediate validation vs. mandatory Admin approval (`COURT_OBSERVER`).

### 12. Dependencies
- Upstream: `M-2`, `M-22`, `M-23`, `M-28`.
- Core Services: `M-5`/`M-25` (Upload & OCR), `M-24` (optional CNR lookup if Observer provides CNR — see `Q-017`), `M-6`/`M-26`, `M-27`.
- Downstream: `M-7`, `M-14`.

### 13. Error Scenarios
- Visitor uploads unreadable/blurry Aadhaar -> OCR returns empty/low-confidence warning; visitor completes manual registration fields while image remains attached for manual verification.
- Court Observer omits case details or visit purpose -> submission blocked with clear field-level validation errors.
- Visitor uploads unmasked 12-digit Aadhaar -> handled per `Q-018` policy (rejected with masking guidance or auto-masked before storage).

### 14. Security Requirements
- Full Aadhaar minimization: prevent storage of unmasked 12-digit Aadhaar strings in DB logs, application records, or OCR caches.
- Server-side category enforcement so an attacker cannot submit `COURT_OBSERVER` payload disguised as `COURT_ATTENDEE` to skip approval.
- CSRF, rate-limiting, XSS output encoding, and parameterized SQL (`M-28`).

### 15. Expected Behaviour
A visitor in the `Others` category uploads their Masked Aadhaar or government ID, reviews/corrects OCR-extracted fields, completes any subcategory-required details, and either obtains a provisional visitor pass (`M-6`) via normal validation or—if observing court proceedings—receives a Reference Number to track compulsory Admin approval (`M-7`).

- **Unclear / Pending Items:** `Q-015` (Summons mandatory for Witness?), `Q-016` (Must Witness Companion link to an existing Witness pass/ref?), `Q-017` (Can Court Observer optionally use `M-24` CNR lookup for case details?), `Q-018` (Handling accidental unmasked Aadhaar uploads — reject vs. auto-redact).

---

## M-5: Document Upload and OCR

### 1. Module Objective
Provide a unified, secure, compulsory document upload and OCR review workflow for both Litigant (`M-3`) and Others (`M-4`) applications (and document upload hooks for staff registration if shared), validating file integrity, storing files safely, executing OCR via `M-25`, minimizing Aadhaar exposure, and enabling visitor review/correction without treating OCR as authenticity proof.

### 2. Module Users
- Litigants / On-Behalf Applicants (`M-3`)
- Others Category Visitors (`M-4`)
- *(Indirect consumers of stored documents: Police in `M-9`/`M-10`, Admin in `M-14`/`M-17`)*

### 3. Access Permissions
- Upload & Temporary Preview (within current active submission session only): Public Visitor/Applicant with valid CSRF & registration session token.
- Post-submission retrieval/viewing: Strictly restricted via `M-17` / `M-23` (never publicly URL-accessible!).

### 4. Complete Functionality
- Accept compulsory government-issued supporting document image/file (e.g., Masked Aadhaar, Bank Passbook, other permitted government-issued IDs).
- Perform client-side pre-checks (extension/size preview) and authoritative server-side file validation (MIME magic bytes, file size, image decode verification, filename neutralization).
- Store uploaded file securely outside Apache webroot (`M-28`), computing SHA-256 checksum.
- Invoke `M-25` (OCR Processing Engine) to extract permitted fields (Name, Masked ID / Last-4 digits, DOB/YOB, Gender, Address if permitted).
- Present extracted fields side-by-side / inline for visitor **Review & Manual Correction**.
- Detect full unmasked Aadhaar numbers and enforce privacy protection rules (`Q-018`).
- Track explicit metadata: `ocr_status`, `ocr_confidence`, `ocr_extracted_json` (masked), `user_corrected_flag`, and `is_authentic = NOT_VERIFIED_BY_OCR`.

### 5. Input Fields
- `document_category` (Required: `MASKED_AADHAAR`, `BANK_PASSBOOK`, `VOTER_ID`, `DRIVING_LICENSE`, `PASSPORT`, `OTHER_GOV_ID` — exact permitted list per `Q-019`)
- `document_file` (Required binary upload)
- `reviewed_extracted_fields` (Editable form inputs returned from OCR: `extracted_name`, `extracted_masked_id`, `extracted_dob_or_yob`, `extracted_gender`, `extracted_address`)
- `user_confirmed_accuracy` (Required checkbox)

### 6. Output Information
- Upload confirmation status (filename masked/internal ID, file size, format).
- Extracted OCR text fields mapped into structured review inputs (or explicit notice: "OCR could not extract all fields; please enter manually").
- Warning if OCR confidence is low or if full Aadhaar masking violation is detected.

### 7. Validation Rules
- **Compulsory Presence:** Submission in `M-3` and `M-4` fails unless at least one valid supporting document is attached.
- **File Type:** Only allowed MIME types verified via file magic bytes (`image/jpeg`, `image/png`, and `application/pdf` if enabled — see `Q-020`), NOT solely by filename extension.
- **File Size:** Strictly `<= max_file_size_mb` configured in `M-22` (e.g., 2 MB or 5 MB — confirm `Q-020`), and `> 0 bytes`.
- **Image Integrity:** Raster images must decode cleanly (e.g., PHP `getimagesize` / GD/Imagick re-check) and stay within max pixel dimensions to prevent image-bomb DoS.
- **Aadhaar Minimization:** Any detected 12-digit unmasked Aadhaar number must trigger configured protection (`REJECT_UNMASKED` or `AUTO_REDACT` — `Q-018`) before persistence.

### 8. Business Logic
1. Receive upload into an isolated temporary staging area outside webroot; assign random UUID filename (discard original user filename for storage path).
2. Re-encode or strip dangerous EXIF/metadata on raster images if configured (`M-28`) while maintaining human readability.
3. Call `M-25` synchronously (or short-timeout async poll) to extract permitted fields.
4. Strip/mask any sensitive 12-digit Aadhaar patterns from OCR output before returning to UI or storing in DB.
5. Allow user to edit/correct every OCR-extracted field; compute diff flags (`was_modified_by_user`) so Admin (`M-14`/`M-17`) sees both OCR output and visitor-corrected values.
6. Flag `ocr_is_authenticity_proof = false` permanently across the system; human inspection by Admin/Police remains the verification authority.
7. Move committed document from staging to permanent secure vault on final application submission; purge abandoned staging uploads via cleanup job (`M-28`).

### 9. Database Requirements
- **Logical Entities:**
  - `supporting_documents` (doc_id, application_id, person_role [`APPLICANT` | `ACTUAL_LITIGANT` | `VISITOR`], doc_type, original_filename_sanitized, storage_relative_key, mime_type, file_size_bytes, sha256_hash, verification_status [`PENDING` | `VERIFIED` | `REJECTED`], uploaded_at)
  - `ocr_extractions` (ocr_id, doc_id, engine_name, ocr_status [`SUCCESS` | `PARTIAL` | `FAILED` | `SKIPPED`], confidence_score, extracted_masked_data_json, user_corrected_data_json, user_modified_fields_json, unmasked_aadhaar_detected_flag, processed_at)
- **Constraint:** Never store raw unmasked 12-digit Aadhaar digits in any column.

### 10. Backend Requirements
- Secure multipart upload handler (`POST /api/documents/upload-ocr`) with `M-23` rate-limiting and CSRF validation.
- Integration with `M-25` OCR Processing Engine and `M-28` Secure File Vault.
- Staging token mechanism linking staged uploads cleanly to the current visitor session before final `M-3`/`M-4` commit.

### 11. Frontend Requirements
- File dropzone / input with accepted formats and max size clearly displayed, plus Masked Aadhaar privacy instructions ("Please mask first 8 digits of Aadhaar before uploading").
- Upload progress bar and OCR processing indicator.
- Side-by-side or stacked preview (image thumbnail rendered via safe local blob/session-scoped endpoint) alongside editable extracted fields with highlight indicators showing OCR-populated fields.
- Replace/re-upload button before final submission.

### 12. Dependencies
- Upstream: `M-3`, `M-4`, `M-22`.
- Core Services: `M-25` (OCR Engine), `M-28` (Secure Storage & Input/File Security).
- Downstream: `M-10` (Police identity check), `M-14`/`M-17` (Admin inspection & management).

### 13. Error Scenarios
- Unsupported file type (e.g., `.exe`, `.html`, spoofed `.jpg` containing PHP script) -> reject with HTTP `415`/`400`, delete temp file immediately, log security event.
- Oversized file -> reject before processing with clear max size message.
- OCR engine crashed / timed out -> log warning, allow visitor to manually fill fields while retaining valid uploaded document (`ocr_status = FAILED`).
- Abandoned upload (visitor closes browser before submit) -> scheduled cleanup removes orphaned staging files after TTL (`M-28`).

### 14. Security Requirements
- **Zero Webroot Storage:** Documents MUST NEVER be saved under `htdocs/uploads` directly accessible by URL.
- **No Path Traversal:** Strictly UUID-based internal filenames; never use user-provided paths.
- **Polyglot/Malware Defense:** Magic-byte verification + image re-sampling/validation + non-executable directory permissions.
- **Aadhaar Protection:** Enforce masking/non-retention of full 12-digit Aadhaar numbers.

### 15. Expected Behaviour
A visitor uploads a Masked Aadhaar or Bank Passbook image; the system validates the file safely, extracts permitted identity fields via OCR, lets the visitor correct any OCR mistakes, binds the document securely to the application without assuming OCR proves authenticity, and prevents public URL access to the stored document.

- **Unclear / Pending Items:** `Q-018` (Auto-redaction vs. rejection of unmasked Aadhaar), `Q-019` (Exact accepted list of government-issued documents & Bank Passbook OCR expectations), `Q-020` (Allowed MIME types—specifically PDF support—and max file size), `Q-021` (In `ON_BEHALF` `M-3` registrations, whose document is compulsory—Applicant only, Actual Litigant, or both?).

---

## M-6: Visitor Pass Generation *(PENDING MENTOR DECISION)*

> [!IMPORTANT]
> **Provisional Status:** Per project mandate, **`M-6` is pending mentor discussion**. Final business logic is NOT assumed. All generation triggers, validity bounds, and issuance rules documented below reflect the **provisional understanding** ("proceeds automatically after successful validation and any required approval") and **must remain configurable in `M-22`** until the mentor's final decision (`PM-001` through `PM-008`).

### 1. Module Objective
Generate, persist, render, and deliver the campus Visitor Pass containing a cryptographically protected QR code (`M-26`) once an application satisfies configured validation and any required approval checks.

### 2. Module Users
- Approved/Validated Visitors & On-Behalf Applicants (viewing & downloading pass)
- System Backend Triggers (`M-3`, `M-4`, `M-14` Admin Approval)
- Admins (`M-14` viewing/re-issuing/revoking passes)

### 3. Access Permissions
- **Pass Generation Trigger:** Internal trusted backend service ONLY (triggered post-`M-3`/`M-4` auto-validation OR post-`M-14` Admin approval — never directly invokable by unauthenticated client HTTP calls!).
- **Pass View / Download:** Restricted to the originating submission session immediately after creation, OR via verified `M-7` tracking token/OTP, OR authenticated Admin (`M-14`).

### 4. Complete Functionality
- Evaluate configurable pass generation eligibility rules from `M-22` (e.g., auto-issue enabled for category/purpose, required approval satisfied, daily quota check if enabled).
- Generate unique Pass Number (human-readable) and request opaque signed QR token + QR PNG/SVG payload from `M-26`.
- Persist pass record with configurable validity window (visit date, start time, end time, status = `ACTIVE`).
- Render pass preview (Pass Number, Visitor/Pass-Holder Name, Category/Subcategory, Masked ID summary, Visit Date & Validity Window, Purpose/Case Ref if applicable, Campus-only entry/exit notice, QR code).
- Provide downloadable pass formats (Print-ready HTML/PDF pass and QR image download — confirm formats in `PM-005`).
- Dispatch pass notification via `M-27` (if enabled).

### 5. Input Fields
- *(System/Internal Inputs Only)*:
  - `application_id` (Verified eligible application)
  - `approval_record_id` (Required if `is_approval_required == true`)
  - `pass_rule_profile` (Loaded from `M-22`)

### 6. Output Information
- Unique `pass_number` (e.g., `CVP-YYYYMMDD-XXXXXX`)
- Embedded QR Code graphic (`M-26` signed payload)
- Pass Holder Name, Visitor Category/Subcategory, Masked Government ID indicator
- Valid Date & Valid Time Window (per `M-22` configurable rule)
- Pass Status (`ACTIVE`, `EXPIRED`, `CANCELLED`, `COMPLETED` — subject to `PM-002`/`PM-003`)
- Downloadable PDF / Printable Pass view

### 7. Validation Rules
- Cannot generate a pass if:
  - Application failed validation.
  - Application requires Admin approval (`is_approval_required == true`) and status is NOT `APPROVED`.
  - Supporting document is missing (`M-5`).
  - Pass already exists for the application (idempotency guard prevents duplicate active passes for the same application unless explicit re-issue policy `PM-006` allows).
  - Case hearing date mismatch exists (`M-3`/`M-24`).

### 8. Business Logic *(Provisional & Configurable)*
1. **Trigger Gate (Configurable in `M-22`):**
   - *Auto-Issue Mode (Provisional Default for non-approval categories):* Immediately upon successful commit of `M-3` / `M-4` when no Admin approval is required.
   - *Approval-Gated Mode:* Only after Admin sets status to `APPROVED` in `M-14` (e.g., `COURT_OBSERVER`, manual fallback escalations, or any category toggled to approval-required by mentor decision).
2. **Validity Rules (Configurable in `M-22` pending `PM-002`/`PM-003`):**
   - Default provisional validity: single calendar date (`requested_visit_date`) within campus operating hours (`campus_open_time` to `campus_close_time`).
   - Re-entry vs. single-visit lifecycle (`ACTIVE` -> `COMPLETED` on `OUT` vs. multi-scan within same day) driven by configurable `M-22` setting pending `PM-003`.
3. Invoke `M-26` to create signed QR token; never embed raw Aadhaar or full PII in QR bytes.
4. Update `visitor_applications.workflow_status = PASS_GENERATED` (notably exposed in `M-7` for tracked applications).

### 9. Database Requirements
- **Logical Entities:**
  - `visitor_passes` (pass_id, application_id [UNIQUE or versioned], pass_number [UNIQUE], qr_token_hash / token_id [UNIQUE], pass_holder_name, valid_date, valid_from_time, valid_to_time, pass_status [`ACTIVE` | `USED` | `EXPIRED` | `CANCELLED`], generated_by_mode [`AUTO` | `ADMIN_APPROVED`], generated_at, cancelled_at, cancelled_by, cancellation_reason)
- **Constraint:** Foreign key to `visitor_applications`; pass generation allowed only when application eligibility flags are satisfied.

### 10. Backend Requirements
- Modular `PassGenerationService` decoupling rule evaluation (`M-22`), QR token creation (`M-26`), pass document rendering (HTML/PDF), and notification dispatch (`M-27`).
- Idempotent generation transaction (`M-28`) ensuring double-clicks or simultaneous Admin approvals never produce two active passes.
- Secure pass download endpoint checking session ownership or verified `M-7` tracking access.

### 11. Frontend Requirements
- Clean Pass Card display summarizing pass details, instructions for campus gates ("Carry original government ID shown at registration"), and prominent **Download Pass** / **Print Pass** actions.
- Explicit visual badge if generated provisionally vs. Admin approved.

### 12. Dependencies
- Upstream: `M-3`, `M-4`, `M-14`, `M-22`, `M-24` (date verification).
- Core Services: `M-26` (QR Engine), `M-27` (Notification), `M-28` (DB & Security).
- Downstream: `M-7` (Pass download link for tracked applications), `M-9`/`M-10`/`M-11` (Gate scanning).

### 13. Error Scenarios
- Attempting direct URL access to pass generation endpoint without eligible application -> HTTP `403` / `400`.
- QR generation service error -> roll back pass status, alert Admin/system error log, allow safe retry without corrupting application state.
- Pass download attempted after cancellation or expiry -> display clear `CANCELLED` / `EXPIRED` status instead of active QR.

### 14. Security Requirements
- QR payload must use HMAC/digital signature (`M-26`) or random opaque token (`>= 128-bit` entropy) so pass numbers cannot be forged or guessed.
- Pass download URL must not rely on guessable sequential IDs (`?pass_id=42`); require signed access token or verified session (`M-23`).

### 15. Expected Behaviour
Once an application satisfies automated validation (and Admin approval where required), the system follows configurable `M-22` rules to issue a tamper-resistant QR visitor pass, makes it downloadable for the visitor, and keeps all policy variables ready for final mentor sign-off.

- **Unclear / Pending Items (Mentor Decisions):** `PM-001` (Final auto vs. manual pass issuance rules per category/purpose), `PM-002` (Pass validity window & grace period), `PM-003` (Single IN+OUT vs. multiple same-day re-entries on one pass), `PM-004` (Daily visitor caps / cooldown), `PM-005` (Pass download format — PDF vs. PNG vs. Print view), `PM-006` (Pass re-generation / lost pass policy), `PM-007` (Visitor photograph requirement on pass), `PM-008` (Whether Companion gets own QR pass or shares Witness pass).

---

## M-7: Application Tracking

### 1. Module Objective
Allow applicants whose submissions require an Admin request/approval process (e.g., Court Proceedings Observers and any approval-escalated flows) to check real-time application status using their Reference Number and download the generated pass upon approval.

### 2. Module Users
- Court Proceedings Observers (`M-4`)
- Any other applicants routed into Admin verification/approval (e.g., manual case fallback escalations if configured in `M-22`).
*(Note: Standard applications that do NOT require Admin approval are NOT forced through `M-7`.)*

### 3. Access Permissions
- Public tracking portal gated by Reference Number + secondary verification factor (e.g., registered Mobile Number / OTP — see `Q-022`) to protect visitor PII.

### 4. Complete Functionality
- Lookup form accepting Reference Number + verification factor.
- Display clear progress timeline across the **five required lifecycle statuses**:
  1. `Submitted`
  2. `Under Verification`
  3. `Approved`
  4. `Rejected` *(with non-sensitive rejection reason provided by Admin)*
  5. `Pass Generated`
- When status is `Pass Generated`, provide direct button to view and download the visitor pass via `M-6`.
- Display submitted non-sensitive summary (Application Category, Requested Visit Date, Submission Timestamp, Last Updated Timestamp).

### 5. Input Fields
- `reference_number` (Required, exact format e.g. `CVMS-APP-XXXXXXXX`)
- `verification_credential` (Required secondary check: registered `mobile_number` or OTP — pending `Q-022`)

### 6. Output Information
- Current Application Status (`Submitted`, `Under Verification`, `Approved`, `Rejected`, `Pass Generated`).
- Status timeline with timestamps of state transitions.
- Admin remarks / Rejection reason (if `Rejected`).
- Direct Pass View/Download trigger (if `Pass Generated`).

### 7. Validation Rules
- `reference_number` must match syntax and exist as an approval-tracked application.
- Secondary verification factor (`mobile_number` / OTP) must match the application's applicant/visitor contact record.
- Rate-limiting enforced per IP and per Reference Number (`M-23`/`M-28`) to prevent brute-force enumeration.

### 8. Business Logic
1. Query `visitor_applications` strictly for applications marked `is_approval_required = true` (or present appropriate status message if someone enters a non-approval pass reference).
2. Enforce exact status mapping:
   - `SUBMITTED` -> "Submitted"
   - `UNDER_VERIFICATION` -> "Under Verification"
   - `APPROVED` -> "Approved" *(transient or prior to pass generation)*
   - `REJECTED` -> "Rejected"
   - `PASS_GENERATED` -> "Pass Generated"
3. If `PASS_GENERATED`, issue short-lived signed session token authorizing download from `M-6`.
4. Do NOT expose raw uploaded supporting documents or internal Admin investigator notes on public tracking (`M-17` restriction).

### 9. Database Requirements
- **Read:** `visitor_applications` (reference_no, workflow_status, submitted_at, reviewed_at, rejection_reason_public), `applicants`/`visitor_profiles` (masked verification check), `visitor_passes` (pass_id, pass_status), `application_status_history` (timeline timestamps).
- **Write:** `tracking_access_logs` / rate-limit counters (`M-28`).

### 10. Backend Requirements
- Tracking controller (`POST /api/applications/track`) performing rate-limited lookup, secondary credential verification, and CSRF validation (`M-23`).
- Explicit separation between `rejection_reason_public` (shown on `M-7`) and internal Admin notes (`M-14`).

### 11. Frontend Requirements
- Clean lookup form with explicit guidance: "Application tracking applies to applications requiring Administrative Verification (e.g., Court Proceedings Observers)."
- Visual 5-state step indicator showing current stage clearly.
- Conditional "View & Download Visitor Pass" CTA when status reaches `Pass Generated`.

### 12. Dependencies
- Upstream: `M-1`, `M-3`/`M-4` (creates tracked applications), `M-14` (updates statuses), `M-6` (generates pass).
- Core Services: `M-23` (rate limit / OTP if chosen), `M-28` (DB & security).

### 13. Error Scenarios
- Reference Number not found or mismatched verification mobile -> return generic non-enumerating error ("No matching application found for the provided details").
- Brute-force repeated lookups -> temporary IP/reference cooldown (`429 Too Many Requests`).
- Pass generated then later cancelled by Admin (`M-14`) -> display updated status notice indicating pass cancellation rather than allowing active QR download.

### 14. Security Requirements
- Reference Numbers MUST be non-sequential / cryptographically random (`M-28`) so sequential guessing (`APP-001`, `APP-002`) fails.
- Require secondary factor (`Q-022`) before displaying any PII or pass download link.
- Never display uploaded ID card images on `M-7`.

### 15. Expected Behaviour
An applicant who submitted an approval-gated application enters their Reference Number and verification detail, sees whether the application is `Submitted`, `Under Verification`, `Approved`, `Rejected`, or `Pass Generated`, and immediately downloads their QR pass once generated.

- **Unclear / Pending Items:** `Q-022` (Secondary verification method on `M-7` — Mobile Number match vs. SMS/Email OTP), `Q-023` (Should `M-7` also show cancelled/revoked pass status after `Pass Generated`, and can rejected applicants re-apply immediately?).
