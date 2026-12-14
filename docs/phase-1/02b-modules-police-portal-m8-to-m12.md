# Deliverable 2B: Police Portal Modules (`M-8` through `M-12`)

---

## M-8: Police Login and Account Management

### 1. Module Objective
Manage Police officer self-registration requests (which remain inactive until manually verified and approved by an Admin in `M-19`), secure Police authentication, shift/checkpoint selection, and personal account/password management.

### 2. Module Users
- Prospective Police Officers (submitting registration requests)
- Active Gate Police Officers (logging in, selecting assigned gate, updating profile/password)

### 3. Access Permissions
- Registration & Login endpoints: Public access restricted to Police Portal authentication gateway (protected by CSRF and rate limiting).
- Dashboard / Profile / Password Change: Authenticated `POLICE` role with account status strictly `ACTIVE`.
- `PENDING_VERIFICATION`, `REJECTED`, `SUSPENDED`, or `DEACTIVATED` accounts: Denied portal login; displayed non-privileged status message.

### 4. Complete Functionality
- **Police Registration Request:** Submit officer details (Full Name, Service/Badge Number, Rank, Police Station/Court Security Unit, Official Email, Mobile Number, Password, optional Authorization/Service ID document upload — confirm `Q-024`). Account created in `PENDING_VERIFICATION` state.
- **Admin Activation Gate:** Officer cannot log in until Admin verifies and sets status to `ACTIVE` via `M-19`.
- **Police Login:** Authenticate using Service ID / Email + Password via `M-23`; enforce account status (`ACTIVE` only) and brute-force lockout.
- **Active Checkpoint/Gate Context:** Allow officer upon login (or shift change) to select/confirm the active campus gate/checkpoint (`Q-025`) so every scan in `M-9`/`M-10`/`M-11` captures accurate gate metadata.
- **Profile & Password Management:** View own officer profile, update allowed contact fields, change password (requiring current password), and logout cleanly.
- **Password Recovery:** Initiate password reset via Admin reset or verified channel (`Q-026`).

### 5. Input Fields
- **Registration Form:** `full_name`, `service_badge_number` (Unique), `rank`, `station_or_unit`, `official_email` (Unique), `mobile_number`, `password`, `confirm_password`, `service_id_document` *(optional/conditional per `Q-024`)*
- **Login Form:** `login_identifier` (Service Badge Number or Email), `password`, `active_gate_id` *(at login or post-login gate selector — `Q-025`)*
- **Change Password Form:** `current_password`, `new_password`, `confirm_new_password`

### 6. Output Information
- Registration confirmation Reference ID and explicit notice: "Registration submitted. Your account requires Administrator verification before you can log in."
- Account status feedback on login attempt if unapproved (`Pending Verification`), `Rejected`, or `Suspended`.
- Authenticated Police Dashboard summary (Officer Name, Badge ID, Active Gate, Quick Actions to `M-9` QR Scanner and `M-12` Scan History).

### 7. Validation Rules
- Unique `service_badge_number` and `official_email` across Police accounts.
- Password complexity rules from `M-22`/`M-23` (minimum length, uppercase/lowercase/number/symbol).
- Login must reject any account where `account_status != 'ACTIVE'`.
- Selected `active_gate_id` must exist in configured active gates (`M-22`).

### 8. Business Logic
1. Registration always sets initial `account_status = PENDING_VERIFICATION` and `role = POLICE` server-side; client cannot specify status or elevate role.
2. On successful registration, notify Admins (`M-19`/`M-27`) and log event in `M-21`.
3. On login via `M-23`:
   - Verify password hash (`password_verify`).
   - Check `account_status == ACTIVE`.
   - Record login success/failure in `M-21` (Audit Logs).
   - Regenerate PHP session ID to prevent session fixation.
4. On every Police Portal request, middleware checks live DB `account_status` so mid-shift suspension by Admin (`M-19`) terminates access immediately.

### 9. Database Requirements
- **Logical Entities:**
  - `users` (user_id, role=`POLICE`, email [UNIQUE], password_hash, account_status [`PENDING_VERIFICATION` | `ACTIVE` | `REJECTED` | `SUSPENDED` | `DEACTIVATED`], failed_login_attempts, locked_until, last_login_at, created_at)
  - `police_profiles` (police_id, user_id [FK UNIQUE], full_name, service_badge_number [UNIQUE], rank, station_or_unit, mobile_number, verification_doc_id [FK nullable], verified_by_admin_id, verified_at, rejection_reason)
  - `police_shift_sessions` / `session_metadata` (session_id, police_id, active_gate_id, started_at)

### 10. Backend Requirements
- Controllers for registration (`POST /police/register`), authentication (`POST /police/login`), logout (`POST /police/logout`), gate selection (`POST /police/gate`), and profile/password change (`M-23`).
- Strict password hashing (`PASSWORD_ARGON2ID` / `PASSWORD_DEFAULT`) and timing-safe checks (`M-23`/`M-28`).

### 11. Frontend Requirements
- Separate clean forms for **Police Login** and **Police Officer Registration** (with clear Admin-approval warning banner).
- Post-login Police Dashboard showing current officer badge/gate and immediate launch buttons for **Scan QR (`M-9`)** and **My Scan History (`M-12`)**.

### 12. Dependencies
- Upstream: `M-1`, `M-19` (Admin approval activates accounts), `M-22` (gate list & password rules).
- Core Services: `M-23` (Auth & RBAC), `M-27` (Notifications), `M-28` (DB, Audit & Security).
- Downstream: `M-9`, `M-10`, `M-11`, `M-12`.

### 13. Error Scenarios
- Duplicate Service Badge Number or Email during registration -> HTTP `409`/validation error without leaking unnecessary sensitive details.
- Login attempt while `PENDING_VERIFICATION` -> clear message: "Your account is awaiting Administrator verification."
- Repeated invalid passwords -> account temporarily locked per `M-22` threshold and logged in `M-21`.
- Officer suspended while logged in -> next action/poll returns HTTP `401`/`403`, destroys session, redirects to login with suspension notice.

### 14. Security Requirements
- Generic credential failure message ("Invalid credentials") for wrong password/unknown username while safely showing account approval state only after valid credential match (or generic lock messaging — configure cleanly per `M-23` security policy).
- HttpOnly, Secure, SameSite session cookies; CSRF protection on all POST actions.
- Full audit logging of registrations, logins, failed logins, lockouts, and password changes (`M-21`).

### 15. Expected Behaviour
A new police officer registers and awaits Admin verification (`M-19`). Once activated, the officer logs in securely, selects their assigned campus gate, accesses the QR Scanner (`M-9`) and their own Scan History (`M-12`), and has their session terminated immediately if deactivated by Admin.

- **Unclear / Pending Items:** `Q-024` (Is a supporting ID/authorization document mandatory for Police registration like Employees, or badge/unit metadata only?), `Q-025` (Do Police choose their Gate at login/shift start or are they pre-assigned fixed gates by Admin?), `Q-026` (Self-service OTP password reset vs. Admin-only password reset for Police).

---

## M-9: QR Scanner

### 1. Module Objective
Enable authenticated Police officers at campus entry/exit gates to scan visitor QR passes (via camera or hardware scanner), validate pass authenticity through `M-26`, retrieve visitor and identity verification details, and route the officer directly to Entry (`M-10`) or Exit (`M-11`) verification while logging both valid and failed scan attempts.

### 2. Module Users
- Authenticated Active Gate Police Officers (`POLICE` role, `ACTIVE` status).

### 3. Access Permissions
- Strictly restricted to logged-in `POLICE` users with `ACTIVE` status (`M-23`).
- Unauthenticated or non-active users are blocked (HTTP `401`/`403`).

### 4. Complete Functionality
- Provide live camera-based QR scanning (via browser MediaDevices/WebRTC API in JavaScript) AND accept input from USB handheld 2D QR scanners (keyboard-wedge auto-submit) AND optional manual Pass Number lookup fallback (`Q-027`).
- Transmit scanned raw QR token payload to `M-26` (QR Generation and Validation Engine) for authoritative server-side verification.
- Receive and display scan evaluation result:
  - **Valid & Eligible for `IN`:** Visitor has no active unclosed `IN` record; display full verification profile and enable `M-10` (Entry Verification).
  - **Valid & Eligible for `OUT`:** Visitor already has an open `IN` record (inside campus); display full verification profile + original entry time/gate and enable `M-11` (Exit Verification).
  - **Invalid / Rejected Scan:** Pass is expired, cancelled, forged/invalid signature, wrong visit date, already exited (if single-use policy `PM-003`), or blocked — display prominent visual rejection alert with exact failure code/reason and block movement confirmation.
- **Mandatory Scan Recording:** Every scan evaluation (both eligible/successful lookups and rejected/failed QR scans) MUST be persisted immediately in the scan log (`M-12`, `M-16`, `M-26`).

### 5. Input Fields
- `qr_payload` (Scanned string token from camera/USB scanner)
- `manual_pass_number` *(Optional fallback input if permitted per `Q-027`)*
- `scan_input_mode` (`CAMERA` | `HARDWARE_SCANNER` | `MANUAL_CODE`)
- `gate_id` (From active Police session `M-8`)

### 6. Output Information
- **Validation Status Banner:** `ELIGIBLE FOR ENTRY (IN)`, `ELIGIBLE FOR EXIT (OUT)`, or `REJECTED` (with specific reason: `EXPIRED`, `CANCELLED`, `INVALID_QR`, `DATE_MISMATCH`, `ALREADY_EXITED`, `DUPLICATE_SCAN`).
- **Visitor Identity Dossier (for valid scans):**
  - Pass Number & Pass Status
  - Pass Holder Full Name, Gender, Age/DOB
  - Visitor Category & Subcategory (`Litigant` [Self/On-Behalf + Purpose + CNR/Case Info + Verified vs. Manual Badge] OR `Others` [Subcategory + Purpose/Case Info if Observer])
  - Masked Government ID Type & Masked Number (`XXXX-XXXX-1234`)
  - Supporting Document thumbnail/preview for physical comparison (`Q-028` confirms if Police view uploaded doc image at gate)
  - Valid Visit Date & Time Window
  - Current Campus State (`Outside` vs. `Inside since <timestamp> at <gate>`)
- **Action Routing:** Embedded/transition action panel for `M-10` (Confirm Entry) or `M-11` (Confirm Exit).

### 7. Validation Rules
- QR payload must be non-empty and match expected signed token structure (`M-26`).
- Officer session and `ACTIVE` status must be verified on every scan API call.
- Cannot display or proceed to `M-10` / `M-11` unless `M-26` confirms pass cryptographic integrity, non-cancellation, and date/window validity.
- Throttle rapid identical repeated scans from the same camera frame (client-side debounce e.g. 2–3 seconds + server-side duplicate protection `M-26`).

### 8. Business Logic
1. Capture QR token via JS scanner and `POST` to backend scan-inspect endpoint (`/api/police/scan/inspect`).
2. `M-26` validates signature, pass existence, cancellation status, visit date, validity window, and current movement state (`IN` vs `OUT` vs completed).
3. Record initial scan audit/log entry (for failed validations immediately write `SCAN_FAILED` event; for valid inspections return inspection token + current state ready for `M-10` or `M-11` confirmation).
4. Determine automatic direction strictly by server state:
   - No open `IN` record -> Route to `M-10` (Entry Verification).
   - Open `IN` record exists -> Route to `M-11` (Exit Verification).
   - Note: Officer NEVER manually picks `IN` vs `OUT` arbitrarily; the server derives movement direction from current campus occupancy state!

### 9. Database Requirements
- **Read:** `visitor_passes`, `visitor_applications`, `applicants`, `actual_litigants`, `visitor_profiles`, `case_records`, `supporting_documents`, `campus_movements` (check open `IN`).
- **Write:** `scan_logs` (scan_id, pass_id [nullable if invalid QR], scanned_token_prefix, officer_user_id, gate_id, detected_direction, scan_result [`VALID_FOR_IN` | `VALID_FOR_OUT` | `REJECTED`], failure_reason_code, scan_input_mode, scanned_at).

### 10. Backend Requirements
- Endpoint `POST /api/police/scan/inspect` enforcing `M-23` RBAC (`POLICE` + `ACTIVE`), CSRF check, invoking `M-26`, and returning structured JSON verification payload.
- Controlled proxy endpoint if `M-28`/`M-17` permits displaying visitor document preview image during active scan session (`Q-028`).

### 11. Frontend Requirements
- Dual scanner interface: Live camera viewfinder (HTTPS/localhost WebRTC) with camera switch option + auto-focused input box for USB hardware QR scanners + optional manual Pass ID entry (`Q-027`).
- Immediate audio/visual feedback (clear distinct success/entry vs. exit vs. red rejection cues) without leaking sensitive data if left idle.
- Clear "Reset / Scan Next Visitor" action.

### 12. Dependencies
- Upstream: `M-8`, `M-6` (issued QR passes).
- Core Services: `M-23` (Auth/RBAC), `M-26` (QR Validation & State Check), `M-17`/`M-28` (Document preview access if allowed).
- Downstream: `M-10` (Entry Verification), `M-11` (Exit Verification), `M-12` (Police Scan History), `M-16` (Admin Entry/Exit Records).

### 13. Error Scenarios
- **Camera Permission Denied / No Camera Hardware:** Gracefully notify officer and allow hardware USB scanner input or manual Pass ID fallback (`Q-027`).
- **Tampered / Unrecognized QR (e.g., third-party QR):** `M-26` fails signature check -> log `FAILED` scan (`INVALID_SIGNATURE`) and display red `INVALID PASS` rejection.
- **Expired or Cancelled Pass:** Log `FAILED` scan (`EXPIRED` / `CANCELLED`) and block entry/exit.
- **Network Drop at Gate:** Clearly inform officer verification failed due to server unreachability; do NOT allow offline unverified approval (`Q-029` asks about gate outage SOP).

### 14. Security Requirements
- Never trust client-decoded QR claims without server cryptographic verification (`M-26`).
- Do not cache visitor PII or ID document images in browser `localStorage` / `sessionStorage` after scan completion.
- Log malformed/tampered QR scans with raw token hash/prefix (never executing raw payload strings as code/SQL).

### 15. Expected Behaviour
A logged-in Police officer scans a visitor's QR pass; within sub-second latency, the system validates the pass, records the scan event, clearly shows whether the visitor is entering (`M-10`) or exiting (`M-11`) with full identity details for physical inspection, or blocks invalid/expired/cancelled passes with an immediate recorded failure reason.

- **Unclear / Pending Items:** `Q-027` (Is manual Pass Number entry allowed in `M-9` if QR print is smudged/damaged?), `Q-028` (Should Police see the uploaded ID document image during `M-9`/`M-10` verification or only text + masked ID number?), `Q-029` (Manual/contingency protocol if gate network/XAMPP server temporarily goes offline).

---

## M-10: Entry Verification

### 1. Module Objective
Allow the gate Police officer to physically verify the visitor's identity against the retrieved pass profile and atomically confirm campus Entry (`IN`), while preventing duplicate `IN` records and logging both confirmed and identity-rejected entry attempts.

### 2. Module Users
- Authenticated Active Gate Police Officers (`POLICE` role, `ACTIVE` status).

### 3. Access Permissions
- `POLICE` role with `ACTIVE` status only (`M-23`).
- Can confirm entry ONLY for a pass verified as eligible for `IN` by `M-9` / `M-26`.

### 4. Complete Functionality
- Display entry verification summary retrieved from `M-9` (Visitor/Pass-Holder Name, Category, Purpose, Case/CNR status if applicable, Masked Gov ID details, Valid Date/Window).
- Present mandatory physical identity verification confirmation step (officer checks visitor's original government ID matches pass holder).
- **Confirm Entry (`IN`):** Atomically records a valid `IN` movement in `campus_movements`, marks visitor as `INSIDE CAMPUS`, records timestamp, officer ID, and gate ID.
- **Reject Entry (Identity Mismatch / Officer Denial):** If physical ID does not match pass details or visitor is denied entry for security reasons, officer records `REJECT ENTRY` with mandatory reason -> movement is NOT marked `IN`, failed attempt is recorded in `scan_logs` / `M-12` / `M-16`, and Admin alert optionally triggered.
- **Duplicate `IN` Prevention:** If another gate officer scanned the same pass milliseconds earlier or double-submit occurs, PostgreSQL transaction lock rejects the duplicate `IN` and logs `DUPLICATE_IN_PREVENTED`.

### 5. Input Fields
- `pass_id` / `scan_session_token` (From `M-9` verified inspection)
- `identity_verified` (Required boolean/checkbox for `Confirm Entry`)
- `verification_decision` (`CONFIRM_IN` | `REJECT_IDENTITY_MISMATCH`)
- `rejection_reason` (Required if `verification_decision == REJECT_IDENTITY_MISMATCH`)
- `officer_remarks` (Optional brief gate note)

### 6. Output Information
- Entry Confirmed banner with Pass Number, Visitor Name, Entry Timestamp, Gate ID, and Confirming Officer Badge ID.
- OR Entry Rejected confirmation showing recorded denial reason.
- OR Duplicate/Invalid state alert if pass state changed between inspection and confirmation.
- Immediate return-to-scanner CTA (`M-9`).

### 7. Validation Rules
- `identity_verified` MUST be explicitly checked/confirmed by the officer before `CONFIRM_IN` succeeds.
- Server-side re-validation via `M-26` inside a PostgreSQL transaction (`SELECT ... FOR UPDATE`):
  - Pass status must still be `ACTIVE` (not cancelled by Admin mid-scan).
  - Current date/time must still fall within valid window.
  - Zero open unclosed `IN` records may exist for this pass (and if single-use policy `PM-003` applies, zero prior completed visits).
- If `REJECT_IDENTITY_MISMATCH`, `rejection_reason` must be non-empty.

### 8. Business Logic
1. Receive `POST /api/police/entry/confirm` from `M-9`/`M-10`.
2. Open PostgreSQL transaction (`M-28`), acquire row-level lock on `visitor_passes` row (`FOR UPDATE`).
3. Re-check pass validity and verify no open `IN` exists in `campus_movements`.
4. If valid & `CONFIRM_IN`:
   - Insert `campus_movements` record (`movement_type = 'IN'`, `status = 'CONFIRMED'`, `entry_time = NOW()`, `entry_officer_id`, `entry_gate_id`, `identity_verified = true`).
   - Update `scan_logs` outcome to `ENTRY_CONFIRMED`.
   - Commit transaction -> Live Campus Occupancy (`M-13`, `M-15`) increments automatically because an open `IN` without `OUT` now exists!
5. If `REJECT_IDENTITY_MISMATCH`:
   - Do NOT insert open `IN` movement.
   - Record `ENTRY_REJECTED_IDENTITY` in `scan_logs` (with reason) and `audit_logs` (`M-21`).

### 9. Database Requirements
- **Logical Entities:**
  - `campus_movements` (movement_id, pass_id [FK], application_id [FK], movement_status [`INSIDE` | `EXITED` | `MANUALLY_CLOSED`], entry_at, entry_officer_id [FK], entry_gate_id, entry_identity_verified, entry_remarks, exit_at [NULL], exit_officer_id [NULL], ...)
  - `scan_logs` (linked scan result record)
  - `audit_logs` (security denial events)
- **Database Constraint:** Unique partial index (e.g., only ONE row with `exit_at IS NULL` per `pass_id` / active visit) enforcing zero duplicate open `IN` entries at the PostgreSQL layer!

### 10. Backend Requirements
- Transactional endpoint `POST /api/police/entry/confirm` using PostgreSQL row locking (`FOR UPDATE`) and `M-26` validation rules.
- Idempotency key / token check to ignore accidental browser double-clicks cleanly while logging actual concurrent duplicate gate attempts.

### 11. Frontend Requirements
- Prominent "Verify Physical ID Matches Pass Details" confirmation control before enabling the `Confirm Entry (IN)` submit button.
- Distinct secondary `Reject Entry (ID Mismatch / Security)` option opening a required reason selector/text input.
- Disable submit button during flight to prevent accidental double-submission.

### 12. Dependencies
- Upstream: `M-8`, `M-9`.
- Core Services: `M-23` (Auth), `M-26` (State & Duplicate Lock), `M-28` (PostgreSQL Transaction).
- Downstream: `M-11` (future exit uses this `IN`), `M-12`, `M-13`, `M-15` (Live Occupancy derives from open `IN`), `M-16`.

### 13. Error Scenarios
- **Concurrent Double Scan at Two Gates / Double-Submit:** Second request hits row lock, finds open `IN` already committed, rolls back movement insert, logs `DUPLICATE_IN_REJECTED` scan event, and warns officer "Visitor already recorded INSIDE campus at `<time>`."
- **Admin Cancels Pass While Officer Reviewing:** Re-check inside lock catches `pass_status == CANCELLED`, refuses `IN`, logs failure, and alerts officer immediately.
- **Unchecked Identity Verification:** Server rejects request with HTTP `400` ("Officer identity confirmation is required").

### 14. Security Requirements
- Officer cannot forge or backdate `entry_at` timestamp; server `NOW()` in PostgreSQL is authoritative.
- Server-derived `entry_officer_id` from authenticated session (`M-23`), never from hidden form fields.
- Mandatory logging of identity mismatch denials.

### 15. Expected Behaviour
After scanning a valid pass in `M-9`, the Police officer physically checks the visitor's ID, confirms identity, clicks `Confirm Entry`, and the system atomically records a single `IN` event—immediately showing the visitor as `INSIDE` campus on the Admin dashboard (`M-13`/`M-15`) and blocking any duplicate `IN` scans.

- **Unclear / Pending Items:** `Q-030` (If a visitor brings an undeclared item or discrepancy, should Police have an option to temporarily flag/alert Admin while allowing or denying entry?), `PM-008` (Companion entry workflow if Witness Companion shares a pass vs. individual pass).

---

## M-11: Exit Verification

### 1. Module Objective
Verify visitor identity at campus exit when the same QR pass is scanned while the visitor is inside the campus, atomically record the matching `OUT` movement, close campus occupancy, and block duplicate or invalid exit scans.

### 2. Module Users
- Authenticated Active Gate Police Officers (`POLICE` role, `ACTIVE` status).

### 3. Access Permissions
- `POLICE` role with `ACTIVE` status only (`M-23`).
- Can confirm exit ONLY when `M-9` / `M-26` detects an open `IN` record (no matching `OUT`) for that pass.

### 4. Complete Functionality
- Automatically triggered via `M-9` when scanned QR corresponds to a visitor currently `INSIDE` campus (`IN` exists without matching `OUT`).
- Display Exit Verification dossier: Visitor Name, Pass Number, Entry Timestamp, Entry Gate, Entry Officer, Duration Inside Campus, and Identity Verification Summary.
- Require Police officer physical verification that the departing individual matches the pass identity.
- **Confirm Exit (`OUT`):** Atomically updates the matching `campus_movements` record with `OUT` timestamp, exit officer ID, exit gate ID, and `movement_status = 'EXITED'`.
- **Prevent Duplicate Exit:** Reject repeated `OUT` scan attempts when no open `IN` remains; record failed scan attempt in `scan_logs`.
- **Optional Reject / Escalation (`Q-031`):** Handle discrepancy if wrong person tries to exit using someone else's pass (do not mark `OUT`; log security incident!).

### 5. Input Fields
- `pass_id` / `scan_session_token` (From `M-9`)
- `identity_verified` (Required confirmation checkbox)
- `verification_decision` (`CONFIRM_OUT` | `FLAG_DISCREPANCY`)
- `officer_remarks` (Optional notes / mandatory if discrepancy flagged)

### 6. Output Information
- Exit Confirmed banner showing Visitor Name, Pass Number, Entry Time, Exit Time, Total Campus Duration, Exit Gate, and Confirming Officer.
- Updated pass state (`COMPLETED` / `EXITED` or `READY_FOR_REENTRY` strictly per configurable `PM-003` rule!).
- Red rejection alert if visitor already exited or pass was corrected/closed earlier.

### 7. Validation Rules
- Open unclosed `IN` record (`exit_at IS NULL`) MUST exist for the scanned pass inside the locked PostgreSQL transaction.
- `identity_verified` MUST be true to confirm `OUT`.
- `exit_at` (server `NOW()`) must logically satisfy `exit_at >= entry_at`.
- If Admin already performed a manual occupancy correction (`MANUALLY_CLOSED` in `M-15`), pass cannot be `OUT`-scanned again without logging conflict (`EXITED` / `ALREADY_CLOSED`).

### 8. Business Logic
1. Receive `POST /api/police/exit/confirm`.
2. Open PostgreSQL transaction (`M-28`), lock active `campus_movements` row (`WHERE pass_id = ? AND exit_at IS NULL FOR UPDATE`).
3. If no open row exists (e.g., duplicate scan or already closed):
   - Log `DUPLICATE_OUT_REJECTED` or `NO_OPEN_IN_FOUND` in `scan_logs`.
   - Return error detailing prior exit timestamp/gate.
4. If open `IN` row exists and `CONFIRM_OUT`:
   - Set `exit_at = NOW()`, `exit_officer_id = current_officer`, `exit_gate_id = current_gate`, `exit_identity_verified = true`, `movement_status = 'EXITED'`.
   - Apply `PM-003` configurable pass transition:
     - *If Single-Visit Mode (Provisional Default):* Set `visitor_passes.pass_status = 'USED'` / `'COMPLETED'` so subsequent scans are rejected (`ALREADY_EXITED`).
     - *If Same-Day Re-entry Mode (`PM-003` option):* Leave `pass_status = 'ACTIVE'` within valid window while current movement row is closed.
   - Insert `EXIT_CONFIRMED` in `scan_logs` and commit.
5. Live Campus Occupancy (`M-13`/`M-15`) immediately decrements because the open `IN` now has a matching `OUT`.

### 9. Database Requirements
- **Update:** `campus_movements` (setting `exit_at`, `exit_officer_id`, `exit_gate_id`, `exit_identity_verified`, `exit_remarks`, `movement_status = 'EXITED'`), `visitor_passes` (`pass_status` per `PM-003`).
- **Write:** `scan_logs` (`EXIT_CONFIRMED` or failure reason), `audit_logs` (if security discrepancy flagged).
- **Constraint:** Check constraint `exit_at IS NULL OR exit_at >= entry_at`.

### 10. Backend Requirements
- Transactional endpoint `POST /api/police/exit/confirm` with PostgreSQL `FOR UPDATE` locking (`M-26`/`M-28`).
- Automatic stay duration computation (`exit_at - entry_at`) for display and reporting (`M-16`/`M-20`).

### 11. Frontend Requirements
- Clearly distinct **EXIT VERIFICATION (OUT)** visual mode (differentiating from `M-10` Entry mode so officers never confuse entry vs. exit).
- Show original Entry Time and Duration Inside Campus prominently.
- Require ID confirmation checkbox before `Confirm Exit (OUT)` button submits.

### 12. Dependencies
- Upstream: `M-8`, `M-9`, `M-10` (created the open `IN` record).
- Core Services: `M-23` (Auth), `M-26` (State & Concurrency Engine), `M-28` (DB Transaction).
- Downstream: `M-12` (Police Scan History), `M-13`/`M-15` (Live Occupancy updated), `M-16` (Entry/Exit ledger), `M-20` (Duration analytics).

### 13. Error Scenarios
- **Duplicate Exit Scan (Double-Scan at Gate):** Second scan hits closed row -> blocked with "Exit already recorded at `<timestamp>`", logged as failed duplicate scan.
- **Pass Expired While Visitor Inside Campus:** Crucial edge case! If a visitor entered validly during the day and exits *after* normal pass end-time/closing hour, should Police `M-11` still allow recording `OUT` (with an `OVERSTAY_EXIT` flag) rather than trapping the visitor inside? *Flagged as `Q-032`!*
- **Wrong Person Holding Pass at Exit:** Officer flags discrepancy -> logs security event in `M-21`, alerts Admin (`M-13`), does NOT silently mark clean exit.

### 14. Security Requirements
- Officer identity and gate sourced strictly from authenticated session (`M-23`).
- Authoritative server timestamps only.
- Prevent race conditions where two simultaneous exit scans update the same row or trigger incorrect state.

### 15. Expected Behaviour
When a visitor leaving the campus presents the same QR code used at entry, `M-9` detects an open `IN` record and opens `M-11`; the Police officer verifies identity and confirms `OUT`, closing the visit cleanly, updating Live Campus Occupancy immediately, and preventing any duplicate exit scans.

- **Unclear / Pending Items:** `PM-003` (Single IN+OUT per pass vs. same-day re-entry allowed?), `Q-031` (Discrepancy handling if wrong person attempts exit with valid pass), `Q-032` (Should `M-11` permit recording `OUT` when a visitor who validly entered earlier exits after pass expiry / campus closing time, flagged as late exit?).

---

## M-12: Police Scan History

### 1. Module Objective
Provide an auditable, searchable log of every QR scan attempt (both successful `IN`/`OUT` confirmations and failed/rejected scan attempts) strictly scoped to the logged-in Police officer in the Police Portal, while supporting full cross-officer visibility for Admins in the Admin Portal.

### 2. Module Users
- Authenticated Active Gate Police Officers (viewing **ONLY their own** scan history).
- Administrators (viewing **ALL officers'** scan histories via Admin Portal cross-view / `M-16`).

### 3. Access Permissions
- **Police (`POLICE`, `ACTIVE`):** Read-only (`GET`) strictly filtered server-side by `officer_user_id = current_authenticated_user_id`. No edit/delete capability; cannot supply another officer's ID in query parameters to inspect peer histories!
- **Admin (`ADMIN`):** Read-only access across all officers' scan histories (`M-16` / `M-19` / `M-20` integration).

### 4. Complete Functionality
- Display chronological paginated table of scan events performed by the current officer (newest first).
- Show both **successful** (`ENTRY_CONFIRMED`, `EXIT_CONFIRMED`) and **failed/rejected** (`EXPIRED`, `CANCELLED`, `INVALID_QR`, `DUPLICATE_SCAN`, `IDENTITY_MISMATCH`, `DATE_MISMATCH`) scan attempts.
- Provide filters: Date/Time range, Outcome (`ALL`, `SUCCESS`, `FAILED`), Movement Type (`IN`, `OUT`, `REJECTED_SCAN`), Gate (if officer worked multiple gates), Search by Pass Number or Visitor Name.
- Display personal summary counters for the officer's current shift/selected range (Total Scans, Entries Confirmed, Exits Confirmed, Rejected/Failed Scans).

### 5. Input Fields
- *(Filter Parameters — Read-Only Queries)*:
  - `date_from`, `date_to`
  - `outcome_filter` (`ALL` | `SUCCESS` | `FAILED`)
  - `movement_filter` (`ALL` | `IN` | `OUT` | `NONE`)
  - `search_query` (Pass Number / Visitor Name)
  - `page`, `page_size`

### 6. Output Information
- Paginated Scan History Records:
  - Scan Timestamp
  - Scan ID
  - Pass Number (or `N/A - Unrecognized QR` if invalid payload)
  - Visitor Name & Category (where pass resolved)
  - Action / Movement Direction (`IN`, `OUT`, `REJECTED`)
  - Outcome Status (`SUCCESS` vs. `FAILED`) + Detailed Reason Code
  - Gate / Checkpoint Name
- Summary totals for filtered view.

### 7. Validation Rules
- Validate date range (`date_from <= date_to`), bounded pagination size (e.g., max 100 rows/page), and sanitized search strings.
- **Authorization Rule (CRITICAL):** On any Police Portal request, backend MUST ignore or reject any `officer_id` filter parameter not equal to `$_SESSION['user_id']`.

### 8. Business Logic
1. Query `scan_logs` joined optionally to `visitor_passes` and `visitor_applications` (LEFT JOIN so failed scans of completely invalid/non-existent QR codes still appear!).
2. Enforce `WHERE scan_logs.officer_user_id = :authenticated_police_id` unconditionally when invoked from Police Portal.
3. For Admin views (referenced from `M-16`/`M-19`), allow filtering by `officer_user_id = ALL` or specific officer ID, gated strictly by `ADMIN` role (`M-23`).
4. Scan history rows are immutable append-only records; neither Police nor Admin can alter or delete scan history entries through the UI.

### 9. Database Requirements
- **Read:** `scan_logs` (LEFT JOIN `visitor_passes`, `visitor_applications`, `gates`, `police_profiles`).
- **Indexes:** Composite index on `(officer_user_id, scanned_at DESC)` and `(scanned_at DESC, scan_result)` for fast gate shift queries.

### 10. Backend Requirements
- Endpoint `GET /api/police/scans/history` strictly enforcing `M-23` RBAC (`POLICE` + `ACTIVE`) and forced owner scoping.
- Separate Admin endpoint (or Admin-scoped view in `M-16`) allowing cross-officer inspection (`M-23` `ADMIN` role).

### 11. Frontend Requirements
- Mobile/tablet/desktop-friendly table with distinct status badges (`IN`, `OUT`, `FAILED` with failure tag).
- Quick preset filter chips (`Today`, `My Current Shift`, `Failed Scans Only`).
- Notice indicating "Showing scans recorded by your account only."

### 12. Dependencies
- Upstream: `M-8`, `M-9`, `M-10`, `M-11`.
- Core Services: `M-23` (RBAC), `M-26` (writes `scan_logs`), `M-28` (PostgreSQL read).
- Cross-Portal Consumer: Admin Portal (`M-16`, `M-19`, `M-20`).

### 13. Error Scenarios
- Attempting IDOR tampering (`?officer_id=99` by a Police officer) -> server ignores/blocks with HTTP `403` and logs authorization anomaly in `M-21`!
- Invalid date format or `date_from > date_to` -> validation error HTTP `400`.
- Large date range query -> enforce pagination and max query span (`M-22`/`M-28`) to prevent DB slowdown.

### 14. Security Requirements
- Strict Horizontal Access Control (prevent IDOR across Police officers).
- Do NOT expose raw uploaded ID documents or full Aadhaar strings in scan history listings.
- Parameterized queries (`PDO` prepared statements) for all search/filter inputs.

### 15. Expected Behaviour
A Police officer opens Scan History and reviews a complete, accurate, immutable chronological record of every successful entry/exit and every rejected/failed QR scan they personally performed, while Administrators can inspect scan histories across all officers from the Admin Portal.

- **Unclear / Pending Items:** `Q-033` (Should Police officers be permitted to export/print their own shift scan summary, or is export Admin-only in `M-20`?).
