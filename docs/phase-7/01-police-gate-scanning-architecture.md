# Phase 7: Police QR Scanning & Entry/Exit Verification Architecture

**Project:** Court Visitor Management System (CVMS)  
**Modules Covered:** `M-8` (Police Dashboard & Active Gate Selection), `M-9` (QR Scanner), `M-10` (Entry Verification), `M-11` (Exit Verification), `M-12` (Police Scan History), plus Admin `M-13` (Dashboard KPIs), `M-15` (Live Campus Occupancy & Audited Corrections), `M-16` (All-Officer Scan Histories & Movement Ledger), and `M-21` / `M-26` integration.  
**Scope Constraint:** Campus-level entry and exit tracking only (no courtroom or internal floor tracking).

---

## 1. Architecture & Component Inventory

### Backend Services & Container Wiring (`src/bootstrap.php`)
- **`Cvms\Gate\GateScanService`** (`src/Gate/GateScanService.php`, container key `'gateScan'`):
  - `inspectScan(array $officerUser, string $rawTokenOrPassNo, string $inputMode = 'CAMERA'): array`
  - `confirmEntry(array $officerUser, string $inspectionNonce, bool $identityVerified, string $remarks = ''): array`
  - `rejectEntryIdentityMismatch(array $officerUser, string $inspectionNonce, string $reason): array`
  - `confirmExit(array $officerUser, string $inspectionNonce, bool $identityVerified, string $remarks = ''): array`
  - `flagExitDiscrepancy(array $officerUser, string $inspectionNonce, string $reason): array`
- **`Cvms\Gate\ScanHistoryService`** (`src/Gate/ScanHistoryService.php`, container key `'scanHistory'`):
  - `getOfficerScanHistory(array $officerUser, array $filters = []): array` (`M-12` strict single-officer scope)
  - `getAdminAllScanHistories(array $filters = []): array` (`M-16` cross-officer view)
  - `listPoliceOfficersForFilter(): array`, `listActiveGates(): array`
  - `getLiveCampusOccupancy(array $filters = []): array` (`M-15` live roster where `exit_at IS NULL AND movement_status = 'INSIDE'`)
  - `recordAuthorizedExitCorrection(array $adminUser, string $movementId, string $reasonCode, string $justification, string $correctedExitIso): array` (`M-15` audited closure)
  - `getMovementLedger(array $filters = []): array` (`M-16`)
  - `getGateDashboardStats(?string $scopedOfficerId = null): array` (`M-8` & `M-13`)

### Police Portal UI & API Endpoints (`public/police/`)
- `public/police/dashboard.php` — `M-8` Police Duty Workstation with active gate switcher (`SessionManager::setActiveGate()`), own-officer KPIs, and recent scans table.
- `public/police/scanner.php` + `public/assets/js/police.js` — `M-9` / `M-10` / `M-11` Gate Scanning Console (strictly CSP-compliant external vanilla JS; zero inline scripts/handlers).
- `public/police/api-scan-inspect.php` — `POST` endpoint requiring `POLICE` role (`gate.scan.execute`) and valid CSRF token; delegates to `GateScanService::inspectScan()`.
- `public/police/api-gate-confirm.php` — `POST` endpoint requiring `POLICE` role (`gate.entry.confirm` for `CONFIRM_IN`/`REJECT_ENTRY`, `gate.exit.confirm` for `CONFIRM_OUT`/`FLAG_DISCREPANCY`) and valid CSRF token; returns HTTP `409` on duplicate/conflict.
- `public/police/scan-history.php` — `M-12` officer-scoped personal scan activity log with filters (`date_from`, `date_to`, `outcome`, `action`, `q`).

### Admin Portal Integration (`public/admin/`) & Shared Layout
- `src/Core/Layout.php` — Adds `renderPoliceHeader()` and Admin sidebar links for `Live Occupancy (M-15)` and `Movements & Police Scans (M-16)`.
- `public/admin/dashboard.php` — Adds `Live Campus Occupancy (M-15)` and `Total Gate Scans (M-16)` KPI cards.
- `public/admin/occupancy.php` — `M-15` Live inside roster and audited missing-OUT correction form requiring `admin.occupancy.monitor` / `admin.occupancy.correct`.
- `public/admin/scan-history.php` — `M-16` tabbed interface for **All Police Officers Scan History** and **Campus Entry & Exit Movement Ledger** (`admin.records.view_all`).

---

## 2. Police Verification, Scanning & Movement Workflows

### A. Police Account Gating (`M-8`)
- Police self-registration (`public/police/register.php`) creates `PENDING_VERIFICATION` accounts; login is blocked until Admin approval (`StaffApprovalService::reviewPoliceAccount()`).
- Suspending an active officer immediately invalidates their active DB sessions (`user_sessions`).
- All Police endpoints reject Admins, Employees, and Public Visitors with HTTP `401`/`403` (`AuthMiddleware::requireAccess()`).

### B. QR & Manual Pass Validation (`M-9` / `M-26`)
1. Officer captures QR payload via device camera (`navigator.mediaDevices.getUserMedia` + `BarcodeDetector({ formats: ['qr_code'] })`), USB hardware 2D scanner input, or Pass Number fallback (`CVP-YYYYMMDD-NNNNNN`).
2. **Camera Privacy & Origin Security:** Video frames stay strictly in browser memory (`<video>` element); zero frames, screenshots, or camera streams are transmitted or persisted on the server. When `getUserMedia` is denied (`NotAllowedError` / `PermissionDeniedError`) or unavailable (including non-HTTPS non-localhost origins or browsers without `BarcodeDetector`), `police.js` displays guidance cleanly and keeps the USB scanner / Pass Number input active.
3. `GateScanService::inspectScan()` verifies:
   - HMAC signature via `QrTokenService::verifyTokenPayload()` (tampered tokens log `INVALID_QR_SIGNATURE` and return `REJECTED`).
   - Status against `visitor_passes.pass_status` and `visitor_applications.workflow_status` (`CANCELLED`/`REVOKED` -> `PASS_CANCELLED`; `USED`/`COMPLETED` -> `ALREADY_EXITED`; `EXPIRED` -> `PASS_EXPIRED`).
   - Validity window (`evaluateValidityWindow()`) using full date-anchored `DateTimeImmutable` timestamps (`valid_from_date` / `valid_from_time` with configurable `pass.entry_grace_minutes` without midnight wrap-around bugs) -> rejects with `INVALID_VISIT_DATE`, `OUTSIDE_VALID_HOURS`, or `PASS_EXPIRED`.
4. **Same QR State Derivation:** Queries `campus_movements` for `exit_at IS NULL`:
   - No open movement (and visitor holds no other open pass via `findOpenMovementForPerson()`) -> `ELIGIBLE_FOR_IN` (`IN`).
   - Open movement exists for the pass -> `ELIGIBLE_FOR_OUT` (`OUT`) with entry timestamp, gate, and elapsed duration.
5. **Single-Use Inspection Nonce:** On valid inspection, issues a 32-hex-char session nonce in `$_SESSION['_cvms_gate_inspections']` (600-second TTL, bound to `officer_user_id`, `pass_id`, and derived `direction`).

### C. Identity Verification & Transactional Gate Confirmation (`M-10` & `M-11`)
- Scanning a QR code alone **never** records `IN` or `OUT`.
- Officer must verify the visitor's physical Government Photo ID against the displayed pass dossier and check `#chk-id-verified` (`identity_verified = true`).
- Inside `$this->db->transaction(...)`:
  - Acquires row lock on `visitor_passes` (`SELECT ... FOR UPDATE` on PostgreSQL via `$db->forUpdate()`).
  - Re-validates status, date/time window, and open movement state before inserting/updating `campus_movements`.
  - If two officers race simultaneously (`IN` or `OUT`), the second transaction detects the existing/closed state (or DB partial unique index `uq_open_mov_pass` / `uq_open_mov_person`), throws HTTP `409`, rolls back the conflicting movement, and records a `FAILED` telemetry row in `scan_logs` *after* rollback (`DUPLICATE_IN_PREVENTED` / `DUPLICATE_OUT_PREVENTED`) so failed scans are never lost.
  - On `confirmExit()`, reads `$pass['allow_reentry']`: default `false` transitions pass to `COMPLETED` and appends `pass_status_history`; configurable `true` (`pass.allow_same_day_reentry`) keeps pass `ACTIVE` for subsequent same-day entry/exit.
  - Identity rejections (`rejectEntryIdentityMismatch`) and exit discrepancies (`flagExitDiscrepancy`) record `FAILED` `scan_logs` + `audit_logs` (`GATE_SECURITY`) without opening or prematurely closing `campus_movements`.

### D. Scan History Isolation (`M-12` vs `M-16`)
- `ScanHistoryService::getOfficerScanHistory()` always pins `sl.officer_user_id = :oid` from the authenticated session `$officerUser['user_id']`. If any peer `officer_id` query parameter is passed, it writes an `IDOR_SCAN_HISTORY_ATTEMPT` row to `audit_logs` and throws HTTP `403` (`AuthException`).
- `ScanHistoryService::getAdminAllScanHistories()` allows Administrators (`admin.records.view_all`) to query all officers' scan logs and movement pairs.

### E. Live Occupancy & Missing-OUT Integrity (`M-15`)
- Campus occupancy strictly counts `campus_movements` where `exit_at IS NULL AND movement_status = 'INSIDE'`.
- Expired passes inside campus are flagged visually as `OVERSTAY` (`campus.overstay_alert_minutes`) but are **never** automatically marked exited.
- Only an authorized Admin (`admin.occupancy.correct`) can close a missing `OUT` via `recordAuthorizedExitCorrection()`, requiring a reason code, exit timestamp (second-precision `<input type="datetime-local" step="1">`), and mandatory justification (`>= 8` characters), persisting an immutable record in `occupancy_corrections` and `audit_logs` (`MANUAL_OCCUPANCY_EXIT_CORRECTION`).

---

## 3. Security Controls Enforced
- Server-side HMAC-SHA256 verification for QR tokens (zero PII inside QR payload).
- CSRF token validation (`AuthMiddleware::requireCsrf()`) on all `POST` UI actions and JSON scan APIs.
- Prepared parameterized queries (`PDO`) across all gate services.
- Single-use officer-bound inspection nonce preventing replay attacks (`409` on reuse).
- Strict separation between Police (`gate.*`) and Admin (`admin.*`) permissions.
- Immutable append-only `audit_logs` (`DELETE`/`UPDATE` rejected by database triggers).
