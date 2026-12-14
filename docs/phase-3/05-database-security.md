# Deliverable 6: Security and Data Protection Design (`evisitor_db`)

**Document ID:** `CVMS-P3-DEL-06`  
**Scope:** Database-layer enforcement of `M-23`, `M-28`, `NFR-SEC-01` through `NFR-SEC-10`, and privacy compliance (`FD-009`, `BR-014`, `BR-018`, `BR-030`).

---

## 1. Password Storage & Session Security Strategy (`M-23`)

- **Password Storage:** `users.password_hash` stores salted **Argon2id** (`PASSWORD_ARGON2ID`, or `PASSWORD_DEFAULT` bcrypt where Windows PHP builds lack Argon2id) hashes with `CHECK (length(password_hash) >= 40)`. Plaintext passwords are never stored, logged, or passed in SQL queries.
- **Session Revocation:** `user_sessions` persists **only** the SHA-256 hash (`session_token_hash CHAR(64)`) of the PHP session/bearer cookie—not the raw secret cookie! Combined with `users.session_version` and live `account_status` checks, suspending a Police officer (`M-19`) or Employee (`M-18`) invalidates active gate/admin sessions immediately.
- **Brute-Force Protection:** `users.failed_login_attempts`, `users.locked_until`, and `security_rate_limits` enforce account and IP throttling cleanly.

---

## 2. Role & Permission Enforcement (`M-12`, `M-16`, `M-23`)

- **Normalized RBAC Model:** `roles`, `permissions`, `role_permissions`, and `user_roles` cleanly separate role verification from application code.
- **Strict Horizontal Data Isolation (`M-12` vs `M-16`):**
  - Police queries against `scan_logs` MUST bind `WHERE officer_user_id = :authenticated_user_id` derived solely from the server-verified `user_sessions` row.
  - Admin queries (`M-16`) require verified `ADMIN` role permission `admin.records.view_all` to view all officers' `scan_logs`.
- **SQL Injection Defense:** All backend queries execute exclusively via PostgreSQL native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`).

---

## 3. Sensitive Data Minimization & Aadhaar Privacy (`BR-014`, `NFR-SEC-06`)

1. **Zero Full Aadhaar Retention:**
   - The schema contains **no column** for a full 12-digit Aadhaar number.
   - `visitor_persons.gov_id_masked_number` and `ocr_jobs.extracted_masked_id` accept masked representations only (`XXXX-XXXX-4821`).
   - **Database Trigger Enforcement (`fn_enforce_aadhaar_masking`):** Automatically blocks any `INSERT` or `UPDATE` attempting to write a 12-digit numeric Aadhaar pattern (`[0-9]{4}[[:space:]-]?[0-9]{4}[[:space:]-]?[0-9]{4}`) into Aadhaar-masked identity rows or OCR extracted ID fields.
2. **OCR Non-Authenticity Constraint:** `ocr_jobs.is_authenticity_proof` carries `CHECK (is_authenticity_proof = FALSE)`, enforcing at the schema level that OCR results can never be treated as proof of authenticity.
3. **Unverified Manual Case Protection:** `case_records.chk_case_official_verification_integrity` prevents `is_officially_verified = TRUE` unless `lookup_outcome = 'FOUND_VERIFIED'` and an official `official_snapshot_jsonb` is attached.

---

## 4. Secure Non-Webroot Document Storage References (`M-5`, `M-17`, `M-28`)

- **No Binaries in Ordinary DB Fields:** `documents` stores strictly metadata (`storage_relative_path`, `mime_type`, `file_size_bytes`, `sha256_checksum`). Actual uploaded image/PDF binaries reside outside Apache `htdocs` (e.g., `C:\cvms_vault\...`) under randomized UUID filenames.
- **Integrity & Access Governance:** On retrieval (`M-17`), PHP verifies SHA-256 against `documents.sha256_checksum` and writes an immutable record to `document_access_logs` (plus `audit_logs` on verify/purge).

---

## 5. Zero-PII QR Token Storage (`M-6`, `M-26`, `NFR-SEC-08`)

- **QR Payload Design:** The QR code encodes strictly an opaque token structure (`CVMS1.<qr_token_id>.<hmac_sha256>`) containing **zero personal information, zero Aadhaar data, and zero case details**.
- **Hash-Only Lookup:** `visitor_passes` indexes `qr_token_hash` (`SHA-256` of the signed payload) and `qr_token_id` (`UUID`). Even a read-only leak of `visitor_passes` does not reveal raw HMAC signing keys or reconstructible QR strings.

---

## 6. Audit Log Immutability & PostgreSQL User Privileges (`M-21`, `M-28`)

1. **Privilege Separation (Recommended PostgreSQL Roles):**
   - `cvms_owner` *(Schema Owner — pgAdmin / migrations ONLY, never used by PHP runtime)*: Owns tables, indexes, triggers, and DDL migrations.
   - `cvms_app` *(PHP Application Runtime Role — least privilege)*:
     - `GRANT SELECT, INSERT, UPDATE, DELETE` on mutable operational tables (`users`, `user_sessions`, `visitor_applications`, `visitor_passes`, `campus_movements`, `documents`, `notifications`, `security_rate_limits`, etc.).
     - **Append-Only Restriction:** `REVOKE UPDATE, DELETE, TRUNCATE ON audit_logs, scan_logs, occupancy_corrections, document_access_logs FROM cvms_app;` (`GRANT SELECT, INSERT` only!).
     - **Sequence Grants:** `GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO cvms_app;`.
2. **Engine-Level Trigger Defense:** Even if an administrator accidentally queries as an elevated role, `fn_prevent_immutable_mutation()` (`BEFORE UPDATE OR DELETE`) rejects any mutation on `audit_logs`, `scan_logs`, `occupancy_corrections`, and `document_access_logs`.
3. **Locked Settings Guard:** `fn_protect_locked_system_settings()` rejects any attempt to modify finalized compliance keys (`is_locked_finalized = TRUE`) such as `campus.never_auto_close_missing_out` or `campus.court_observer_admin_gate`.

---

## 7. Data Retention, Backup & Recovery Considerations (`NFR-BAK-01`, `Q-038`, `Q-039`, `Q-054`)

- **Document Binary Purge Without Destroying Audit History:** When visitor ID document retention expires (`doc.visitor_retention_days` in `system_settings`), the retention job deletes the physical file from the non-webroot vault and updates `documents.is_purged = TRUE, purged_at = NOW()` while preserving `documents` metadata, `visitor_applications`, `campus_movements`, and `audit_logs` intact (`Q-039`). Active unclosed `IN` movements and staff authorization documents (`employee_profiles`, `police_profiles`) are excluded from auto-purge.
- **Synchronized Backup Strategy:** Automated daily `pg_dump -Fc -f evisitor_db_YYYYMMDD.dump evisitor_db` paired with synchronized incremental backup of the non-webroot document vault directory (`C:\cvms_vault\`), encrypted at rest and verified periodically via restore tests in `pgAdmin` / `pg_restore`.
