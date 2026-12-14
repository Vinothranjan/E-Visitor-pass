# Phase 6: Open Decisions, Assumptions & Pending Dependencies

**Document ID:** `CVMS-P6-09`

---

## 1. Decisions Resolved in Phase 6

- **`PM-001` & `PD-001` (Finalized by Phase 6 Master Prompt):** Standard non-approval applications automatically generate visitor passes upon validation (`pass.auto_issue_standard_enabled` default `true`); approval-gated applications generate passes only upon Admin approval (`pass.auto_issue_after_admin_approve` default `true`); rejected applications never receive passes. Unverified manual `CASE_HEARING` requests never auto-issue and cannot be bypassed via Admin approval.
- **No Unapproved Third-Party Libraries Added:** Pure-PHP implementations (`QrMatrixEncoder` for ISO-18004 SVG/PNG QR matrices and `PassPdfRenderer` for PDF 1.4 pass documents) eliminate any unapproved Composer dependency.

---

## 2. Configurable Pending Mentor Policies (Retained via `M-22` `system_settings`)

| ID | Topic | Phase 6 Configurable Implementation |
|---|---|---|
| `PM-002` | Pass validity days & grace buffer | Driven dynamically by `pass.validity_days_default` (`1`), `campus.open_time`, `campus.close_time`, and `pass.entry_grace_minutes` (`15`). |
| `PM-003` | Single visit vs. same-day re-entry | Persisted per pass from `pass.allow_same_day_reentry` (`false`) inside `visitor_passes.allow_reentry` for Phase 7 gate evaluation. |
| `PM-004` | Daily campus pass quota | Evaluated dynamically by `PassGenerationService` using `pass.daily_campus_quota` (`0` = unlimited). |
| `PM-005` | Permitted download formats | Controlled by `pass.download_formats` (`["PDF","PNG_QR","PRINT_HTML"]`). |
| `PM-006` | Re-download & Admin reissue rules | Re-downloads preserve exact pass number & QR token; Admin reissue cancels prior active pass with mandatory audit-logged reason. |
| `PM-007` | Visitor photo on pass | Currently text + masked Gov ID (gate compares against physical ID). |

---

## 3. Incomplete External Dependencies & Environment Limitations

1. **Official Court CNR JSON Data / API (`M-24`):**
   - Unavailable on this host (`CNR_API_URL` and `CNR_API_KEY` empty).
   - `CourtApiCaseLookupAdapter` fails closed to `SERVICE_UNAVAILABLE`. `CASE_HEARING` submissions safely pause in `Verification Pending` without authorizing unverified passes, while `ADVOCATE_VISIT` and `OTHER_LEGITIMATE` operate smoothly via manual fallback tagged `Manual Entry – Unverified`.
2. **PostgreSQL Database Server & `pdo_pgsql`:**
   - Not running locally on `127.0.0.1:5432`. Both [database/schema.sql](../../database/schema.sql) and [003_phase6_passes_tracking.sql](../../database/migrations/003_phase6_passes_tracking.sql) remain ready for execution once PostgreSQL and `extension=pdo_pgsql` are enabled.
3. **External Notification Gateway (`M-27`) & Tesseract Binary (`M-25`):**
   - No live SMTP/SMS credentials or `tesseract.exe` binary exist on this local Windows 11 host; both log status safely (`SKIPPED_DISABLED` / `FAILED`) without disrupting registration, approvals, or pass generation.
4. **Deferred to Phase 7 (`M-8` – `M-12`, Gate Movement Execution):**
   - Live gate QR camera scanning, physical identity confirmation, `IN` / `OUT` transitions (`campus_movements`), `USED` / `COMPLETED` transitions, and Officer scan logs (`scan_logs`) belong to Phase 7 and await your explicit approval to begin.
