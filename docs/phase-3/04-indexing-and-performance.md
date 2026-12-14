# Deliverable 5: Index and Performance Strategy (`evisitor_db`)

**Document ID:** `CVMS-P3-DEL-05`  
**Aligned NFR Targets:**  
- `NFR-PERF-01`: Gate QR scan lookup & verification `< 1.0s` (p95)  
- `NFR-PERF-02`: Atomic `IN`/`OUT` commit + `scan_logs` write `< 500ms` (p95)  
- `NFR-PERF-03`: Dashboard & Live Occupancy `< 1.0s` up to 10,000 daily visits  
- `NFR-PERF-05`: `>= 20` concurrent gate/admin connections with zero conflicting active entries  

---

## 1. Domain-by-Domain Indexing Matrix

Every index in `database/schema.sql` serves either a strict uniqueness invariant or a specific Phase 1/2 query path; redundant/unused indexes are avoided to preserve fast `INSERT`/`UPDATE` write latency at campus gates.

| Query Domain | Index Name(s) | Table & Columns / Predicate | Justification & Performance Impact |
| :--- | :--- | :--- | :--- |
| **Visitor Lookup** | `idx_visitor_persons_mobile`<br>`idx_visitor_persons_name` | `visitor_persons (mobile_number) WHERE mobile_number IS NOT NULL`<br>`visitor_persons (lower(full_name))` | Enables fast Admin search (`M-14`) and `M-7` secondary mobile verification without scanning NULL arrested-litigant rows; case-insensitive prefix search via `lower(full_name)`. |
| **Application Reference Number & Approvals** | *(Auto `UNIQUE` B-tree)*<br>`idx_visitor_apps_approval_queue`<br>`idx_visitor_apps_visit_date_status`<br>`idx_app_status_history_app` | `visitor_applications (reference_number)`<br>`visitor_applications (workflow_status, submitted_at) WHERE requires_admin_approval = TRUE AND workflow_status IN ('SUBMITTED','UNDER_VERIFICATION')`<br>`visitor_applications (requested_visit_date, workflow_status)`<br>`application_status_history (application_id, changed_at ASC)` | `O(log N)` lookup on `M-7` Reference Number tracking; tiny **partial index** keeps Admin Pending Queue (`M-13`/`M-14`) instant regardless of historical table size. |
| **CNR Lookup** | `idx_case_records_cnr`<br>`idx_case_records_unverified` | `case_records (cnr_number) WHERE cnr_number IS NOT NULL`<br>`case_records (created_at DESC) WHERE is_officially_verified = FALSE` | Fast lookup by CNR (`M-14`/`M-20`) and instant triage of manual-fallback unverified entries without indexing verified rows. |
| **Pass Reference & QR Token Lookup** | *(Auto `UNIQUE` B-trees)*<br>`uq_active_pass_per_application`<br>`idx_visitor_passes_valid_dates`<br>`idx_visitor_passes_holder`<br>`idx_pass_downloads_pass` | `visitor_passes (qr_token_hash)`, `(qr_token_id)`, `(pass_number)`<br>`visitor_passes (application_id) WHERE pass_status = 'ACTIVE'`<br>`visitor_passes (valid_from_date, valid_until_date, pass_status)`<br>`visitor_passes (pass_holder_person_id)`<br>`pass_downloads (pass_id, downloaded_at DESC)` | Sub-millisecond B-tree match on gate QR scan (`M-9`/`M-26`) via `qr_token_hash` or manual `pass_number`; partial unique index enforces 1 active pass per application idempotently. |
| **Current Campus Occupancy & Concurrency** | `uq_open_campus_movement_per_pass`<br>`uq_open_campus_movement_per_person`<br>`idx_campus_movements_live_inside` | `campus_movements (pass_id) WHERE exit_at IS NULL`<br>`campus_movements (pass_holder_person_id) WHERE exit_at IS NULL`<br>`campus_movements (entry_at ASC, entry_gate_id) WHERE exit_at IS NULL` | **Core `M-13`/`M-15` optimization:** Only rows currently inside campus (`exit_at IS NULL`) exist in these tiny partial indexes (`~10–500` rows vs. millions of historical visits), making live occupancy counts & overstay checks `< 5ms` while blocking concurrent dual-`IN` scans! |
| **Entry/Exit History & Reports** | `idx_campus_movements_entry_at`<br>`idx_campus_movements_exit_at` | `campus_movements (entry_at DESC)`<br>`campus_movements (exit_at DESC) WHERE exit_at IS NOT NULL` | Accelerates chronological pagination (`M-16`) and date-bounded footfall/stay-duration analytics (`M-20`). |
| **Police Scan History (`M-12` & `M-16`)** | `idx_scan_logs_officer_time`<br>`idx_scan_logs_time_outcome`<br>`idx_scan_logs_pass` | `scan_logs (officer_user_id, scanned_at DESC)`<br>`scan_logs (scanned_at DESC, scan_outcome)`<br>`scan_logs (pass_id) WHERE pass_id IS NOT NULL` | Covers Police self-only shift queries (`WHERE officer_user_id = ? ORDER BY scanned_at DESC`) with an index-only chronological range scan (`M-12`), plus global Admin oversight (`M-16`/`M-20`). |
| **Audit Log Filtering (`M-21`)** | `idx_audit_logs_occurred_at`<br>`idx_audit_logs_category_time`<br>`idx_audit_logs_actor_time`<br>`idx_audit_logs_target` | `audit_logs (occurred_at DESC)`<br>`audit_logs (event_category, occurred_at DESC)`<br>`audit_logs (actor_user_id, occurred_at DESC) WHERE actor_user_id IS NOT NULL`<br>`audit_logs (target_entity_type, target_entity_id)` | Supports high-speed filtering in `M-21` by timeline, category, actor, and target entity without bloated full-JSONB GIN indexes unless future requirements demand JSON body search. |
| **Document Metadata & Queues** | `idx_documents_application`<br>`idx_documents_pending_verify`<br>`idx_doc_access_logs_doc`<br>`idx_ocr_jobs_doc` | `documents (application_id) WHERE application_id IS NOT NULL`<br>`documents (verification_status, uploaded_at) WHERE verification_status = 'PENDING' AND is_purged = FALSE`<br>`document_access_logs (document_id, accessed_at DESC)`<br>`ocr_jobs (document_id, processed_at DESC)` | Fast dossier attachment retrieval (`M-14`/`M-17`), instant pending document review queue, and fast OCR/audit lookup. |
| **Staff Auth & Service Queues** | `idx_user_sessions_active`<br>`idx_police_profiles_pending`<br>`idx_employee_profiles_pending`<br>`idx_notifications_retry` | `user_sessions (user_id, expires_at) WHERE revoked_at IS NULL`<br>`police_profiles (verification_status) WHERE verification_status = 'PENDING_VERIFICATION'`<br>`employee_profiles (verification_status) WHERE verification_status = 'PENDING_VERIFICATION'`<br>`notifications (current_status, next_retry_at) WHERE current_status IN ('QUEUED','FAILED')` | Keeps active session validation, pending staff queues (`M-18`/`M-19`), and retry workers decoupled from archived historical rows. |

---

## 2. Concurrency & Transaction Strategy (`NFR-PERF-05`, `NFR-REL-01`)

1. **Gate Entry (`M-10`) Transaction Sequence:**
   - `BEGIN;`
   - `SELECT pass_id, pass_status, valid_from_date, valid_until_date, valid_from_time, valid_until_time, allow_reentry FROM visitor_passes WHERE qr_token_hash = :hash FOR UPDATE;`
   - Re-verify pass is `ACTIVE`, within valid date/time, and no open `IN` row exists (`SELECT 1 FROM campus_movements WHERE pass_id = :id AND exit_at IS NULL FOR UPDATE;`).
   - `INSERT INTO campus_movements (...)` (backed by unique partial indexes `uq_open_campus_movement_per_pass` & `uq_open_campus_movement_per_person`).
   - `INSERT INTO scan_logs (..., scan_outcome = 'SUCCESS', attempted_action = 'ENTRY_IN')`.
   - `COMMIT;`
   - *Concurrent Collision:* Second request waits on `FOR UPDATE`, observes open row (or catches `SQLSTATE 23505`), rolls back movement, records `scan_outcome = 'FAILED'` (`DUPLICATE_IN_PREVENTED`) in standalone transaction!
2. **Gate Exit (`M-11`) Transaction Sequence:**
   - `BEGIN;` -> Lock open row `SELECT movement_id FROM campus_movements WHERE pass_id = :id AND exit_at IS NULL FOR UPDATE;`
   - Update `exit_at = NOW()`, `exit_gate_id`, `exit_officer_user_id`, `movement_status = 'EXITED'`.
   - If `allow_reentry = FALSE`, update `visitor_passes.pass_status = 'USED'` and append `pass_status_history`.
   - Insert `scan_logs` (`SUCCESS`, `EXIT_OUT`). -> `COMMIT;`
3. **Intentionally Omitted Indexes (Write Preservation):**
   - No `GIN` indexes on `audit_logs.old_state_jsonb` / `new_state_jsonb` or `case_records.official_snapshot_jsonb` (never full-text searched by users; avoids massive write amplification).
   - No duplicate index on `(pass_number)` or `(reference_number)` because PostgreSQL `UNIQUE` constraints already maintain B-tree indexes.
