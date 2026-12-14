# Phase 7 Testing & Verification Report

**System:** Court Visitor Management System (CVMS)  
**Test Execution Scope:** Automated PHP integration & regression suites, PHP 8.3.37 syntax lint across all workspace PHP files, CSP inline script audit, and post-test vault cleanup check.

---

## 1. Environment & Database Execution Scope

| Component | Observed Runtime Status | Verification Notes |
|---|---|---|
| PHP Engine | PHP 8.3.37 (`C:\xampp\php\php.exe`) | Executed CLI syntax lint & all 4 test suites. |
| PostgreSQL (`evisitor_db`) | Offline locally (`pdo_pgsql` unavailable in local XAMPP runtime) | Test suites executed against in-memory **SQLite PDO Mirror** matching `database/schema.sql` table/constraint/index contracts (`uq_open_mov_pass`, `uq_open_mov_person`, append-only `audit_logs` triggers). |
| Apache / Live Browser Camera | Static & API verification completed; interactive camera/USB scan requires live HTTPS or `http://localhost` browser session | `BarcodeDetector` & `getUserMedia` inspected via CSP & JS unit contracts; actual webcam/USB hardware scan remains to be verified in browser once XAMPP + PostgreSQL are started. |

---

## 2. Static Verification Results (Post-Final-Edit)

1. **PHP Syntax Lint (`php -l`) across all 83 PHP files** (`src/`, `public/`, `config/`, `tests/`):
   - Result: **83 / 83 files passed** with `0` syntax errors.
2. **CSP Compliance Audit** (`Select-String` across all `.php` files in `public/` for `<script` and `\bon[a-z]+\s*=`):
   - Result: **0 matches** inside `public/*.php` views; external scripts are loaded strictly via `<script src="...">` inside `src/Core/Layout.php` matching `script-src 'self'`.
3. **Storage Hygiene Check** (`storage/vault` and `storage/staging`):
   - Result: Contains only `.htaccess` files; **0** leftover temporary test upload/staged files.

---

## 3. Automated Integration Test Suites (Post-Final-Edit)

All 4 suites were executed sequentially after the final code edits, totaling **187 assertions passed, 0 failed**:

| Suite File | Scope Covered | Passed | Failed |
|---|---|---:|---:|
| `tests/Phase4AuthRoleTest.php` | Argon2id password policy, 5-role RBAC isolation, Police & Employee Admin approval gates, CSRF, brute-force lockout, idle session expiry, append-only `audit_logs` | 47 | 0 |
| `tests/Phase5VisitorRegistrationTest.php` | Litigant (self & on-behalf separation), all 5 Others categories, unmasked Aadhaar rejection, OCR review diffs, Case Hearing date match, CNR fallback & Observer Admin gating | 44 | 0 |
| `tests/Phase6PassTrackingTest.php` | `M-6` auto-issuance vs approval-required issuance, idempotency, pure-PHP QR PNG/SVG & PDF export, re-download stability, `M-7` tracking & privacy, revocation/expiry, CNR unavailable behavior | 54 | 0 |
| `tests/Phase7GateScanningTest.php` | `M-8`–`M-12`, `M-13`/`M-15`/`M-16` concurrency, security, IDOR, re-entry, live occupancy & audited corrections | 42 | 0 |
| **Total** | **Phases 4 – 7 Full Coverage** | **187** | **0** |

---

## 4. Phase 7 Scenario Matrix (`tests/Phase7GateScanningTest.php` — 42/42 Passed)

| Scenario Tested | Expected Behaviour | Outcome |
|---|---|---|
| `M-8` Police pending login & active login | Unverified pending Police blocked (`ok === false`); Admin-approved officer logs in cleanly and receives `POLICE` permissions only (`admin.*` denied). | **PASS** |
| `M-9` Invalid / Forged QR signature | Tampered token (`CVMS1.forged.token123`) rejected (`INVALID_QR_SIGNATURE`) and logged in `scan_logs` as `FAILED`. | **PASS** |
| `M-9` Unknown manual Pass Number | Unknown `CVP-20261214-999999` returns `PASS_NOT_FOUND` and logs failure cleanly. | **PASS** |
| `M-9` Future-date, Expired & Cancelled passes | Future date -> `INVALID_VISIT_DATE`; past date -> `PASS_EXPIRED`; Admin-revoked pass -> `PASS_CANCELLED`; all persisted to `scan_logs`. | **PASS** |
| `M-10` Identity verification mandatory gating | Attempting `confirmEntry(..., false)` without checking physical ID verification throws `InvalidArgumentException`. | **PASS** |
| `M-10` Identity mismatch rejection | `rejectEntryIdentityMismatch()` logs `IDENTITY_REJECT` + `audit_logs`, keeps campus occupancy at `0`. | **PASS** |
| `M-10` Concurrent two-officer double-`IN` race | Officer A and Officer B inspect same valid pass (`IN`); Officer A commits `ENTRY_CONFIRMED` (occupancy = `1`); replay of Officer A's nonce blocked (`409`); Officer B's concurrent commit throws `409` (`RuntimeException`) while retaining strictly `1` open `IN` row and logging Officer B's `FAILED` conflict scan cleanly. | **PASS** |
| `M-11` Same QR exit detection & discrepancy | Scanning same QR while inside resolves `ELIGIBLE_FOR_OUT` with entry details; `flagExitDiscrepancy()` preserves open occupancy (`1`) and logs `EXIT_DISCREPANCY_LOGGED`. | **PASS** |
| `M-11` Exit confirmation & concurrent double-`OUT` | Officer A commits `EXIT_CONFIRMED` -> marks single-visit pass `COMPLETED` and decrements occupancy to `0`; concurrent Officer B `confirmExit()` throws `409` and logs `FAILED` scan; subsequent re-scan rejects with `ALREADY_EXITED`. | **PASS** |
| Configurable Re-Entry Policy (`allow_same_day_reentry`) | When enabled in `system_settings`, first `OUT` preserves pass as `ACTIVE` and permits a second `IN` scan via manual Pass Number. | **PASS** |
| `M-12` Own Scan History Isolation & Horizontal IDOR | Officer A sees strictly Officer A's scans; Officer B sees strictly Officer B's 3 scans; Officer A passing `officer_id = Officer B` throws `AuthException` (HTTP `403`) and logs security event; Admin sees union of both officers (`M-16`). | **PASS** |
| `M-15` Live Occupancy & Audited Correction | Visitor still inside appears cleanly without auto-closure; short justification (`< 8` chars) rejected; full justification marks movement `MANUALLY_CLOSED`, drops occupancy to `0`, and logs to `occupancy_corrections` and `audit_logs` (`M-21`). | **PASS** |

---

## 5. Defects Caught & Fixed During Phase 7 Execution

1. **Midnight Validity Window Wrap-around (`src/Gate/GateScanService.php` — `evaluateValidityWindow()`):**  
   Subtracting `pass.entry_grace_minutes` from `00:00:00` via time-only `DateTimeImmutable::createFromFormat('H:i:s', ...)` previously wrapped to `23:45:00`, falsely rejecting same-day scans as `OUTSIDE_VALID_HOURS`. Fixed by anchoring start/end timestamps to calendar dates (`$vFromDate` and `$vUntilDate`).
2. **Occupancy Correction Sub-Minute Input Precision & Timestamp Parsing (`public/admin/occupancy.php`):**  
   Default `datetime-local` lacked seconds (`step="1"`), risking false rejection when correcting an entry occurring in the same minute (`entry_at` having `:SS > 00`). Added `step="1"` and `date('Y-m-d\TH:i:s')` default precision.
3. **Test Harness Parity (`tests/Phase7GateScanningTest.php`):**  
   Added `admin.police.manage` permission seed matching `database/schema.sql`, enriched test actor contexts via `RbacService::enrichAuthenticatedContext()`, and passed ISO UTC timestamps (`Security::utcNow()`) to avoid ambiguity against local timezone parsing.
