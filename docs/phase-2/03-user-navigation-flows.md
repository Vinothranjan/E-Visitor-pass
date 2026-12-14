# Deliverable 4: User Navigation Flows

**Document ID:** `CVMS-P2-DEL-04`  
**Scope:** Visual screen-to-screen navigation flows for **Visitor Portal**, **Police Portal**, and **Admin Portal** using Phase 2 Screen IDs (`VP-*`, `PP-*`, `AP-*`).

---

## 1. Visitor Portal Navigation Flow (`VP-01` – `VP-17`)

```mermaid
flowchart TD
    VP01["VP-01: Home Page (M-1)"] -->|"Apply for Pass"| VP02["VP-02: Category Selection (M-2)"]
    VP01 -->|"Track Approval App"| VP13["VP-13: Application Tracking (M-7)"]
    VP01 -->|"Employee Reg Link"| VP16["VP-16: Employee Registration (M-18)"]

    VP02 -->|"Litigant"| VP03["VP-03: Litigant Self (M-3)"]
    VP02 -->|"Litigant On-Behalf"| VP04["VP-04: Applicant & Litigant Split (M-3)"]
    VP02 -->|"Others (All 5)"| VP08["VP-08: Others Registration (M-4)"]

    VP03 --> VP05["VP-05: CNR Lookup (M-24)"]
    VP04 --> VP05
    VP05 -->|"Official Found / Unavailable Fallback"| VP06["VP-06: Case Info Review (M-3)"]
    VP06 --> VP07["VP-07: Visit Purpose & Date Lock (M-3)"]
    VP07 --> VP09["VP-09: Document Upload (M-5)"]

    VP08 --> VP09
    VP09 --> VP10["VP-10: OCR Processing State (M-25)"]
    VP10 --> VP11["VP-11: OCR Review & Correction (M-5)"]
    VP11 --> VP12["VP-12: Review & Submit"]

    VP12 -->|"Standard Validated (Provisional M-6)"| VP14["VP-14: Visitor Pass Display (M-6)"]
    VP12 -->|"Court Observer / Approval Required"| VP13
    VP13 -->|"Status = Pass Generated"| VP14
    VP14 --> VP15["VP-15: Download & Print Pass (M-6)"]
```

---

## 2. Police Portal Navigation Flow (`PP-01` – `PP-14`)

```mermaid
flowchart TD
    PP01["PP-01: Police Login (M-8)"] -->|"New Officer"| PP02["PP-02: Police Reg Request (M-8)"]
    PP01 -->|"ACTIVE Officer Verified"| PP03["PP-03: Police Dashboard & Gate Select (M-8)"]
    PP03 -->|"Account Settings"| PP04["PP-04: Profile & Password (M-8)"]
    PP03 -->|"Personal Logs"| PP14["PP-14: My Scan History Only (M-12)"]
    PP03 -->|"Start Gate Scanning"| PP05["PP-05: QR Scanner Ready (M-9)"]

    PP05 -->|"Needs Camera Permission"| PP06["PP-06: Camera Permission Screen"]
    PP06 -->|"Granted"| PP07["PP-07: Active Scanning State"]
    PP05 -->|"USB Scanner / Manual ID"| PP08["PP-08: Visitor Info Retrieved (M-9)"]
    PP07 -->|"Valid QR Decoded"| PP08
    PP07 -->|"Expired / Cancelled / Invalid / Dup"| PP12["PP-12: Invalid Pass Screen (M-26)"]
    PP05 -->|"Camera / Network Error"| PP13["PP-13: Scan Failure Screen"]

    PP08 --> PP09["PP-09: Physical Identity Verification"]
    PP09 -->|"No Open IN + Verified"| PP10["PP-10: IN Confirmation (M-10)"]
    PP09 -->|"Open IN Exists + Verified"| PP11["PP-11: OUT Confirmation (M-11)"]
    PP09 -->|"ID Mismatch"| PP13

    PP10 -->|"Scan Next"| PP05
    PP11 -->|"Scan Next"| PP05
    PP12 -->|"Scan Next"| PP05
    PP13 -->|"Retry / Reset"| PP05
    PP10 -.->|"Auto-recorded"| PP14
    PP11 -.->|"Auto-recorded"| PP14
    PP12 -.->|"Failed scan recorded"| PP14
```

---

## 3. Admin Portal Navigation Flow (`AP-01` – `AP-15`)

```mermaid
flowchart TD
    AP01["AP-01: Admin Login (M-23)"] -->|"ACTIVE ADMIN"| AP02["AP-02: Admin Dashboard (M-13)"]

    AP02 --> AP03["AP-03: Visitor Management (M-14)"]
    AP03 -->|"Inspect Application"| AP04["AP-04: Visitor Detail & Decision (M-14)"]

    AP02 --> AP05["AP-05: Live Campus Occupancy (M-15)"]
    AP02 --> AP06["AP-06: Entry/Exit & All Police Scans (M-16)"]
    AP02 --> AP07["AP-07: Document Management (M-17)"]

    AP02 --> AP08["AP-08: Employee Management (M-18)"]
    AP08 -->|"Verify Original Doc"| AP09["AP-09: Employee Verification (M-18)"]

    AP02 --> AP10["AP-10: Police Management (M-19)"]
    AP10 -->|"Approve / Suspend"| AP11["AP-11: Police Approval & Lifecycle (M-19)"]
    AP10 -->|"View Officer Scans"| AP06

    AP02 --> AP12["AP-12: Reports & Analytics (M-20)"]
    AP02 --> AP13["AP-13: Audit Logs (M-21)"]
    AP02 --> AP14["AP-14: System Settings (M-22)"]
    AP02 -->|"Health Alert Drawer"| AP15["AP-15: Integration & Notify Health"]
```
