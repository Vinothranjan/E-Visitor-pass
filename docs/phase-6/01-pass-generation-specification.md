# Phase 6: Module M-6 Visitor Pass Generation Specification

**Document ID:** `CVMS-P6-01`  
**Modules Covered:** `M-6` (Visitor Pass Generation), `M-26` (QR Engine), `M-27` (Notifications), `M-14` (Admin Oversight), `M-22` (Configurable Policies)

---

## 1. Objective & Scope

`M-6` (`PassGenerationService`) generates, persists, renders, and delivers campus-level Visitor Entry Passes containing an opaque cryptographically signed QR code (`M-26`) once an application satisfies all mandatory validation and any required Admin approval conditions. Passes govern court campus perimeter entry (`IN`) and exit (`OUT`) only — never intra-campus courtroom movement.

---

## 2. Finalized Issuance Rules (`FD` / `M-6`)

1. **Standard Non-Approval Applications (`AUTO_VALIDATED`):**
   - Applies to validated applications where `requires_admin_approval = FALSE` (`ADVOCATE_VISIT`, `OTHER_LEGITIMATE`, officially verified `CASE_HEARING`, `OTHERS_WITNESS`, `OTHERS_WITNESS_COMPANION`, `OTHERS_POLICE`, `OTHERS_COURT_ATTENDEE`).
   - Immediately upon ACID commit in `VisitorRegistrationService`, when `system_settings['pass.auto_issue_standard_enabled'] = true`, the backend invokes `PassGenerationService::issuePassWithinTransaction($appId, 'AUTO_VALIDATED')`.
   - Advances `visitor_applications.workflow_status` from `APPROVED` to `PASS_GENERATED` and authorizes the originating browser session to view/download the pass immediately.

2. **Approval-Required Applications (`ADMIN_APPROVED`):**
   - Applies to `OTHERS_COURT_OBSERVER` (unconditionally) and any application requiring Admin verification (`requires_admin_approval = TRUE`).
   - Remains in `SUBMITTED` / `UNDER_VERIFICATION` with zero pass generated until Admin approval via `VisitorApprovalService::approveApplication()`.
   - When Admin approves (`APPROVED`), if `system_settings['pass.auto_issue_after_admin_approve'] = true`, `PassGenerationService` immediately issues an `ADMIN_APPROVED` pass (`PASS_GENERATED`). If disabled, Admin explicitly triggers `issuePassForApprovedApplication()`.
   - Rejected applications (`REJECTED`) are unconditionally blocked from pass generation.

3. **Strict `CASE_HEARING` CNR Constraint:**
   - A `CASE_HEARING` pass requires `case_records.lookup_outcome = 'FOUND_VERIFIED'`, `is_officially_verified = TRUE`, `official_case_status != 'DISPOSED'`, and exact equality between `requested_visit_date` and `official_hearing_date`.
   - If official CNR integration (`M-24`) was unavailable during submission (manual fallback active), no pass is generated automatically, and **even Admin approval cannot bypass official hearing-date validation**.
   - Conversely, `ADVOCATE_VISIT` and `OTHER_LEGITIMATE` continue normally under manual fallback without fabricating verification flags (`Manual Entry – Unverified`).

---

## 3. Pass Number, QR Token & Display Data

- **Unique Sequential Pass Number:** Format `CVP-YYYYMMDD-000001`, generated strictly on the backend using atomic upsert/increment on `daily_counters` inside the locked database transaction.
- **Zero-PII Opaque QR Payload (`QrTokenService`):** `CVMS1.<qr_token_id>.<hmac_sha256_tag>`
  - Contains strictly key version, CSPRNG UUIDv4 token ID (`qr_token_id`), and constant-time HMAC-SHA256 tag.
  - Zero PII (no visitor name, mobile number, Aadhaar number, address, or case text) is ever encoded inside the QR matrix.
  - Database stores `qr_token_hash = SHA-256(payload)`; HMAC determinism guarantees re-viewing or re-downloading returns the **exact same** QR token and PNG/SVG/PDF graphic without mutating `qr_token_id`.
- **Pass Card Metadata (`public/visitor/pass-view.php`):**
  - Configured Court/Campus Name (`campus.court_name`)
  - Unique Pass Number & Application Reference Number
  - Pass Holder Full Name, Visitor Category/Subcategory, Visit Purpose
  - Masked Government ID & Document Type
  - Valid Date(s) & Configured Validity Hours (`campus.open_time` – `campus.close_time`)
  - Case Reference & Verification Pill (where applicable, non-sensitive)
  - Visual Status Badge + Text (`ACTIVE`, `EXPIRED`, `CANCELLED`, `REVOKED`, `USED`, `COMPLETED`)
  - Mandatory Gate Instructions ("Single QR for Campus IN & OUT", "Carry original Gov ID")

---

## 4. Configurable Settings (`M-22` `system_settings`)

| Key | Default | Usage in `M-6` |
|---|---|---|
| `pass.auto_issue_standard_enabled` | `true` | Auto-issue pass upon standard validation |
| `pass.auto_issue_after_admin_approve` | `true` | Auto-issue pass immediately upon Admin approval |
| `pass.validity_days_default` | `1` | Calendar-day pass validity duration |
| `pass.entry_grace_minutes` | `15` | Recorded in pass `validity_metadata_jsonb` |
| `pass.allow_same_day_reentry` | `false` | Stored in `visitor_passes.allow_reentry` for Phase 7 |
| `pass.daily_campus_quota` | `0` | `0` = unlimited; positive value caps daily issued passes |
| `pass.download_formats` | `["PDF","PNG_QR","PRINT_HTML"]` | Controls available download/print exports |
| `campus.court_name`, `open_time`, `close_time` | Campus defaults | Pass banner and active time window |

---

## 5. Pass Download & Pure-PHP Export (`M-6` Sec 5.9)

Without adding any unapproved external PDF or QR libraries:
- **`QrMatrixEncoder` (`src/Pass/QrMatrixEncoder.php`):** Pure-PHP ISO/IEC 18004 Byte-mode QR encoder (EC Level M, Versions 1–10) generating crisp inline **SVG** and zlib-compressed **PNG** binaries (`pass-download.php?format=png_qr`).
- **`PassPdfRenderer` (`src/Pass/PassPdfRenderer.php`):** Pure-PHP PDF 1.4 generator emitting single-page A4 institutional passes with vector QR geometry (`pass-download.php?format=pdf`).
- **Print Sheet (`pass-view.php`):** Print-optimized `@media print` card triggered via CSP-compliant `visitor.js`.
- Every download preserves the original pass number & QR token and records an audit trail row in `pass_downloads`.

---

## 6. Pass Lifecycle & Notifications

- **Supported Statuses:** `ACTIVE`, `EXPIRED` (evaluated automatically when validity date/time lapses), `CANCELLED` / `REVOKED` (Admin revocation with mandatory reason), `USED` / `COMPLETED` (gate lifecycle compatibility for Phase 7).
- **Idempotency & Concurrency:** `visitor_applications` row lock (`FOR UPDATE`) + `uq_active_pass_per_application` partial unique index ensure concurrent submissions/double-clicks return the existing `ACTIVE` pass rather than generating duplicates.
- **Reissue:** Authorized Admins can invoke `VisitorApprovalService::reissuePass()` with a mandatory reason, atomically cancelling the old `ACTIVE` pass before minting a `ADMIN_REISSUED` pass.
- **Notifications (`NotificationService` `M-27`):** Dispatches non-blocking email/SMS alerts logged to `notifications` and `notification_attempts`; delivery failures never roll back pass generation.
