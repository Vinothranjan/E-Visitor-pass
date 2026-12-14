# Deliverable 2D: Backend & Core Services (`M-23` through `M-28`)

---

## M-23: Authentication and Role Management

### 1. Module Objective
Provide centralized authentication, credential verification, session lifecycle management, brute-force protection, CSRF protection, rate limiting, and server-side Role-Based Access Control (RBAC) across all portals and API endpoints.

### 2. Module Users
- All Portal Users (Admins, Gate Police Officers, Court Employees once activated, and Public Visitors/Tracking Clients via anonymous session/rate-limit/CSRF controls).
- Internal Backend Controllers (`M-1` through `M-22`).

### 3. Access Permissions
- Login/Logout/Session-Refresh Endpoints: Publicly reachable for designated login portals (`Admin Login`, `M-8 Police Login`, `Employee Login` per `Q-005`/`Q-006`).
- Role/Permission Enforcement Middleware: Executes globally before every protected PHP route handler.

### 4. Complete Functionality
- **Unified Staff Authentication Engine:**
  - Verify credentials for `ADMIN`, `POLICE`, and `EMPLOYEE` accounts.
  - Enforce `account_status == 'ACTIVE'` strictly before issuing an authenticated session (`PENDING_VERIFICATION`, `REJECTED`, `SUSPENDED`, `DEACTIVATED` blocked).
  - Admin Login endpoint (`POST /admin/login`), Police Login endpoint (`M-8`), and Employee Login endpoint (pending `Q-005`).
- **Password Security & Lifecycle:**
  - Password hashing using `PASSWORD_ARGON2ID` (or `PASSWORD_DEFAULT` bcrypt if Argon2id unavailable in Windows XAMPP PHP build — verify in Phase 2 env check) with `password_needs_rehash` upgrade checks.
  - Enforce complexity rules configured in `M-22`.
- **Brute-Force & Rate Limiting:**
  - Track failed logins per account and per source IP; trigger temporary lockout configured in `M-22` (e.g., 5 attempts -> 15 min lockout).
  - Rate-limit public endpoints (`M-3`/`M-4` submit, `M-5` upload, `M-7` tracking, `M-24` CNR lookup).
- **Session Hardening:**
  - Regenerate session ID (`session_regenerate_id(true)`) on login and privilege transitions.
  - Enforce idle timeout and absolute max session duration (`M-22`).
  - Re-verify live DB `account_status` and `session_version` on every request so suspending a Police/Employee account in `M-19`/`M-18` terminates their active session immediately!
- **CSRF Protection:** Generate per-session cryptographically random CSRF tokens (`random_bytes(32)`), validated via `hash_equals` on all state-changing requests.
- **RBAC Enforcement:** Map every route/controller to explicit allowed roles (`PUBLIC`, `VISITOR_TRACKING`, `POLICE`, `EMPLOYEE`, `ADMIN`) and enforce horizontal ownership checks (e.g., `M-12` self-only Police scan scoping).

### 5. Input Fields
- **Auth Request:** `portal_scope` (`ADMIN` | `POLICE` | `EMPLOYEE`), `identifier` (Email / Badge ID / Employee Code), `password`, `csrf_token`
- **Middleware Context:** Session cookie, HTTP Method, Request URI, Client IP, CSRF Header/Body token

### 6. Output Information
- Authenticated session initialization + sanitized user context (`user_id`, `role`, `display_name`, `assigned_gate`).
- Standardized auth errors (`401 Unauthorized`, `403 Forbidden`, `423 Locked`, `429 Too Many Requests`, `419/403 CSRF Invalid`).

### 7. Validation Rules
- Validate non-empty credentials, valid `csrf_token`, and portal-to-role match (e.g., a `POLICE` user CANNOT log in through the `ADMIN` login form even with valid password!).
- Reject disabled/unapproved accounts unconditionally.

### 8. Business Logic
1. Execute timing-safe login verification (`password_verify` even when username isn't found using a dummy hash to prevent user enumeration timing leaks).
2. On success: reset `failed_login_attempts`, update `last_login_at`, rotate session ID, store `session_version`, write `LOGIN_SUCCESS` to `M-21`.
3. On failure: increment `failed_login_attempts`, apply `locked_until` if threshold reached, write `LOGIN_FAILED` / `ACCOUNT_LOCKED` to `M-21`.
4. Middleware pipeline runs on every request:
   - Parse session -> check timeouts -> query user's live `account_status` & `session_version` -> verify RBAC route policy -> verify CSRF on `POST`/`PUT`/`PATCH`/`DELETE`.

### 9. Database Requirements
- **Logical Entities:**
  - `users` (user_id, role [`ADMIN` | `POLICE` | `EMPLOYEE`], email, username_or_code, password_hash, account_status, failed_login_attempts, locked_until, session_version, password_changed_at, last_login_at)
  - `user_sessions` (session_id_hash, user_id, role, ip_address, user_agent_hash, expires_at, last_activity_at, revoked_at)
  - `rate_limit_buckets` (bucket_key, attempt_count, window_expires_at)
- **Write:** `audit_logs` (`M-21`).

### 10. Backend Requirements
- Central PHP Auth & RBAC Middleware executed in front-controller bootstrap before dispatching any portal controller.
- Configurable security constants sourced from `M-22` (`M-28` env secrets for session signing if needed).

### 11. Frontend Requirements
- Clean portal-specific login screens (Admin login, Police login `M-8`) returning neutral error feedback, session-expired alerts, and automated CSRF hidden inputs/JS headers on all `fetch` calls.

### 12. Dependencies
- Upstream: `M-22` (Security & timeout config), `M-28` (DB & HTTPS/Cookie flags).
- Core Partners: `M-21` (Security audit logs), `M-27` (Account lock/reset notifications if enabled).
- Consumers: All portals (`M-1` through `M-22`).

### 13. Error Scenarios
- **Cross-Portal Login Attempt:** Police account tries Admin login URL -> fail authentication cleanly and log `PORTAL_ROLE_MISMATCH` in `M-21`.
- **Expired CSRF Token / Idle Session:** Return JSON `401`/`419` for AJAX or redirect to portal login with "Session expired; please sign in again."
- **Privilege Escalation / Direct API Access:** Police calls `/api/admin/...` -> immediately abort `403 Forbidden` and write `UNAUTHORIZED_ACCESS_ATTEMPT` to `M-21`.

### 14. Security Requirements
- Cookie attributes: `HttpOnly = true`, `SameSite = Lax` (or `Strict`), `Secure = true` (when HTTPS active — enforce HTTPS in production!).
- Never store plaintext passwords, raw session tokens in URLs, or role identifiers in client-editable cookies/localStorage.
- Constant-time string comparisons (`hash_equals`) for CSRF/tokens.

### 15. Expected Behaviour
Every authenticated portal request is strictly verified for active identity, valid session, fresh CSRF token, and authorized role scope, blocking unauthorized access or cross-role leakage while logging all security anomalies in `M-21`.

- **Unclear / Pending Items:** `Q-005` (Exact RBAC role capabilities of approved `EMPLOYEE` users), `Q-026` (Password reset flow for Police/Employee/Admin), `Q-034` (Single `ADMIN` role vs. tiered Admin roles), `Q-045` (How is the initial Super Admin / first Admin account provisioned securely — CLI seed script vs. setup wizard?).

---

## M-24: Case Information Integration

### 1. Module Objective
Query authorized official court case databases/APIs using a visitor-provided CNR number (`M-3`, and optionally `M-4` if confirmed), verify case validity and official scheduled hearing dates, provide resilient degradation with controlled manual-entry fallback when unavailable, and guarantee manually entered case data is never marked officially verified.

### 2. Module Users
- Backend Registration Services (`M-3` Litigant Registration, optionally `M-4` Court Observer)
- Admin Review Services (`M-14` inspecting verified snapshot vs. manual fallback)

### 3. Access Permissions
- Internal Backend Service invoked through rate-limited lookup endpoint (`POST /api/case/lookup`) during registration and re-validated at submission time.
- External integration credentials/API keys accessible strictly on backend (`M-22`/`M-28`), never exposed to client JS.

### 4. Complete Functionality
- Accept normalized CNR number and validate syntax (`M-3`).
- Query authorized court data source (e.g., authorized eCourts API / court case integration gateway / authorized local court sync endpoint — pending `Q-046`).
- Parse and return standardized official case summary:
  - `cnr_number`
  - `case_title`
  - `case_type`, `case_number`, `case_year`
  - `court_name` / `establishment`
  - `petitioner_names`, `respondent_names`
  - `case_status` (`PENDING`, `DISPOSED`, etc.)
  - `next_hearing_date` / `scheduled_hearing_dates`
- **Official Snapshot Caching:** Persist immutable snapshot + timestamp in session/DB when looked up so final `M-3` submission binds directly to the server-retrieved official response.
- **Hearing Date Verification Helper:** Expose `verifyHearingDate($cnr, $requestedDate)` enforcing that `Case hearing` visits are permitted **only** on the officially scheduled hearing date.
- **Controlled Manual-Fallback Signaling:**
  - Distinguish **Service Unavailable / Timeout / 5xx Network Error** (triggers `INTEGRATION_UNAVAILABLE` -> activates permitted manual-entry fallback in `M-3` with `is_officially_verified = false`) vs. **Service Online + CNR Not Found (`404`)** (returns `CASE_NOT_FOUND` — confirm `Q-013`).
- **Health Tracking:** Log integration latencies, error rates, and outages for Admin Dashboard (`M-13`) and Reports (`M-20`).

### 5. Input Fields
- `cnr_number` (16-char uppercase alphanumeric string — confirm `Q-010`)
- `requested_visit_date` (For hearing-date verification)

### 6. Output Information
- Standardized Result DTO:
  - `lookup_status`: `FOUND_VERIFIED` | `NOT_FOUND` | `SERVICE_UNAVAILABLE` | `INVALID_FORMAT`
  - `is_officially_verified`: `true` ONLY when `FOUND_VERIFIED`, otherwise strictly `false`
  - `official_case_payload`: Title, Court, Parties, Status, Official Scheduled Hearing Date, Source Timestamp
  - `lookup_signature_token`: Server-signed/cached reference binding lookup result to final submission

### 7. Validation Rules
- Strip whitespace, enforce uppercase, validate CNR pattern before making outbound network call (saves external quota).
- Enforce strict HTTP connection timeout (e.g., 5 seconds) and bounded retry (e.g., 1–2 retries) configured in `M-22` so visitor browsers don't hang.
- Verify response schema completeness before setting `is_officially_verified = true`.

### 8. Business Logic
1. Check `M-22` setting `cnr_integration_enabled` and `manual_fallback_allowed`.
2. Call external/authorized court data adapter via PHP `cURL` (HTTPS with TLS certificate verification enabled!).
3. If authorized data returns valid case record:
   - Cache official payload in short-lived server store/signed token (`TTL` e.g. 30 min) and flag `is_officially_verified = true`.
   - When `M-3` validates `visit_purpose == CASE_HEARING`, verify `requested_visit_date == official_hearing_date` AND `case_status != DISPOSED` (clarify if disposed cases allow advocate/other visits — `Q-047`).
4. If external service times out, refuses connection, or returns 5xx error:
   - Increment circuit-breaker / outage indicator (`M-13` alert if persistent).
   - Return `SERVICE_UNAVAILABLE` so `M-3` unlocks **Permitted Manual-Entry Fallback** with `is_officially_verified = false` permanently locked on the stored `case_records` row!

### 9. Database Requirements
- **Read/Write:**
  - `case_records` (stores `is_officially_verified`, `official_snapshot_json`, `manual_case_details_json`, `fetched_at`)
  - `integration_health_logs` (service_name=`CNR_API`, status, latency_ms, error_summary, checked_at)
  - Optional short-TTL `cnr_lookup_cache` (reduces duplicate outbound hits for same CNR within same day — clarify cache freshness `Q-046`).

### 10. Backend Requirements
- Adapter Pattern in PHP (`CaseIntegrationInterface` -> `AuthorizedCourtApiAdapter`) so mock/test adapters can be tested cleanly in Phase 2/3 without changing domain logic, and real authorized API credentials live safely outside webroot (`M-28`).
- Outbound HTTPS enforcement (`CURLOPT_SSL_VERIFYPEER = true`).

### 11. Frontend Requirements
- *(No direct UI of its own; powers `M-3` and `M-14` UI panels)* — provides unambiguous status indicators (`Officially Verified` vs. `Service Unavailable — Manual Fallback Active` vs. `CNR Not Found`).

### 12. Dependencies
- Upstream: `M-22` (Endpoint/timeout/fallback policy), `M-28` (Secrets & DB), `M-23` (Rate-limiting lookup endpoint).
- Consumers: `M-3` (Primary consumer), `M-4` (Optional for Court Observer per `Q-017`), `M-13` (Health indicator), `M-14` (Admin verification view), `M-20` (Analytics).

### 13. Error Scenarios
- **External API Timeout / DNS Failure / SSL Error:** Caught cleanly, logged in `integration_health_logs`, triggers `SERVICE_UNAVAILABLE` -> manual fallback (never uncaught PHP fatal error!).
- **Malformed JSON from Upstream API:** Treated as `SERVICE_UNAVAILABLE`, logged for Admin/tech inspection.
- **Disposed / Closed Case Entered for `Case hearing`:** No future scheduled hearing date exists -> `CASE_HEARING` rejected; advise visitor to select `Advocate visit` or `Other legitimate visit` if applicable (`Q-047`).

### 14. Security Requirements
- Never expose external Court API keys/tokens or raw endpoint URLs to client JS.
- Never allow client form submission to inject `is_officially_verified = true` or overwrite `official_snapshot_json`.
- Rate-limit CNR lookups per IP/session to prevent third parties using the Visitor Portal as an open CNR scraping proxy!

### 15. Expected Behaviour
When a visitor provides a CNR number, `M-24` securely retrieves and caches official court case data (including the authoritative hearing date), enforces hearing-date accuracy, or gracefully signals unavailability so `M-3` offers clearly tagged, unverified manual fallback without silently treating manual entries as official truth.

- **Unclear / Pending Items:** `Q-046` (**CRITICAL**: What is the exact authorized Court/CNR integration mechanism — live external eCourts API, local court server API, CSV/DB mirror, or sandbox mock adapter for academic/demo Phase 2?), `Q-047` (Should `DISPOSED` cases be allowed for `Advocate visit` / `Other legitimate visit`, and blocked only for `Case hearing`?), `Q-013` (Confirm behavior when `M-24` is down during a `Case hearing` request).

---

## M-25: OCR Processing Engine

### 1. Module Objective
Extract permitted text fields from uploaded government-issued document images (`M-5`, primarily Masked Aadhaar and permitted IDs), detect and prevent retention of unmasked Aadhaar numbers, calculate extraction confidence, and output structured convenience data strictly flagged as non-proof of document authenticity.

### 2. Module Users
- Backend Document Upload Pipeline (`M-5` -> `M-3` & `M-4`).
- Indirectly surfaced to Admins (`M-14`, `M-17`) and Analytics (`M-20`).

### 3. Access Permissions
- Internal Backend Service ONLY (never exposed directly without `M-5` upload/CSRF/rate-limit safeguards).

### 4. Complete Functionality
- Accept validated image/document path from `M-5` staging vault.
- Pre-process image for OCR accuracy (auto-orient via EXIF if safe, grayscale/contrast normalization, safe DPI scaling using PHP GD/Imagick without executing unsafe external commands on unsanitized strings).
- Execute OCR text extraction engine (pending technical approval `Q-048`: e.g., local Tesseract OCR CLI via strictly parameterized `proc_open` or approved OCR API).
- Parse extracted raw text with document-specific regex/heuristics:
  - **Masked Aadhaar:** Detect masked pattern (`XXXX XXXX 1234` / `**** **** 1234`), Name, DOB/Year of Birth, Gender, Address (if back side / present).
  - **Other Gov IDs / Bank Passbook (`Q-019`):** Extract Name and limited visible reference metadata where pattern-supported.
- **Unmasked Aadhaar Privacy Guard (`Q-018`):**
  - Scan OCR text for 12-digit unmasked Aadhaar patterns (e.g., `\b\d{4}\s?\d{4}\s?\d{4}\b` + optional Verhoeff validation).
  - Immediately mask/redact first 8 digits (`XXXX-XXXX-NNNN`) in all OCR outputs AND enforce configured policy (Reject upload requesting user mask it, OR auto-redact image region & text).
- Compute extraction confidence score and flag `ocr_is_authenticity_proof = false`.

### 5. Input Fields
- *(Internal Input DTO)*:
  - `staged_file_path` (Absolute safe UUID path inside non-webroot staging folder)
  - `doc_type` (`MASKED_AADHAAR`, `BANK_PASSBOOK`, etc.)
  - `mime_type`

### 6. Output Information
- Standardized OCR DTO:
  - `ocr_status`: `SUCCESS` | `PARTIAL` | `FAILED`
  - `confidence_score`: Numeric (`0.00` – `100.00`)
  - `unmasked_aadhaar_detected`: Boolean flag
  - `extracted_fields`: `{ full_name, masked_id_last4, dob_or_yob, gender, address }` (all sanitized and Aadhaar-masked)
  - `is_authenticity_proof`: Hardcoded `false`

### 7. Validation Rules
- Verify input file exists in staging directory and matches expected safe image MIME type before OCR invocation.
- Enforce strict per-job execution timeout (e.g., 10–15 seconds via `M-22`) to prevent worker exhaustion.
- Never allow raw unmasked 12-digit Aadhaar strings to exit `M-25` DTO into logs, HTTP JSON, or PostgreSQL!

### 8. Business Logic
1. Pre-check file format (if multi-page PDF is allowed per `Q-020`, clarify PDF rasterization vs. image-only uploads).
2. Invoke OCR adapter; extract text lines.
3. Run privacy filter **first**: scrub any detected 12-digit Aadhaar strings (`1234 5678 9012` -> `XXXX XXXX 9012`) before writing debug logs or structured JSON!
4. Run field parsers tailored to Aadhaar/Indian government ID layouts; populate `extracted_fields`.
5. If OCR yields empty/garbage text or times out -> return `ocr_status = FAILED` gracefully so `M-5` lets the user enter fields manually without blocking registration.
6. Persist `ocr_extractions` metadata linked to `supporting_documents`.

### 9. Database Requirements
- **Write:** `ocr_extractions` (`ocr_id`, `doc_id`, `engine_name`, `ocr_status`, `confidence_score`, `extracted_masked_data_json`, `unmasked_aadhaar_detected_flag`, `processing_duration_ms`, `processed_at`).
- **Constraint:** No raw unmasked Aadhaar text column; strict masked storage only.

### 10. Backend Requirements
- Clean `OcrEngineInterface` in PHP isolating OCR engine invocation (e.g., Tesseract Windows binary / API adapter) with strict command injection immunity (UUID filename only, no shell interpolation — `proc_open` array args or pure API HTTP call).
- Graceful timeout handling and temp artifact cleanup (any pre-processed scratch image deleted immediately after OCR completes).

### 11. Frontend Requirements
- *(No direct UI; surfaces through `M-5` review panel and `M-14`/`M-17` Admin inspection comparison)* — ensures users see clear non-blocking warning if OCR partially extracted fields.

### 12. Dependencies
- Upstream: `M-5` (Document Upload), `M-22` (OCR thresholds & Aadhaar masking policy), `M-28` (Secure temp storage).
- Consumers: `M-3`, `M-4`, `M-14`, `M-17`, `M-20`.

### 13. Error Scenarios
- **Blurry / Rotated / Dark Image:** Returns `PARTIAL` or `FAILED` with low confidence; user manually corrects/fills fields in `M-5`.
- **OCR Engine Binary Missing / Service Timeout:** Logs system error for Admin (`M-13`), degrades gracefully to manual entry in `M-5` (never blocks valid visitors from registering!).
- **Malicious Image Exploit / Oversized Dimensions:** Caught by `M-5`/`M-28` prior to reaching OCR engine.

### 14. Security Requirements
- **Zero Command Injection:** Never pass user-supplied filenames or raw POST strings to OS command execution; use internal UUID path only with explicit executable path.
- **Zero Raw Aadhaar Persistence:** Both OCR text and logs scrub 12-digit patterns automatically.
- **No Authenticity Assumption:** System enforces that OCR extraction cannot bypass physical Police ID verification (`M-10`) or Admin verification (`M-14`/`M-17`).

### 15. Expected Behaviour
`M-25` reliably parses permitted identity fields from uploaded Masked Aadhaar and permitted government documents to speed up visitor form filling, protects Aadhaar privacy aggressively, gracefully falls back to manual entry when image quality is poor, and never misrepresents OCR output as document authenticity proof.

- **Unclear / Pending Items:** `Q-048` (**CRITICAL Tech Clarification**: Which OCR backend is approved under Phase 2 stack constraints — local Tesseract OCR installed on Windows 11 called via PHP, or an approved external OCR REST API, or pure-PHP/JS fallback?), `Q-018` (Reject vs. auto-redact unmasked Aadhaar), `Q-019` (Exact fields to extract from Bank Passbook / non-Aadhaar documents).

---

## M-26: QR Generation and Validation Engine

### 1. Module Objective
Generate cryptographically signed, non-PII QR tokens for issued visitor passes (`M-6`) and act as the single authoritative server-side gate validation and state-transition engine for `M-9` (QR Scanner), `M-10` (Entry Verification), and `M-11` (Exit Verification).

### 2. Module Users
- Internal Pass Generation Service (`M-6`)
- Police Gate Verification Modules (`M-9`, `M-10`, `M-11`)
- Admin Pass Revocation (`M-14`)

### 3. Access Permissions
- Strictly internal backend engine exposed only via authenticated `M-6` (generation) and `M-9`/`M-10`/`M-11` (Police `ACTIVE` RBAC) and `M-14` (Admin revocation).

### 4. Complete Functionality
- **QR Token Generation:**
  - Create opaque pass token structure: e.g., `CVMS1.<pass_uuid>.<hmac_sha256_signature>` (no raw PII, no Aadhaar, no case details embedded inside QR string!).
  - Render high-error-correction (`ECLevel M/Q`) QR code graphic (PNG/SVG) for embedding in `M-6` pass view/download.
  - Store cryptographic token hash / unique `token_id` in `visitor_passes`.
- **QR Inspection & Validation (`M-9`):**
  - Verify QR string syntax and constant-time HMAC signature (`hash_equals`) using server secret (`M-28`).
  - Lookup pass record + linked application + current open movement state.
  - Evaluate comprehensive eligibility checks in strict precedence:
    1. Valid Signature & Token Exists -> else `INVALID_QR`
    2. Pass Status not `CANCELLED` -> else `CANCELLED`
    3. Visit Date & Validity Window valid (`M-22` / `PM-002`) -> check if `EXPIRED` or `NOT_YET_VALID` *(subject to `Q-032` exception if visitor already has open `IN` and is exiting late!)*
    4. Check `campus_movements` state:
       - Open `IN` exists (`exit_at IS NULL`) -> Return `ELIGIBLE_FOR_OUT`
       - No open `IN` exists AND never exited (or multi-entry enabled per `PM-003`) -> Return `ELIGIBLE_FOR_IN`
       - Already exited and single-visit rule (`PM-003`) active -> Return `ALREADY_EXITED`
- **Atomic Movement Execution (`M-10` / `M-11`):**
  - Execute `IN` or `OUT` state transitions inside PostgreSQL `SERIALIZABLE` / `FOR UPDATE` row lock preventing concurrent duplicate scans.
- **Scan Event Logging:** Persist every valid and failed inspection/confirmation attempt into `scan_logs` (`M-12`, `M-16`).

### 5. Input Fields
- **Generation Input:** `pass_id`, `pass_number`, `valid_date`
- **Validation/Movement Input:** `raw_qr_payload` (or `manual_pass_number` if `Q-027`), `officer_user_id`, `gate_id`, `scan_mode`, `action_stage` (`INSPECT` | `CONFIRM_IN` | `CONFIRM_OUT` | `REJECT_AT_GATE`)

### 6. Output Information
- **Generation Output:** `qr_payload_string`, `qr_image_binary/data_uri`, `qr_token_hash`
- **Validation Output:** `validation_result` (`ELIGIBLE_FOR_IN` | `ELIGIBLE_FOR_OUT` | `REJECTED`), `failure_reason_code`, `pass_summary`, `visitor_verification_dossier`, `open_movement_summary`

### 7. Validation Rules
- HMAC signature verified via `hash_equals` using server secret stored outside webroot (`M-28`).
- `pass_status` checked freshly inside DB lock (`FOR UPDATE`) at confirmation time (`M-10`/`M-11`), never relying solely on an earlier `M-9` read!
- Reject duplicate `IN` if an unclosed `IN` exists; reject duplicate `OUT` if no open `IN` exists.
- Enforce `visit_date == CURRENT_DATE` (or configured `M-22` window) on `IN`.

### 8. Business Logic
1. **Opaque Token Security:** Because QR codes are printed or shown on phones, anyone with a generic camera could read QR bytes. By encoding only a versioned ID + HMAC (zero PII), lost/discarded paper passes leak zero sensitive court/litigant/Aadhaar data!
2. **State Machine Determination:**
   - `Initial` (`ACTIVE`, 0 open `IN`) --[`M-10` Confirm `IN`]--> `Inside Campus` (1 open `IN`, `exit_at IS NULL`)
   - `Inside Campus` --[`M-11` Confirm `OUT`]--> `Exited` (`movement_status = 'EXITED'`, `pass_status = 'USED'` if single-visit per `PM-003`, or remains `ACTIVE` if multi-entry).
   - `Inside Campus` --[`M-15` Admin Manual Correction]--> `Manually Closed` (`movement_status = 'MANUALLY_CLOSED'`).
   - `Any State` --[`M-14` Admin Revoke]--> `CANCELLED` (Note: if cancelled while `INSIDE`, clarify if exit scan should still allow `OUT` with security alert `Q-049`!).
3. **Always Log Failures:** Invalid signature, expired pass, cancelled pass, duplicate scan, and date mismatch all generate immutable `scan_logs` records linked to `officer_user_id` and `gate_id`.

### 9. Database Requirements
- **Read/Write:** `visitor_passes`, `campus_movements`, `scan_logs` (`M-12`/`M-16`).
- **Concurrency Constraints (`M-28`):** Unique partial index on `campus_movements (pass_id) WHERE exit_at IS NULL` preventing simultaneous dual-`IN` race conditions even under parallel gate requests!

### 10. Backend Requirements
- Modular `QrService` (token signing + PHP QR rendering library e.g. pure-PHP `chillerlan/php-qrcode` or `endroid/qr-code` — clarify approved PHP library in `Q-048`/`Q-050`) + `MovementEngine` using `PDO` PostgreSQL transactions with `SELECT ... FOR UPDATE`.
- HMAC secret rotation strategy support (key ID prefix `CVMS1` allows smooth secret rotation without invalidating active passes).

### 11. Frontend Requirements
- *(No direct UI; drives QR render in `M-6` and scanner feedback in `M-9`/`M-10`/`M-11`)*

### 12. Dependencies
- Upstream: `M-6` (Pass Gen), `M-22` (Validity/re-entry settings), `M-23` (Auth Police identity), `M-28` (HMAC secrets, DB transactions & locking).
- Consumers: `M-9`, `M-10`, `M-11`, `M-12`, `M-14`, `M-16`.

### 13. Error Scenarios
- **Forged / Modified QR Payload:** HMAC verification fails -> immediate `INVALID_QR` rejection, logged with source officer & gate (never discloses why HMAC failed to potential attacker).
- **Double-Tap Race Condition (2 requests within 5ms):** PostgreSQL `FOR UPDATE` serializes request 2 behind request 1 -> request 1 succeeds, request 2 detects state transition and rejects cleanly as `DUPLICATE_SCAN`.
- **Cancelled Pass Scanned:** Immediately blocked with `CANCELLED` alert.

### 14. Security Requirements
- Minimum 128-bit random/UUID pass token entropy + HMAC-SHA256 verification.
- Zero PII inside QR payload.
- Constant-time signature validation (`hash_equals`).
- Server-generated timestamps (`CURRENT_TIMESTAMP` in PostgreSQL) for all validity and movement checks.

### 15. Expected Behaviour
`M-26` issues unforgeable, privacy-safe QR passes and acts as the race-condition-proof gate authority ensuring every valid entry (`IN`), valid exit (`OUT`), duplicate attempt, and invalid/expired/cancelled pass is accurately adjudicated and recorded.

- **Unclear / Pending Items:** `PM-002` (Pass validity window), `PM-003` (Single IN+OUT vs. same-day re-entry), `Q-032` (Allowing late `OUT` after expiry if visitor validly entered earlier), `Q-049` (Behavior if an Admin revokes/cancels a pass while the visitor is currently `INSIDE` campus — allow `OUT` with alert vs. block exit and summon Admin?), `Q-050` (Preferred PHP QR generation & JS camera scanner libraries).

---

## M-27: Notification System

### 1. Module Objective
Deliver timely, reliable status notifications to visitors, Police applicants, Employee applicants, and Admins across major workflow events (application submission Reference Number, status updates, approval/rejection, pass generation, pass cancellation, account activation) without causing workflow blocking if an external gateway fails.

### 2. Module Users
- Public Visitors & On-Behalf Applicants (receiving Reference Numbers, status changes, Pass links)
- Police Registrants (`M-8` -> `M-19` activation/rejection)
- Employee Registrants (`M-18` activation/rejection)
- Administrators (`M-13` / `M-18` / `M-19` alerts if configured)

### 3. Access Permissions
- Internal Backend Trigger Service ONLY (invoked by `M-3`, `M-4`, `M-6`, `M-8`, `M-14`, `M-18`, `M-19`, `M-24` outage alerts).
- Notification logs viewable by `ADMIN` (`M-21` / `M-27` delivery log — clarify `Q-051`).

### 4. Complete Functionality
- Template-driven notification dispatcher supporting configured channels (Email / SMTP, SMS Gateway, and/or in-portal alerts — clarify required channels in `Q-051`).
- Event triggers:
  - `VISITOR_APP_SUBMITTED_TRACKED`: Sends `M-7` Reference Number & tracking link (for Court Observers / approval-required flows).
  - `VISITOR_APP_APPROVED_PASS_READY`: Notifies visitor pass is ready with `M-6`/`M-7` download instructions.
  - `VISITOR_APP_REJECTED`: Sends rejection notice + non-sensitive public reason (`M-14`).
  - `VISITOR_PASS_REVOKED`: Notifies visitor their active pass has been cancelled (`M-14`).
  - `POLICE_REG_SUBMITTED` / `POLICE_APPROVED` / `POLICE_REJECTED` (`M-8`/`M-19`).
  - `EMPLOYEE_REG_SUBMITTED` / `EMPLOYEE_APPROVED` / `EMPLOYEE_REJECTED` (`M-18`).
  - `ADMIN_ALERT` *(optional e.g. CNR API outage / severe overstays)*.
- Asynchronous/Non-blocking dispatch pattern (`notification_queue` table + safe retry mechanism or non-fatal try/catch dispatch) so an email/SMS timeout NEVER rolls back an approved application or committed gate entry!
- Delivery log tracking (`PENDING`, `SENT`, `FAILED`, retry count, error detail).

### 5. Input Fields
- *(Internal Event DTO)*:
  - `event_type`, `recipient_role`, `recipient_email`, `recipient_mobile`, `template_variables_json` (sanitized), `related_entity_type`, `related_entity_id`

### 6. Output Information
- Dispatched formatted Email/SMS message (never embedding raw unmasked Aadhaar or raw sensitive ID attachments!).
- Internal `notification_logs` record showing delivery status and timestamp.

### 7. Validation Rules
- Validate recipient email syntax or mobile format prior to dispatch attempt.
- Escape/sanitize user-supplied names/reasons in HTML email templates to prevent email HTML injection / header injection (`\r\n` stripping on subject/recipients!).
- Enforce channel toggle settings from `M-22` (e.g., if SMS gateway is disabled/unconfigured in XAMPP dev mode, skip SMS cleanly and mark `SKIPPED_DISABLED` rather than crashing).

### 8. Business Logic
1. Caller (`M-6`, `M-14`, `M-18`, `M-19`, etc.) commits core business DB transaction first (or inserts `notification_queue` row in the same transaction).
2. Dispatcher formats localized/clean template using `M-22` sender settings.
3. Attempts channel delivery with strict short network timeout (e.g., 5s).
4. Updates `notification_logs` (`SENT` vs. `FAILED` with retry scheduling — up to `N` retries via background trigger or Admin retry action).
5. **Never transmit full Aadhaar or sensitive uploaded document files via unencrypted email/SMS!**

### 9. Database Requirements
- **Logical Entity:** `notification_logs` (notification_id, event_type, channel [`EMAIL` | `SMS` | `IN_APP`], recipient_masked, subject_or_summary, payload_metadata_json, delivery_status [`QUEUED` | `SENT` | `FAILED` | `SKIPPED_DISABLED`], retry_count, last_error, related_entity_type, related_entity_id, created_at, sent_at).

### 10. Backend Requirements
- Decoupled PHP `NotificationService` + Adapter interfaces (`EmailAdapter` via SMTP/PHPMailer, `SmsAdapter`) configured from `M-22` / `M-28` env config.
- Queue/fallback safe execution so Windows XAMPP environments without internet/SMS gateway still work cleanly via local mail trap or logged queue mode.

### 11. Frontend Requirements
- *(No separate portal page; surfaces delivery indicators in Admin oversight / settings test button in `M-22` and tracking notices in `M-7`)*

### 12. Dependencies
- Upstream: `M-22` (Channel settings & templates), `M-28` (DB & SMTP/API secrets).
- Triggered By: `M-3`, `M-4`, `M-6`, `M-8`, `M-14`, `M-18`, `M-19`, `M-23`, `M-24`.

### 13. Error Scenarios
- **SMTP Server Unreachable / Invalid Gateway Credentials:** Log failure in `notification_logs`, keep business transaction intact, show non-fatal warning if interactive (or queue for retry), alert Admin in `M-13` if recurring.
- **Invalid Visitor Email / Bounced Address:** Mark `FAILED_INVALID_RECIPIENT`, do not infinitely retry.

### 14. Security Requirements
- Strip CR/LF (`\r`, `\n`) from email subjects and headers to prevent SMTP Header Injection.
- Mask recipient contact info in general logs; never email government ID image attachments or unmasked Aadhaar strings.
- Store SMTP/SMS API secrets outside webroot (`M-28`).

### 15. Expected Behaviour
Relevant stakeholders automatically receive timely updates (Reference Numbers, pass availability, approvals/rejections, account activations) via configured channels, while any external email/SMS downtime degrades gracefully without disrupting registration or gate operations.

- **Unclear / Pending Items:** `Q-051` (Which notification channels are required in Phase 2/Production — Email only, SMS gateway, or both? And should generated QR passes be attached as PDF in email or linked securely via `M-7`?).

---

## M-28: Database and Security Management

### 1. Module Objective
Provide the foundational PostgreSQL data access layer, transactional integrity, query parameterization, cryptographic key/secret management, secure non-webroot file vaulting, PII minimization/encryption, HTTP security headers, automated cleanup/retention mechanics, and backup/recovery governance for the entire platform.

### 2. Module Users
- All Backend Modules (`M-1` through `M-27`)
- System Administrators / Database Administrators (via pgAdmin & operational scripts — never bypassing application audit controls)

### 3. Access Permissions
- Internal Infrastructure & Persistence Core ONLY.
- PostgreSQL application role restricted to least-privilege grants (`SELECT`, `INSERT`, `UPDATE`, `DELETE` on operational tables; strictly `SELECT`, `INSERT` ONLY on `audit_logs`).

### 4. Complete Functionality
- **PostgreSQL Connection & Transaction Manager:**
  - Centralized `PDO` (`pdo_pgsql`) connection pool/singleton with `PDO::ATTR_EMULATE_PREPARES => false` and `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`.
  - Standardized ACID transaction wrapper (`beginTransaction`, `commit`, `rollback`) supporting `FOR UPDATE` row locking (`M-10`, `M-11`, `M-14`, `M-15`, `M-26`).
- **Cryptographic & Secret Management:**
  - Load DB credentials, HMAC QR secret (`M-26`), field encryption key, and API secrets from environment/config file strictly outside Apache `htdocs` webroot.
  - Provide authenticated encryption (`AES-256-GCM` / `sodium_crypto_aead`) for sensitive stored integration secrets or high-sensitivity fields if required.
- **Secure Document Storage Vault (`M-5`, `M-17`, `M-18`):**
  - Manage dedicated non-webroot Windows storage directory (e.g., `C:\cvms_storage\...`) partitioned cleanly into `staging/` and `vault/YYYY/MM/`.
  - Enforce UUID naming, SHA-256 integrity hashing, and orphan/retention purge routines.
- **Global HTTP Security Hardening:**
  - Apply strict response headers (`Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Strict-Transport-Security` over HTTPS).
  - Global exception handler converting unhandled DB/PHP exceptions into generic safe user errors while logging full diagnostic traces strictly to secure server logs (never displaying stack traces or SQL errors in browser!).
- **Database Governance & Backup Readiness:**
  - Documented PostgreSQL `pg_dump` backup/restore procedures (`pgAdmin` compatible), index tuning, and scheduled retention cleanup hooks (`M-17`/`M-22`).

### 5. Input Fields
- *(Internal Configuration & Service Calls)*: Parameterized SQL queries & bindings, transaction callbacks, file binary streams, encryption/HMAC payloads, retention thresholds (`M-22`).

### 6. Output Information
- Verified DB rows/transaction results, encrypted/hashed payloads, SHA-256 digests, hardened HTTP responses, structured technical error logs (non-PII).

### 7. Validation Rules
- **100% Parameterized Queries:** Strictly prohibit dynamic string concatenation of user input in SQL queries (`ORDER BY` / column whitelisting enforced via strict map lookups!).
- Verify required PHP extensions (`pdo_pgsql`, `openssl`, `fileinfo`, `mbstring`, `gd`) at bootstrap health check.
- Refuse startup/requests cleanly if secret keys are missing or left as insecure defaults.

### 8. Business Logic
1. Every module accesses PostgreSQL exclusively through repositories using `M-28` parameterized `PDO` connections—never ad-hoc `pg_connect` calls scattered in views.
2. Separate DB privilege boundary:
   - App DB user (`cvms_app`) cannot `DROP`, `ALTER`, `TRUNCATE`, nor `UPDATE`/`DELETE` `audit_logs` (`M-21`).
   - Schema owner (`cvms_owner` / `postgres` in pgAdmin) reserved exclusively for deployment migrations.
3. Enforce global error sanitization so database constraint errors or connection drops never expose PostgreSQL table/column names to end users.
4. Maintain Windows 11 XAMPP compatibility (handle Windows path separators cleanly, verify `pdo_pgsql` extension path and `libpq.dll` alignment in XAMPP Apache!).

### 9. Database Requirements
- **Governs Entire PostgreSQL Database:**
  - Timezone normalization (`TIMESTAMPTZ` stored in UTC, rendered in Court Local Time e.g. `Asia/Kolkata` / configured TZ — confirm `Q-052`).
  - Referential integrity foreign keys, `CHECK` constraints (e.g., `exit_at >= entry_at`, valid enums), unique partial indexes (`campus_movements` single active `IN` per pass), and audit privilege restrictions.
  - Automated maintenance/cleanup job design (`staging` upload purge after 24h; document retention purge per `M-22`/`Q-039`).

### 10. Backend Requirements
- Core PHP Infrastructure classes: `DatabaseConnection`, `TransactionManager`, `CryptoService`, `FileVaultService`, `SecurityHeadersMiddleware`, `ExceptionHandler`, `HealthCheckService`.
- Configuration bootstrap validating non-webroot `.env` / config path.

### 11. Frontend Requirements
- *(No direct UI; enforces CSP compatibility—requiring clean separation of JS into external `.js` files rather than inline `onclick` scripts so strict CSP `script-src 'self'` works smoothly!)*

### 12. Dependencies
- Upstream: `M-22` (Retention & security config), Windows 11 + XAMPP + PostgreSQL + pgAdmin environment.
- Consumers: **ALL modules (`M-1` through `M-27`)**.

### 13. Error Scenarios
- **PostgreSQL Connection Pool Exhausted / DB Offline:** Log critical error to Apache/PHP error log, return clean HTTP `503 Service Unavailable` maintenance screen without leaking DB host/credentials.
- **Disk Full in File Vault (`M-5`/`M-18`):** Fail upload atomically before DB record commit, return "Document storage temporarily unavailable", alert Admin.
- **SQL Constraint Violation (e.g., unique partial index duplicate `IN`):** Catch `SQLSTATE 23505` cleanly, map to domain exception (`DUPLICATE_ENTRY_PREVENTED`), never dump raw PDOException message to client.

### 14. Security Requirements
- Zero SQL Injection (native prepared statements `ATTR_EMULATE_PREPARES => false`).
- Zero Path Traversal / Webroot Upload Exposure (`open_basedir` + non-webroot storage + UUID names).
- Zero Secret Exposure (config outside `htdocs`, excluded from version control).
- Strict CSP (`script-src 'self'`), XSS encoding, CSRF (`M-23`), HTTPS readiness, and least-privilege DB user roles.

### 15. Expected Behaviour
`M-28` guarantees reliable ACID PostgreSQL persistence, zero SQL injection or webroot file leaks, tamper-resistant audit tables, safe error sanitization, and smooth Windows 11 XAMPP + PostgreSQL operation across all 28 modules.

- **Unclear / Pending Items:** `Q-052` (Target timezone & locale standard — e.g., `Asia/Kolkata` IST), `Q-053` (HTTPS / SSL requirement for local XAMPP gate tablets/cameras since WebRTC `getUserMedia` QR camera in browsers requires HTTPS or `localhost`!), `Q-054` (Backup schedule & pgAdmin operational ownership).
