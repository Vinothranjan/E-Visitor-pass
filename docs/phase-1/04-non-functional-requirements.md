# Deliverable 4: Non-Functional Requirements Document (NFRD)

**Document ID:** `CVMS-P1-DEL-04`  
**Stack Baseline:** HTML5 / CSS3 / Vanilla JS · PHP (XAMPP on Windows 11) · PostgreSQL / pgAdmin

---

## 1. Performance and Scalability Requirements

| ID | Category | Requirement | Target / Measurement |
| :--- | :--- | :--- | :--- |
| `NFR-PERF-01` | Gate QR Scan Latency | `M-9`/`M-26` QR validation and visitor dossier retrieval must execute with minimal gate queue delay. | `< 1.0 second` at p95 on local LAN/XAMPP server |
| `NFR-PERF-02` | Entry/Exit Commit | `M-10`/`M-11` transactional movement commit and `scan_logs` write. | `< 500 ms` at p95 under concurrent gate load |
| `NFR-PERF-03` | Dashboard & Live Monitoring | `M-13`/`M-15` occupancy queries using partial PostgreSQL indexes (`WHERE exit_at IS NULL`). | `< 1.0 second` load time for up to 10,000 daily visits |
| `NFR-PERF-04` | External Call Bounds | `M-24` CNR lookup and `M-25` OCR processing timeouts must prevent PHP worker thread exhaustion. | `M-24` timeout `<= 5s`; `M-25` timeout `<= 15s` |
| `NFR-PERF-05` | Concurrent Gate Throughput | Support simultaneous scanning across multiple court perimeter gates without race conditions. | Support `>= 20` concurrent gate/admin sessions cleanly |

---

## 2. Security and Data Privacy Requirements

| ID | Category | Requirement | Verification / Control |
| :--- | :--- | :--- | :--- |
| `NFR-SEC-01` | SQL Injection Immunity | 100% of PostgreSQL queries must use native prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`). | Code & static query audit (`M-28`) |
| `NFR-SEC-02` | XSS & Output Escaping | All dynamic text rendered in HTML/DOM/JSON/CSV must be properly context-escaped (`htmlspecialchars` / `textContent`, CSV formula neutralization). | Strict CSP (`script-src 'self'`) + `M-28` |
| `NFR-SEC-03` | CSRF Protection | Every state-changing request across all three portals requires a cryptographically random session-bound CSRF token verified via `hash_equals`. | `M-23` Middleware enforcement |
| `NFR-SEC-04` | Password Storage | Passwords stored solely via `PASSWORD_ARGON2ID` (or `PASSWORD_DEFAULT` bcrypt fallback if Windows PHP build lacks Argon2id). | `M-23` auth verification |
| `NFR-SEC-05` | RBAC & Horizontal Isolation | Server-side RBAC on every route; Police `M-12` strictly enforced to `officer_user_id = current_user`; live DB `account_status` checked per request. | Automated negative RBAC/IDOR tests |
| `NFR-SEC-06` | Aadhaar Privacy Minimization | Avoid storing full 12-digit Aadhaar numbers anywhere in PostgreSQL, OCR JSON outputs, or application logs (`M-4`, `M-5`, `M-25`). | Privacy filter + regex/Verhoeff audit |
| `NFR-SEC-07` | Non-Webroot Document Vault | Uploaded government IDs and Employee authorization docs stored strictly outside Apache `htdocs` using UUID filenames and magic-byte verification. | Filesystem & Apache direct-URL denial test |
| `NFR-SEC-08` | Zero-PII QR Payloads | QR tokens (`M-26`) contain only opaque ID + HMAC-SHA256 signature; scanning QR with a generic phone reveals zero personal or case details. | Payload inspection |
| `NFR-SEC-09` | Tamper-Evident Audit Trail | `audit_logs` (`M-21`) restricted to `INSERT` and `SELECT` only at PostgreSQL privilege level; `UPDATE`/`DELETE` revoked from app user. | PostgreSQL `GRANT` verification (`M-28`) |
| `NFR-SEC-10` | Transport Security | Production deployment requires HTTPS/TLS (especially critical for gate browser WebRTC camera access `Q-053` and credential/document protection). | Apache SSL configuration (`Q-053`) |

---

## 3. Reliability, Availability and Fault Tolerance

| ID | Category | Requirement | Design Guarantee |
| :--- | :--- | :--- | :--- |
| `NFR-REL-01` | Atomic Gate Transitions | `M-10`/`M-11` entry and exit confirmations use PostgreSQL ACID transactions + `FOR UPDATE` + unique partial index to eliminate duplicate scans. | Zero duplicate active `IN` rows possible |
| `NFR-REL-02` | Graceful Integration Degradation | `M-24` (CNR API) outage activates controlled unverified manual fallback in `M-3`; `M-25` (OCR) outage falls back to manual form entry in `M-5`. | Core visitor intake stays operational |
| `NFR-REL-03` | Non-Blocking Notifications | `M-27` email/SMS delivery failures must be logged/queued for retry and never roll back approved passes or account activations. | Decoupled notification execution |
| `NFR-REL-04` | No False Exit Assumption | Missing `OUT` records persist across midnight/restarts until scanned out (`M-11`) or manually corrected by Admin (`M-15` + `M-21`). | Zero automated exit closing jobs |
| `NFR-REL-05` | Error Sanitization | Unhandled PHP/PDO errors never expose file paths, SQL tables, or stack traces to clients; full traces go to protected server logs. | Global exception handler (`M-28`) |

---

## 4. Maintainability and Architectural Compliance

| ID | Category | Requirement | Constraint |
| :--- | :--- | :--- | :--- |
| `NFR-MNT-01` | Approved Tech Stack Only | Strictly HTML5, CSS3, Vanilla JS, PHP, and PostgreSQL without introducing unapproved frameworks or languages. | Phase 1 stack rule |
| `NFR-MNT-02` | Modular Layer Separation | Clear separation of Controllers, Validators, Domain Services (`M-23`..`M-28`), Repositories, and Templates/Views. | Architectural code review |
| `NFR-MNT-03` | Configurable Provisional Logic | `M-6` pass generation rules remain table/config-driven via `M-22` until mentor approval freezes final behavior. | Zero hardcoded `M-6` policy constants |

---

## 5. Compatibility, Usability and Accessibility

| ID | Category | Requirement | Scope |
| :--- | :--- | :--- | :--- |
| `NFR-CMP-01` | Development & Target Runtime | Full compatibility with Windows 11, XAMPP (Apache + PHP), PostgreSQL, and pgAdmin administration. | Windows pathing & `pdo_pgsql` verification |
| `NFR-CMP-02` | Browser Compatibility | Modern Chromium/Edge, Firefox, and mobile Chrome/Safari browsers without proprietary browser plugins. | Standard HTML5/ES6/CSS3 |
| `NFR-CMP-03` | Scanner Hardware Flexibility | `M-9` supports both browser camera QR scanning (WebRTC) and USB handheld 2D barcode scanners in keyboard-wedge mode. | Dual input handler in `M-9` |
| `NFR-USA-01` | Responsive & Accessible UI | WCAG 2.1 AA baseline contrast, semantic HTML5 labels, keyboard navigation, and mobile responsiveness for visitors and gate tablets. | Accessibility checklist |

---

## 6. Backup, Recovery and Data Retention

| ID | Category | Requirement | Policy Dependency |
| :--- | :--- | :--- | :--- |
| `NFR-BAK-01` | Database Backup Readiness | Support consistent automated daily PostgreSQL backups (`pg_dump`) alongside synced backup of the non-webroot document vault (`M-28`). | Confirmed schedule `Q-054` |
| `NFR-RET-01` | Configurable Retention & Audit Preservation | Document binaries subject to configurable retention purge (`M-17`/`M-22`) while preserving audit logs (`M-21`) and anonymized/historical compliance records (`Q-038`, `Q-039`). | Retention period confirmation `Q-038`/`Q-039` |
