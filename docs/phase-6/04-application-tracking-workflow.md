# Phase 6: Application Tracking Workflow (`M-7`)

**Document ID:** `CVMS-P6-04`

---

## 1. Public Visitor & Admin Synchronization Workflow

1. **Submission Reference Issuance:**
   - During `VisitorRegistrationService::submitLitigant()` or `submitOthers()`, a backend CSPRNG Reference Number (`CVMS-YYYYMMDD-XXXXXXXX`) is persisted in `visitor_applications.reference_number` and shown immediately on `submission-result.php` (plus passed to `M-27` notification dispatch).
2. **Selective Scope Gate:**
   - `track.php` submits POST (`reference_number`, `mobile_number`, `csrf_token`) to `ApplicationTrackingService::trackApplication()`.
   - Server enforces IP rate limiting (`TRACKING_M7`) and compares normalized mobile digits against `applicant_person_id` or `actual_visitor_person_id`.
   - If `requires_admin_approval = FALSE`, server informs visitor that standard applications receive passes directly without entering Admin approval tracking.
3. **Five-State Tracking Display:**
   - Step 1: `SUBMITTED` — Application submitted; waiting for Admin verification / CNR confirmation.
   - Step 2: `UNDER_VERIFICATION` — Admin clicked *Mark Under Verification* in `admin/visitor-detail.php`.
   - Step 3: `APPROVED` *(or `REJECTED`)* — Admin decision recorded. If `REJECTED`, public remarks (`public_rejection_reason`) render clearly with zero access to `internal_admin_notes` or pass downloads.
   - Step 4: `PASS_GENERATED` — Backend issued an `ACTIVE` QR pass; `ApplicationTrackingService` grants session pass ownership (`authorizePassInSession()`) so **View & Print Visitor Pass** (`pass-view.php`) and **Download Pass (PDF)** (`pass-download.php`) become available immediately.
4. **Post-Issuance Pass Lifecycle Reflection:**
   - If the generated pass expires (`EXPIRED`) or is revoked by an Administrator (`CANCELLED`/`REVOKED`), `M-7` reflects the live pass status badge and revocation reason while blocking active QR image downloads.
