# Deliverable 7: Visitor Workflow

**Document ID:** `CVMS-P1-DEL-07`  
**Covered Modules:** `M-1`, `M-2`, `M-3`, `M-4`, `M-5`, `M-6` *(Provisional)*, `M-7`, `M-14`, `M-24`, `M-25`, `M-26`, `M-27`

---

## 1. End-to-End Visitor Journey Overview

```mermaid
flowchart TD
    A["M-1: Home Page"] -->|"Apply for Pass"| B["M-2: Select Category"]
    A -->|"Track Approval Application"| T["M-7: Application Tracking"]
    B -->|"Litigant"| C["M-3: Litigant Registration"]
    B -->|"Others"| D["M-4: Others Registration"]

    C --> C1{"Self or On-Behalf?"}
    C1 -->|"Self"| C2["Populate Applicant + Actual Litigant"]
    C1 -->|"On Behalf"| C3["Separate Applicant & Actual Litigant"]
    C2 --> C4["M-24: CNR Case Lookup"]
    C3 --> C4

    C4 -->|"Integration Available"| C5["Display Officially Verified Case Data"]
    C4 -->|"Integration Unavailable"| C6["Permitted Manual Fallback - Unverified"]
    C5 --> C7{"Purpose of Visit"}
    C6 --> C7

    C7 -->|"Case Hearing"| C8["Enforce Official Scheduled Hearing Date"]
    C7 -->|"Advocate Visit"| C9["Collect Advocate Details & Validate"]
    C7 -->|"Other Legitimate"| C10["Collect Specific Purpose & Validate"]

    C8 --> E["M-5: Compulsory Gov Doc Upload & M-25 OCR"]
    C9 --> E
    C10 --> E

    D --> D1{"Subcategory"}
    D1 -->|"Witness / Companion / Police / Attendee"| D2["Manual Entry + M-5 Masked Aadhaar OCR"]
    D1 -->|"Court Proceedings Observer"| D3["Compulsory Purpose + Case Details + M-5 OCR"]

    D2 --> V{"Validation & Approval Gate"}
    E --> V
    D3 -->|"Mandatory Admin Approval"| Q["Generate Reference No -> Status: Submitted"]

    V -->|"Normal Validation Passed - Auto Mode Prov."| P["M-6: Generate QR Pass via M-26"]
    V -->|"Escalated e.g. Manual Hearing Fallback"| Q

    Q --> T
    T -->|"M-14 Admin Approved"| P
    T -->|"M-14 Admin Rejected"| R["Display Rejected + Reason"]
    P --> DL["View & Download QR Pass"]
```

---

## 2. Detailed Step-by-Step Visitor Workflows

### 2.1 Flow A — Litigant Self-Application (`M-1` -> `M-2` -> `M-3` -> `M-5` -> `M-6` / `M-7`)
1. Visitor opens **Home Page (`M-1`)**, reads campus-only scope & mandatory ID rules, clicks **Apply for Visitor Pass**.
2. In **`M-2`**, selects **Litigant** -> routed to **`M-3`**.
3. Selects **Applying Personally (`SELF`)**.
4. Enters **CNR Number** -> frontend invokes `M-24`:
   - *Official Data Found:* System renders verified case details and official scheduled hearing date.
   - *CNR Service Unavailable:* System displays warning and enables **Manual-Entry Fallback** flagged explicitly as `Unverified`.
   - *CNR Not Found (service online):* Blocks progression (`Q-013` clarifies zero fallback for invalid CNRs).
5. Selects **Purpose of Visit**:
   - *Case Hearing:* Visit date MUST match officially scheduled hearing date (`M-24`). Visitor-entered mismatched dates are blocked. If `M-24` was unavailable (manual fallback), application escalates per `M-22`/`Q-013` instead of blind auto-approval.
   - *Advocate Visit:* Enters advocate name/bar details (`Q-012`), validates rules.
   - *Other Legitimate Court Visit:* Enters detailed purpose justification, validates (`Q-014`).
6. Uploads compulsory government-issued ID in **`M-5`** -> **`M-25`** runs OCR -> visitor reviews & corrects extracted fields (without storing full Aadhaar or treating OCR as authenticity proof).
7. Submits application -> if validated & eligible under provisional **`M-6`** rules, QR pass is generated immediately (`M-26`) and displayed for download/print.

### 2.2 Flow B — On-Behalf Litigant Application (`M-3`)
1. Applicant selects **Applying on Behalf of Litigant (`ON_BEHALF`)** (critical when litigant is arrested or incapacitated).
2. System captures **separate Applicant fields** (Name, Mobile, Relationship, On-Behalf Reason) AND **separate Actual Litigant fields** (Name, Party Role, Custody Status, etc.).
3. Performs CNR lookup (`M-24`), Purpose validation, and Compulsory Document Upload (`M-5`).
4. Pass holder attribution follows finalized clarification `Q-008` (distinguishing Applicant entering campus vs. Actual Litigant).

### 2.3 Flow C — Others Standard Subcategories (`M-4`)
*(Applies to: `Witness`, `Witness companion`, `Police`, `Court attendee`)*
1. Visitor selects **Others** -> chosen subcategory in **`M-2`** -> routed to **`M-4`**.
2. Uploads compulsory government document / Masked Aadhaar (`M-5`) -> **`M-25`** extracts permitted fields -> visitor reviews and corrects extracted fields (or fills manually).
3. Enters subcategory-specific context and visit date.
4. Passes normal automated validation -> proceeds directly to provisional **`M-6`** QR Pass generation (NOT forced into Admin approval queue / `M-7`).

### 2.4 Flow D — Court Proceedings Observer (`M-4` -> `M-7` -> `M-14` -> `M-6`)
1. Visitor selects **Others** -> **People visiting to observe ongoing court proceedings** in **`M-2`**.
2. In **`M-4`**, system enforces:
   - Compulsory detailed **Purpose of Visit**.
   - Compulsory **Relevant Case Details**.
   - Compulsory Masked Aadhaar / Gov ID upload + OCR review (`M-5`).
3. Submission ALWAYS creates an approval-gated request (`is_approval_required = true`), issues a unique **Reference Number**, dispatches confirmation (`M-27`), and directs visitor to **`M-7` Application Tracking**.
4. Visitor checks **`M-7`** using Reference Number + verification factor (`Q-022`), observing statuses: `Submitted` -> `Under Verification` -> `Approved` (or `Rejected` with reason) -> `Pass Generated`.
5. Once `Pass Generated`, visitor views and downloads the pass directly via **`M-6`**.
