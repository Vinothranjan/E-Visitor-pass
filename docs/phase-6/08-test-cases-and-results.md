# Phase 6: Test Cases & Observed Execution Results

**Document ID:** `CVMS-P6-08`  
**Execution Date:** `2026-12-12`  
**PHP Binary:** `C:\xampp\php\php.exe` (PHP `8.3.37`)

---

## 1. Execution Scope & Environment Notes

- **Database Engine Scope:** PostgreSQL Server is not running locally (`pdo_pgsql` is disabled in `C:\xampp\php\php.ini`). Automated suites executed against an **isolated in-memory SQLite PDO schema mirror** matching `database/schema.sql` + `Migration 003`. Production code targets PostgreSQL via parameterized PDO helpers (`castUuid()`, `castInet()`, `castJsonb()`, `forUpdate()`, `PDO::PARAM_BOOL`).
- **External Dependencies Scope:** Official court CNR JSON service (`CNR_API_URL`) and external SMTP/SMS gateway are unavailable locally. Suites exercised:
  - Controlled test doubles (`Phase6CaseDouble`, `Phase6OcrDouble`, `Phase6NotifyDouble`) verifying `FOUND_VERIFIED` hearing passes, `SERVICE_UNAVAILABLE` unverified hearing restriction, Admin CNR re-check upgrade path, masked OCR diffs, and `M-27` transport exception resilience.
  - Real default adapters (`CourtApiCaseLookupAdapter`, `TesseractCliOcrAdapter`, `QrMatrixEncoder`, `PassPdfRenderer`, `QrTokenService`) running cleanly with zero unapproved third-party libraries.
- **Interactive Browser Scope:** Static PHP lint, CSP audit, and backend integration tests ran cleanly; interactive Apache/browser UI walkthrough awaits XAMPP + PostgreSQL activation.

---

## 2. Static & Security Verification Summary

| Check | Scope | Result |
|---|---|---|
| PHP Syntax Lint (`php -l`) | All **74** `.php` files across `src/`, `public/`, `config/`, `tests/` | **74 linted, 0 syntax errors** |
| CSP Inline Handler Check | `public/*.php`, `public/visitor/*.php`, `public/admin/*.php` | **0 inline `<script>` or `on*=` matches** |

---

## 3. Automated Suite Summary

| Suite | Command | Passed | Failed |
|---|---|---|---|
| **Phase 6 Pass Generation & Tracking** | `C:\xampp\php\php.exe tests/Phase6PassTrackingTest.php` | **54** | **0** |
| **Phase 5 Visitor Registration Regression** | `C:\xampp\php\php.exe tests/Phase5VisitorRegistrationTest.php` | **44** | **0** |
| **Phase 4 Auth & RBAC Regression** | `C:\xampp\php\php.exe tests/Phase4AuthRoleTest.php` | **47** | **0** |

---

## 4. Phase 6 Test Matrix Mapping (`tests/Phase6PassTrackingTest.php`)

### A. M-6 Pass Generation Cases (`M-6 Tests #1 – #15`)
1. **Standard Validated Application Auto-Pass (`#1`):** Officially verified matching `CASE_HEARING` advances `SUBMITTED -> APPROVED -> PASS_GENERATED` automatically with unique `CVP-YYYYMMDD-NNNNNN` pass number.
2. **Pre-Approval Gating (`#2`):** `OTHERS_COURT_OBSERVER` remains `SUBMITTED`; direct call to `issuePassWithinTransaction()` before Admin approval throws `InvalidArgumentException`.
3. **Admin-Approved Application (`#3`):** Admin approval transitions cleanly to `APPROVED` and issues an `ADMIN_APPROVED` pass when triggered.
4. **Rejected Application Blocked (`#4`):** Rejected applications refuse pass generation unconditionally.
5. **Missing Supporting Document Blocked (`#5`):** Deleting supporting document causes `issuePassWithinTransaction()` to throw and roll back the approval transaction cleanly.
6. **Invalid Application Blocked (`#6`):** Unknown UUID fails safely with `InvalidArgumentException`.
7. **Duplicate Pass Prevention (`#7`):** Repeated `issuePassWithinTransaction()` returns `was_existing = true` pointing to the single existing `ACTIVE` pass.
8. **Re-Download Preserves Pass & QR (`#8`):** Repeated `renderPdfDownload()` and `getPassViewData()` emit identical `qr_payload` and log every export in `pass_downloads`.
9. **Expired Pass Handling (`#9`):** Updating `valid_until_date` to past date evaluates `effective_status === 'EXPIRED'` and marks pass `EXPIRED`.
10. **Cancelled Pass Blocked (`#10`):** Admin `revokePass()` transitions pass to `CANCELLED` with mandatory reason, blocks PNG QR download, and updates `M-7`.
11. **Zero-PII QR Token (`#11`):** QR string (`CVMS1.<uuid>.<hmac>`) omits name, mobile, and masked ID, verifies deterministically in constant time, and rejects tampered strings.
12. **Official Hearing Match (`#12`), Unverified Hearing Restriction (`#13`), Advocate (`#14`) & Other Legitimate (`#15`):** Unverified `CASE_HEARING` stays `Verification Pending` and blocks even Admin bypass; `reverifyCnrForApplication()` keeps data unverified while API offline and upgrades only when official `FOUND_VERIFIED` arrives; `ADVOCATE_VISIT` and `OTHER_LEGITIMATE` generate passes cleanly even when CNR API is offline (`Manual Entry – Unverified`).
13. **Pure-PHP Renderers & Reissue:** Verified `%PDF-1.4` binary header (`PassPdfRenderer`), `\x89PNG\r\n\x1a\n` header (`QrMatrixEncoder`), `<svg` markup, and Admin `reissuePass()` cancelling old pass before minting replacement.

### B. M-7 Tracking & Integration Cases (`M-7 Tests #1 – #11`)
1. Approval-required application receives CSPRNG Reference Number (`#1`), tracks cleanly with Registered Mobile (`#2`), and rejects incorrect mobile (`#3`).
2. Unauthorized pass UUID blocked from unverified visitor session (`#4`, IDOR check), and `internal_admin_notes` never leaked on `M-7`.
3. Displays all five lifecycle states distinctly: `SUBMITTED` (`#5`), `UNDER_VERIFICATION` (`#6`), `APPROVED` (`#7`, tested with `pass.auto_issue_after_admin_approve = false`), `REJECTED` (`#8`), and `PASS_GENERATED` (`#9`).
4. Standard non-approval applications rejected from `M-7` lookup with clear notice (`#10`).
5. Pass download unlocked strictly once `PASS_GENERATED` and pass `ACTIVE` (`#11`), disabled on cancellation/rejection.
6. Notification transport failure during `issuePassForApprovedApplication()` logged safely without rolling back pass issuance (`M-27`), and all pass actions recorded in `audit_logs` (`M-21`).
