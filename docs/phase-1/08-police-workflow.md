# Deliverable 8: Police Workflow

**Document ID:** `CVMS-P1-DEL-08`  
**Covered Modules:** `M-8`, `M-9`, `M-10`, `M-11`, `M-12`, `M-19`, `M-23`, `M-26`, `M-27`

---

## 1. End-to-End Police Gate Operations Flowchart

```mermaid
flowchart TD
    R["M-8: Police Registration Request"] -->|"Initial Status: PENDING_VERIFICATION"| W["Wait for M-19 Admin Verification"]
    W -->|"M-19 Admin Rejected"| RJ["Account Rejected - Login Denied"]
    W -->|"M-19 Admin Activated"| L["M-8: Police Login & Gate Selection"]

    L -->|"ACTIVE Status Verified by M-23"| D["Police Dashboard"]
    D -->|"View Logs"| H["M-12: Own Scan History Only"]
    D -->|"Gate Duty"| S["M-9: Scan Visitor QR Code"]

    S --> V["M-26: Server Signature, Date & Status Check"]
    V -->|"Invalid / Expired / Cancelled / Wrong Date / Duplicate"| FAIL["Log FAILED Scan in scan_logs + Show Rejection"]

    V -->|"Valid & No Open IN Record"| EN["M-10: Entry Verification Mode"]
    EN --> EN1{"Physical ID Matches Visitor?"}
    EN1 -->|"Yes"| EN2["Confirm IN -> Atomic DB Lock + Create Open IN"]
    EN1 -->|"No - Identity Mismatch"| EN3["Reject Entry -> Log FAILED Identity Scan"]

    V -->|"Valid & Open IN Exists Inside Campus"| EX["M-11: Exit Verification Mode"]
    EX --> EX1{"Physical ID Matches & Exit Confirmed?"}
    EX1 -->|"Yes"| EX2["Confirm OUT -> Atomic DB Lock + Close IN Record"]
    EX1 -->|"No - Discrepancy"| EX3["Flag Discrepancy -> M-21 Audit Alert"]

    EN2 --> H
    EN3 --> H
    EX2 --> H
    FAIL --> H
```

---

## 2. Step-by-Step Police Workflows

### 2.1 Account Registration & Activation (`M-8` -> `M-19`)
1. Prospective officer accesses **`M-8`** registration form and submits personal, badge/service, rank, unit, contact, and credential details (plus ID doc if `Q-024` requires).
2. Account is persisted with `account_status = PENDING_VERIFICATION`; login is blocked.
3. Admin reviews and verifies officer in **`M-19`** -> sets `account_status = ACTIVE` (or `REJECTED`) and triggers **`M-27`** notification.

### 2.2 Login & Shift Checkpoint Setup (`M-8`)
1. Active Police officer logs in via **`M-8`** (`M-23` checks password, lockout limits, and live `ACTIVE` status).
2. Officer confirms active campus gate/checkpoint (`Q-025`) for the current shift.
3. If Admin suspends/deactivates the officer mid-shift in `M-19`, the very next request automatically invalidates their session.

### 2.3 Gate QR Scanning & Movement Adjudication (`M-9` -> `M-10` / `M-11`)
1. Officer scans visitor pass QR code (via webcam/tablet camera or USB handheld QR scanner) in **`M-9`**.
2. **`M-26`** verifies cryptographic HMAC signature, pass existence, non-cancellation, and visit date/time window:
   - **Rejected Scan:** If expired, tampered, cancelled, wrong date, or already completed (single-visit `PM-003`), `M-26` logs a `FAILED` scan record immediately and displays red rejection alert.
   - **No Open `IN` Record -> `M-10` Entry Verification:**
     1. Officer inspects displayed visitor identity, category, masked ID, and case verification badge.
     2. Physically verifies visitor's original government ID matches the pass.
     3. Checks **Identity Verified** and clicks **Confirm Entry (`IN`)**.
     4. PostgreSQL lock (`FOR UPDATE` + unique partial index) commits single open `IN` record; live occupancy increments immediately.
     5. If ID mismatches, officer clicks **Reject Entry** -> records denied entry without admitting visitor.
   - **Open `IN` Record Exists -> `M-11` Exit Verification:**
     1. Using the **same QR code**, `M-9` automatically switches to Exit Verification (`OUT`) mode showing entry timestamp & stay duration.
     2. Officer verifies identity and confirms **Confirm Exit (`OUT`)**.
     3. PostgreSQL lock closes the open `IN` record cleanly, updates live occupancy, and rejects any duplicate follow-up `OUT` scans (logging duplicates as `FAILED` scans).

### 2.4 Personal Scan History Review (`M-12`)
1. Officer opens **`M-12`** to inspect all scans performed by **their own account** (both confirmed `IN`/`OUT` and rejected/failed QR scans).
2. Server enforces strict `officer_user_id = current_user` isolation—officers cannot view peer officers' histories.
