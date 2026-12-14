# Phase 6: Security & Validation Architecture

**Document ID:** `CVMS-P6-07`  
**Modules:** `M-6`, `M-7`, `M-14`, `M-23`, `M-26`, `M-28`

---

## 1. Threat Mitigations Implemented

| Threat Vector | Control Implemented | Files |
|---|---|---|
| **Unauthenticated / Direct Pass Generation** | Zero HTTP endpoint triggers pass minting directly; `PassGenerationService::issuePassWithinTransaction()` runs strictly inside trusted registration or Admin-approved server transactions. | `VisitorRegistrationService.php`, `VisitorApprovalService.php`, `PassGenerationService.php` |
| **IDOR / Unauthorized Pass Viewing or Download** | `pass-view.php` & `pass-download.php` enforce strict server-side check (`isPassAuthorizedInSession($passId)` granted only to the originating registration session or verified `M-7` session, OR Admin RBAC `admin.visitor.manage`), returning HTTP `403` otherwise. | `pass-view.php`, `pass-download.php`, `PassGenerationService.php` |
| **PII Leakage in QR Codes** | QR payload (`CVMS1.<qr_token_id>.<hmac>`) encodes strictly opaque UUID + HMAC-SHA256 tag. Visitor name, mobile, Aadhaar, address, and case info never enter QR bytes. | `QrTokenService.php` |
| **QR Token Tampering / Spoofing** | Constant-time `hash_equals` HMAC validation (`M-26`); DB stores only `SHA-256` hash (`qr_token_hash`), and HMAC key lives outside webroot (`QR_HMAC_SECRET` / `storage/.qr_secret.key`). | `QrTokenService.php`, `config/app.php`, `storage/.htaccess` |
| **Duplicate / Concurrent Active Passes** | PostgreSQL `FOR UPDATE` lock on `visitor_applications` + partial unique index `uq_active_pass_per_application` (`WHERE pass_status = 'ACTIVE'`) serialize double-clicks and parallel approvals. | `PassGenerationService.php`, `schema.sql` |
| **Manual Hearing Date Bypass** | Both `VisitorRegistrationService` and `VisitorApprovalService::approveApplication()` / `PassGenerationService` refuse `CASE_HEARING` pass issuance unless `case_records.is_officially_verified = TRUE` and `official_hearing_date === requested_visit_date`. Admin cannot flip `is_officially_verified`. | `PassGenerationService.php`, `VisitorApprovalService.php` |
| **M-7 Enumeration & Internal Note Exposure** | Non-sequential CSPRNG Reference Numbers + Mobile Match + IP rate limit (`TRACKING_M7`: 25/300s); `ApplicationTrackingService` never queries or returns `internal_admin_notes`. | `ApplicationTrackingService.php`, `VisitorRegistrationService.php` |
| **CSRF & XSS** | State-changing POST endpoints validate `Csrf::verify()`; all HTML outputs escape via `Security::escape()`; external JS only (`0` inline scripts matching CSP `script-src 'self'`). | `track.php`, `visitors.php`, `visitor-detail.php`, `visitor.js` |
| **Immutable Audit Logging** | Approvals, rejections, CNR re-checks, pass issuances, pass revocations, and reissues record immutable entries into `audit_logs`. | `AuditLogger.php`, `VisitorApprovalService.php`, `PassGenerationService.php` |
