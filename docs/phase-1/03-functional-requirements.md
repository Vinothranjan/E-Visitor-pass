# Deliverable 3: Functional Requirements Document (FRD)

**Traceability Legend:**  
- **Status:** `FINALIZED` (locked requirement) | `PROVISIONAL` (configurable pending mentor decision) | `PENDING` (awaiting clarification)
- **ID Convention:** `FR-M<module>-<seq>`

---

## 1. Visitor Portal Functional Requirements (`M-1` to `M-7`)

| Req ID | Module | Functional Requirement Statement | Status |
| :--- | :--- | :--- | :--- |
| `FR-M01-01` | `M-1` | System shall provide a public Home Page summarizing campus-level visitor pass scope (no courtroom tracking) and compulsory government ID rules. | `FINALIZED` |
| `FR-M01-02` | `M-1` | Home Page shall provide direct navigation to Apply for Pass (`M-2`), Track Application Status (`M-7`), Police Portal (`M-8`), and Admin Login (`M-23`). | `FINALIZED` *(Links visibility `Q-001`)* |
| `FR-M01-03` | `M-1` | Home Page shall display active campus hours and maintenance banners configured in `M-22`. | `FINALIZED` |
| `FR-M02-01` | `M-2` | System shall allow selecting exactly one primary visitor category: `Litigant` or `Others`. | `FINALIZED` |
| `FR-M02-02` | `M-2` | When `Others` is selected, system shall mandate selecting one of: `Witness`, `Witness companion`, `Police`, `Court attendee`, or `People visiting to observe ongoing court proceedings`. | `FINALIZED` |
| `FR-M02-03` | `M-2` | Selection in `M-2` shall route `Litigant` exclusively to `M-3` and `Others` exclusively to `M-4` with tamper-resistant server-side state binding. | `FINALIZED` |
| `FR-M03-01` | `M-3` | Litigant registration shall support two modes: `Litigant applies personally` and `Another person applies on behalf of the litigant` (e.g., arrested/incapacitated litigant). | `FINALIZED` |
| `FR-M03-02` | `M-3` | System shall store and maintain separate structured records for `Applicant` and `Actual Litigant / Visitor`. | `FINALIZED` |
| `FR-M03-03` | `M-3` | Litigant registration shall require a CNR number and query `M-24` to retrieve and display authorized court case information. | `FINALIZED` |
| `FR-M03-04` | `M-3` | If `M-24` integration is unavailable, system shall permit manual-entry fallback fields and explicitly flag/store `is_officially_verified = false` so manual data is never treated as officially verified. | `FINALIZED` |
| `FR-M03-05` | `M-3` | Litigant registration shall require selecting visit purpose: `Case hearing`, `Advocate visit`, or `Other legitimate court-related visit`. | `FINALIZED` |
| `FR-M03-06` | `M-3` | For `Case hearing`, system shall validate against official `M-24` court data and permit the visit **only on the officially scheduled hearing date**, never relying solely on visitor-entered dates. | `FINALIZED` |
| `FR-M03-07` | `M-3` | For `Advocate visit`, system shall collect advocate details and validate per approved configurable rules (`M-22`). | `PROVISIONAL` *(`Q-012`)* |
| `FR-M03-08` | `M-3` | For `Other legitimate court-related visit`, system shall collect specific purpose justification and validate prior to pass/approval routing. | `FINALIZED` *(`Q-014`)* |
| `FR-M04-01` | `M-4` | `Others` registration shall support manual registration and Masked Aadhaar image upload with OCR extraction (`M-5`/`M-25`). | `FINALIZED` |
| `FR-M04-02` | `M-4` | System shall display OCR-extracted fields to the visitor for mandatory review and manual correction prior to submission. | `FINALIZED` |
| `FR-M04-03` | `M-4` | For `People visiting to observe ongoing court proceedings`, system shall enforce compulsory purpose of visit and relevant case details, and mandate Admin verification/approval (`M-14`) before pass generation. | `FINALIZED` |
| `FR-M04-04` | `M-4` | Other `Others` subcategories (`Witness`, `Witness companion`, `Police`, `Court attendee`) shall follow the normal automated validation workflow without mandatory Admin pre-approval unless configured otherwise. | `FINALIZED` |
| `FR-M05-01` | `M-5` | System shall enforce uploading at least one compulsory government-issued supporting document image (e.g., Masked Aadhaar, Bank Passbook, permitted Gov ID) for both `Litigant` and `Others`. | `FINALIZED` |
| `FR-M05-02` | `M-5` | System shall validate file MIME magic bytes, allowed formats, and file size limits (`M-22`) prior to storing documents outside the public webroot (`M-28`). | `FINALIZED` |
| `FR-M05-03` | `M-5` | System shall avoid unnecessary storage of full 12-digit Aadhaar numbers across OCR text, forms, database records, and logs. | `FINALIZED` *(`Q-018`)* |
| `FR-M05-04` | `M-5` | System shall retain user-edited vs. OCR-extracted comparison metadata and never treat OCR extraction as proof of document authenticity. | `FINALIZED` |
| `FR-M06-01` | `M-6` | System shall automatically generate a QR-enabled visitor pass once an application passes required validation and any mandatory approval (provisional configurable behavior pending mentor decision). | `PROVISIONAL` *(`PM-001`)* |
| `FR-M06-02` | `M-6` | All `M-6` pass generation triggers, validity bounds, and re-entry/quota policies shall remain configurable in `M-22` until mentor finalization. | `FINALIZED` *(`PM-001`..`PM-008`)* |
| `FR-M06-03` | `M-6` | Visitors shall be able to view and download/print their generated visitor pass containing the QR code (`M-26`). | `FINALIZED` *(`PM-005`)* |
| `FR-M07-01` | `M-7` | System shall provide Reference Number-based application tracking strictly for applications requiring an Admin request/approval process, without forcing standard auto-validated visitors into Admin approval. | `FINALIZED` |
| `FR-M07-02` | `M-7` | Tracking shall display exact lifecycle states: `Submitted`, `Under Verification`, `Approved`, `Rejected`, and `Pass Generated`. | `FINALIZED` |
| `FR-M07-03` | `M-7` | When status reaches `Pass Generated`, `M-7` shall provide direct access to view and download the pass (`M-6`). | `FINALIZED` |

---

## 2. Police Portal Functional Requirements (`M-8` to `M-12`)

| Req ID | Module | Functional Requirement Statement | Status |
| :--- | :--- | :--- | :--- |
| `FR-M08-01` | `M-8` | Police officers shall be able to submit registration requests that remain inactive (`PENDING_VERIFICATION`) until manually verified and activated by Admin (`M-19`). | `FINALIZED` |
| `FR-M08-02` | `M-8` | Only `ACTIVE` Police officers shall be permitted to log into the Police Portal (`M-23`) and access scanning/history modules. | `FINALIZED` |
| `FR-M08-03` | `M-8` | Logged-in Police officers shall select/confirm their active gate checkpoint and manage their own password/profile. | `FINALIZED` *(`Q-025`)* |
| `FR-M09-01` | `M-9` | Logged-in Police officers shall scan visitor QR codes (camera/hardware scanner) and retrieve full visitor identity verification details via `M-26`. | `FINALIZED` |
| `FR-M09-02` | `M-9` | `M-9` shall immediately reject expired, invalid/tampered, date-mismatched, duplicate, or Admin-cancelled passes with clear failure codes. | `FINALIZED` |
| `FR-M09-03` | `M-9` | System shall record **every** scan attempt—both successful and failed/rejected scans—into scan history logs. | `FINALIZED` |
| `FR-M10-01` | `M-10` | When a valid QR has no open `IN` record, system shall route to Entry Verification (`IN`), require Police physical identity confirmation, and atomically record the `IN` movement. | `FINALIZED` |
| `FR-M10-02` | `M-10` | System shall prevent duplicate concurrent `IN` scans via PostgreSQL row locking and record any duplicate rejection. | `FINALIZED` |
| `FR-M10-03` | `M-10` | Police shall be able to reject entry on physical identity mismatch, recording a failed entry event without opening campus occupancy. | `FINALIZED` |
| `FR-M11-01` | `M-11` | When the **same QR code** is scanned while the visitor already has an open `IN` record (inside campus), system shall automatically enter Exit Verification (`OUT`). | `FINALIZED` |
| `FR-M11-02` | `M-11` | Police shall verify identity prior to confirming `OUT`, atomically closing the matching `IN` record and blocking duplicate `OUT` scans. | `FINALIZED` |
| `FR-M12-01` | `M-12` | Police officers shall view **only their own** personal scan history (successful and failed scans), enforced unconditionally on the server. | `FINALIZED` |

---

## 3. Admin Portal Functional Requirements (`M-13` to `M-22`)

| Req ID | Module | Functional Requirement Statement | Status |
| :--- | :--- | :--- | :--- |
| `FR-M13-01` | `M-13` | Admin Dashboard shall display real-time visitor statistics, live campus occupancy, category breakdowns, pending approval counts, and system alerts. | `FINALIZED` |
| `FR-M14-01` | `M-14` | Admins shall search, inspect, verify, approve, or reject approval-gated visitor applications (such as Court Observers and manual-fallback escalations), displaying separated Applicant and Actual Litigant data. | `FINALIZED` |
| `FR-M14-02` | `M-14` | Approving an application in `M-14` shall update `M-7` status, trigger `M-6` pass generation, and send notification (`M-27`). | `FINALIZED` |
| `FR-M14-03` | `M-14` | Admins shall be able to revoke/cancel active visitor passes with mandatory justification logged in `M-21`. | `FINALIZED` |
| `FR-M15-01` | `M-15` | System shall define live campus occupancy strictly as: successful `IN` exists AND no matching successful `OUT` exists. | `FINALIZED` |
| `FR-M15-02` | `M-15` | System shall **never** automatically assume or auto-close a missing `OUT` record; unclosed entries shall remain highlighted as inside/overstay. | `FINALIZED` |
| `FR-M15-03` | `M-15` | Authorized Admins shall be able to manually record an occupancy/exit correction with mandatory reason and mandatory immutable entry in `M-21`. | `FINALIZED` |
| `FR-M16-01` | `M-16` | Admins shall view complete historical campus `IN`/`OUT` movement records (flagging manual corrections distinctly) and view **all Police officers' scan histories** (successful & failed). | `FINALIZED` |
| `FR-M17-01` | `M-17` | Admins shall inspect uploaded supporting documents through an RBAC-restricted, non-webroot streaming endpoint with every view/verification audit-logged in `M-21`. | `FINALIZED` |
| `FR-M17-02` | `M-17` | Admins shall manually mark documents as `VERIFIED` or `REJECTED_UNCLEAR` and manage configured retention purges (`Q-039`). | `FINALIZED` |
| `FR-M18-01` | `M-18` | Employees shall submit registration including the compulsory original organizational authorization document. | `FINALIZED` |
| `FR-M18-02` | `M-18` | Admin shall manually inspect/verify the employee's authorization document and approve or reject the employee registration (no automated approval). | `FINALIZED` |
| `FR-M18-03` | `M-18` | Admin shall manage active/suspended/deactivated Employee accounts cleanly. | `FINALIZED` *(Permissions `Q-005`)* |
| `FR-M19-01` | `M-19` | Admin shall manually verify and approve or reject pending Police registration requests (`M-8`) before account activation. | `FINALIZED` |
| `FR-M19-02` | `M-19` | Admin shall suspend, reactivate, deactivate, unlock, and inspect scan performance of Police accounts (immediately terminating active sessions on suspension). | `FINALIZED` |
| `FR-M20-01` | `M-20` | Admin shall view and export analytical reports covering visitor footfall, categories, CNR vs. manual fallback, approvals, missing-OUT corrections, and Police scan activity. | `FINALIZED` |
| `FR-M21-01` | `M-21` | System shall maintain an immutable, append-only audit log recording auth events, account approvals, application decisions, occupancy corrections, document views, and settings changes. | `FINALIZED` |
| `FR-M21-02` | `M-21` | Neither UI users nor the PHP application DB user shall be allowed to update or delete audit log entries. | `FINALIZED` |
| `FR-M22-01` | `M-22` | Admin shall configure operational settings, gates, security limits, OCR/document rules, CNR rules, and provisional `M-6` pass generation rules, with all updates audit-logged. | `FINALIZED` |
| `FR-M22-02` | `M-22` | System Settings shall block disabling finalized mandatory rules (Observer approval requirement, no auto-exit, audit logging). | `FINALIZED` |

---

## 4. Backend & Core Services Functional Requirements (`M-23` to `M-28`)

| Req ID | Module | Functional Requirement Statement | Status |
| :--- | :--- | :--- | :--- |
| `FR-M23-01` | `M-23` | System shall enforce centralized authentication, secure password hashing, session lifecycle timeouts, CSRF validation, and server-side RBAC on every request. | `FINALIZED` |
| `FR-M24-01` | `M-24` | System shall retrieve authorized court case details by CNR, verify scheduled hearing dates, cache official snapshots, and cleanly signal availability for `M-3` manual fallback. | `FINALIZED` |
| `FR-M25-01` | `M-25` | System shall extract permitted OCR fields from uploaded documents, mask/prevent full Aadhaar retention, degrade gracefully to manual entry on poor images, and flag `is_authenticity_proof = false`. | `FINALIZED` |
| `FR-M26-01` | `M-26` | System shall generate opaque signed QR payloads (zero PII inside QR) and execute atomic PostgreSQL-locked IN/OUT validation and movement state transitions. | `FINALIZED` |
| `FR-M27-01` | `M-27` | System shall dispatch event notifications reliably without blocking or rolling back core business transactions when external delivery gateways fail. | `FINALIZED` *(`Q-051`)* |
| `FR-M28-01` | `M-28` | System shall manage PostgreSQL ACID transactions, parameterized queries, non-webroot file vaulting, cryptographic secrets, HTTP security headers, and error sanitization across Windows 11 XAMPP + PostgreSQL. | `FINALIZED` |
