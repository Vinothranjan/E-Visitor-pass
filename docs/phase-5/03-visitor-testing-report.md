# Phase 5: Visitor Registration, CNR & OCR Testing Report

**Execution Environment:** Windows 11 · PHP `8.3.37` (`C:\xampp\php\php.exe`)  
**Execution Date:** `2026-12-12`

---

## 1. Execution Scope & Environment Constraints

- **Database Execution Scope:** PostgreSQL Server is not installed or listening on port `5432` on this Windows 11 host, and `extension=pdo_pgsql` is disabled in `C:\xampp\php\php.ini`. Therefore, both automated suites ran against an **isolated in-memory SQLite PDO schema mirror** aligned with `database/schema.sql`, while production services use PostgreSQL-safe bindings (`castUuid()`, `castInet()`, `castJsonb()`, `forUpdate()`, and explicit `PDO::PARAM_BOOL`). Live PostgreSQL integration execution remains pending local PostgreSQL setup.
- **External Service Test Scope:** Official court CNR API credentials (`CNR_API_URL`, `CNR_API_KEY`) and local `tesseract.exe` are absent on this host. Automated tests covered both:
  1. **Deterministic test doubles** (`TestCaseLookupDouble`, `TestOcrDouble`) exercising verified CNR matches, disposed case rejection, `NOT_FOUND` rejection, masked Aadhaar OCR extraction, unmasked Aadhaar rejection, and OCR correction diff recording.
  2. **Production adapters under unconfigured host state** (`CourtApiCaseLookupAdapter` failing closed to `SERVICE_UNAVAILABLE` and unlocking unverified manual fallback; `TesseractCliOcrAdapter` degrading gracefully to `FAILED` while reporting `isAuthenticityProof() === false`).
- **Scope Excluded:** Interactive browser click-through over Apache/XAMPP and Phase 6 `M-6` Visitor Pass Generation (pending mentor finalization `PM-001`–`PM-008`).

---

## 2. Static & Security Verification

| Check | Scope | Command | Result |
|---|---|---|---|
| PHP Syntax Lint | All `.php` files in `src/`, `public/`, `config/`, `tests/` | `php -l` across 61 files | **61 files linted, 0 syntax errors** |
| CSP Inline Script Check | `public/*.php`, `public/visitor/*.php` | Pattern check `<script` / `\bon[a-z]+=` | **0 inline script/handler matches** |
| Storage Vault Cleanup | `storage/staging/`, `storage/vault/` | Recursive directory check | **Zero leftover test binaries; `.htaccess` active** |

---

## 3. Automated Integration Test Results

### A. Phase 5 Suite (`tests/Phase5VisitorRegistrationTest.php`)
- **Command:** `C:\xampp\php\php.exe tests/Phase5VisitorRegistrationTest.php`
- **Result:** **44 Passed | 0 Failed**

Covered scenarios:
1. **Catalog & Configurability (`M-2`, `M-3`, `M-4`):**
   - Loads 6 active visitor categories (`LITIGANT` + 5 `OTHERS_*` subcategories) and 3 Litigant visit purposes.
2. **Document Validation, Aadhaar Privacy & OCR (`M-5`, `M-25`):**
   - Rejects spoofed `.jpg` magic bytes (`MZ\x90\x00...`).
   - Rejects Aadhaar upload when OCR detects unmasked 12-digit number under `REJECT_UNMASKED`.
   - Verifies `TesseractCliOcrAdapter` gracefully returns `FAILED` when executable is absent and `isAuthenticityProof()` returns `false`.
   - Records `ocr_reviews.was_manually_corrected = 1` and `corrected_fields_jsonb` containing `["full_name"]` when the visitor edits extracted OCR data.
3. **Litigant Registration (`M-3`):**
   - `SELF` mode with verified CNR + `CASE_HEARING`: rejects mismatched visit date, rejects `DISPOSED` case status, auto-validates exact `official_hearing_date` into `APPROVED` + `eligible_for_m6_handoff = true` + `is_case_officially_verified = true`.
   - `ON_BEHALF` mode (litigant arrested/in custody): persists two distinct `visitor_persons` rows (`applicant_person_id !== actual_visitor_person_id`), sets `pass_holder_person_id = applicant_person_id`, `is_litigant_in_custody = 1`, and `litigant_party_role = 'ACCUSED'`.
   - `ADVOCATE_VISIT` and `OTHER_LEGITIMATE` validation and submission.
4. **CNR Verification & Fallback (`M-24`):**
   - Blocks submission when official lookup returns `NOT_FOUND`.
   - Verifies default `CourtApiCaseLookupAdapter` fails closed to `SERVICE_UNAVAILABLE` when unconfigured; accepts manual fallback with `lookup_outcome = 'MANUAL_FALLBACK_UNAVAILABLE'`, `is_officially_verified = 0`, and escalates `CASE_HEARING` to Admin approval (`workflow_status = 'SUBMITTED'`).
5. **Others Registration & Selective Tracking (`M-4`, `M-7`):**
   - Auto-validates `OTHERS_WITNESS`, `OTHERS_WITNESS_COMPANION`, `OTHERS_POLICE`, and `OTHERS_COURT_ATTENDEE` as `APPROVED` and `eligible_for_m6_handoff = true`.
   - Confirms `M-7` (`ApplicationTrackingService`) rejects tracking queries for standard non-approval applications (`OTHERS_WITNESS`).
   - Rejects `OTHERS_COURT_OBSERVER` without mandatory purpose/case details; valid observer stays `SUBMITTED` with `requires_admin_approval = true`, `eligible_for_m6_handoff = false`, and tracks cleanly in `M-7` with Reference Number + registered mobile number while rejecting mismatched mobile numbers.
6. **Idempotency & Auditing (`M-21`, `M-28`):**
   - Rejects duplicate reuse of a single-use `submission_token`.
   - Verifies all 9 valid submissions recorded `VISITOR_APPLICATION_SUBMITTED` in `audit_logs`.

### B. Phase 4 Regression Suite (`tests/Phase4AuthRoleTest.php`)
- **Command:** `C:\xampp\php\php.exe tests/Phase4AuthRoleTest.php`
- **Result:** **47 Passed | 0 Failed**
- Confirms `DocumentVault`, `bootstrap.php`, `Layout.php`, and Phase 4 authentication/RBAC/staff approval workflows continue passing with zero regressions.
