# Deliverable 11: Business Rules Documentation

**Document ID:** `CVMS-P1-DEL-11`

---

## 1. Scope & Campus Tracking Rules

| Rule ID | Rule Name | Exact Business Rule Specification | Governance Status |
| :--- | :--- | :--- | :--- |
| **`BR-001`** | Campus-Only Movement Tracking | The system records visitor entry into (`IN`) and exit from (`OUT`) the court campus perimeter only. It does **not** track or record movement between individual courtrooms, chambers, or floors. | `FINALIZED` |
| **`BR-002`** | Approved Technology Boundary | Implementation uses HTML5/CSS3/Vanilla JS, PHP, and PostgreSQL (Windows 11 / XAMPP / pgAdmin) without introducing unauthorized frameworks or languages without documented approval. | `FINALIZED` |

---

## 2. Visitor Classification & Registration Rules

| Rule ID | Rule Name | Exact Business Rule Specification | Governance Status |
| :--- | :--- | :--- | :--- |
| **`BR-003`** | Two Primary Categories | Every visitor application must fall under exactly one primary category: `Litigant` or `Others`. | `FINALIZED` |
| **`BR-004`** | `Others` Five Subcategories | `Others` strictly comprises: (1) `Witness`, (2) `Witness companion`, (3) `Police`, (4) `Court attendee`, (5) `People visiting to observe ongoing court proceedings`. | `FINALIZED` |
| **`BR-005`** | Litigant Self vs. On-Behalf | `M-3` must support both personal applications and proxy applications made on behalf of a litigant (e.g., arrested or unable to apply). | `FINALIZED` |
| **`BR-006`** | Separate Applicant & Actual Litigant Records | System must maintain separate structured information for `Applicant` and `Actual Litigant / Visitor` so proxy identity and litigant identity are never merged or lost. | `FINALIZED` |
| **`BR-007`** | Litigant Three Purposes | `M-3` supports strictly three visit purposes: `Case hearing`, `Advocate visit`, and `Other legitimate court-related visit`. | `FINALIZED` |
| **`BR-008`** | Official Hearing Date Lock | For `Case hearing`, the visit must be validated against official `M-24` court data and permitted **only** on the officially scheduled hearing date—never trusting visitor-entered dates alone. | `FINALIZED` |
| **`BR-009`** | CNR Availability vs. Manual Fallback | Litigants must supply a CNR number; manual case entry is permitted ONLY as fallback when `M-24` court integration is unavailable, and manually entered case details are **never** flagged or treated as officially verified (`is_officially_verified = false`). | `FINALIZED` *(`Q-013`)* |
| **`BR-010`** | Court Observer Mandatory Approval | `People visiting to observe ongoing court proceedings` must enter compulsory visit purpose + relevant case details, and MUST receive Admin verification & approval (`M-14`) before pass generation (`M-6`). | `FINALIZED` |
| **`BR-011`** | Non-Observer `Others` Normal Flow | `Witness`, `Witness companion`, `Police`, and `Court attendee` applications follow the normal validation process rather than forced Admin approval. | `FINALIZED` |
| **`BR-012`** | Selective Application Tracking (`M-7`) | `M-7` applies strictly to applications requiring Admin verification/approval (e.g., Court Observers) with statuses `Submitted`, `Under Verification`, `Approved`, `Rejected`, and `Pass Generated`. Standard applications must NOT be forced through Admin approval. | `FINALIZED` |

---

## 3. Document, Aadhaar & OCR Rules

| Rule ID | Rule Name | Exact Business Rule Specification | Governance Status |
| :--- | :--- | :--- | :--- |
| **`BR-013`** | Compulsory Government ID Upload | A supporting government-issued document image (e.g., Masked Aadhaar, Bank Passbook, other permitted Gov ID) is mandatory for **every** Litigant and Others submission (`M-5`). | `FINALIZED` |
| **`BR-014`** | Aadhaar Minimization | Avoid unnecessary storage of full 12-digit Aadhaar numbers across database records, OCR outputs, and logs; prioritize Masked Aadhaar (`Q-018`). | `FINALIZED` |
| **`BR-015`** | OCR Non-Authenticity Rule | OCR (`M-25`) is strictly a data-entry assistant allowing visitor review/correction (`M-4`/`M-5`); OCR output must **never** be treated as proof of document authenticity. | `FINALIZED` |
| **`BR-016`** | Restricted Non-Webroot Storage | Supporting documents must be validated (file type & size), stored outside public Apache webroots, and accessible only via RBAC-restricted, audit-logged endpoints (`M-17`/`M-28`). | `FINALIZED` |

---

## 4. Pass Generation Rules (`M-6` — Provisional & Configurable)

| Rule ID | Rule Name | Exact Business Rule Specification | Governance Status |
| :--- | :--- | :--- | :--- |
| **`BR-017`** | Provisional Auto-Pass Rule | Provisionally, pass generation (`M-6`) proceeds automatically after successful validation and any required approval; final trigger/validity/re-entry logic remains configurable in `M-22` pending mentor decision (`PM-001`..`PM-008`). | `PROVISIONAL` *(Pending Mentor)* |
| **`BR-018`** | Zero-PII QR Token | QR codes embed an opaque HMAC-signed token rather than plaintext visitor PII (`M-26`). | `FINALIZED` |

---

## 5. Gate Verification, Scan History & Campus Occupancy Rules

| Rule ID | Rule Name | Exact Business Rule Specification | Governance Status |
| :--- | :--- | :--- | :--- |
| **`BR-019`** | Police Login Prerequisite | Police officers must be authenticated and `ACTIVE` (`M-8`) before scanning any pass (`M-9`). | `FINALIZED` |
| **`BR-020`** | Single QR for Entry & Exit | The same visitor QR pass is used for both `IN` and `OUT`. First valid movement scan records `IN`; scanning while already inside campus triggers `OUT`. | `FINALIZED` *(`PM-003` re-entry)* |
| **`BR-021`** | Physical Identity Confirmation | Gate Police must physically verify visitor identity before confirming `IN` (`M-10`) or `OUT` (`M-11`). | `FINALIZED` |
| **`BR-022`** | Duplicate & Invalid Pass Prevention | Concurrent/duplicate scans, expired passes, tampered/invalid QRs, and Admin-cancelled passes must be rejected cleanly (`M-26`). | `FINALIZED` |
| **`BR-023`** | Complete Scan Recording | Both **successful** and **failed/rejected** QR scans must be recorded persistently (`M-9`/`M-12`/`M-16`/`M-26`). | `FINALIZED` |
| **`BR-024`** | Scan History Access Scoping | Police officers can view **only their own** scan history (`M-12`); Administrators can view **all officers'** scan histories (`M-16`). | `FINALIZED` |
| **`BR-025`** | Live Campus Occupancy Formula | A visitor is inside campus if and only if: a successful `IN` record exists AND no matching successful `OUT` record exists (`M-15`). | `FINALIZED` |
| **`BR-026`** | Prohibition of Assumed Exits | The system must **never** automatically assume a visitor has exited or auto-close missing `OUT` records (`M-15`). | `FINALIZED` |
| **`BR-027`** | Mandatory Audit on Occupancy Correction | Any authorized Admin correction of a missing `OUT` / occupancy record (`M-15`) MUST write an immutable before/after entry with reason into `M-21`. | `FINALIZED` |

---

## 6. Staff Account Governance Rules (`M-18`, `M-19`, `M-21`)

| Rule ID | Rule Name | Exact Business Rule Specification | Governance Status |
| :--- | :--- | :--- | :--- |
| **`BR-028`** | Police Account Verification Gate | Police registration requests (`M-8`) remain inactive until verified and activated by an Administrator (`M-19`). | `FINALIZED` |
| **`BR-029`** | Employee Authorization & Manual Verification | Employees (`M-18`) must submit the required original organizational authorization document, and an Admin must manually verify and approve or reject the registration before activation. | `FINALIZED` *(`Q-005`, `Q-040`)* |
| **`BR-030`** | Append-Only Audit Immutability | Audit logs (`M-21`) are append-only (`INSERT`/`SELECT` only); no UI user or application DB user may edit or delete audit records. | `FINALIZED` |
