# Deliverable 6: Module Dependency Matrix

**Document ID:** `CVMS-P1-DEL-06`

---

## 1. Architectural Dependency Tiers

- **Tier 0 — Foundation Core:** `M-28` (DB & Security), `M-23` (Auth & RBAC), `M-22` (System Settings), `M-21` (Audit Logs).
- **Tier 1 — Specialized Core Engines:** `M-24` (CNR Case Integration), `M-25` (OCR Engine), `M-26` (QR & Movement Engine), `M-27` (Notifications).
- **Tier 2 — Portal Operational Modules:** Visitor (`M-1`..`M-7`), Police (`M-8`..`M-12`), Admin (`M-13`..`M-20`).

---

## 2. Directional Dependency Table (`M-1` through `M-28`)

| Module | Direct Upstream Dependencies *(Calls / Requires)* | Direct Downstream Consumers *(Consumed By)* | Degradation / Failure Impact |
| :--- | :--- | :--- | :--- |
| **`M-1`** Home Page | `M-22`, `M-28` | `M-2`, `M-7`, `M-8`, `M-23` | Falls back to static public header; maintenance banner blocks intake if DB down. |
| **`M-2`** Category Selection | `M-1`, `M-22`, `M-23`, `M-28` | `M-3`, `M-4` | Cannot route to registration without valid category selection. |
| **`M-3`** Litigant Registration | `M-2`, `M-5`, `M-22`, `M-23`, `M-24`, `M-27`, `M-28` | `M-6`, `M-7`, `M-14` | If `M-24` down -> activates unverified manual fallback; if `M-25` down -> manual fields. |
| **`M-4`** Others Registration | `M-2`, `M-5`, `M-22`, `M-23`, `M-27`, `M-28` *(opt `M-24`)* | `M-6`, `M-7`, `M-14` | If `M-25` OCR down -> manual entry remains available alongside mandatory doc upload. |
| **`M-5`** Document Upload & OCR | `M-22`, `M-23`, `M-25`, `M-28` | `M-3`, `M-4`, `M-17` | If `M-28` vault storage fails -> registration blocked (doc is compulsory). |
| **`M-6`** Visitor Pass Generation *(Prov.)* | `M-3`, `M-4`, `M-14`, `M-22`, `M-26`, `M-27`, `M-28` | `M-7`, `M-9`..`M-11` | If `M-26` fails -> pass generation aborted cleanly; application status does not falsely mark Pass Generated. |
| **`M-7`** Application Tracking | `M-1`, `M-3`, `M-4`, `M-6`, `M-14`, `M-23`, `M-28` | Public Applicants | Visitors cannot view approval progress or download post-approval passes if offline. |
| **`M-8`** Police Login & Account Mgmt | `M-1`, `M-19`, `M-21`, `M-22`, `M-23`, `M-27`, `M-28` | `M-9`, `M-10`, `M-11`, `M-12` | Blocks gate portal login if `M-23`/`M-28` unavailable; new officers wait on `M-19`. |
| **`M-9`** QR Scanner | `M-8`, `M-23`, `M-26`, `M-28` *(opt `M-17`)* | `M-10`, `M-11`, `M-12`, `M-16` | Blocks gate QR validation (`Q-029` offline contingency SOP). |
| **`M-10`** Entry Verification | `M-8`, `M-9`, `M-21`, `M-23`, `M-26`, `M-28` | `M-11`, `M-12`, `M-13`, `M-15`, `M-16` | Cannot admit visitors digitally without `M-26`/`M-28` transaction lock. |
| **`M-11`** Exit Verification | `M-8`, `M-9`, `M-10`, `M-21`, `M-23`, `M-26`, `M-28` | `M-12`, `M-13`, `M-15`, `M-16`, `M-20` | Open `IN` remains open (`M-15` prevents false auto-exit). |
| **`M-12`** Police Scan History | `M-8`, `M-9`..`M-11`, `M-23`, `M-26`, `M-28` | Police Officers, `M-16` | Read-only disruption does not block live gate scans (`M-10`/`M-11`). |
| **`M-13`** Admin Dashboard | `M-10`..`M-19`, `M-22`..`M-25`, `M-28` | Admins | Temporary poll error does not impact gate operations or visitor registrations. |
| **`M-14`** Visitor Management | `M-3`, `M-4`, `M-6`, `M-17`, `M-21`, `M-23`, `M-26`, `M-27`, `M-28` | `M-7`, `M-9`..`M-11`, `M-13` | Pending Court Observers remain safely queued until Admin action completes. |
| **`M-15`** Live Visitor Monitoring | `M-10`, `M-11`, `M-21`, `M-22`, `M-23`, `M-28` | `M-13`, `M-16`, `M-20` | Manual occupancy corrections strictly blocked unless `M-21` audit write succeeds. |
| **`M-16`** Entry and Exit Records | `M-9`..`M-12`, `M-15`, `M-23`, `M-28` | `M-20`, Admins | Read-only ledger; offline outage has zero impact on write paths. |
| **`M-17`** Document Management | `M-5`, `M-8`, `M-18`, `M-21`, `M-22`, `M-23`, `M-25`, `M-28` | `M-14`, `M-18` *(opt `M-9`)* | Blocks Admin document review; files stay safely locked outside webroot. |
| **`M-18`** Employee Management | `M-17`, `M-21`, `M-22`, `M-23`, `M-27`, `M-28` | `M-13`, Approved Employees | Pending employee registrations stay inactive until Admin manually verifies original auth doc. |
| **`M-19`** Police Management | `M-8`, `M-17`, `M-21`, `M-22`, `M-23`, `M-27`, `M-28` | `M-8`, `M-13`, `M-16` | Unapproved officers remain blocked; mid-shift suspension kills `M-8`..`M-12` immediately. |
| **`M-20`** Reports & Analytics | `M-14`..`M-19`, `M-21`, `M-22`, `M-23`, `M-24`, `M-25`, `M-28` | Admins | Export failure does not affect transactional operations. |
| **`M-21`** Audit Logs | `M-23`, `M-28` | `M-8`..`M-27` (Writers), Admins | Critical dependency for `M-15`/`M-22`: audit failure aborts privileged mutations. |
| **`M-22`** System Settings | `M-21`, `M-23`, `M-28` | `M-1`..`M-20`, `M-23`..`M-27` | Modules fall back safely to locked defaults if non-critical read fails. |
| **`M-23`** Auth & Role Management | `M-21`, `M-22`, `M-28` | All Protected Modules | Fail-closed: denies all protected requests if auth subsystem unavailable. |
| **`M-24`** Case Info Integration | `M-22`, `M-23`, `M-28` | `M-3`, `M-4` *(opt)*, `M-13`, `M-14`, `M-20` | Graceful degradation -> triggers unverified manual fallback in `M-3`. |
| **`M-25`** OCR Processing Engine | `M-22`, `M-28` | `M-5`, `M-14`, `M-17`, `M-20` | Graceful degradation -> user completes form manually while retaining uploaded document. |
| **`M-26`** QR Gen & Validation Engine | `M-22`, `M-23`, `M-28` | `M-6`, `M-9`, `M-10`, `M-11`, `M-12`, `M-14`, `M-16` | Critical path for pass generation and gate scanning. |
| **`M-27`** Notification System | `M-22`, `M-28` | `M-3`, `M-4`, `M-6`, `M-8`, `M-14`, `M-18`, `M-19`, `M-24` | Non-blocking: logs/queues failed delivery without rolling back parent workflow. |
| **`M-28`** DB & Security Mgmt | Windows 11, XAMPP, PostgreSQL, `M-22` | **ALL (`M-1`..`M-27`)** | Total system dependency; triggers clean `503` maintenance response if DB offline. |

---

## 3. Compact Cross-Module Interaction Matrix (`28 × 28` Summary)

*Key Core Service Fan-In / Fan-Out View (Reading: Row module depends on Column services):*

| Row Module | `M-21` Audit | `M-22` Config | `M-23` Auth/RBAC | `M-24` CNR | `M-25` OCR | `M-26` QR | `M-27` Notify | `M-28` DB/Sec | Peer Portal Links |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :--- |
| **`M-1`** | - | R | - | - | - | - | - | R | Links to `M-2, M-7, M-8` |
| **`M-2`** | - | R | CSRF | - | - | - | - | R | `M-1` -> `M-3, M-4` |
| **`M-3`** | - | R | CSRF/RL | X | - | - | X | W | `M-2, M-5` -> `M-6, M-7, M-14` |
| **`M-4`** | - | R | CSRF/RL | Opt | - | - | X | W | `M-2, M-5` -> `M-6, M-7, M-14` |
| **`M-5`** | - | R | CSRF/RL | - | X | - | - | W | `M-3, M-4` -> `M-17` |
| **`M-6`** | - | R | Session | R | - | X | X | W | `M-3, M-4, M-14` -> `M-7` |
| **`M-7`** | - | R | RL/Verify | - | - | - | - | R | `M-1, M-3, M-4, M-6, M-14` |
| **`M-8`** | W | R | X | - | - | - | X | W | `M-1, M-19` -> `M-9..M-12` |
| **`M-9`** | W (sec) | R | RBAC | - | - | X | - | W | `M-8` -> `M-10, M-11, M-12` |
| **`M-10`** | W (deny) | R | RBAC | - | - | X | - | W (Lock) | `M-9` -> `M-11..M-16` |
| **`M-11`** | W (disc) | R | RBAC | - | - | X | - | W (Lock) | `M-9, M-10` -> `M-12..M-16, M-20` |
| **`M-12`** | - | R | RBAC | - | - | R | - | R | `M-8..M-11` -> `M-16` |
| **`M-13`** | R | R | RBAC | R | R | - | - | R | Aggregates `M-10..M-19` |
| **`M-14`** | W | R | RBAC | R | R | X | X | W | `M-3, M-4, M-6, M-7, M-17` |
| **`M-15`** | W (Mand.) | R | RBAC | - | - | - | - | W (Lock) | `M-10, M-11` -> `M-13, M-16` |
| **`M-16`** | R | R | RBAC | - | - | R | - | R | `M-9..M-12, M-15` -> `M-20` |
| **`M-17`** | W | R | RBAC | - | R | - | - | R/W | `M-5, M-8, M-18` -> `M-14` |
| **`M-18`** | W | R | RBAC | - | - | - | X | W | `M-17` -> `M-13` |
| **`M-19`** | W | R | RBAC | - | - | - | X | W | `M-8, M-17` -> `M-13, M-16` |
| **`M-20`** | W (exp) | R | RBAC | R | R | R | - | R | `M-14..M-19` |
| **`M-21`** | - | R | RBAC | - | - | - | - | W/R | Consumed by all `M-8..M-27` |
| **`M-22`** | W | - | RBAC | - | - | - | - | W/R | Configures `M-1..M-27` |
| **`M-23`** | W | R | - | - | - | - | Opt | W/R | Enforces all auth/CSRF |
| **`M-24`** | - | R | RL | - | - | - | Opt | W/R | Serves `M-3, M-4, M-13, M-14` |
| **`M-25`** | - | R | - | - | - | - | - | W/R | Serves `M-5, M-14, M-17` |
| **`M-26`** | - | R | RBAC | - | - | - | - | W/R | Serves `M-6, M-9..M-12, M-14` |
| **`M-27`** | - | R | - | - | - | - | - | W/R | Serves `M-3..M-19` |
| **`M-28`** | - | R | - | - | - | - | - | - | Foundation for `M-1..M-27` |

*(Legend: `R` = Read, `W` = Write, `X` = Invoke/Execute, `RL` = Rate-Limit, `Opt` = Optional/Conditional, `Mand.` = Mandatory transactional coupling)*
