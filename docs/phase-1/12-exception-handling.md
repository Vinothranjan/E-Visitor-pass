# Deliverable 12: Exception-Handling Documentation

**Document ID:** `CVMS-P1-DEL-12`

---

## 1. Exception Handling Strategy

1. **Fail-Closed for Security & Access (`M-23`, `M-26`, `M-28`):** Authentication, RBAC, CSRF, file safety, and QR validation errors strictly deny access and never fall open.
2. **Graceful Degradation for Convenience Integrations (`M-24`, `M-25`, `M-27`):** Outages in CNR lookup, OCR parsing, or email/SMS gateways degrade cleanly without corrupting data or silently bypassing mandatory verifications.
3. **Zero Information Leakage:** Public and authenticated users receive clear, actionable messages without PHP stack traces, file paths, or PostgreSQL SQL errors.

---

## 2. Comprehensive Exception Catalog (`EX-001` to `EX-018`)

| Exception ID | Category | Trigger Scenario | Modules Involved | System Handling & Recovery Behavior | Logging / Audit |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **`EX-001`** | Case Integration Outage | `M-24` CNR endpoint unreachable, timed out (`>5s`), DNS fail, or HTTP 5xx during `M-3`. | `M-3`, `M-24`, `M-13` | Return `SERVICE_UNAVAILABLE`; unlock **Permitted Manual-Entry Fallback**; lock `is_officially_verified = false`; route `Case hearing` per fallback policy (`Q-013`). | Log latency/error in `integration_health_logs`; surface alert on `M-13`. |
| **`EX-002`** | Invalid / Non-Existent CNR | Integration online, returns `CASE_NOT_FOUND` or invalid CNR format. | `M-3`, `M-24` | Reject submission cleanly with user guidance; do **NOT** unlock manual fallback (`Q-013`). | Log lookup validation failure metric. |
| **`EX-003`** | Hearing Date Mismatch | Visitor selects `Case hearing` date != official scheduled hearing date from `M-24` (or case is `DISPOSED`). | `M-3`, `M-24` | Hard validation rejection (`HTTP 422`); display official scheduled hearing date rule (`BR-008`). | Validation metric only. |
| **`EX-004`** | OCR Engine Failure / Low Confidence | Blurry/skewed upload or OCR binary timeout (`>15s`). | `M-5`, `M-25` | Keep valid uploaded image attached; set `ocr_status = FAILED/PARTIAL`; prompt user to verify/enter fields manually. | Log technical warning in server logs & `ocr_extractions`. |
| **`EX-005`** | Unmasked Aadhaar Uploaded | `M-25` detects full 12-digit Aadhaar digits in upload. | `M-4`, `M-5`, `M-25` | Enforce `M-22`/`Q-018` policy (reject upload asking user to mask first 8 digits OR auto-redact before saving); **never persist unmasked 12 digits**. | Record `unmasked_aadhaar_detected_flag = true` (zero digits logged). |
| **`EX-006`** | Unsafe / Spoofed File Upload | Disallowed MIME magic bytes, polyglot file, oversized file, or corrupt image decode. | `M-5`, `M-18`, `M-28` | Reject immediately (`HTTP 415/400`); purge temporary upload; block submission. | Log security rejection in `M-21` if malicious MIME mismatch detected. |
| **`EX-007`** | Concurrent Double QR Scan (`IN` or `OUT`) | Two gate clicks or scanners submit same QR simultaneously (`M-10`/`M-11`). | `M-9`..`M-11`, `M-26`, `M-28` | PostgreSQL `FOR UPDATE` + unique partial index lets first commit and rejects second (`HTTP 409`); clearly display prior entry/exit timestamp. | Persist `DUPLICATE_SCAN_REJECTED` in `scan_logs`. |
| **`EX-008`** | Invalid / Tampered / Forged QR | Failed HMAC verification or unknown token in `M-9`. | `M-9`, `M-26`, `M-12`, `M-16` | Immediately show red `INVALID PASS` rejection; block `M-10`/`M-11`. | Persist `INVALID_QR` in `scan_logs` + `M-21` security note if repeated. |
| **`EX-009`** | Expired or Admin-Cancelled Pass Scanned | Valid signature, but `valid_date` passed or `pass_status == CANCELLED`. | `M-9`, `M-14`, `M-26` | Block entry (`EXPIRED` / `CANCELLED`), display clear reason (check `Q-032`/`Q-049` edge rule if already inside campus!). | Persist `FAILED` scan record in `scan_logs`. |
| **`EX-010`** | Gate Physical ID Mismatch | Visitor at gate cannot produce matching government ID (`M-10`/`M-11`). | `M-10`, `M-11`, `M-13` | Officer selects `REJECT_IDENTITY_MISMATCH` / `FLAG_DISCREPANCY`; do not open `IN` (or hold exit review); alert Admin. | Persist in `scan_logs` + `M-21` security incident. |
| **`EX-011`** | Missing `OUT` / Overnight Overstay | Visitor has open `IN` past campus closing time (`M-15`). | `M-13`, `M-15` | Highlight prominently as `INSIDE / OVERSTAY`; **never auto-close** (`BR-026`); require Admin manual correction (`M-15`) with reason. | Manual correction commits atomically with `M-21` audit log. |
| **`EX-012`** | Audit Write Failure on Correction | `M-21` insert fails while performing `M-15` manual exit correction or `M-22` config save. | `M-15`, `M-21`, `M-22`, `M-28` | Roll back entire PDO transaction (`HTTP 500`); refuse unaudited state mutation! | Write fallback emergency trace to PHP error log. |
| **`EX-013`** | Concurrent Admin Review Conflict | Two Admins approve/reject the same `M-14`, `M-18`, or `M-19` request simultaneously. | `M-14`, `M-18`, `M-19`, `M-28` | Row lock (`FOR UPDATE`) detects status already changed; return `HTTP 409 Conflict` displaying existing decision actor & timestamp. | First decision audited cleanly; conflict logged. |
| **`EX-014`** | Mid-Shift Staff Account Suspension | Admin suspends a Police officer (`M-19`) or Employee (`M-18`) while logged in. | `M-8`, `M-19`, `M-23` | Live DB `account_status` check on next request returns `401/403`, destroys session, redirects to login with suspension notice. | Log forced session revocation in `M-21`. |
| **`EX-015`** | Unauthorized Access / IDOR Attempt | Police requests another officer's `M-12` scans or Admin URL; or invalid CSRF token. | `M-12`, `M-23`, `M-28` | Immediately deny (`HTTP 403`), zero data leaked. | Write `UNAUTHORIZED_ACCESS_ATTEMPT` to `M-21` standalone. |
| **`EX-016`** | Document File Missing / Hash Mismatch | Vault file missing on disk or `SHA-256` verification mismatch during `M-17` view. | `M-17`, `M-28` | Abort stream (`HTTP 500/404`); notify Admin of storage integrity anomaly. | Critical alert logged in `M-21` & server error log. |
| **`EX-017`** | Notification Gateway Failure | SMTP/SMS outage during `M-27` dispatch after approval/registration. | `M-27`, `M-6`, `M-14`, `M-18`, `M-19` | Do **NOT** roll back committed pass or approval; mark `notification_logs = FAILED` and schedule bounded retry; alert Admin if persistent. | Delivery failure stored in `notification_logs`. |
| **`EX-018`** | PostgreSQL Outage / Vault Disk Full | DB service stopped (`pg_ctl`/Windows service down) or storage partition full. | `M-28`, `M-1`..`M-27` | Catch `PDOException`/IO failure globally; return safe `HTTP 503` maintenance message without leaking DB credentials/paths. | Server file error log (`php_error.log`). |
