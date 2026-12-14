# Phase 4 Deliverable: Authentication Architecture (`M-23`)

**Document ID:** `CVMS-P4-ARCH-01`  
**Modules Implemented / Supported:** `M-23` (Primary), `M-8` (Police Login/Reg), `M-18` (Employee Reg & Manual Approval), `M-19` (Police Approval & Lifecycle), `M-21` (Audit Logs), `M-28` (DB & Security Core)

---

## 1. Architectural Layering

All authentication, role resolution, and staff account governance run exclusively on the server side inside modular PHP 8.3 classes (`src/`) cleanly separated from the Apache webroot (`public/`):

1. **Configuration & Secrets (`config/app.php`, `.env.example`):** Stored outside `public/` to prevent HTTP exposure of PostgreSQL credentials or vault paths.
2. **Core Infrastructure (`src/Core/`):**
   - `Database`: Native `pdo_pgsql` prepared statements (`ATTR_EMULATE_PREPARES => false`), explicit UUID/INET/JSONB casts, and ACID `transaction()` wrapper with `FOR UPDATE` locking.
   - `Security`, `Csrf`, `PasswordHasher`, `RateLimiter`, `AuditLogger`, `DocumentVault`, `SettingsRepository`.
3. **Authentication & RBAC (`src/Auth/`):**
   - `SessionManager`: Hardened cookies (`HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS), `session_regenerate_id(true)` on login, SHA-256 `user_sessions` validation, idle/absolute timeouts, and immediate mid-shift suspension enforcement via live DB `account_status` + `session_version`.
   - `RbacService`: Resolves all **5 roles** (`SUPER_ADMIN`, `ADMIN`, `POLICE`, `EMPLOYEE`, `PUBLIC_VISITOR`) and their database-backed permissions (`roles`, `permissions`, `role_permissions`, `user_roles`).
   - `AuthMiddleware`: Enforces `requireAccess(roles, permission)` and `requireCsrf()` on every protected route, auditing `403` denials automatically.
   - `AuthService` & `PasswordResetService`: Portal-scoped login (`PORTAL_ADMIN`, `PORTAL_POLICE`, `PORTAL_EMPLOYEE`), constant-time unknown-user dummy verification, account-status gating, brute-force lockouts, secure logout, and single-use password reset tokens.
4. **Registration & Approval Services (`src/Staff/`, `src/Admin/`):**
   - `PoliceRegistrationService` (`M-8`): Persists officer registration strictly in `PENDING_VERIFICATION` state.
   - `EmployeeRegistrationService` (`M-18`): Enforces compulsory upload of the original organizational authorization document (`DocumentVault`) and persists account in `PENDING_VERIFICATION`.
   - `StaffApprovalService` (`M-18`, `M-19`): Admin review workflows locking target rows (`FOR UPDATE`), requiring `original_doc_verified = TRUE` prior to Employee approval, supporting rejection with mandatory reason, and revoking active sessions immediately on suspension.
   - `SuperAdminService`: Exclusive `SUPER_ADMIN` workflow creating/managing operational `ADMIN` accounts.

---

## 2. Role Hierarchy & Portal Isolation

| Role Code | Portal Entry | Login Required | Account Activation Gate | Key Capabilities |
| :--- | :--- | :---: | :--- | :--- |
| **`SUPER_ADMIN`** | `/admin/login.php` | Yes | CLI Bootstrap (`seed_super_admin.php`) | All Admin functions + manage `ADMIN` accounts (`admin.accounts.manage`) |
| **`ADMIN`** | `/admin/login.php` | Yes | Created by `SUPER_ADMIN` | Admin Dashboard, Police/Employee approvals, Document stream, Reports/Audit/Settings (blocked from `super-admin.php`) |
| **`POLICE`** | `/police/login.php` | Yes | Admin Approval (`M-19`) | Police Dashboard, active gate selection, QR/IN/OUT/own-history permissions (`M-9`–`M-12` in later phase) |
| **`EMPLOYEE`** | `/employee/login.php` | Yes | Admin Manual Org-Doc Verification (`M-18`) | Approved employee workspace (`employee.portal.access`, `employee.profile.view`) only |
| **`PUBLIC_VISITOR`** | `/index.php`, `/visitor/` | No | Open public capability | Public registration/tracking shell (`public.portal.access`) with zero administrative privileges |
