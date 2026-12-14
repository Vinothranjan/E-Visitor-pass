# Deliverable 8 & 9 (Part B): Police Portal Screen Inventory & UX Specifications (`PP-01` to `PP-14`)

**Document ID:** `CVMS-P2-DEL-08-09B`  
**Modules Covered:** `M-8`, `M-9`, `M-10`, `M-11`, `M-12`, `M-23`, `M-26`, `M-27`, `M-28`

---

## Police Portal Master Screen Index

| Screen ID | Prompt Task Mapping | Module | Screen Name |
| :--- | :--- | :--- | :--- |
| `PP-01` | B.1 | `M-8`/`M-23` | Police Login |
| `PP-02` | 28-Mod Completeness | `M-8` | Police Officer Registration Request |
| `PP-03` | B.2 | `M-8` | Police Dashboard & Gate Selector |
| `PP-04` | 28-Mod Completeness | `M-8` | Police Profile & Password Management |
| `PP-05` | B.3 | `M-9` | QR Scanner (Ready / Hardware & Manual Mode) |
| `PP-06` | B.4 | `M-9` | Camera Permission Screen |
| `PP-07` | B.5 | `M-9` | Active Scanning State |
| `PP-08` | B.6 | `M-9`/`M-26` | Scanned Visitor Information Display |
| `PP-09` | B.7 | `M-10`/`M-11` | Physical Identity Verification Panel |
| `PP-10` | B.8 | `M-10`/`M-26` | Entry (`IN`) Confirmation Screen |
| `PP-11` | B.9 | `M-11`/`M-26` | Exit (`OUT`) Confirmation Screen |
| `PP-12` | B.10 | `M-9`/`M-26` | Invalid / Expired / Cancelled / Duplicate Pass Screen |
| `PP-13` | B.11 | `M-9`–`M-11` | Scan Failure / ID Mismatch / Network Error Screen |
| `PP-14` | B.12 | `M-12` | Personal Scan History (Own Scans Only) |

---

## Detailed UX Specifications (`PP-01` to `PP-14`)

### `PP-01`: Police Login (`M-8` / `M-23`)
1. **User objective:** Authenticate securely into the Gate Police Portal.
2. **Main action:** Enter Service Badge / Email + Password and click `Sign In` (`-> PP-03`).
3. **Secondary action:** Switch to `Register as Police Officer` (`-> PP-02`), request password recovery (`Q-026`), or return to Home (`VP-01`).
4. **Navigation path:** `VP-01` -> `PP-01` -> `PP-03`.
5. **Input requirements:** `login_identifier` (Badge Number / Email), `password`, `csrf_token`.
6. **Validation behaviour:** Rejects empty fields inline; server verifies `role == POLICE` AND `account_status == ACTIVE` before creating session.
7. **Loading state:** Disabled submit button with spinner (`"Authenticating..."`).
8. **Success state:** Redirects immediately to `PP-03` Police Dashboard.
9. **Error state:** Displays clear non-enumerating credential failure (`"Invalid credentials"`), brute-force lockout timer (`423 Locked`), or clear approval notice if credentials match a `PENDING_VERIFICATION` / `REJECTED` / `SUSPENDED` account.
10. **Empty state:** Clean centered login card (`440px`) with explicit note: `"New officer accounts require Admin verification prior to activation."`

### `PP-02`: Police Officer Registration Request (`M-8`)
1. **User objective:** Submit a new Police Officer account request for Administrator verification (`M-19`).
2. **Main action:** Complete badge, rank, unit, contact, and password fields and click `Submit Registration`.
3. **Secondary action:** Return to `Police Login` (`-> PP-01`).
4. **Navigation path:** `PP-01` -> `PP-02` -> Confirmation (`-> PP-01`).
5. **Input requirements:** Full Name, Service/Badge Number, Rank, Station/Unit, Official Email, Mobile Number, Password, Confirm Password, optional Service ID Document (`Q-024`).
6. **Validation behaviour:** Password complexity rules (`M-22`), unique badge/email validation, password confirmation match.
7. **Loading state:** Submit spinner (`"Submitting Request..."`).
8. **Success state:** Displays institutional confirmation banner (`"Registration Request Submitted — Your account is inactive until verified by an Administrator (M-19)."`).
9. **Error state:** Highlights duplicate badge/email or weak password requirements inline.
10. **Empty state:** Clean registration card displaying explicit Admin approval policy header.

### `PP-03`: Police Dashboard & Active Gate Selector (`M-8`)
1. **User objective:** Confirm active campus gate assignment, review shift metrics, and launch QR scanning immediately.
2. **Main action:** Click `Open QR Scanner` (`-> PP-05`).
3. **Secondary action:** Switch active gate (`Q-025`), view `My Scan History` (`-> PP-14`), or open `Profile & Password` (`-> PP-04`).
4. **Navigation path:** `PP-01` -> `PP-03` -> (`PP-05` / `PP-14` / `PP-04`).
5. **Input requirements:** `active_gate_id` selection (from `M-22` active gates).
6. **Validation behaviour:** Cannot launch `PP-05` until an active Gate/Checkpoint is confirmed.
7. **Loading state:** Gate switch confirmation spinner & skeleton KPI tiles.
8. **Success state:** Displays Officer Identity Badge, Active Gate pill, 4 personal shift counters (`My Scans`, `IN Confirmed`, `OUT Confirmed`, `Failed/Rejected`), and prominent `Open QR Scanner` launch card.
9. **Error state:** Session revoked / suspended mid-shift immediately forces logout to `PP-01` with suspension alert.
10. **Empty state:** On start of shift with `0` scans, KPI counters show `0` cleanly and recent scans panel reads `"No scans recorded yet during this shift."`

### `PP-04`: Police Profile & Password Management (`M-8`)
1. **User objective:** Inspect assigned officer details and change account password securely.
2. **Main action:** Submit `Update Password`.
3. **Secondary action:** Return to Dashboard (`-> PP-03`).
4. **Navigation path:** `PP-03` Header Profile -> `PP-04`.
5. **Input requirements:** `current_password`, `new_password`, `confirm_new_password`.
6. **Validation behaviour:** Verifies current password server-side (`M-23`) and enforces complexity policy (`M-22`).
7. **Loading state:** Button spinner (`"Updating Password..."`).
8. **Success state:** Green confirmation banner + `M-21` audit log recorded.
9. **Error state:** `"Current password incorrect"` or complexity mismatch shown inline.
10. **Empty state:** Blank password fields with visible officer metadata card (`Name`, `Badge ID`, `Rank`, `Station`).

### `PP-05`: QR Scanner — Ready / Hardware & Manual Mode (`M-9`)
1. **User objective:** Capture a visitor's QR pass via webcam/tablet camera, USB 2D scanner, or authorized Pass ID lookup (`Q-027`).
2. **Main action:** Scan QR pass (auto-triggers `M-26` lookup `-> PP-08` or `PP-12`).
3. **Secondary action:** Trigger camera permission (`-> PP-06`), type Pass Number manually (`Q-027`), or return to Dashboard (`-> PP-03`).
4. **Navigation path:** `PP-03` -> `PP-05` -> (`PP-06` / `PP-07` / `PP-08` / `PP-12` / `PP-13`).
5. **Input requirements:** Active camera frame OR USB keyboard-wedge QR token OR optional Pass ID string.
6. **Validation behaviour:** Ensures active Gate is selected; trims whitespace on hardware/manual scan input; debounces repeated frames (`2–3s`).
7. **Loading state:** `"Validating QR Pass with Server..."` overlay spinner during `M-26` inspection (`< 1s` target).
8. **Success state:** Routes instantly to `PP-08` (if valid) or `PP-12` (if invalid/expired/cancelled/duplicate).
9. **Error state:** Routes to `PP-13` if network outage or hardware error occurs.
10. **Empty state:** Clean dual-panel scanner workspace showing Active Gate pill, ready USB input box (`autofocus`), and camera initialization tile.

### `PP-06`: Camera Permission Screen (`M-9`)
1. **User objective:** Grant browser camera access (`getUserMedia`) so the gate tablet/laptop can scan visitor QR codes.
2. **Main action:** Click `Allow Camera Access` (`-> PP-07`).
3. **Secondary action:** Use `USB Handheld Scanner` input box or manual Pass ID fallback (`-> PP-05`) without needing camera!
4. **Navigation path:** `PP-05` -> `PP-06` -> (`PP-07` on grant OR `PP-05` USB mode on deny).
5. **Input requirements:** Browser camera permission prompt response.
6. **Validation behaviour:** Checks `navigator.mediaDevices` availability (flags HTTPS requirement `Q-053` cleanly if accessed over non-localhost HTTP!).
7. **Loading state:** `"Requesting Camera Access..."` indicator.
8. **Success state:** Camera stream activates seamlessly into `PP-07` Active Scanning State.
9. **Error state:** If permission denied or no camera detected, displays clear step-by-step browser permission unlock instructions + highlights USB scanner fallback.
10. **Empty state:** Clean instructional card inside the viewfinder box with Camera SVG icon and `[Enable Camera]` CTA.

### `PP-07`: Active Scanning State (`M-9`)
1. **User objective:** Align a visitor's printed or smartphone QR pass inside the viewfinder to decode automatically.
2. **Main action:** Hold QR in viewfinder -> auto-submits decoded payload to `M-26`.
3. **Secondary action:** `Switch Camera` (Front/Rear), `Pause Scanner`, or focus USB scanner box.
4. **Navigation path:** `PP-06` -> `PP-07` -> (`PP-08` / `PP-12` / `PP-13`).
5. **Input requirements:** Real-time video stream QR frame decode.
6. **Validation behaviour:** Filters empty/non-QR frames; enforces server-side HMAC validation (`M-26`) on decode (never trusting client payload text blindly!).
7. **Loading state:** Subtle corner-bracket viewfinder scan line; switches immediately to `"Checking Pass Status..."` upon decode.
8. **Success state:** Plays crisp confirmation beep/visual highlight (`250ms`) and displays `PP-08` + `PP-09`.
9. **Error state:** Invalid/tampered/expired/cancelled QR transitions immediately to `PP-12` (and logs failed scan!).
10. **Empty state:** Live unobstructed viewfinder displaying subtle targeting corner brackets and `"Position QR code inside frame"` helper text.

### `PP-08`: Scanned Visitor Information Display (`M-9` / `M-26`)
1. **User objective:** Inspect full verified pass details, visitor identity, category/case status, and current campus state (`Outside` vs `Inside`).
2. **Main action:** Review details and proceed to `PP-09` Physical Identity Verification (`-> PP-10` or `PP-11`).
3. **Secondary action:** Click `Cancel / Scan Next` (`-> PP-05`).
4. **Navigation path:** `PP-05`/`PP-07` -> `PP-08` + `PP-09` -> (`PP-10` / `PP-11` / `PP-13`).
5. **Input requirements:** Validated `M-26` pass token response.
6. **Validation behaviour:** Server returns authoritative direction (`IN` vs `OUT`) strictly from PostgreSQL open-movement state.
7. **Loading state:** Brief card skeleton during `M-26` response fetch.
8. **Success state:** Renders clear direction banner (`ELIGIBLE FOR ENTRY [IN]` green OR `ALREADY INSIDE — ELIGIBLE FOR EXIT [OUT]` blue showing Entry Time & Stay Duration), Visitor Name, Category/Subcategory, Masked Gov ID (`XXXX-XXXX-1234`), Case/CNR Verification Badge (`Officially Verified` vs `Manual Unverified`), and Applicant info if `On-Behalf`.
9. **Error state:** If pass invalidated between scan and render, drops cleanly to `PP-12`.
10. **Empty state:** Optional fields (like Email or Companion note) render `"Not provided"` cleanly without layout shifts.

### `PP-09`: Physical Identity Verification Panel (`M-10` / `M-11`)
1. **User objective:** Confirm that the person standing at the gate matches the government ID and pass details retrieved in `PP-08`.
2. **Main action:** Check `[ ] Physical Government ID Verified` and click `Confirm Entry (IN)` (`-> PP-10`) OR `Confirm Exit (OUT)` (`-> PP-11`).
3. **Secondary action:** Click `Reject — Identity Mismatch / Security Hold` (`-> PP-13`).
4. **Navigation path:** Co-located with `PP-08` -> routes to `PP-10`, `PP-11`, or `PP-13`.
5. **Input requirements:** `identity_verified` boolean checkbox (Mandatory for confirm); optional `officer_remarks`; mandatory `rejection_reason` if rejecting.
6. **Validation behaviour:** `Confirm Entry`/`Confirm Exit` button remains strictly disabled until `identity_verified` is checked! Reject requires reason selection.
7. **Loading state:** Button locks with spinner (`"Recording Entry..."` / `"Recording Exit..."`) preventing accidental double-taps.
8. **Success state:** Transitions to `PP-10` or `PP-11` confirmation banner.
9. **Error state:** If another gate officer scanned concurrently (`HTTP 409`), transitions cleanly to `PP-12` Duplicate Scan Alert; if mismatch rejected, moves to `PP-13`.
10. **Empty state:** Unchecked `48px`-hit-target verification checklist awaiting officer confirmation.

### `PP-10`: Entry (`IN`) Confirmation Screen (`M-10` / `M-26`)
1. **User objective:** Confirm campus `IN` was recorded cleanly and prepare for the next visitor.
2. **Main action:** Click `Scan Next Visitor` (`-> PP-05` / `PP-07`).
3. **Secondary action:** View entry in `My Scan History` (`-> PP-14`).
4. **Navigation path:** `PP-09` (`Confirm IN`) -> `PP-10` -> `PP-05`.
5. **Input requirements:** Validated `IN` commit response.
6. **Validation behaviour:** Displays authoritative server timestamp (`entry_at`), Gate ID, and confirming Officer Badge.
7. **Loading state:** Inherited from `PP-09` commit action.
8. **Success state:** Bold green institutional confirmation card (`ENTRY CONFIRMED — IN RECORDED`) showing Visitor Name, Pass Number, Entry Timestamp, and `"Visitor is now counted INSIDE campus"`.
9. **Error state:** Handled via `PP-12` (duplicate/cancelled) or `PP-13` (DB/network error).
10. **Empty state:** N/A (transient post-action confirmation screen).

### `PP-11`: Exit (`OUT`) Confirmation Screen (`M-11` / `M-26`)
1. **User objective:** Confirm campus `OUT` closed the visitor's open `IN` record cleanly and prepare for the next scan.
2. **Main action:** Click `Scan Next Visitor` (`-> PP-05` / `PP-07`).
3. **Secondary action:** View exit in `My Scan History` (`-> PP-14`).
4. **Navigation path:** `PP-09` (`Confirm OUT`) -> `PP-11` -> `PP-05`.
5. **Input requirements:** Validated `OUT` commit response.
6. **Validation behaviour:** Server confirms open `IN` matched and closed (`exit_at >= entry_at`).
7. **Loading state:** Inherited from `PP-09` commit action.
8. **Success state:** Bold blue institutional confirmation card (`EXIT CONFIRMED — OUT RECORDED`) displaying Pass Number, Entry Time, Exit Time, Computed Campus Duration, and pass completion note (per `PM-003`).
9. **Error state:** Handled via `PP-12` (duplicate exit / no open IN) or `PP-13`.
10. **Empty state:** N/A (transient post-action confirmation screen).

### `PP-12`: Invalid / Expired / Cancelled / Duplicate Pass Screen (`M-9` / `M-26`)
1. **User objective:** Immediately understand why a scanned QR pass is denied and confirm the failed attempt has been recorded.
2. **Main action:** Click `Scan Next Visitor` (`-> PP-05`).
3. **Secondary action:** View failure logged in `My Scan History` (`-> PP-14`).
4. **Navigation path:** `PP-05`/`PP-07`/`PP-09` -> `PP-12` -> `PP-05`.
5. **Input requirements:** Rejected validation response from `M-26`.
6. **Validation behaviour:** Displays exact rejection reason (`EXPIRED_PASS`, `CANCELLED_BY_ADMIN`, `INVALID_OR_TAMPERED_QR`, `WRONG_VISIT_DATE`, `ALREADY_EXITED`, `DUPLICATE_IN_PREVENTED`, `DUPLICATE_OUT_PREVENTED`).
7. **Loading state:** Inherited from `M-26` check.
8. **Success state:** *(Expected denial outcome)* High-contrast red warning screen (`PASS REJECTED — DO NOT ADMIT`) confirming `"Scan attempt recorded in audit & scan logs"`.
9. **Error state:** If failed-scan logging itself hit network loss, prompts officer via `PP-13`.
10. **Empty state:** N/A.

### `PP-13`: Scan Failure / Identity Mismatch / Network Error Screen (`M-9`–`M-11`)
1. **User objective:** Recover cleanly when gate scanning fails due to physical identity denial, camera hardware malfunction, or server connectivity loss.
2. **Main action:** Click `Retry Scan / Return to Scanner` (`-> PP-05`).
3. **Secondary action:** Escalate / notify Admin Desk (`Q-029`, `Q-030`).
4. **Navigation path:** `PP-05` / `PP-07` / `PP-09` -> `PP-13` -> `PP-05`.
5. **Input requirements:** Error context (`IDENTITY_MISMATCH_DENIED`, `EXIT_DISCREPANCY`, `CAMERA_UNAVAILABLE`, `SERVER_UNREACHABLE`).
6. **Validation behaviour:** Never admits/closes a visitor silently during network or camera errors.
7. **Loading state:** Spinner on `Retry Connection`.
8. **Success state:** When connection returns or retry triggers, returns cleanly to `PP-05`.
9. **Error state:** Clear non-technical diagnostic banner stating whether the denial was logged (`IDENTITY_MISMATCH_DENIED`) or requires connectivity recovery (`SERVER_UNREACHABLE`).
10. **Empty state:** N/A.

### `PP-14`: Personal Scan History (`M-12`)
1. **User objective:** Review all successful and failed QR scans recorded specifically by the currently logged-in Police officer.
2. **Main action:** Filter and inspect personal scan events (`IN`, `OUT`, `FAILED`).
3. **Secondary action:** Clear filters or return to `QR Scanner` (`-> PP-05`).
4. **Navigation path:** `PP-03` / Top Nav `My Scan History` -> `PP-14`.
5. **Input requirements:** Optional filters (`date_from`, `date_to`, `outcome`: `ALL`/`SUCCESS`/`FAILED`, `direction`: `IN`/`OUT`/`REJECTED`, `search_query`).
6. **Validation behaviour:** Backend enforces `officer_user_id = current_authenticated_officer` unconditionally; zero officer-switcher input exists!
7. **Loading state:** Table row skeleton shimmer (`5 rows`) during query/filter update.
8. **Success state:** Chronological table listing Timestamp, Pass Number, Visitor Name, Category, Direction, Outcome (`SUCCESS` green/blue vs `FAILED` red + failure reason), Gate, and Scope notice (`"Showing your own scan history only"`).
9. **Error state:** Invalid date range alert (`date_from > date_to`) or HTTP `403` security redirect if session expired.
10. **Empty state:** Clean table zero-state (`"No scans match your selected filters"` + `[Reset Filters]`).
