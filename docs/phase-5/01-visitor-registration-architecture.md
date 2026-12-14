# Phase 5: Visitor Registration & Document Processing Architecture

**System:** Court Visitor Management System (CVMS)  
**Phase Scope:** `M-1`, `M-2`, `M-3`, `M-4`, `M-5`, `M-6` (Handoff Contract Only), `M-7`, `M-23`, `M-24`, `M-25`, `M-28`  
**Stack:** HTML5, CSS3, Vanilla JavaScript (strict CSP, zero inline JS), PHP 8.3, PostgreSQL (`evisitor_db`)

---

## 1. Portal File Inventory

### Public Visitor UI & Endpoints (`public/`)
- [`public/index.php`](../../public/index.php) — `M-1` Home Page with campus hours, institutional CTAs, and portal entry links.
- [`public/visitor/index.php`](../../public/visitor/index.php) — Public Visitor Portal overview highlighting category selection and selective `M-7` tracking.
- [`public/visitor/select-category.php`](../../public/visitor/select-category.php) — `M-2` Visitor Category Selection (`Litigant` or `Others` with 5 configurable subcategories loaded from `visitor_categories`).
- [`public/visitor/litigant-register.php`](../../public/visitor/litigant-register.php) — `M-3` Litigant Registration (`SELF` / `ON_BEHALF`, `M-24` CNR lookup + unverified fallback, 3 visit purposes, `M-5`/`M-25` document upload & OCR review).
- [`public/visitor/others-register.php`](../../public/visitor/others-register.php) — `M-4` Others Registration (`OTHERS_WITNESS`, `OTHERS_WITNESS_COMPANION`, `OTHERS_POLICE`, `OTHERS_COURT_ATTENDEE`, `OTHERS_COURT_OBSERVER` + `M-5`/`M-25` OCR-assisted or manual entry).
- [`public/visitor/submission-result.php`](../../public/visitor/submission-result.php) — Registration outcome screen presenting either `M-7` tracking guidance or `M-6` pass-generation handoff readiness.
- [`public/visitor/track.php`](../../public/visitor/track.php) — `M-7` Selective Application Tracking scoped strictly to applications requiring Admin approval.
- [`public/visitor/api-cnr-lookup.php`](../../public/visitor/api-cnr-lookup.php) — CSRF-protected POST JSON endpoint invoking `CaseVerificationService`.
- [`public/visitor/api-upload-ocr.php`](../../public/visitor/api-upload-ocr.php) — CSRF-protected POST multipart JSON endpoint invoking `VisitorDocumentService`.
- [`public/visitor/staged-preview.php`](../../public/visitor/staged-preview.php) — Session-scoped binary preview streamer for staged uploads (`X-Content-Type-Options: nosniff`, zero filesystem path disclosure).
- [`public/assets/js/visitor.js`](../../public/assets/js/visitor.js) — Progressive client-side handlers without inline JS.

### Core Domain Services (`src/`)
- `Cvms\Visitor\VisitorCatalogRepository` — Loads active `visitor_categories`, `visit_purposes`, and `document_types`.
- `Cvms\Visitor\VisitorRegistrationService` — Server-side validation, duplicate-submission token guard, ACID transaction persistence across person/application/case/document/OCR/status/audit tables.
- `Cvms\Visitor\ApplicationTrackingService` — Rate-limited `M-7` lookup verifying Reference Number + registered mobile and enforcing `requires_admin_approval = TRUE`.
- `Cvms\Integration\CaseLookupInterface` / `CourtApiCaseLookupAdapter` / `CaseVerificationService` — `M-24` CNR lookup adapter and tamper-resistant session snapshot verifier.
- `Cvms\Ocr\OcrEngineInterface` / `TesseractCliOcrAdapter` / `AadhaarPrivacyParser` / `VisitorDocumentService` — `M-5`/`M-25` document staging, magic-byte check, Aadhaar 12-digit blocking, OCR extraction, and review diff persistence.
- `Cvms\Pass\PassGenerationHandoff` — Standardized payload emitter for future `M-6` implementation without encoding pending mentor policy decisions.

---

## 2. Applicant vs. Actual Litigant Separation (`M-3`)

When another person applies on behalf of a litigant (`application_mode = 'ON_BEHALF'`, e.g., litigant arrested/in custody or hospitalized):
1. Two separate `visitor_persons` rows are created: `actual_visitor_person_id` (the litigant) and `applicant_person_id` (the family member/representative).
2. `pass_holder_person_id` explicitly records whether the campus visitor pass is intended for `applicant_person_id` or `actual_visitor_person_id`.
3. Litigant mobile number becomes optional in custody scenarios while applicant mobile number remains compulsory.
4. `litigant_application_details` stores `relationship_to_litigant`, `on_behalf_reason`, `on_behalf_notes`, `is_litigant_in_custody`, and `litigant_party_role`.
5. PostgreSQL check constraints (`chk_application_mode_person_separation` and `chk_pass_holder_is_party`) guarantee structural separation at the database layer.

---

## 3. Case Hearing Date & CNR Fallback Integrity (`M-3`, `M-24`)

- **Verified CNR + `CASE_HEARING`:**
  - `CaseVerificationService::resolveAuthoritativeLookup()` retrieves the cached server-verified snapshot (never trusting client DOM values).
  - `DISPOSED` cases are rejected for Case Hearing visits.
  - `requested_visit_date` must match `official_hearing_date` exactly and fall within `pass.hearing_advance_booking_days` (default `7`). Mismatched dates are rejected server-side.
- **CNR `NOT_FOUND`:** Application is blocked; manual fallback is not permitted when official lookup confirms the CNR does not exist.
- **CNR `SERVICE_UNAVAILABLE`:**
  - If `cnr.manual_fallback_enabled` is `true`, manual case fields are collected into `case_records` with `lookup_outcome = 'MANUAL_FALLBACK_UNAVAILABLE'` and `is_officially_verified = FALSE`.
  - If `purpose_code = 'CASE_HEARING'` and `cnr.manual_hearing_requires_admin` is `true`, the application automatically sets `requires_admin_approval = TRUE` and enters `SUBMITTED` status rather than auto-approving an unverified hearing date.

---

## 4. Compulsory Supporting Document & Aadhaar Privacy (`M-5`, `M-25`, `M-28`)

1. **Upload Staging & Vault Isolation:**
   - Initial AJAX upload stores files inside non-webroot `storage/staging/` under a session-bound random token (`staged_doc_token`), never exposing directory paths.
   - Final application submission validates the staged file and moves it atomically inside the ACID transaction to `storage/vault/YYYY/MM/` with `.htaccess` deny rules and SHA-256 checksum logging in `documents`.
   - Server-side `finfo` magic-byte inspection + GD image validation (`getimagesizefromstring`) + PDF `%PDF-` signature validation prevent extension spoofing.
2. **Aadhaar Number Minimization:**
   - `AadhaarPrivacyParser::containsUnmasked12DigitAadhaar()` scans person inputs, uploaded OCR text, and reviewed OCR fields.
   - When `doc.unmasked_aadhaar_policy = 'REJECT_UNMASKED'`, uploads/inputs containing any unmasked 12-digit sequence (e.g. `1234 5678 9012` or Verhoeff-adjacent 12 digits) are rejected immediately and deleted from staging.
   - `AadhaarPrivacyParser::maskAadhaarText()` redacts any residual 12-digit pattern to `XXXX-XXXX-NNNN` before persisting OCR payloads, `ocr_jobs`, `ocr_reviews`, or `visitor_persons`.
3. **OCR Non-Authenticity & Review Tracking:**
   - `ocr_jobs.is_authenticity_proof` is hardcoded `FALSE` in both PHP and schema CHECK constraint.
   - `ocr_reviews` records `corrected_fields_jsonb` (diff between OCR-extracted values and visitor-confirmed values) alongside `final_confirmed_values_jsonb`.

---

## 5. Selective Tracking (`M-7`) & Pending `M-6` Boundary

- **Standard Validated Applications** (`ADVOCATE_VISIT`, `OTHER_LEGITIMATE`, verified `CASE_HEARING`, `OTHERS_WITNESS`, `OTHERS_WITNESS_COMPANION`, `OTHERS_POLICE`, `OTHERS_COURT_ATTENDEE`):
  - Complete validation immediately with `requires_admin_approval = FALSE` and `workflow_status = 'APPROVED'`.
  - PassGenerationHandoff emits `next_stage = 'READY_FOR_M6_PASS_GENERATION'` and `eligible_for_m6_handoff = TRUE`.
  - Not trackable in `M-7` Admin-approval queue (`ApplicationTrackingService` rejects non-approval applications explicitly).
- **Approval-Required Applications** (`OTHERS_COURT_OBSERVER` unconditionally, plus manual `CASE_HEARING` fallback when `cnr.manual_hearing_requires_admin = true`):
  - Flagged `requires_admin_approval = TRUE`, `workflow_status = 'SUBMITTED'`, `eligible_for_m6_handoff = FALSE`, `next_stage = 'AWAIT_ADMIN_APPROVAL_M7'`.
  - Visitors track status progression (`SUBMITTED` -> `UNDER_VERIFICATION` -> `APPROVED` / `REJECTED` -> `PASS_GENERATED`) on `public/visitor/track.php`.
- **Deferred `M-6`:** No QR pass tokens, validity windows, or PDF/PNG passes are generated in Phase 5; those await mentor confirmation (`PM-001`–`PM-008`) in Phase 6.
