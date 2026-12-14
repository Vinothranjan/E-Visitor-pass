# Phase 4 Deliverable: Role Testing & Verification Report

**Document ID:** `CVMS-P4-TEST-03`  
**Runtime Tested:** Windows 11 · XAMPP PHP `8.3.37` (CLI, x64 ZTS)  
**Test Suite:** [Phase4AuthRoleTest.php](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/tests/Phase4AuthRoleTest.php)

---

## 1. Execution Scope & Environment Transparency

| Check Type | Execution Status | Exact Environment Scope |
| :--- | :---: | :--- |
| **PHP Syntax Lint (`php -l`)** | **40 / 40 Passed (`0` errors)** | Executed against all `.php` files in `config/`, `src/`, `scripts/`, `public/`, and `tests/` using `C:\xampp\php\php.exe`. |
| **PHP `pdo_pgsql` Driver Load Check** | **Loaded cleanly via CLI** | Verified `php_pdo_pgsql.dll` and `libpq.dll` load under PHP 8.3.37 (`-d extension=pdo_pgsql`); currently `;extension=pdo_pgsql` remains commented out in `C:\xampp\php\php.ini`. |
| **PHP `password_algos()` Check** | **Verified** | Confirmed `2y`, `argon2i`, and `argon2id` are natively supported. |
| **5-Role Auth, RBAC & Workflow Integration Tests** | **47 / 47 Passed (`0` failed)** | Executed via `Phase4AuthRoleTest.php` using an isolated **in-memory SQLite PDO schema mirror** because PostgreSQL Server is not yet installed/listening on port `5432` on this host. |
| **Live PostgreSQL (`evisitor_db`) Execution** | **Pending Host PostgreSQL Setup** | Production code targets `pgsql` (`Database::connect`), awaiting PostgreSQL Server installation, `extension=pdo_pgsql` enablement in `php.ini`, and `schema.sql` execution. |

---

## 2. Independent Role Test Matrix (Observed `47 / 47` Assertions)

### Role 1: `PUBLIC_VISITOR` (6 Assertions Passed)
- Resolves unauthenticated public session context (`is_authenticated = false`, `roles = ['PUBLIC_VISITOR']`).
- Holds `public.portal.access` strictly; holds zero administrative/staff permissions.
- Blocked (`401 AuthException`) from Admin and Police protected pages.

### Role 2: `SUPER_ADMIN` (4 Assertions Passed)
- Authenticates via Admin Login portal (`PORTAL_ADMIN`) using Argon2id hash.
- Holds `admin.accounts.manage` and all platform permissions.
- Creates operational `ADMIN` accounts via `SuperAdminService::createAdminAccount`.
- Session cleared cleanly on logout (`AuthService::logout`).

### Role 3: `ADMIN` (4 Assertions Passed)
- Blocked (`403 PORTAL_ROLE_MISMATCH`) when attempting to authenticate on the Police Login portal.
- Authenticates cleanly on Admin Login portal; holds operational Admin permissions (`admin.dashboard.view`, `admin.police.manage`, `admin.employee.manage`, `admin.document.manage`, `admin.audit.view`).
- Does NOT hold `admin.accounts.manage` and receives HTTP `403` on Super Admin protected routes (`public/admin/super-admin.php`).

### Role 4: `POLICE` (7 Assertions Passed)
- Registration (`M-8`) initializes `account_status = 'PENDING_VERIFICATION'` (no automatic activation).
- Pending officer login blocked (`403`); rejected officer login remains permanently blocked (`403`).
- Admin approval (`M-19`) transitions officer to `ACTIVE` and records decision in `account_verifications` + `audit_logs`.
- Approved officer logs into Police Portal, accesses `gate.scan.execute` / `gate.history.view_self`, and is blocked (`403`) from Admin routes.
- Mid-shift Admin suspension (`SUSPEND`) immediately invalidates the active Police session on next validation check.

### Role 5: `EMPLOYEE` (10 Assertions Passed)
- Registration (`M-18`) rejects missing original organizational authorization document (`InvalidArgumentException`).
- `DocumentVault` rejects spoofed non-image magic bytes (`MZ` disguised as `.jpg`).
- Valid PNG/PDF upload persists non-webroot vault metadata + SHA-256 checksum and sets `PENDING_VERIFICATION`.
- Pending employee login blocked (`403`).
- Admin approval blocked unless `originalDocVerified === true` (manual original doc verification mandate); Admin document stream writes `document_access_logs` and resolves vault file outside `public/`.
- Approved Employee logs in via `PORTAL_EMPLOYEE`, accesses approved functions (`employee.portal.access`, `employee.profile.view`), and is blocked (`403`) from Police QR Scanner and Admin Dashboard.

### Security, Sessions, Password Reset & Audit Invariants (12 Assertions Passed + 4 Hash Checks)
- Weak password complexity rejected; Argon2id (`$argon2id$`) verified.
- CSRF middleware validates valid tokens and rejects forged tokens (`403`).
- `PasswordResetService` ignores `REJECTED` accounts without emitting tokens, issues single-use token for `ACTIVE` employee, resets password, blocks token reuse, and allows login with new password.
- Idle session expiration (`> 30` minutes inactivity) automatically destroys session.
- Brute-force lockout (`423 Locked`) triggers after 5 failed password attempts.
- `audit_logs` captured 35 security/governance events during test run and rejected `DELETE` via DB trigger.

---

## 3. Enabling Live PostgreSQL Execution on Windows 11 XAMPP

Once PostgreSQL Server is installed on Windows 11:
1. Enable `extension=pdo_pgsql` and `extension=pgsql` in `C:\xampp\php\php.ini` (and restart Apache in XAMPP).
2. Create `evisitor_db` in pgAdmin / `psql` and apply [schema.sql](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/database/schema.sql).
3. Copy [config/.env.example](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/config/.env.example) to `config/.env` with your PostgreSQL credentials.
4. Seed the initial Super Admin via CLI:
   `C:\xampp\php\php.exe scripts/seed_super_admin.php --name="Chief Admin" --id="SADM-001" --email="superadmin@court.gov.in"`
5. Re-run `CVMS_TEST_DRIVER=pgsql C:\xampp\php\php.exe tests/Phase4AuthRoleTest.php` against a test database to verify live PostgreSQL execution.
