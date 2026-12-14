# Deliverable 7: Reusable Component Library

**Document ID:** `CVMS-P2-DEL-07`  
**Scope:** Complete inventory of reusable HTML5/CSS3/Vanilla JS UI components shared across Visitor, Police, and Admin portals, defining variants, states, accessibility contracts, and usage boundaries.

---

## 1. Component Catalog

| Component | Variants | Interactive States | Accessibility & Usage Rules |
| :--- | :--- | :--- | :--- |
| **`cvms-btn` (Buttons)** | `primary` (Navy), `secondary` (Slate Outline), `brass` (Institutional Accent), `success` (Entry Green), `info` (Exit Blue), `danger` (Reject/Revoke Red), `ghost` | Default, Hover, Focus-Visible, Active, Disabled, Loading (inline SVG spinner + `aria-busy="true"`) | Min height `44px` (`48px` for Police gate CTAs). Always contains clear verb + optional `16px` SVG icon. |
| **`cvms-card` (Surface Cards)** | `standard`, `elevated`, `interactive-select` (Radio Card), `status-framed` (Green/Blue/Amber/Red left border), `kpi-card` | Rest, Hover (for interactive cards), Selected (`2px` Navy border + check badge), Disabled | Clear semantic header (`h2`/`h3`), body, optional footer bar. No nested heavy drop shadows. |
| **`cvms-badge` (Status Pills)** | `success`, `info`, `warning`, `danger`, `neutral`, `verified-official`, `manual-unverified` | Static display | Triple-encoded: Tint background + border + `14px` SVG icon + concise uppercase/title label (`tabular-nums` if numeric count). |
| **`cvms-alert` (Contextual Banners)** | `info`, `success`, `warning`, `danger` | Static or Dismissible (`[×]` button) | Uses `role="alert"` for critical errors (`INVALID PASS`, `CNR UNAVAILABLE`) and `role="status"` for passive info. |
| **`cvms-field` (Form Controls)** | Text, Monospace Code (`CNR`/`Ref`), Select, Date (with lock badge), Textarea, Radio Tile, Checkbox, Password with Reveal Toggle | Default, Focus, Valid, Error (`aria-invalid="true"`), Read-Only / Locked, Disabled | Strictly paired `<label>`, helper text, and error message container linked via `aria-describedby`. |
| **`cvms-dropzone` (File Upload)** | Standard Doc Upload (`M-5`), Authorization Doc (`M-18`) | Idle, Drag-Over, Uploading/Validating, Preview Ready, Validation Error | Displays allowed types/size, Masked Aadhaar guide, SHA-256/filename confirmation, Replace action. |
| **`cvms-stepper` (Workflow Progress)** | Horizontal Wizard (`M-2`–`M-6`), Vertical/Horizontal 5-Step Tracker (`M-7`) | Completed (Check), Current (Navy Ring), Upcoming (Muted), Halted/Rejected (Red X) | `aria-current="step"` on active stage; collapses cleanly on mobile. |
| **`cvms-table` (Data Grid)** | Standard Admin Ledger, Live Occupancy Table, Police Self-History | Loading Skeleton, Populated, Filtered Empty, Sorted Column | Sticky header (`#F8FAFC`), `tabular-nums` IDs/timestamps, subtle row hover, responsive scroll wrapper. |
| **`cvms-modal` (Dialog Window)** | Confirmation (`Approve`/`Reject`), Authorized Occupancy Correction (`M-15`), Secure Doc Viewer (`M-17`/`M-18`) | Closed, Opening (`220ms`), Open (Focus Trapped) | `role="dialog"`, `aria-modal="true"`, `Esc` key close, backdrop click control (disabled for critical data loss forms), returns focus to trigger element on close. |
| **`cvms-drawer` (Slide-Over Panel)** | Audit JSON Before/After Diff (`M-21`), Integration Health (`AP-15`) | Closed, Open (`480px–600px` right slide-over) | Displays structured key-value diff (`Old` red tint vs `New` green tint) without leaving parent table filter state. |
| **`cvms-tabs` (Segmented Navigation)** | Underline Tabs (`M-14`, `M-16`, `M-22`), Pill Switcher (`Police Portal Top Nav`) | Inactive, Hover, Active, Disabled | Full `role="tablist"` / `role="tab"` / `aria-selected` keyboard arrow navigation. |
| **`cvms-pass-card` (QR Pass Render)** | Screen Display (`VP-14`), Print Layout (`VP-15`) | `ACTIVE`, `PROVISIONAL`, `USED`, `EXPIRED`, `CANCELLED` | High-contrast white QR background (`quiet-zone` preserved), watermark stamp overlay if `CANCELLED`/`EXPIRED`. |
| **`cvms-empty-state` (Zero-Data)** | No Search Results, Empty Approval Queue, Zero Open Overstays | Static with optional `[Reset Filters]` CTA | `48px` muted slate SVG icon + clear reassuring headline + helpful next step. |
| **`cvms-toast` (Transient Feedback)** | `success`, `info`, `warning`, `danger` | Auto-dismiss (`5s`) or manual close | Top-right non-blocking feedback (`aria-live="polite"`) for settings saved or copy actions (never used alone for critical Gate rejections!). |
