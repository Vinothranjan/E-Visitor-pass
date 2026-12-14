# Deliverable 9: Admin Workflow

**Document ID:** `CVMS-P1-DEL-09`  
**Covered Modules:** `M-13` through `M-22`, plus cross-portal oversight of `M-6`, `M-7`, `M-12`, `M-23`–`M-28`

---

## 1. Admin Portal Operational Flowchart

```mermaid
flowchart TD
    L["Admin Login via M-23"] -->|"ACTIVE ADMIN Verified"| DB["M-13: Admin Dashboard"]

    DB --> VM["M-14: Visitor Management"]
    VM -->|"Court Observer / Escalated App"| VM1{"Inspect Dossier, Case & M-17 Docs"}
    VM1 -->|"Approve"| VM2["Update M-7 -> Trigger M-6 Pass -> M-27 Notify"]
    VM1 -->|"Reject with Reason"| VM3["Update M-7 Rejected -> M-27 Notify -> M-21 Audit"]
    VM -->|"Revoke Active Pass"| VM4["Cancel in M-26 -> M-21 Audit"]

    DB --> LM["M-15: Live Visitor Monitoring"]
    LM -->|"Open IN Without OUT"| LM1["Highlight Inside / Overstay - Never Auto-Close"]
    LM1 -->|"Authorized Exit Correction"| LM2["Record Manual OUT + Mandatory Reason + M-21 Audit"]

    DB --> REC["M-16: Entry/Exit & All-Police Scan Records"]
    DB --> DOC["M-17: Document Management"]
    DB --> EMP["M-18: Employee Management"]
    EMP -->|"Verify Original Org Auth Doc"| EMP1{"Manual Approve or Reject"}
    EMP1 -->|"Decision"| EMP2["Update Account + M-27 Notify + M-21 Audit"]

    DB --> POL["M-19: Police Management"]
    POL -->|"Verify Pending Officer"| POL1{"Activate / Reject / Suspend"}
    POL1 -->|"Decision"| POL2["Update Account / Kill Session + M-27 + M-21 Audit"]

    DB --> REP["M-20: Reports & Analytics"]
    DB --> AUD["M-21: Immutable Audit Logs"]
    DB --> SET["M-22: System Settings & Provisional M-6 Rules"]
    SET -->|"Save Validated Config"| AUD
```

---

## 2. Step-by-Step Admin Workflows

### 2.1 Dashboard & Situational Awareness (`M-13`)
1. Admin authenticates through Admin Login (`M-23`).
2. `M-13` polls live operational metrics: current campus occupancy (`IN` without `OUT`), daily totals, category counts, pending approvals (`M-14`, `M-18`, `M-19`), overstay alerts (`M-15`), and `M-24`/`M-25` health alerts.

### 2.2 Visitor Approvals & Pass Control (`M-14` & `M-17`)
1. Admin opens Pending Queue (Court Proceedings Observers and any escalated manual-fallback applications).
2. Reviews separated **Applicant** and **Actual Litigant/Visitor** info, checks **Officially Verified vs. Manual Unverified** case badge, and inspects uploaded ID via **`M-17`** secure viewer (each view writes to `M-21`, comparing OCR extracted fields against visitor-edited fields).
3. Marks application `Under Verification`, then decides:
   - **Approve:** Locks row -> marks `Approved` -> triggers provisional **`M-6`** pass generation -> status becomes `Pass Generated` on `M-7` -> dispatches `M-27` notification -> logs in `M-21`.
   - **Reject:** Enters mandatory public rejection reason -> updates `M-7` -> dispatches `M-27` -> logs in `M-21`.
4. For active passes needing revocation, Admin cancels pass in `M-14` with mandatory reason -> immediately enforced by `M-26` at gates.

### 2.3 Live Occupancy & Missing-OUT Corrections (`M-15`)
1. Admin inspects visitors whose `IN` has no matching `OUT`; prior-day or post-closing entries appear clearly flagged as overstays (system NEVER auto-exits them).
2. When authorized to close an unclosed exit (e.g., visitor exited without gate scan), Admin selects the open `IN` record, inputs verified exit time, reason category, and justification.
3. System atomically closes the movement (`MANUALLY_CLOSED`) and inserts an immutable before/after record into **`M-21`**.

### 2.4 Entry/Exit & All-Police Scan Oversight (`M-16`)
1. Admin reviews historical `IN`/`OUT` pairs (seeing Police-scanned exits separately from Admin-corrected exits).
2. Switches to All-Police Scan History tab to audit **all officers'** successful and failed scans across gates.

### 2.5 Employee & Police Verification Workflows (`M-18`, `M-19`)
1. **Employee Management (`M-18`):** Inspects employee submission + compulsory **original organizational authorization document** via `M-17` -> confirms physical/original verification checkbox -> manually Approves or Rejects (with reason) -> notifies via `M-27` and logs in `M-21`.
2. **Police Management (`M-19`):** Reviews pending Police registrations -> activates (`ACTIVE`) or rejects (`REJECTED`) -> manages suspensions/unlocks (suspending an active officer immediately revokes their `M-8` session) -> logs in `M-21`.

### 2.6 Governance: Reports, Audit Logs & System Settings (`M-20`, `M-21`, `M-22`)
1. Generates and exports filtered operational analytics (`M-20`), logging exports in `M-21`.
2. Inspects immutable audit trails (`M-21`) across all actors and modules (read-only, zero edit/delete capability).
3. Configures gates, timeouts, retention, CNR/OCR limits, and provisional `M-6` pass rules (`M-22`), with locked finalized guardrails protected and every settings diff recorded in `M-21`.
