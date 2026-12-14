# Deliverable 6: Responsive Design Specifications

**Document ID:** `CVMS-P2-DEL-06`  
**Scope:** Breakpoint system, grid behaviors, navigation transformations, table overflow rules, and device ergonomics across desktop PCs (Windows 11 Admin/Kiosks), gate tablets/smartphones (Police), and citizen mobile devices (Visitors).

---

## 1. Breakpoint System (Mobile-First CSS Architecture)

| Token | Min Width | Target Devices | Primary Portal Usage |
| :--- | :--- | :--- | :--- |
| **`xs` (Base)** | `0px – 639px` | Citizen smartphones (`360px`–`430px`) | Visitor registration, document camera upload (`M-5`), `M-7` tracking, mobile QR pass display (`M-6`) |
| **`sm`** | `640px – 767px` | Large phones / compact portrait tablets | Police handheld QR scanning (`M-9`–`M-11`), mobile Visitor forms |
| **`md`** | `768px – 1023px` | Tablets (`768px`–`1024px`) | Gate Police tablets (landscape/portrait), Admin tablet monitoring |
| **`lg`** | `1024px – 1279px` | Standard laptops & small Windows 11 desktops | Admin Portal (`260px` collapsible/rail sidebar), Police desktop gate station |
| **`xl`** | `1280px+` | Full HD / Widescreen court monitors (`1366×768`, `1920×1080`) | Admin multi-column dashboards, split dossier/document inspection (`M-14`, `M-17`, `M-18`) |

---

## 2. Portal-Specific Responsive Transformations

### 2.1 Visitor Portal (`VP-01`–`VP-17`)
- **`< 768px` (Mobile):**
  - Top bar collapses secondary links into a clean accessible menu button while keeping `[Track Application]` easily reachable.
  - Multi-step wizard stepper transforms from 4 horizontal labeled stages into compact progress bar + `"Step 2 of 4: Details & Case"`.
  - `M-3` `On-Behalf` Applicant vs. Actual Litigant side-by-side panels stack cleanly vertically with distinct header badges.
  - `M-5` OCR split view stacks uploaded image preview above editable OCR fields.
  - `M-6` Visitor Pass card rearranges QR code prominently at the top/center so gate Police can scan a visitor's phone screen without horizontal scrolling!
- **`>= 768px` (Tablet/Desktop):**
  - Centered `860px` form container; 2-column personal form grids; side-by-side `M-5` image + OCR review split (`45% / 55%`); horizontal 2-column Official Pass Card (`65% details / 35% QR`).

### 2.2 Police Portal (`PP-01`–`PP-14`)
- **Primary Design Target:** Portrait/Landscape Gate Tablets (`768px`–`1024px`) & Desktop Gate Terminals (`1280px+`) & Handheld Phones (`360px+`).
- **`< 768px` (Handheld Gate Phone):**
  - Top terminal header prioritizes Officer Badge + Active Gate Pill; navigation tabs sit as a sticky bottom or compact top strip (`Dashboard`, `Scanner`, `History`).
  - `M-9` Camera scanner occupies full width (`aspect-ratio: 4/3` capped at `50vh`) with USB/Manual Pass input stacked immediately below.
  - `M-10`/`M-11` Verification screen puts the large green/blue `CONFIRM IN` / `CONFIRM OUT` CTA sticky at the bottom thumb zone (`48px–56px` height) above `Reject`.
- **`>= 768px` (Tablet/Desktop):**
  - 2-column scanner layout (`50%` camera viewfinder, `50%` USB scanner focus box + last scan status); 2-column verification layout (`55%` visitor dossier, `45%` identity check + action controls).

### 2.3 Admin Portal (`AP-01`–`AP-15`)
- **`< 1024px` (Mobile/Tablet Admin):**
  - Persistent `260px` sidebar transforms into an off-canvas slide-over drawer triggered by hamburger button in the `64px` top header (with backdrop trap & `Esc` close).
  - KPI 4-card row wraps cleanly (`4 cols -> 2 cols -> 1 col`).
  - Slide-over detail drawers (`M-21` JSON diff, `M-15` modal) expand cleanly to `95vw` / full screen.
- **Data Tables Across Breakpoints:**
  - Tables wrap inside `.table-responsive` horizontal scroll containers with subtle right-edge scroll shadow AND sticky primary identifier column (`Pass ID` / `Visitor Name`) on desktop/tablet; on `< 640px`, dense Admin/Police tables support clean horizontal scroll or compact stacked card rows without breaking page horizontal width!

---

## 3. Print & QR Screen Ergonomics (`@media print` & Brightness)
- **Visitor Pass (`VP-15`):** `@media print` hides portal headers, footers, navigation, and buttons, sizing the Visitor Pass cleanly onto an A4 / half-page high-contrast black-and-navy sheet with crisp vector/high-DPI QR code.
- **Reports (`AP-12`):** `@media print` hides Admin sidebar and filter controls, rendering report title, generation timestamp, applied filters, and clean full-width paginated tables.
