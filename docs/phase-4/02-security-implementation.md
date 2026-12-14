# Phase 4 Deliverable: Security Implementation Documentation

**Document ID:** `CVMS-P4-SEC-02`

---

## 1. Security Controls Implemented

1. **Password Security (`PasswordHasher.php`):**
   - Enforces minimum 8 characters with uppercase, lowercase, numeric, and special character requirements.
   - Uses `PASSWORD_ARGON2ID` (`argon2id` verified available in XAMPP PHP 8.3.37) with automatic `password_needs_rehash` upgrades on login.
   - Executes constant-time `verifyDummy()` when an unknown identifier is submitted to eliminate timing-based user enumeration.
2. **Prepared SQL Statements (`Database.php`):**
   - `PDO::ATTR_EMULATE_PREPARES => false` ensures true PostgreSQL server-side prepared statements with explicit UUID/INET/JSONB typing across every query.
3. **Session Hardening & Mid-Shift Revocation (`SessionManager.php`):**
   - Configures `session.use_strict_mode=1`, `session.use_only_cookies=1`, `HttpOnly=true`, `SameSite=Lax`, and `Secure` over HTTPS.
   - Calls `session_regenerate_id(true)` upon login and rotates CSRF tokens.
   - Stores only SHA-256 `session_token_hash` in PostgreSQL `user_sessions`.
   - Checks live `users.account_status == 'ACTIVE'`, `session_version`, `revoked_at`, idle timeout, and absolute timeout on every protected request so Admin suspension immediately terminates active sessions.
4. **CSRF & XSS Defense (`Csrf.php`, `Security.php`):**
   - All state-changing POST routes validate session-bound 256-bit `random_bytes` CSRF tokens via `hash_equals()`.
   - Logout (`/auth/logout.php`) rejects HTTP `GET` (`405`) and requires POST + valid CSRF token.
   - All dynamic outputs pass through `Security::escape()` (`htmlspecialchars` UTF-8 `ENT_QUOTES`).
   - Strict CSP (`script-src 'self'; frame-ancestors 'none'`), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, and `Cache-Control: no-store` headers applied globally.
5. **Brute-Force & Rate Limiting (`RateLimiter.php`, `AuthService.php`):**
   - Tracks per-user `failed_login_attempts` -> locks account (`423 Locked`) after configurable threshold (`auth.max_failed_logins = 5`).
   - Tracks per-IP rate buckets in `security_rate_limits` (`429 Too Many Requests`).
6. **Non-Webroot Document Vault (`DocumentVault.php`):**
   - Employee organizational authorization documents and optional Police ID documents are validated via `finfo` MIME magic bytes, raster `getimagesize` / `%PDF-` header validation, and byte-size cap, then stored under UUID filenames in `storage/vault/` outside `public/`.
   - Accessed solely through `/admin/document-stream.php` gated by `ADMIN`/`SUPER_ADMIN` RBAC, SHA-256 verification, and logged in both `document_access_logs` and `audit_logs`.
7. **Immutable Audit Logging (`AuditLogger.php`):**
   - Logs logins, login failures, account lockouts, logouts, password resets, Police/Employee registrations, approvals/rejections/suspensions, Super Admin actions, CSRF denials, and unauthorized role access attempts (`403`).
