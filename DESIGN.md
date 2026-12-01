# LifeDesk Design System & Visual Identity (DESIGN.md)

> **Document Version:** 1.1.0  
> **Status:** Final Approved Specification  
> **Project:** LifeDesk: Multi-User Personal Productivity Workspace  
> **Technology Foundation:** PHP 8.5+ Native MVC, Bootstrap 5.3, Alpine.js, Chart.js, FullCalendar  
> **Antislop Configuration:** Mode: DURING (Session Override) | Dial: ENERGY 1 / RHYTHM 2 / MOTION 1

---

## 1. Design Read & Dial Declaration

```text
Reading this as: Personal Productivity Workspace for productivity-focused users, in a structured modern editorial utility style, dial ENERGY 1 / RHYTHM 2 / MOTION 1.
```

### The Three Antislop Dials

| Dial | Value | Descriptor | Design Rationale & Behavioral Impact |
| :--- | :---: | :--- | :--- |
| **ENERGY** | **1** | **Calm Utility** | A personal workspace housing personal finances, private notes, and daily schedules must reduce cognitive load, visual fatigue, and anxiety. We reject aggressive neon glows, distracting decorative backgrounds, and visual shouting in favor of deep optical clarity, matte surfaces, and high-legibility typographic hierarchy. |
| **RHYTHM** | **2** | **Balanced Structure** | Provides dependable, predictable layout anchors across the core shell (consistent sidebar, standardized breadcrumb header, unified card and table grammar) while allowing deliberate, functional structural shifts adapted to module-specific needs: full-bleed grid in Calendar, master-detail dual panes in Notes, metric-led ledger layouts in Finance, and media shelves in the YouTube Learning Hub. |
| **MOTION** | **1** | **Functional Precision** | Motion is strictly functional and restrained. Micro-transitions (120ms to 200ms ease-out) occur only on user interaction: button press state, drawer slide, modal appearance, and accordion reveal. Zero endless loops, zero floating particles, zero parallax, and zero scroll-jacking. Fully disabled when `prefers-reduced-motion: reduce` is active. |

---

## 2. Product Visual Identity & Brand Personality

### 2.1 Brand Personality

LifeDesk is designed to be the user's digital sanctuary: an organized, reliable, and deeply respectful operating environment for daily life.

- **Calm & Grounded:** Eliminates visual noise so the user's actual tasks, thoughts, and finances remain the undisputed focal points.
- **Precision Instrument:** Feels crisp, responsive, and robust, resembling a well-engineered physical notebook bound in dark slate cloth rather than a disposable web template.
- **Trustworthy & Private:** Reflects rigorous data isolation and institutional security through solid, grounded surfaces and clear structural boundaries without fabricated badge theater.
- **Focused & Mindful:** Uses quiet spatial hierarchy and deliberate accentuation to guide attention to urgent priorities without artificial urgency or gamified distraction.

### 2.2 Core Design Principles

1. **Hierarchy Before Decoration:** Contrast in font weight, spatial grouping, and tonal elevation establish priority. No element exists merely to fill empty space.
2. **One Focal Point per Screen:** Every screen or module state must have exactly one dominant focus (such as today's urgent task list, the active financial summary card, or the active note editor).
3. **Data Authenticity over AI Slop:** Every number, chart, and list item is real user data or an honest placeholder. No fake trend lines, no decorative pulsing dots, and no fabricated social proof.
4. **Resilient Dual-Theming:** Dark Modern is the primary default, but Light Editorial is a fully functional first-class citizen. Both themes maintain verified WCAG AA contrast across all components, charts, and calendar views.
5. **Human Ergonomics:** Strict adherence to 44px minimum tap targets, visible high-contrast focus rings, keyboard traversability, and clean mobile reflow without horizontal spill.

### 2.3 Brand Accent Governance: Cypress Teal

Cypress Teal is the sole brand accent for LifeDesk. It conveys organic balance, clarity, and growth.

- **Dark Theme Accent:** `#14B8A6` (Hover / Focus: `#2DD4BF`)
- **Light Theme Accent:** `#0F766E` (Hover / Active: `#115E59`)

#### Permitted Usage
- Primary action buttons (such as "Save Note", "Create Task", "Add Transaction").
- Active navigation item indicator pill and border marker.
- Checked state for radio buttons, checkboxes, and toggle switches.
- Focused input boundaries and keyboard focus rings.
- Current date indicator badge in the calendar.

#### Prohibited Usage
- Background fill on large canvas containers or whole pages.
- Body text or long paragraph copy.
- Glowing border outlines or ambient blurred drop-shadows.
- Decorative stripes on cards, list items, or table rows.
- Competing or secondary accent colors (no purple, magenta, or neon cyan).

---

## 3. Color Tokens & Semantic Theme System

LifeDesk adheres strictly to the rule of **2 to 3 core colors + 1 signature accent** (neutrals excluded).

### 3.1 Palette Architecture

- **Core Neutral 1 (Slate Canvas & Surfaces):** Deep Blue-Slate in dark mode, crisp architectural off-white in light mode.
- **Core Neutral 2 (Structural Borders & Dividers):** Subtle cool slate hairlines defining elevation planes without heavy drop shadows.
- **Core Supporting Hue (Steel Blue):** Used for inactive states, metadata icons, and secondary structural elements.
- **Signature Accent (Cypress Teal):** A distinctive, organic jewel-tone green-teal. Used with deliberate restraint at the key action point of each screen.

### 3.2 Dark Theme Tokens (Primary Default)

| Token Name | Hex Value | Role & Usage | Contrast Ratio & Standard Compliance |
| :--- | :--- | :--- | :--- |
| `--ld-bg-canvas` | `#0F141C` | Page root background (reduces OLED harshness vs pure black) | Canvas base plane |
| `--ld-surface-card` | `#161D27` | Content cards, data containers, sidebar base | 1.15:1 vs canvas (subtle plane lift) |
| `--ld-surface-elevated` | `#1E2633` | Dropdown menus, modal dialogs, flyout sheets | 1.35:1 vs canvas |
| `--ld-surface-subtle` | `#263142` | Table header rows, interactive hover backgrounds | 1.62:1 vs canvas |
| `--ld-border-subtle` | `#232B38` | Structural container dividers, card hairlines | 1.19:1 vs card (Purely decorative structural demarcation) |
| `--ld-border-strong` | `#5B6E88` | Form input borders, control boundaries | **3.25:1** vs card / **3.54:1** vs canvas (WCAG 1.4.11 Non-text PASS >= 3.0:1) |
| `--ld-text-primary` | `#F0F4F8` | Main headings, primary content, table values | **16.71:1** vs canvas / **15.33:1** vs card (WCAG 1.4.3 PASS) |
| `--ld-text-secondary` | `#94A3B8` | Subtitles, field labels, secondary table headers | **7.20:1** vs canvas / **6.61:1** vs card (WCAG 1.4.3 PASS) |
| `--ld-text-muted` | `#8492A6` | Timestamp metadata, helper captions, hints | **5.84:1** vs canvas / **5.36:1** vs card (WCAG 1.4.3 PASS) |
| `--ld-accent-primary` | `#14B8A6` | Key CTA buttons, active state indicators | **7.42:1** vs canvas / **6.81:1** vs card (WCAG 1.4.3 PASS) |
| `--ld-accent-hover` | `#2DD4BF` | Hover and active states for primary actions | **9.92:1** vs canvas / **9.10:1** vs card (WCAG 1.4.3 PASS) |
| `--ld-accent-subtle` | `rgba(20, 184, 166, 0.12)` | Active navigation pill background, selected row tint | Functional tint |
| `--ld-focus-ring` | `#2DD4BF` | 2px solid visible keyboard focus outline | **9.10:1** vs card / **9.92:1** vs canvas (WCAG 1.4.11 Non-text PASS >= 3.0:1) |
| `--ld-btn-primary-text`| `#0F141C` | Text inside primary accent buttons | **7.42:1** vs `#14B8A6` (WCAG 1.4.3 PASS) |

### 3.3 Light Theme Tokens (Secondary Full Working Mode)

| Token Name | Hex Value | Role & Usage | Contrast Ratio & Standard Compliance |
| :--- | :--- | :--- | :--- |
| `--ld-bg-canvas` | `#F8FAFC` | Page root canvas (Slate-50, soft daylight tone) | Canvas base plane |
| `--ld-surface-card` | `#FFFFFF` | Content cards, form containers, data tables | Card base plane |
| `--ld-surface-elevated` | `#FFFFFF` | Modals, dropdown popovers (with subtle boundary) | Layer base plane |
| `--ld-surface-subtle` | `#F1F5F9` | Table headers, code blocks, inactive tabs | 1.12:1 vs canvas |
| `--ld-border-subtle` | `#E2E8F0` | Structural card borders, card dividers | 1.23:1 vs white (Purely decorative structural demarcation) |
| `--ld-border-strong` | `#8292A6` | Form input borders, control boundaries | **3.18:1** vs white / **3.04:1** vs canvas (WCAG 1.4.11 Non-text PASS >= 3.0:1) |
| `--ld-text-primary` | `#0F172A` | Headings, body text, primary values (Slate-900) | **17.85:1** vs white / **17.06:1** vs canvas (WCAG 1.4.3 PASS) |
| `--ld-text-secondary` | `#475569` | Secondary descriptions, labels (Slate-600) | **7.58:1** vs white / **7.24:1** vs canvas (WCAG 1.4.3 PASS) |
| `--ld-text-muted` | `#64748B` | Metadata, helper hints (Slate-500) | **4.76:1** vs white / **4.55:1** vs canvas (WCAG 1.4.3 PASS) |
| `--ld-accent-primary` | `#0F766E` | Primary action buttons, active navigation markers | **5.47:1** vs white / **5.23:1** vs canvas (WCAG 1.4.3 PASS) |
| `--ld-accent-hover` | `#115E59` | Hover state for buttons and links | **7.58:1** vs white (WCAG 1.4.3 PASS) |
| `--ld-accent-subtle` | `rgba(15, 118, 110, 0.08)` | Active navigation pill background, selected row tint | Functional tint |
| `--ld-focus-ring` | `#0F766E` | 2px solid visible keyboard focus outline | **5.47:1** vs white / **5.23:1** vs canvas (WCAG 1.4.11 PASS) |
| `--ld-btn-primary-text`| `#FFFFFF` | Text inside primary accent buttons | **5.47:1** vs `#0F766E` (WCAG 1.4.3 PASS) |

### 3.4 Semantic Functional Feedback Colors

Status colors must always be paired with text labels or recognizable icons. Never rely on color alone.

| Semantic Role | Dark Mode Hex | Light Mode Hex | Contrast (Dark / Light) | Usage |
| :--- | :--- | :--- | :--- | :--- |
| **Success** | `#34D399` | `#047857` | **8.82:1** / **5.48:1** (PASS) | Positive balances, completed tasks, sync confirmed |
| **Warning** | `#FBBF24` | `#B45309` | **10.15:1** / **5.02:1** (PASS) | Approaching due dates, budget thresholds (80%+) |
| **Danger / Error** | `#F87171` | `#B91C1C` | **6.13:1** / **6.47:1** (PASS) | Overdue tasks, negative balance, deletion confirmation |
| **Information** | `#38BDF8` | `#0369A1` | **7.91:1** / **5.93:1** (PASS) | System advisories, calendar category badges |

### 3.5 Theme Switching and Persistence Governance

- **Initial Theme:** Restores the saved `lifedesk-theme` preference; when none exists, follows the operating system color scheme, with Dark Modern as the fallback.
- **Toggle Location:** Header top bar next to the user profile avatar, available by keyboard and mouse.
- **Theme Consistency:** Switching themes must never trigger layout shift, font re-flow, or chart corruption.
- **Persistence:** The theme toggle stores the selected value in `localStorage` under `lifedesk-theme`.

---

## 4. Typography System

### 4.1 Typeface Selection

- **Primary Interface Font:** `Plus Jakarta Sans`, `-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif`
  - *Reasoning:* Designed with clean geometric geometry and high x-height, it offers superior readability at micro sizes (12px to 14px) while possessing distinct character without looking like an AI-default template.
- **Monospace & Numeric Font:** `JetBrains Mono`, `ui-monospace, "SF Mono", Consolas, monospace`
  - *Reasoning:* Used strictly for numeric financial data, timestamps, currency totals, and code blocks.
  - *Tabular Feature Rule:* All currency values, dates, and metric counters must declare `font-variant-numeric: tabular-nums` to guarantee vertical decimal alignment.

### 4.2 Typographic Hierarchy & Scale

| Level | Size (Desktop) | Size (Mobile) | Weight | Line Height | Letter Spacing | Usage Rule |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Page H1** | `1.75rem` (28px) | `1.375rem` (22px) | 700 | 1.25 | `-0.025em` | One per screen; names the active workspace view |
| **Section H2** | `1.25rem` (20px) | `1.125rem` (18px) | 600 | 1.30 | `-0.015em` | Primary container or section title |
| **Card H3** | `1.00rem` (16px) | `1.00rem` (16px) | 600 | 1.40 | `0` | Card headers, table section titles |
| **Subhead H4** | `0.875rem` (14px) | `0.875rem` (14px) | 600 | 1.40 | `0` | Grouping dividers, list group headers |
| **Body Regular** | `0.9375rem` (15px) | `0.875rem` (14px) | 400 | 1.50 | `0` | Primary reading content, note body preview |
| **Body Small** | `0.8125rem` (13px) | `0.8125rem` (13px) | 400 | 1.45 | `0` | Form labels, table cells, navigation links |
| **Caption / Meta** | `0.75rem` (12px) | `0.75rem` (12px) | 500 | 1.40 | `+0.01em` | Timestamps, status tags, keyboard shortcuts |
| **Financial Value** | `1.50rem` (24px) | `1.25rem` (20px) | 600 | 1.20 | `-0.02em` | Main account balance, net monthly balance |

---

## 5. Layout Architecture & Responsive Breakpoints

### 5.1 Application Shell Architecture

The LifeDesk application shell consists of three primary regions:

```text
+------------------------------------------------------------------------------------+
|  [Logo] LifeDesk      |  Search Workspace [/]        | [Privacy] [Theme] [Avatar]  | <- Top Bar (56px)
+-----------------------+------------------------------------------------------------+
| [bi-speedometer2]     | Breadcrumbs > Section                                      |
| [bi-journal-text]     |                                                            |
| [bi-calendar3]        | [Active Module Viewport]                                   |
| [bi-check2-square]    |                                                            |
| [bi-wallet2]          | (Single vertical scroll, zero horizontal overflow)         |
| [bi-folder2]          |                                                            |
| [bi-youtube]          |                                                            |
| [bi-bell]             |                                                            |
| [bi-gear]             |                                                            |
+-----------------------+------------------------------------------------------------+
  Sidebar (240px desktop / collapsible to 64px / off-canvas sheet on mobile)
```

1. **Top Header Bar (56px fixed height):**
   - Holds breadcrumb hierarchy, global search trigger, privacy balance toggle, theme switcher, and user avatar menu.
   - Remains compact to maximize vertical canvas for productivity data.
2. **Navigation Sidebar (Desktop: 240px expanded, 64px compact rail):**
   - Groups module destinations logically (Core Workspace, Tools, Management, Settings).
   - Visual active marker uses subtle accent fill with 4px left indicator, retaining clarity in both expanded and compact states.
   - Collapses gracefully into an off-canvas slideover sheet below 992px breakpoint.
3. **Main Content Canvas:**
   - Maximum content constraint: `1400px` for wide dashboards; `1000px` for text-focused reading/editing (Notes, Documentation).
   - Centered with equal left and right gutter margins.

### 5.2 Responsive Breakpoints

| Breakpoint Name | Viewport Width | Sidebar Behavior | Layout Reflow Rule |
| :--- | :--- | :--- | :--- |
| **Desktop XL** | `>= 1200px` | Full Sidebar (240px) | Multi-column grid (3-4 cols) |
| **Desktop LG** | `992px - 1199px` | Compact Rail (64px) or Full | 2-3 column grid |
| **Tablet MD** | `768px - 991px` | Hidden; Off-canvas Drawer | 2 columns reflowing to single |
| **Mobile SM** | `480px - 767px` | Off-canvas Drawer via Header Toggle | Single column stack |
| **Narrow XS** | `320px - 479px` | Off-canvas Drawer; Compact Header | Strict single column; full-width buttons |

### 5.3 Spacing Scale & Border Radius System

- **Spacing Units:** Standard 4px/8px modular base scale:
  - `space-1`: 4px (micro-gap, icon padding)
  - `space-2`: 8px (component internal gap)
  - `space-3`: 12px (form element spacing, compact card padding)
  - `space-4`: 16px (standard card padding, gutter)
  - `space-5`: 24px (section content gap)
  - `space-6`: 32px (major layout section separation)
  - `space-8`: 48px (page header to content boundary)
- **Border Radius Disciplines:**
  - Avoid uniform pill shapes on everything.
  - Controls (Inputs, Buttons, Dropdowns): `6px` (`rounded-1` to `rounded-2` in Bootstrap).
  - Cards & Containers: `8px` (`rounded-2`).
  - Modals & Floating Dialogs: `10px` (`rounded-3`).
  - Status Badges / Avatars: `4px` or `50%` (circular avatar only).

---

## 6. Comprehensive Component Design Standards

Every interactive component must define behavior across six potential operational states:
1. **Default:** Stable resting appearance.
2. **Hover:** Clear cursor feedback (`cursor: pointer`) and subtle tonal shift.
3. **Focus:** Unambiguous `:focus-visible` high-contrast indicator (`2px solid var(--ld-focus-ring)`).
4. **Active:** Pressed visual micro-step (`transform: translateY(1px)`).
5. **Disabled:** Visual muted styling (`opacity: 0.5`, `cursor: not-allowed`), non-clickable.
6. **Loading:** Inline spinner (`bi-arrow-repeat` with CSS rotation) replacing icon, control disabled against double-submission.

### 6.1 Buttons

- **Primary Action Button:**
  - Background: `--ld-accent-primary`. Text: `--ld-btn-primary-text` (`#0F141C` dark / `#FFFFFF` light).
  - Hover: `--ld-accent-hover`. Active: `translateY(1px)`.
  - Minimum tap height: `44px` on mobile, `38px` on desktop.
- **Secondary Button:**
  - Background: `--ld-surface-card`. Border: `1px solid var(--ld-border-strong)`. Text: `--ld-text-primary`.
  - Hover: `--ld-surface-subtle`.
- **Ghost Button:**
  - Background: Transparent. Text: `--ld-text-secondary`.
  - Hover: `--ld-surface-subtle`, Text: `--ld-text-primary`.
- **Destructive Button:**
  - Background: Subdued red tint. Border: `1px solid var(--ld-semantic-danger)`. Text: `--ld-semantic-danger`.
  - Hover: Solid red fill with white text.

### 6.2 Form Inputs & Textareas

- **Structure:** Always paired with explicit `<label for="...">`.
- **Field Styling:** Background `--ld-surface-card`, 1px solid `--ld-border-strong` (`#5B6E88` dark / `#8292A6` light, meeting WCAG 1.4.11 >= 3.0:1 at rest), text `--ld-text-primary`.
- **Focus:** Border `--ld-accent-primary`, 2px outer outline `--ld-focus-ring`.
- **Validation Feedback:**
  - Error: 1px border `--ld-semantic-danger`, accompanied by text message below field with `bi-exclamation-circle` icon.
  - Required indicators marked via accessible text or visually clear asterisk with `aria-hidden="true"`.

### 6.3 Select Fields, Checkboxes & Radio Controls

- **Select Fields:** Native `<select>` styled with custom SVG chevron (`bi-chevron-down`), background `--ld-surface-card`, border `--ld-border-strong`.
- **Checkboxes & Radios:**
  - Minimum interactive touch container: `44px` x `44px`.
  - Box size: `18px` x `18px`, border `1.5px solid var(--ld-border-strong)`.
  - Checked State: Solid fill in `--ld-accent-primary` with crisp white checkmark (`bi-check-lg`) or inner dot.

### 6.4 Dropdown Menus & Popovers

- **Surface:** `--ld-surface-elevated` with `1px solid var(--ld-border-subtle)` and elevation shadow `0 4px 16px rgba(0, 0, 0, 0.25)`.
- **Items:** 36px minimum row height. Hover: `--ld-surface-subtle`. Keyboard navigable via Arrow keys, closes on `Escape`.

### 6.5 Tabs & Segmented Navigation

- **Underline Style:** Active tab receives a 2px bottom border in `--ld-accent-primary` and font weight 600.
- **Pill Style:** Segmented control container with `--ld-surface-subtle`, active segment elevated with `--ld-surface-card` and subtle shadow.

### 6.6 Modals & Off-Canvas Drawers

- **Backdrop:** Semi-transparent scrim (`rgba(15, 20, 28, 0.75)` dark / `rgba(15, 23, 42, 0.40)` light) with subtle blur (`backdrop-filter: blur(2px)`).
- **Surface:** Centered card with `--ld-surface-elevated`, rounded `10px`, accessible title, and prominent close button (`bi-x-lg`, `aria-label="Close dialog"`).
- **Keyboard Trap:** Focus trapped inside dialog while open; `Escape` immediately dismisses.

### 6.7 Toast Notifications & System Alerts

- **Placement:** Bottom-right on desktop; top-center on mobile.
- **Structure:** Left semantic icon (`bi-check-circle`, `bi-exclamation-triangle`, `bi-x-circle`, `bi-info-circle`), descriptive message, and manual dismiss button.
- **Timing:** Non-critical alerts auto-dismiss in 4 seconds; critical error alerts require explicit manual dismissal.

### 6.8 Data Tables

- **Header Row:** Crisp background (`--ld-surface-subtle`) with muted uppercase labels, 12px font size, 600 weight.
- **Row States:**
  - Default: Border bottom 1px `--ld-border-subtle`.
  - Hover: Subtle background shift (`rgba(255, 255, 255, 0.02)` dark / `rgba(0, 0, 0, 0.02)` light).
  - Selected: Subtle accent tint (`--ld-accent-subtle`).
- **Mobile Container:** Always wrapped in a scroll container (`overflow-x: auto`) with visual boundary cues to prevent page-wide horizontal scroll.

### 6.9 Pagination, Search & Filter Bars

- **Search Input:** Integrated search bar with leading `bi-search` icon, keyboard shortcut indicator (`/` or `Ctrl+K`), and clear button (`bi-x`).
- **Filter Chips:** Tonal chips displaying active filter criteria with individual removal triggers.
- **Pagination:** Clean numeric buttons with previous (`bi-chevron-left`) and next (`bi-chevron-right`) triggers, active page highlighted with `--ld-accent-primary`.

### 6.10 Date Pickers & Calendar Events

- **Calendar Integration:** FullCalendar styled with LifeDesk tokens.
- **Event Blocks:** Muted tinted background with high-contrast text, left 3px category color strip, and accessible hover tooltip.
- **Date Trigger:** Native date input or custom calendar popover adhering strictly to keyboard navigation.

### 6.11 Chart Visualizations (Chart.js Integration)

- **Color Palette:** Curated harmonious dataset lines and bars using Cypress Teal (`#14B8A6`), Slate Blue (`#38BDF8`), Emerald (`#34D399`), and Warm Amber (`#FBBF24`).
- **Grid Lines:** Muted borders (`#232B38` dark / `#E2E8F0` light).
- **Privacy Mode:** When privacy balance mode is enabled, chart Y-axis labels and hover tooltip monetary values are masked (such as displaying `••••••` or index units instead of raw amounts).

### 6.12 The Three Mandatory UI States (R-27)

Every data-driven view across all modules must implement:

1. **Empty State:**
   - Contextual Bootstrap Icon (e.g. `bi-journal-x` for notes, `bi-wallet2` for finance).
   - Clear explanatory message stating why it is empty (e.g. "No transactions recorded for this month").
   - Exactly one primary call-to-action button that fills the state (e.g. "Record First Transaction").
2. **Loading State:**
   - Targeted skeleton rows matching the exact geometry of incoming data.
   - Textual aria-live status ("Loading records...").
   - Zero layout shift when real content renders.
3. **Error State:**
   - Clear statement of what failed.
   - Preserves user input where applicable (such as draft notes or uncommitted forms).
   - Direct retry button or recovery action.

---

## 7. Module-Specific UX & UI Guidelines

### 7.1 Authentication & User Management
- **Layout:** Centered single-column card (`max-width: 420px`) on clean canvas.
- **Primary Interaction:** Login, registration, password reset, and profile management.
- **Information Hierarchy:** Application logo, clear page title, input fields with visible labels, full-width primary CTA button, secondary recovery links.
- **Empty State:** Not applicable (form view).
- **Loading State:** Submit button displays inline spinner with disabled state to prevent duplicate submissions.
- **Error State:** Global alert banner at top of form plus inline field errors with `bi-exclamation-circle`.
- **Mobile Behavior:** Full-width layout with 16px gutter margins; minimum 44px tap targets for inputs and buttons.

### 7.2 Dashboard
- **Layout:** Responsive 12-column grid reflowing from 4 columns on desktop XL to 2 columns on tablet and 1 column on mobile.
- **Primary Interaction:** Daily status scan, quick capture for notes/tasks, priority event navigation.
- **Information Hierarchy:**
  1. Top dominant section: Today's agenda and urgent pending tasks.
  2. Secondary shelf: Financial summary metrics (masked by default) and recent notes preview.
  3. Tertiary: Quick action bar ("New Task", "Quick Note", "Log Expense").
- **Empty State:** Welcoming onboarding cards with direct prompts to create first task, note, or event.
- **Loading State:** Coordinated skeleton cards for each widget.
- **Error State:** Widget-level fallback cards with individual retry actions, preventing the entire dashboard from breaking.
- **Mobile Behavior:** Single-column vertical stream ordered strictly by time sensitivity.

### 7.3 Notes Management
- **Layout:** Master-detail split view on desktop (left note list 320px fixed, right editor fluid); stacks on mobile.
- **Primary Interaction:** Rapid note creation, full-text search, categorization tagging, and rich reading/editing.
- **Information Hierarchy:** Search and category filter bar at top, note list sorted by update recency, dedicated distraction-free editor canvas (`max-width: 760px`).
- **Empty State:** "No notes found in this category" with "Create Note" button.
- **Loading State:** Shimmering list items on left, skeleton lines in editor area.
- **Error State:** Auto-save failure notification preserving unsaved buffer locally with retry prompt.
- **Mobile Behavior:** List view is default; tapping a note opens the full-screen editor with a prominent back arrow to return to list.

### 7.4 Calendar & Events
- **Layout:** Full-width responsive canvas featuring FullCalendar grid with custom month, week, and day views.
- **Primary Interaction:** Scheduling events, adjusting dates via keyboard/click, filtering event categories.
- **Information Hierarchy:** Calendar control header (Previous, Next, Today, View Switcher), main date grid, upcoming event sidebar list.
- **Empty State:** Days without events remain clean; upcoming events list displays "No events scheduled for this period".
- **Loading State:** Subtle calendar grid opacity transition with centered loading indicator.
- **Error State:** "Failed to load events" banner with manual refresh button.
- **Mobile Behavior:** Default switches automatically to Agenda / List view on mobile viewports under 768px to eliminate cramped, unreadable grid cells.

### 7.5 Task Management
- **Layout:** List view with priority groupings or Kanban-style status columns.
- **Primary Interaction:** Adding tasks, toggling completion, setting due dates and priorities.
- **Information Hierarchy:** Priority filter tabs (All, High, Medium, Low), task list items with visible checkbox, title, due date chip, and category badge.
- **Empty State:** "All tasks completed" with icon `bi-check2-circle` and button "Create New Task".
- **Loading State:** No custom loading screen while task pages are server-rendered; the browser handles navigation progress.
- **Error State:** A task load failure explains the problem and offers a real link back to the list. Mutation failures show a safe message and a usable next step; no unsupported undo or retry controls.
- **No-Results State:** A filtered search with no matches explains that filters can be adjusted.
- **Mobile Behavior:** Full-width task rows with tap-accessible actions. The "Add Task" button remains in the page header and becomes full-width on narrow screens; it is not fixed to the bottom.

### 7.6 Personal Finance Tracker
- **Layout:** Top metric overview cards followed by transaction ledger table and expense category breakdown chart.
- **Primary Interaction:** Logging income/expense, reviewing budget vs actual, filtering by month.
- **Information Hierarchy:**
  1. Key metric cards: Total Balance, Monthly Income, Monthly Expense (all masked by default).
  2. Cash flow chart.
  3. Categorized transaction ledger table with date, description, category, and amount.
- **Empty State:** "No transactions recorded for this month" with CTA "Add Transaction".
- **Loading State:** Skeleton metric cards and ledger row placeholders.
- **Error State:** "Unable to retrieve financial records" alert with manual retry.
- **Mobile Behavior:** Metric cards stack vertically; transaction table wraps in horizontal scroll container with sticky left description column.

### 7.7 Documentation Management
- **Layout:** File-tree or category grid with file preview modal and metadata sidebar.
- **Primary Interaction:** Uploading documents, organizing folders, searching document metadata.
- **Information Hierarchy:** Search/filter bar, document card grid with file type icon (`bi-file-earmark-pdf`, `bi-file-earmark-text`), file size, upload date.
- **Empty State:** "No documents uploaded yet" with upload dropzone CTA.
- **Loading State:** Grid skeleton cards mimicking document card aspect ratio.
- **Error State:** "Upload failed: File exceeds allowed size limit" with detailed validation guidance.
- **Mobile Behavior:** Grid collapses to 1-column list; document preview opens in dedicated mobile view.

### 7.8 YouTube Learning Hub
- **Layout:** Media card shelf with responsive 3-column grid on desktop, 2-column on tablet, 1-column on mobile.
- **Primary Interaction:** Saving learning video URLs, categorizing topics, tracking watch progress, taking timestamped notes.
- **Information Hierarchy:** Category filter pills, video thumbnail cards with 16:9 ratio, title (2-line clamp), progress bar, personal notes count.
- **Empty State:** "No learning resources added yet" with "Add YouTube Resource" button.
- **Loading State:** 16:9 skeleton rectangles with text bar placeholders below.
- **Error State:** "Could not load video details" card indicator with option to edit URL.
- **Mobile Behavior:** Single column card stack; video notes open in slide-up bottom sheet.

### 7.9 Reminders & Notifications
- **Layout:** Notification popover drawer from top header bar, plus dedicated full-page notification center.
- **Primary Interaction:** Marking reminders as read, dismissing notifications, configuring reminder thresholds.
- **Information Hierarchy:** Grouped by "Today", "Yesterday", and "Earlier"; unread items highlighted with subtle accent indicator dot.
- **Empty State:** "You are all caught up. No unread notifications" with `bi-bell-slash`.
- **Loading State:** Skeleton notification rows with circular avatar placeholders.
- **Error State:** "Notification sync failed" discreet inline banner.
- **Mobile Behavior:** Full-screen modal notification view accessible via header bell icon.

### 7.10 Settings, Profile & Administrator User Management
- **Layout:** Left vertical navigation tabs (Profile, Preferences, Security, Notifications, Admin Users) with right configuration panel.
- **Primary Interaction:** Updating account details, password change, theme selection, privacy defaults; for Admins: activating/suspending accounts.
- **Information Hierarchy:** Section title, descriptive explanation, form fields grouped in logical cards, bottom save action.
- **Privacy Principle:** Administrator management interface displays account metadata (email, role, status, creation date), but strictly isolates and excludes regular users' private notes, finances, or documents.
- **Empty State (Admin Logs/Users):** "No users match the search filter".
- **Loading State:** Skeleton input rows with save button placeholder.
- **Error State:** Inline form validation errors and alert banners for permission denials.
- **Mobile Behavior:** Settings tabs reflow into a top horizontal scrollable tab bar or dropdown selector.

---

## 8. Financial Privacy & Balance Masking Specification

### 8.1 Confirmed Requirement
All financial balances across LifeDesk must be **masked by default**. The user must explicitly choose to reveal them during their active session.

### 8.2 Masking Formatting Standard
- Masked Currency Format: `Rp ••••••` or `$ ••••••` (6 middle dots `•`, `U+2022`).
- Uniform width masking prevents revealing whether an account holds three digits or seven digits.

### 8.3 The Visibility Toggle Control
- **Location:**
  - Global toggle in the top header bar next to the theme switcher.
  - Contextual toggle inside the Finance module header and Dashboard financial card.
- **Component Anatomy:**
  - Masked State (Default): Icon `bi-eye-slash`, label "Show balances", `aria-pressed="false"`.
  - Revealed State: Icon `bi-eye`, label "Hide balances", `aria-pressed="true"`.
- **Interaction:**
  - Single click or keyboard activation (`Enter` / `Space`) instantly toggles balance visibility across all on-screen components.
  - State change propagates without page reload via Alpine.js global store.

### 8.4 Propagation Across Secondary Surfaces
When privacy mode is active (default), masking strictly applies to:
1. **Dashboard:** "Total Balance", "Monthly Net Flow", and recent financial ledger card widgets.
2. **Finance Module:** Summary metric cards, ledger table "Amount" column, and account balance chips.
3. **Chart Visualizations (Chart.js):** Tooltip hover popups must display `••••••` instead of numeric values; Y-axis ticks display relative units or are masked.
4. **Notifications & Reminders:** Financial alerts display masked figures (such as "Budget limit reached: Rp •••••• remaining").
5. **Print & Screenshot Safety:** CSS `@media print` rules enforce balance masking regardless of temporary on-screen toggle state to prevent accidental physical leaks.

### 8.5 Architectural Separation
- **UI-Level Privacy:** This balance masking feature is strictly a visual privacy guard against shoulder-surfing and accidental screen capture.
- **Server-Side Security:** It does not replace and must never be confused with server-side authorization, database encryption, or role-based access control.

---

## 9. Iconography Guidelines: Bootstrap Icons Exclusively

LifeDesk exclusively uses **Bootstrap Icons (`bi-*`)**. No other icon libraries (such as Feather, FontAwesome, or Tabler) and no emoji are permitted in the application UI.

### 9.1 Sizing & Visual Weight Scale
- **Small (14px / `0.875rem`):** Metadata, status tags, table row actions, inline input hints.
- **Medium (16px / `1.000rem`):** Standard button icons, form validation icons, table column headers.
- **Large (20px / `1.250rem`):** Navigation sidebar links, top bar controls, card header icons.
- **Display (28px - 36px):** Empty state feature glyphs, modal header accents.
- **Visual Weight:** Standard outline variant (`bi-*`), avoiding heavy filled variants unless indicating an active selected state.

### 9.2 Semantic Icon Mappings

| Feature / Action | Bootstrap Icon Class | Semantic Purpose |
| :--- | :--- | :--- |
| **Dashboard** | `bi-speedometer2` | Workspace overview |
| **Notes** | `bi-journal-text` | Notes management |
| **Calendar** | `bi-calendar3` | Calendar and events |
| **Tasks** | `bi-check2-square` | Task management |
| **Finance** | `bi-wallet2` | Financial tracker |
| **Documentation** | `bi-folder2` | Personal documentation |
| **Learning Hub** | `bi-youtube` | YouTube learning hub |
| **Reminders** | `bi-bell` | Alerts and reminders |
| **Settings** | `bi-gear` | User settings |
| **Administration** | `bi-shield-lock` | Admin user management |
| **Show Balances** | `bi-eye` | Financial visibility revealed |
| **Hide Balances** | `bi-eye-slash` | Financial visibility masked (default) |
| **Search** | `bi-search` | Global and module search |
| **Theme Toggle** | `bi-moon-stars` / `bi-sun` | Dark / Light theme switcher |
| **Success / Done** | `bi-check-circle` | Confirmation feedback |
| **Warning** | `bi-exclamation-triangle` | Cautionary advisories |
| **Danger / Delete** | `bi-trash3` / `bi-x-circle` | Destructive actions, errors |

### 9.3 Accessibility Standards for Icons
- Standalone icon buttons must declare an explicit `aria-label` (e.g. `<button aria-label="Toggle balance visibility"><i class="bi bi-eye-slash" aria-hidden="true"></i></button>`).
- Decorative icons alongside visible text must declare `aria-hidden="true"` so screen readers do not announce redundant glyph descriptions.

---

## 10. Motion & Interaction Specifications

### 10.1 Easing Curves & Durations
- **Hover & Micro-interactions:** `120ms` ease-out (`cubic-bezier(0.16, 1, 0.3, 1)`).
- **Surface Transitions (Dropdowns, Drawers):** `180ms - 200ms` ease-out.
- **Modal Backdrops:** `200ms` ease-in-out.
- **Zero Perpetual Motion:** Strictly forbidden: infinite pulsing status dots, rotating decorative backgrounds, or hovering floating animations.

### 10.2 Reduced Motion Accessibility Rule
```css
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
    scroll-behavior: auto !important;
  }
}
```

---

## 11. Antislop Decision Matrix & Rationales (R-31)

Every significant visual decision has an articulable, one-line justification:

- **Why Dark Slate (`#0F141C`) as base canvas?**  
  *Provides deep optical contrast for prolonged productivity sessions without the harsh eye strain of pure pitch black.*
- **Why Cypress Teal (`#14B8A6` / `#0F766E`) as sole brand accent?**  
  *Delivers an organic, calm focal point that separates LifeDesk from ubiquitous blue-and-purple SaaS clones.*
- **Why Plus Jakarta Sans for typography?**  
  *Combines clean modern geometry with exceptional micro-legibility and full tabular number support for financial ledgers.*
- **Why 8px modular spacing with restrained 6px/8px radiuses?**  
  *Maximizes information density for dashboards without the clumsy wasted space of oversized pill-shaped borders.*
- **Why master-detail dual-pane for Notes?**  
  *Enables rapid context switching and continuous reference between note titles and document content without leaving the view.*
- **Why financial balances masked by default?**  
  *Protects sensitive personal financial data from shoulder-surfing and accidental screen sharing during daily workspace use.*
- **Why Bootstrap Icons exclusively?**  
  *Ensures unified stroke weight, reliable semantic recognition, and zero multi-library visual discord across all views.*
- **Why full light and dark dual-theme specification?**  
  *Personal productivity happens across varying lighting environments from morning daylight to deep evening focus.*
- **Why omit floating cards and blur glassmorphism?**  
  *Maintains crisp ocular focus and clean rendering performance across mobile and desktop browsers.*

---

## 12. Delivery Gate Checklist for Future Implementations

Any agent or engineer implementing pages for LifeDesk must verify the following criteria prior to shipping:

- [x] **No Em Dash Character:** Zero em dashes (`—`) in UI copy, buttons, or placeholder texts (R-02).
- [x] **Verified Contrast:** All text pairings exceed WCAG AA 4.5:1 (normal) and 3:1 (large text) (R-25).
- [x] **Functional Completeness:** Zero dead buttons or links pointing to missing sections (R-24, R-26).
- [x] **Mobile Integrity:** Zero horizontal scrollbars; interactive targets exceed 44x44px; tables wrapped in scrollable containers (R-03).
- [x] **Three UI States:** Every data container implements Empty, Loading, and Error views (R-27).
- [x] **Financial Privacy:** Balances masked by default with functional visibility toggle (R-38).
- [x] **No Fabricated Claims:** Zero fake testimonials, fake stats, or fabricated performance numbers (R-17, R-18, R-36).
- [x] **Keyboard Navigation:** Logical tab sequence, visible `:focus-visible` rings, Escape closes dialogs (R-32).
- [x] **Accessible Semantics:** Native `<button>` and `<a href>` elements, visible form `<label>`, `cursor: pointer` on interactive controls (R-39).
- [x] **Motion Controlled:** Respects `prefers-reduced-motion` with no continuous looping animations (R-19).
