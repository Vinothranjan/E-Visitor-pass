# Phase 6: Module M-7 Application Tracking Specification

**Document ID:** `CVMS-P6-02`  
**Module Covered:** `M-7` (Application Tracking), `public/visitor/track.php`, `src/Visitor/ApplicationTrackingService.php`

---

## 1. Objective & Scope

`M-7` enables applicants whose submissions require Administrative verification/approval to securely monitor application progress using their backend-generated Reference Number and registered mobile verification, and download their Visitor Pass once status reaches `PASS_GENERATED`.

---

## 2. Selective Eligibility Rules

- **Eligible for `M-7` (`requires_admin_approval = TRUE`):**
  - `OTHERS_COURT_OBSERVER` (Ongoing Court Proceeding Observer — always approval-gated).
  - Unverified manual-fallback `CASE_HEARING` applications awaiting official court CNR confirmation.
  - Any other application explicitly escalated for Admin approval by `M-22` configuration.
- **Excluded from `M-7`:**
  - Standard applications (`ADVOCATE_VISIT`, `OTHER_LEGITIMATE`, verified `CASE_HEARING`, `Witness`, `Witness Companion`, `Police Visitor`, `Court Attendee`) proceed immediately from validation to `PASS_GENERATED` and are NOT routed into Admin approval. Querying a standard non-approval application on `M-7` returns an explicit guidance message rather than forcing it through Admin review.

---

## 3. Verification & Anti-Enumeration Controls

1. **Cryptographically Unpredictable Reference Numbers:** Generated as `CVMS-YYYYMMDD-<8 hex CSPRNG>` (non-sequential), preventing sequential guessing (`APP-001`, `APP-002`).
2. **Secondary Ownership Verification:** `ApplicationTrackingService::trackApplication()` requires BOTH `reference_number` and matching digit-normalized `mobile_number` (checked against applicant or visitor phone on file). Failed lookups emit a generic non-enumerating error.
3. **Rate Limiting (`security_rate_limits`):** `TRACKING_M7` bucket throttles abusive IP attempts (`25 hits / 300s`, block `300s`).
4. **CSRF Protection:** Tracking submission form verifies session-bound CSRF token via `Csrf::verify()`.
5. **Strict Data Minimization:** Never selects or exposes `internal_admin_notes`, raw supporting document binaries, or full Aadhaar details on `M-7`.

---

## 4. Lifecycle Statuses Exposed (`M-7` vs. Pass Status)

`M-7` explicitly maintains separation between **Application Status** and **Pass Status**:

1. `SUBMITTED` — Submitted and awaiting initial Admin pickup / CNR verification.
2. `UNDER_VERIFICATION` — Admin is reviewing application details / document / court context.
3. `APPROVED` — Approved by Admin (displayed distinctly from `PASS_GENERATED` if `pass.auto_issue_after_admin_approve` is disabled or prior to pass generation).
4. `REJECTED` — Denied by Admin; displays sanitized `public_rejection_reason` and guarantees zero pass is generated.
5. `PASS_GENERATED` — Eligible `M-6` Visitor Pass issued; unlocks session authorization for `pass-view.php` & `pass-download.php` when pass effective status is `ACTIVE`.

If an already-generated pass is later `CANCELLED`/`REVOKED` by Admin or `EXPIRED` by clock progression, `M-7` displays the current pass status and cancellation reason while disabling active QR download.
