# Deliverable 10: Backend Workflow

**Document ID:** `CVMS-P1-DEL-10`  
**Covered Modules:** `M-23`, `M-24`, `M-25`, `M-26`, `M-27`, `M-28` (+ `M-21` & `M-22` integration)

---

## 1. Backend Request Lifecycle & Security Pipeline (`M-23`, `M-28`)

```mermaid
flowchart LR
    REQ["Incoming HTTP Request"] --> HDR["M-28: Apply Security Headers & Global Exception Handler"]
    HDR --> RL["M-23: Rate Limiter"]
    RL --> AUTH{"Protected Route?"}
    AUTH -->|"Public"| CSRF{"State-Changing Method?"}
    AUTH -->|"Staff Portal"| SESS["M-23: Verify Session + Live DB ACTIVE Status + RBAC"]
    SESS -->|"Invalid / Suspended"| ERR401["401/403 + M-21 Security Audit Log"]
    SESS -->|"Authorized"| CSRF
    CSRF -->|"POST/PUT/PATCH/DELETE"| CHK["Validate Session CSRF Token via hash_equals"]
    CSRF -->|"GET"| CTRL["Execute Domain Controller & Validator"]
    CHK -->|"Valid"| CTRL
    CHK -->|"Invalid"| ERR403["403 CSRF Rejected + M-21 Log"]
    CTRL --> TX["M-28: Parameterized PDO + ACID Transaction"]
```

---

## 2. Core Engine Pipelines

### 2.1 CNR Case Data Integration Pipeline (`M-24` -> `M-3`)
1. Visitor inputs CNR in `M-3` -> AJAX `POST /api/case/lookup` hits rate-limited endpoint (`M-23`).
2. `M-24` validates CNR syntax, checks `M-22` integration toggle, and invokes authorized court endpoint over HTTPS with strict timeout (`<= 5s`).
3. **Branch A — Official Record Retrieved:**
   - Cache official case snapshot server-side (bound to session + lookup token) and set `is_officially_verified = true`.
   - For `Case hearing` submission, backend re-validates `requested_visit_date == official_hearing_date` directly against the server-held official snapshot.
4. **Branch B — CNR Not Found (`404` while integration online):**
   - Return `CASE_NOT_FOUND` cleanly; do NOT unlock manual fallback (`Q-013`).
5. **Branch C — Integration Unavailable / Timeout / 5xx:**
   - Record outage telemetry in `integration_health_logs` (alerts `M-13` if recurring).
   - Signal `SERVICE_UNAVAILABLE` so `M-3` exposes manual-entry fallback with `is_officially_verified = false` permanently enforced in PostgreSQL.

### 2.2 Document Upload, Security Vault & OCR Pipeline (`M-5` -> `M-25` -> `M-28`)
1. Multipart upload hits staging handler (`M-5`).
2. `M-28` validates byte size, inspects magic bytes via `finfo`, validates raster image decoding, generates UUID staging key outside Apache `htdocs`, and computes `SHA-256`.
3. `M-25` preprocesses image safely, invokes OCR engine with bounded timeout (`<= 15s`), and **immediately runs 12-digit Aadhaar detection/masking**.
   - If unmasked Aadhaar detected -> applies `M-22`/`Q-018` rule (reject upload with masking instruction OR auto-redact before persistence).
   - If OCR fails/low confidence -> sets `ocr_status = FAILED/PARTIAL` without blocking registration.
4. Returns masked preview fields (`is_authenticity_proof = false`) to `M-5` for user review & correction.
5. On final `M-3`/`M-4` commit, PostgreSQL transaction moves document metadata from staging to permanent vault (`supporting_documents` + `ocr_extractions`) storing diff of user-modified fields.

### 2.3 Pass Generation & Atomic Gate QR Engine (`M-6` -> `M-26` -> `M-28`)
1. **Generation Trigger (`M-6`):**
   - Evaluates configurable `M-22` rules (auto-pass post validation OR post `M-14` Admin approval).
   - `M-26` generates opaque payload `CVMS1.<uuid>.<hmac_sha256>` (zero PII inside QR) and renders QR PNG/SVG.
   - Commits `visitor_passes` idempotently (`UNIQUE` guard per application).
2. **Gate Validation & Movement State Machine (`M-9` -> `M-10` / `M-11`):**
   - Scan inspection (`M-9`): Validates HMAC signature via `hash_equals`, checks `pass_status != CANCELLED`, verifies visit date/window (`M-22`), checks `campus_movements` for open `IN`.
   - Failed validation writes `scan_logs` (`REJECTED`) immediately.
   - Entry confirmation (`M-10`) / Exit confirmation (`M-11`):
     - Begins PostgreSQL transaction + `SELECT ... FOR UPDATE` on `visitor_passes` / open `campus_movements`.
     - Re-verifies pass state and open `IN` existence inside lock.
     - Unique partial index `(pass_id) WHERE exit_at IS NULL` guarantees PostgreSQL blocks concurrent double `IN` even under race conditions.
     - Commits `IN` or closes `OUT` + writes `scan_logs` atomically.

### 2.4 Non-Blocking Notification Pipeline (`M-27`)
1. Triggering modules (`M-3`, `M-4`, `M-6`, `M-8`, `M-14`, `M-18`, `M-19`) write/commit primary DB state first, then enqueue notification event into `notification_logs` (`QUEUED`).
2. `NotificationService` renders sanitized templates (preventing SMTP CRLF injection, never attaching raw ID scans or unmasked Aadhaar), calls SMTP/SMS adapter with short timeout, and marks `SENT` or `FAILED` (for bounded retry) without ever rolling back the originating approval or pass issuance.

### 2.5 Audit Persistence & Governance (`M-21`, `M-28`)
1. Transactional mutations (`M-15` manual occupancy correction, `M-14`/`M-18`/`M-19` approvals, `M-22` config updates) invoke `AuditLogger::logTransactional()` on the **same PDO transaction**, guaranteeing zero unaudited mutations.
2. Security failures (`401`/`403`/failed scans) invoke `AuditLogger::logStandalone()` so aborted requests still leave permanent audit records.
3. PostgreSQL enforces `REVOKE UPDATE, DELETE ON audit_logs FROM cvms_app`.
