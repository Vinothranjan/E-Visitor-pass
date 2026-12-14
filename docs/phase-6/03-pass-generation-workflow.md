# Phase 6: Visitor Pass Generation Workflow (`M-6`)

**Document ID:** `CVMS-P6-03`

---

## 1. End-to-End Branching Flow

```
Visitor Submits Validated Application (M-3 / M-4)
   │  (Compulsory Document + OCR Review + CSRF + Single-Use Submission Token)
   ▼
Backend Evaluates Approval & Hearing Verification Rules
   ├──► [Branch A: Standard Eligible App]
   │      • Witness / Witness Companion / Police / Court Attendee
   │      • Litigant ADVOCATE_VISIT or OTHER_LEGITIMATE (Official CNR OR Manual Unverified Fallback)
   │      • Litigant CASE_HEARING with FOUND_VERIFIED CNR + exact official_hearing_date + != DISPOSED
   │         │
   │         ▼ (Inside same ACID DB Transaction)
   │      status = APPROVED ─► PassGenerationService::issuePassWithinTransaction('AUTO_VALIDATED')
   │         │
   │         ▼
   │      Check Quota + Mint CVP-YYYYMMDD-NNNNNN + Sign Non-PII QR Token (M-26)
   │         │
   │         ▼
   │      status = PASS_GENERATED ─► Session Authorize Pass ID ─► Dispatch M-27 Notification (Async/Non-Blocking)
   │         │
   │         ▼
   │      Visitor Redirected to submission-result.php ─► pass-view.php / pass-download.php (SVG / PNG / PDF)
   │
   └──► [Branch B: Approval-Required or Verification-Pending App]
          • OTHERS_COURT_OBSERVER (Always requires Admin approval)
          • Litigant CASE_HEARING when Official CNR Unavailable (Verification Pending — Manual fallback NEVER auto-issues!)
             │
             ▼
          status = SUBMITTED (No pass generated; M-7 tracking active; M-27 submission alert sent)
             │
             ▼
          Admin Reviews in M-14 (admin/visitors.php -> admin/visitor-detail.php)
             ├──► [Optional] Re-Verify Official CNR via M-24 (updates case_records ONLY if API returns FOUND_VERIFIED)
             ├──► [Reject] Mandatory public reason ─► status = REJECTED ─► M-27 alert (Zero pass possible)
             └──► [Approve] (Enforces CASE_HEARING official verification strictly!) ─► status = APPROVED
                     │
                     ▼ (Auto on approve if pass.auto_issue_after_admin_approve = true, else via Admin button)
                  PassGenerationService::issuePassWithinTransaction('ADMIN_APPROVED', $adminId)
                     │
                     ▼
                  status = PASS_GENERATED ─► M-7 Tracking unlocks View & Download Visitor Pass
```

---

## 2. Re-Download, Cancellation & Authorized Reissue Workflows

1. **Idempotent Generation & Re-Download:**
   - Calling `issuePassWithinTransaction()` when an `ACTIVE` pass already exists (without `allowReissue = true`) returns the existing pass unchanged (`was_existing = true`).
   - Clicking `Download Pass (PDF)` or `Download QR Image (PNG)` multiple times reconstructs the identical signed QR payload via deterministic `HMAC-SHA256`, records `pass_downloads`, and never mints a new token.
2. **Pass Expiry & Cancellation:**
   - Accessing `getPassViewData()` or `ApplicationTrackingService::trackApplication()` checks `valid_until_date` / `valid_until_time`; expired `ACTIVE` passes transition cleanly to `EXPIRED` with history logging.
   - Admin revocation requires a mandatory reason (`>= 5` chars), updates `pass_status = 'CANCELLED'`, writes `pass_status_history` + `audit_logs`, triggers `VISITOR_PASS_REVOKED` (`M-27`), and replaces the pass QR display with an invalidation banner.
3. **Authorized Pass Reissue:**
   - Only Admins (`admin.visitor.manage`) can call `reissuePass($adminUser, $appId, $reason)` with a mandatory reason, atomically cancelling the prior `ACTIVE` pass before minting a new pass (`ADMIN_REISSUED`).
