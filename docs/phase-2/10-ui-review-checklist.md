# Deliverable 10: UI/UX Review Checklist & 28-Module Coverage Audit

**Document ID:** `CVMS-P2-DEL-10`  
**Phase Gate:** All three portals (`Visitor`, `Police`, `Admin`) require stakeholder review & approval before Phase 3 begins.

---

## 1. 28-Module-to-Screen Completeness Audit

| Module | Module Name | Mapped UI Screens / States | Coverage Status |
| :--- | :--- | :--- | :---: |
| `M-1` | Home Page | `VP-01`, `VP-17` | Verified |
| `M-2` | Visitor Category Selection | `VP-02` | Verified |
| `M-3` | Litigant Registration | `VP-03`, `VP-04`, `VP-05`, `VP-06`, `VP-07`, `VP-12` | Verified |
| `M-4` | Others Registration | `VP-08`, `VP-12` | Verified |
| `M-5` | Document Upload and OCR | `VP-09`, `VP-10`, `VP-11` | Verified |
| `M-6` | Visitor Pass Generation *(Pending Mentor)* | `VP-14`, `VP-15`, `AP-14` (Flexible Configurable UI) | Verified |
| `M-7` | Application Tracking | `VP-13` (Selective to Approval-Gated Apps) | Verified |
| `M-8` | Police Login & Account Mgmt | `PP-01`, `PP-02`, `PP-03`, `PP-04` | Verified |
| `M-9` | QR Scanner | `PP-05`, `PP-06`, `PP-07`, `PP-08`, `PP-12`, `PP-13` | Verified |
| `M-10` | Entry Verification | `PP-08`, `PP-09`, `PP-10`, `PP-13` | Verified |
| `M-11` | Exit Verification | `PP-08`, `PP-09`, `PP-11`, `PP-13` | Verified |
| `M-12` | Police Scan History | `PP-14` (Self-Only), `AP-06` (Admin All-Officers) | Verified |
| `M-13` | Admin Dashboard | `AP-02` | Verified |
| `M-14` | Visitor Management | `AP-03`, `AP-04` | Verified |
| `M-15` | Live Visitor Monitoring | `AP-05` + Manual Exit Correction Modal | Verified |
| `M-16` | Entry and Exit Records | `AP-06` (Dual Tabs: Movements + All Police Scans) | Verified |
| `M-17` | Document Management | `AP-07`, `AP-04`, `AP-09` | Verified |
| `M-18` | Employee Management | `VP-16` (Intake w/ Orig Auth Doc), `AP-08`, `AP-09` | Verified |
| `M-19` | Police Management | `AP-10`, `AP-11` | Verified |
| `M-20` | Reports and Analytics | `AP-12` | Verified |
| `M-21` | Audit Logs | `AP-13` (Immutable + Before/After Diff Drawer) | Verified |
| `M-22` | System Settings | `AP-14` (Configurable `M-6` Rules + Locked Invariants) | Verified |
| `M-23` | Auth & Role Management | `PP-01`, `AP-01`, RBAC Banners across all portals | Verified |
| `M-24` | Case Information Integration | `VP-05`, `VP-06` (Verified vs Unverified Fallback), `AP-15` | Verified |
| `M-25` | OCR Processing Engine | `VP-10`, `VP-11` (Non-Authenticity & Aadhaar Guard), `AP-07`, `AP-15` | Verified |
| `M-26` | QR Gen & Validation Engine | `VP-14`, `PP-05`–`PP-12`, `AP-04` (Revoke) | Verified |
| `M-27` | Notification System | `VP-12`, `VP-13`, `AP-14`, `AP-15` | Verified |
| `M-28` | DB & Security Management | `VP-17`, `AP-07` (Vault), `AP-13` (Append-Only), `AP-15` | Verified |

---

## 2. Phase 2 UI/UX Quality & Compliance Checklist

### Institutional & Domain Fidelity
- [x] **Zero-Courtroom Tracking Scope:** Home page (`VP-01`) and Pass (`VP-14`) explicitly state campus-level entry/exit only.
- [x] **Litigant Self vs. On-Behalf Separation (`VP-03`/`VP-04`):** Distinct, clearly labeled Applicant and Actual Litigant sections designed side-by-side/stacked.
- [x] **CNR Official Verification vs. Manual Fallback (`VP-05`/`VP-06`):** Manual fields appear ONLY when court integration is unavailable and carry persistent `"Not Officially Verified"` warning badges.
- [x] **Official Hearing Date Enforcement (`VP-07`):** Case hearing purpose clearly shows official hearing date and locks selection against unauthorized dates.
- [x] **Court Observer Approval Clarity (`VP-02`/`VP-08`/`VP-13`):** Compulsory purpose, case details, and mandatory Admin approval banner displayed prominently; `M-7` tracking clearly scoped only to approval-gated applications.
- [x] **Masked Aadhaar & Non-Authenticity OCR UX (`VP-09`–`VP-11`):** Masking diagram provided, unmasked 12-digit alert state designed, editable correction fields provided, and explicit non-authenticity warning displayed.
- [x] **Flexible `M-6` Pass UI (`VP-14`/`VP-15`/`AP-14`):** Issuance label, validity window, re-entry toggle, and download options designed flexibly pending mentor sign-off.
- [x] **Police Gate Ergonomics (`PP-05`–`PP-14`):** Large `48px+` confirmation buttons, distinct green (`IN`), blue (`OUT`), and red (`REJECTED`) banners, physical ID checkbox lock, camera + USB scanner fallback, and strict self-only scan history banner.
- [x] **Admin Governance Fidelity (`AP-02`–`AP-15`):** Zero auto-exit bulk buttons on Live Occupancy (`AP-05`), mandatory reason + `M-21` audit warning on manual exit correction modal, mandatory original authorization doc inspection checkbox on Employee verification (`AP-09`), All-Police scan history tab (`AP-06`), and immutable Before/After diff drawer (`AP-13`).

### Visual Craft, Accessibility & Technical Guardrails
- [x] **Zero Decorative Emojis:** All interface iconography uses clean geometric SVG strokes.
- [x] **WCAG Contrast & Triple Encoding:** Status tags pair background tint + border + icon + label (`tabular-nums` for all codes/timestamps).
- [x] **Responsive & Print Ready:** Mobile-first breakpoints (`xs`–`xl`), collapsible Admin drawer `<1024px`, and dedicated `@media print` pass/report rules.
- [x] **Zero Backend / DB Code:** Strictly static HTML5/CSS3/Vanilla JS design prototypes and markdown specifications only; no PHP or PostgreSQL modifications executed.

---

## 3. Phase 2 Sign-Off Gate

Please inspect the design specifications in `docs/phase-2/` and open [prototype/index.html](file:///c:/Users/Nanga%203%20Peru/Desktop/E-visitor%20pass/docs/phase-2/prototype/index.html) in a browser to review the live interactive layouts for all three portals.

**Proceeding to Phase 3 (Database Schema & Backend/Frontend Engineering) is held pending your approval of:**
1. Visitor Portal Design (`VP-01`–`VP-17`)
2. Police Portal Design (`PP-01`–`PP-14`)
3. Admin Portal Design (`AP-01`–`AP-15`)
4. Remaining Phase 1 Decisions (`Q-001`–`Q-054`, `PM-001`–`PM-008`) where needed before Phase 3 coding begins.
