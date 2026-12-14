# Deliverable 5: User-Role Permission Matrix

**Document ID:** `CVMS-P1-DEL-05`  
**Legend:**  
- `R` = Read / View  
- `C` = Create / Submit  
- `U` = Update / Modify  
- `X` = Execute Action / Decision  
- `E` = Export  
- `-` = Denied / No Access  
- `SELF` = Strictly scoped to user's own records (`officer_user_id == current_user`)  
- `PENDING` = Subject to open clarification (`Q-005`, `Q-028`, `Q-033`, `Q-034`)

---

## 1. Role Definitions

1. **Public Visitor / Applicant:** Unauthenticated user accessing Visitor Portal (`M-1`–`M-7`); session-bound during form submission and Reference/Secondary-factor gated during `M-7` tracking.
2. **Prospective Staff (`POLICE_PENDING` / `EMPLOYEE_PENDING`):** Submitted registration awaiting mandatory Admin manual verification; has **zero operational portal access**.
3. **Gate Police (`POLICE`, `ACTIVE`):** Admin-verified perimeter security officer operating `M-8`–`M-12`.
4. **Court Employee (`EMPLOYEE`, `ACTIVE`):** Account activated only after Admin manual verification of original organizational authorization document (`M-18`). *Exact post-activation permissions await clarification (`Q-005`).*
5. **Administrator (`ADMIN`, `ACTIVE`):** Court system administrator with full oversight across `M-13`–`M-22`.
6. **System / Internal Service:** Automated backend invocations (`M-23`–`M-28`).

---

## 2. Module-Level Permission Matrix (`M-1` to `M-28`)

| Module ID | Module Name | Public Visitor | Pending Police / Employee | Active Police | Active Employee *(Pending `Q-005`)* | Admin (`ACTIVE`) | Internal Backend |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **`M-1`** | Home Page | `R` | `R` | `R` | `R` | `R` | `-` |
| **`M-2`** | Visitor Category Selection | `R, C` | `R` *(as public)* | `-` *(portal separate)* | *`PENDING Q-005`* | `-` | `-` |
| **`M-3`** | Litigant Registration | `R, C` | `-` | `-` | *`PENDING Q-005`* | `R` *(via `M-14`)* | `-` |
| **`M-4`** | Others Registration | `R, C` | `-` | `-` | *`PENDING Q-005`* | `R` *(via `M-14`)* | `-` |
| **`M-5`** | Document Upload and OCR | `C` *(own active session)* | `-` | `-` | *`PENDING Q-005`* | `R` *(via `M-17`)* | `X` *(via `M-25`)* |
| **`M-6`** | Visitor Pass Generation *(Prov.)* | `R` *(own pass view/dl)* | `-` | `-` | *`PENDING Q-005`* | `R, X` *(via `M-14`)* | `C, X` *(triggered)* |
| **`M-7`** | Application Tracking | `R` *(Ref + verify)* | `-` | `-` | *`PENDING Q-005`* | `R` *(via `M-14`)* | `U` *(status sync)* |
| **`M-8`** | Police Login & Account Mgmt | `C` *(register request)* | `R` *(blocked status msg)* | `R, U (SELF)` | `-` | `R, X` *(via `M-19`)* | `X` *(auth)* |
| **`M-9`** | QR Scanner | `-` | `-` | `X` | `-` | `-` | `X` *(via `M-26`)* |
| **`M-10`** | Entry Verification (`IN`) | `-` | `-` | `C, X` | `-` | `-` | `C` *(atomic)* |
| **`M-11`** | Exit Verification (`OUT`) | `-` | `-` | `U, X` | `-` | `X` *(correction only via `M-15`)* | `U` *(atomic)* |
| **`M-12`** | Police Scan History | `-` | `-` | `R (SELF ONLY)` | `-` | `R` *(all officers via `M-16`)* | `C` *(append)* |
| **`M-13`** | Admin Dashboard | `-` | `-` | `-` | *`PENDING Q-005`* | `R` | `R` *(aggregates)* |
| **`M-14`** | Visitor Management | `-` | `-` | `-` | *`PENDING Q-005`* | `R, X` *(Approve/Reject/Revoke)* | `U` |
| **`M-15`** | Live Visitor Monitoring | `-` | `-` | `-` | *`PENDING Q-005`* | `R, X` *(Manual Exit Correction + Audit)* | `R` |
| **`M-16`** | Entry and Exit Records | `-` | `-` | `-` | *`PENDING Q-005`* | `R, E` *(All Police + Movements)* | `R` |
| **`M-17`** | Document Management | `-` | `-` | `R (LIMITED? Q-028)` | *`PENDING Q-005`* | `R, X` *(Verify/Purge + Audit)* | `C, X` |
| **`M-18`** | Employee Management | `C` *(register w/ orig doc)* | `R` *(blocked status msg)* | `-` | `R (SELF? Q-005)` | `R, X` *(Manual Doc Verify/Approve/Reject)* | `U` |
| **`M-19`** | Police Management | `-` | `-` | `-` | `-` | `R, X` *(Verify/Activate/Suspend)* | `U` |
| **`M-20`** | Reports and Analytics | `-` | `-` | `E (SELF? Q-033)` | *`PENDING Q-005`* | `R, E` | `R` |
| **`M-21`** | Audit Logs | `-` | `-` | `-` | `-` | `R` *(NO U/D EVER!)* | `C` *(Append-Only)* |
| **`M-22`** | System Settings | `R` *(public subset `M-1`)* | `-` | `R` *(active gates)* | `-` | `R, U` *(except locked finalized rules)* | `R` |
| **`M-23`** | Auth & Role Management | `X` *(CSRF/Rate-Limit)* | `X` *(deny login)* | `X` *(session/RBAC)* | `X` *(session/RBAC)* | `X` *(session/RBAC)* | `X` |
| **`M-24`** | Case Info Integration | `X` *(via `M-3` lookup)* | `-` | `-` | `-` | `R` *(snapshot view)* | `X` |
| **`M-25`** | OCR Processing Engine | `X` *(via `M-5` upload)* | `-` | `-` | `-` | `R` *(OCR metrics)* | `X` |
| **`M-26`** | QR Gen & Validation Engine | `-` *(receives image)* | `-` | `X` *(via `M-9`..`M-11`)* | `-` | `X` *(revoke via `M-14`)* | `X` |
| **`M-27`** | Notification System | `-` *(receives email/SMS)* | `-` *(receives status)* | `-` *(receives status)* | `-` *(receives status)* | `R` *(delivery logs)* | `X` |
| **`M-28`** | DB & Security Management | `-` | `-` | `-` | `-` | `R` *(health only)* | `X` *(Global Core)* |

---

## 3. Critical Access Control Enforcement Rules

1. **Zero Self-Approval:** Pending Police (`M-8`) and pending Employees (`M-18`) cannot activate themselves or access any protected portal endpoint before explicit Admin approval.
2. **Strict Police Scan Isolation (`M-12`):** Police accounts receive HTTP `403` and an `M-21` security log entry if attempting to access another officer's scan records or any Admin endpoint.
3. **Immutable Audit Trail (`M-21`):** Even `ADMIN` has strictly **Read-Only** permission on `M-21`; neither Admin UI nor the application PostgreSQL role can modify or delete audit records.
4. **Non-Bypassable Finalized Rules (`M-22`):** Admins cannot configure away mandatory Court Observer approval, compulsory government document checks, or zero auto-exit policy.
5. **Document Privacy (`M-17`):** Public Visitors cannot browse or retrieve documents post-submission; Admins access documents exclusively through authenticated, audit-logged streaming endpoints.
