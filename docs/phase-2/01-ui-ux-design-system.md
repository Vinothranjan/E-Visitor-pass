# Deliverable 1: Complete UI/UX Design System
## Court Visitor Management System (CVMS) — Phase 2

**Document ID:** `CVMS-P2-DEL-01`  
**Design Theme:** *Civic Slate & Judicial Brass* (Institutional Court Product System)  
**Target Stack:** Pure HTML5, CSS3 (Custom Properties, Grid, Flexbox), Vanilla ES6+ JavaScript, Clean Inline SVG Iconography

---

## 1. Visual Design Philosophy & Institutional Identity

The Court Visitor Management System is an official perimeter security and public judicial access platform. Unlike consumer SaaS apps or generic dark-neon admin templates, its visual language must communicate:
1. **Judicial Authority & Public Trust:** High-contrast navy typography, structured borders (`1px solid`), disciplined spacing, and subtle bronze-gold institutional accents.
2. **Zero Ambiguity Under Pressure:** Gate Police officers verify identities under queue pressure; Visitors may be stressed or unfamiliar with technology; Admins inspect audit-critical records. Every state (`IN`, `OUT`, `Pending Admin Approval`, `Official CNR Verified`, `Manual Unverified Fallback`, `Invalid/Cancelled`) uses unmistakable color + icon + text triple encoding (never color alone!).
3. **Calm, Structured Hierarchy:** Surface contrast replaces heavy drop shadows; clean hairline borders and clear spatial grouping maintain high readability on Windows 11 desktops, gate tablets, and budget mobile phones.

---

## 2. Color System & Semantic Tokens

### 2.1 Primary, Secondary & Accent Palette

| Token | Hex | Role & Usage | WCAG Contrast Note |
| :--- | :--- | :--- | :--- |
| `--color-navy-950` | `#0B172A` | Deep judicial header chrome, primary typography dark anchor | `17.4:1` on `#FFFFFF` |
| `--color-navy-900` | `#142A4F` | **Primary Brand Color** — Primary CTA buttons, active sidebar rail, portal top bars | `13.4:1` on `#FFFFFF` |
| `--color-navy-800` | `#1E3A6E` | Primary CTA hover, active tab underlines, focused institutional headings | `10.3:1` on `#FFFFFF` |
| `--color-navy-700` | `#2B4C8C` | Secondary links, interactive highlights | `7.9:1` on `#FFFFFF` |
| `--color-navy-100` | `#E6ECF7` | Subtle active pill background, selected category card fill | — |
| `--color-navy-50` | `#F2F5FB` | Light active row hover, focused callout background | — |
| `--color-brass-700` | `#8A5A10` | **Secondary Institutional Accent** — Official seal ring, active judicial badge text | `5.8:1` on `#FFFFFF` |
| `--color-brass-500` | `#B47B1B` | Institutional top accent hairline (`3px` portal crest border), focus/step indicator accent | — |
| `--color-brass-100` | `#F9F1DF` | Subtle official notice tint | — |
| `--color-slate-700` | `#334155` | Secondary buttons, field labels, table headers | `10.1:1` on `#FFFFFF` |
| `--color-slate-600` | `#475569` | Secondary supporting text, breadcrumbs, field hints | `7.3:1` on `#FFFFFF` |
| `--color-slate-500` | `#64748B` | Muted metadata, placeholder guidance (never used for critical text) | `4.7:1` on `#FFFFFF` |

### 2.2 Background & Surface Hierarchy

| Token | Hex | Surface Layer |
| :--- | :--- | :--- |
| `--bg-canvas` | `#F4F6F9` | Global viewport / page canvas background |
| `--bg-surface` | `#FFFFFF` | Primary cards, registration panels, data tables, modals |
| `--bg-surface-subtle` | `#F8FAFC` | Recessed input groups, table header strips, secondary drawers |
| `--bg-surface-muted` | `#EDF1F7` | Disabled controls, inactive badge wells, divider tracks |
| `--border-default` | `#CBD5E1` | Input borders, primary card frames |
| `--border-subtle` | `#E2E8F0` | Table row dividers, internal section separators |
| `--border-strong` | `#94A3B8` | Input hover state, high-contrast gate card outlines |

### 2.3 Semantic Status Indicators (Color + Text + SVG Icon)

| Status Domain | Token Background | Token Text / Icon | Token Border | Used For |
| :--- | :--- | :--- | :--- | :--- |
| **Success / Verified / IN** | `#DCFCE7` (`--status-success-bg`) | `#166534` (`--status-success-fg`) | `#86EFAC` | Valid Pass, Entry (`IN`) Confirmed, CNR Officially Verified, Approved / Active |
| **Exit (OUT) / Info** | `#DBEAFE` (`--status-info-bg`) | `#1E40AF` (`--status-info-fg`) | `#93C5FD` | Exit (`OUT`) Confirmed, Under Verification, Campus Guidance |
| **Warning / Pending / Unverified** | `#FEF3C7` (`--status-warn-bg`) | `#92400E` (`--status-warn-fg`) | `#FCD34D` | Pending Admin Approval, Manual CNR Fallback (`Unverified`), OCR Low Confidence, Overstay Warning |
| **Danger / Rejected / Invalid** | `#FEE2E2` (`--status-danger-bg`) | `#991B1B` (`--status-danger-fg`) | `#FCA5A5` | Expired/Cancelled/Invalid Pass, Duplicate Scan, Rejected Application, Identity Mismatch, Suspended |
| **Neutral / Draft / Completed** | `#F1F5F9` (`--status-neutral-bg`) | `#334155` (`--status-neutral-fg`) | `#CBD5E1` | Submitted, Completed/Used Pass, Archived, Disabled |

---

## 3. Typography & Type Scale

### 3.1 Font Families
- **Primary UI Sans:** `'Inter', 'Segoe UI', system-ui, -apple-system, BlinkMacSystemFont, sans-serif`
- **Institutional Monospace (Data & Identifiers):** `'Cascadia Mono', 'JetBrains Mono', 'Consolas', monospace`  
  *Mandatory `font-variant-numeric: tabular-nums` on all CNR numbers, Pass IDs, Reference Numbers, Masked Aadhaar (`XXXX-XXXX-1234`), timestamps, durations, and numeric dashboard KPIs.*

### 3.2 Modular Type Scale (Base `16px` = `1rem`)

| Token | Size | Line Height | Weight | Letter Spacing | Usage |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `--text-display` | `1.875rem` (`30px`) | `1.2` | `700` | `-0.025em` | Home Hero Title, Gate Verification Main Outcome (`ENTRY CONFIRMED`) |
| `--text-h1` | `1.5rem` (`24px`) | `1.25` | `700` | `-0.02em` | Portal Page Titles |
| `--text-h2` | `1.25rem` (`20px`) | `1.3` | `600` | `-0.015em` | Section Headings, Card Group Headers |
| `--text-h3` | `1.0625rem` (`17px`) | `1.35` | `600` | `-0.01em` | Card Titles, Modal Headers, Form Sub-blocks |
| `--text-body` | `0.9375rem` (`15px`) | `1.55` | `400` | `0` | Primary body text, instructions, table cells |
| `--text-label` | `0.875rem` (`14px`) | `1.4` | `500` | `0` | Form labels, nav items, button text |
| `--text-sm` | `0.8125rem` (`13px`) | `1.45` | `400/500` | `0.005em` | Helper text, error messages, metadata captions |
| `--text-xs` | `0.75rem` (`12px`) | `1.35` | `600` | `0.03em` | Uppercase table column headers, micro badges, audit timestamps |

---

## 4. Spacing Scale, Radii & Elevation

### 4.1 4px Spatial Grid
- `--space-1`: `4px` (`0.25rem`) — tight icon-to-text gap
- `--space-2`: `8px` (`0.5rem`) — compact badge/control padding
- `--space-3`: `12px` (`0.75rem`) — input vertical padding, small gap
- `--space-4`: `16px` (`1rem`) — standard element gap, mobile outer padding
- `--space-5`: `20px` (`1.25rem`) — compact card padding
- `--space-6`: `24px` (`1.5rem`) — standard card padding, grid gutter
- `--space-8`: `32px` (`2rem`) — major section separation
- `--space-10`: `40px` (`2.5rem`) — wizard stage spacing
- `--space-12`: `48px` (`3rem`) — hero & portal section padding

### 4.2 Border Radius & Shadows
- `--radius-sm`: `4px` (badges, micro tags, table checkboxes)
- `--radius-md`: `8px` (inputs, buttons, alerts, table containers)
- `--radius-lg`: `12px` (cards, verification panels, modals)
- `--radius-full`: `9999px` (status pills, step dots)
- `--shadow-sm`: `0 1px 2px rgba(15, 23, 42, 0.05)` (cards at rest)
- `--shadow-md`: `0 4px 12px rgba(15, 23, 42, 0.08)` (dropdowns, sticky bars, active category hover)
- `--shadow-lg`: `0 16px 32px rgba(15, 23, 42, 0.14)` (modal dialogs, detail slide-over drawers)

---

## 5. Iconography & Imagery Rules

- **Strict Zero-Emoji Rule:** Decorative emojis are prohibited across all three portals.
- **Standardized SVG Stroke System:** `20×20px` (standard UI) / `16×16px` (inline badge/button) / `24×24px` (section headers) / `48×48px` (empty & verification states), `stroke-width: 1.75`, `stroke-linecap: round`, `stroke-linejoin: round`, inheriting `currentColor`.
- **Core Icon Vocabulary:**
  - *Judicial Crest / Shield Balance* (Header brand mark)
  - *Scale / Gavel / Case File* (Litigant & CNR Lookup)
  - *Users / Observer Eye* (`Others` & Court Proceedings Observer)
  - *Document / Upload / Scan Frame* (`M-5` Document & `M-25` OCR)
  - *QR Grid / Viewfinder* (`M-6`, `M-9` Scanner)
  - *Arrow-Right-In (`IN`)* / *Arrow-Left-Out (`OUT`)* (`M-10`, `M-11`)
  - *Check-Circle*, *Alert-Triangle*, *Shield-Alert / Ban*, *Clock / History*, *Lock*, *Sliders* (`M-21`, `M-22`).

---

## 6. Motion & Animation Guidelines

1. **Purposeful, Restraint-First Motion:** Animations clarify spatial transitions and feedback—never decorative bouncing or slow fades that delay gate throughput!
2. **Standard Timings:**
   - Hover / Focus transitions: `150ms cubic-bezier(0.2, 0, 0, 1)`
   - Modal / Slide-over drawer open: `220ms cubic-bezier(0.16, 1, 0.3, 1)`
   - Collapse / Conditional form reveal (`Self` vs `On-Behalf`, `Manual Fallback`): `180ms ease-out`
   - Gate Scan Feedback Pulse (`M-9` scanner line / confirmation stamp): `250ms` crisp state transition; zero blocking animation before police can confirm or scan next visitor.
3. **Accessibility Mandate:** Wrap transitions in `@media (prefers-reduced-motion: reduce)` resetting durations to `0.01ms` cleanly.

---

## 7. Focus, Accessibility & Contrast Standards

- **Keyboard Focus Ring:** `outline: 2px solid #2B4C8C; outline-offset: 2px` on `:focus-visible` across all buttons, links, inputs, tabs, and scanner triggers.
- **Minimum Touch Targets:** `44×44px` minimum for Visitor mobile controls and `48×48px` minimum for Police gate `Confirm Entry (IN)` / `Confirm Exit (OUT)` / `Reject` buttons!
- **Triple Status Encoding:** Every verification badge, gate alert, and case status displays **Background Tint + Border/Accent + Explicit Label + SVG Icon** so color-blind users and sunlit gate screens lose zero clarity.
