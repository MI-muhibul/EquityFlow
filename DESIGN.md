# DESIGN.md — Modern Business Website Design System

A practical, conversion-focused, accessible design specification built on **Modern Web Guidance** Baseline HTML, CSS, and minimal progressive enhancement. Designed for high business credibility, rapid scanning, and effortless use on both mobile phones and desktop monitors.

---

## 1. Dual Theme System (Light & Dark Mode)

Light Mode is the default presentation for high business readability, while Dark Mode provides a low-glare alternative for dim environments or long counter shifts.

### 1.1 Color Tokens

| Semantic Token | Light Mode (Default) | Dark Mode | Purpose & Contrast Rule |
| :--- | :--- | :--- | :--- |
| `--bg-canvas` | `#F8FAFC` | `#12161F` | Soft off-white / deep charcoal canvas (never `#FFFFFF` glare or `#000000` crush) |
| `--bg-surface` | `#FFFFFF` | `#1A202C` | Elevated cards, forms, and panels |
| `--bg-elevated` | `#F1F5F9` | `#232B38` | Table headers, secondary panels, hover states |
| `--text-primary` | `#0F172A` | `#F1F5F9` | Headings, body copy, key metrics (`>= 12:1` contrast) |
| `--text-secondary` | `#334155` | `#CBD5E1` | Supporting paragraphs, labels (`>= 7:1` contrast) |
| `--text-muted` | `#475569` | `#94A3B8` | Captions, metadata, timestamps (`>= 4.5:1` WCAG AA) |
| `--border-subtle` | `rgba(15, 23, 42, 0.10)` | `rgba(248, 250, 252, 0.12)` | Hairline card & table dividers |
| `--border-strong` | `rgba(15, 23, 42, 0.24)` | `rgba(248, 250, 252, 0.24)` | Form input borders |
| `--accent-primary` | `#0F766E` | `#34D399` | Primary CTA, active nav, brand emphasis (desaturated in dark mode) |
| `--accent-primary-text` | `#FFFFFF` | `#06281E` | Text on primary CTA (`>= 4.5:1` WCAG AA) |
| `--accent-link` | `#1D4ED8` | `#60A5FA` | Inline links (`>= 4.5:1` WCAG AA) |
| `--status-success` | `#15803D` | `#4ADE80` | Confirmed payments, positive balances |
| `--status-warning` | `#B45309` | `#FBBF24` | Low-stock & due reminders |
| `--status-error` | `#B91C1C` | `#F87171` | Validation errors, overdue alerts |

### 1.2 Zero-Flash Theme Architecture (`<meta>` + `light-dark()` + `localStorage`)

1. **Declare supported schemes in `<head>`** and apply any saved `localStorage` override **immediately** in a tiny blocking inline `<script>` (no `defer`, no `type="module"`) before CSS loads to eliminate Flash of Un-themed Content (FOUC):

```html
<meta name="color-scheme" content="light dark">
<script>
  try {
    const saved = localStorage.getItem("color-scheme");
    if (saved === "light" || saved === "dark") {
      document.querySelector('meta[name="color-scheme"]').content = saved;
    }
  } catch (_) {}
</script>
```

2. **Reflect the `<meta>` state in `:root` CSS** so native scrollbars, date pickers, and `light-dark()` tokens stay synchronized without relying on `.dark` classes:

```css
:root {
  color-scheme: light dark;

  &:has(> head > meta[name="color-scheme"][content="dark"]) {
    color-scheme: dark;
  }
  &:has(> head > meta[name="color-scheme"][content="light"]) {
    color-scheme: light;
  }

  --bg-canvas: #F8FAFC;
  --bg-surface: #FFFFFF;
  --text-primary: #0F172A;
  --text-muted: #475569;
  --border-subtle: rgba(15, 23, 42, 0.10);
  --accent-primary: #0F766E;
  --accent-primary-text: #FFFFFF;

  @media (prefers-color-scheme: dark) {
    --bg-canvas: #12161F;
    --bg-surface: #1A202C;
    --text-primary: #F1F5F9;
    --text-muted: #94A3B8;
    --border-subtle: rgba(248, 250, 252, 0.12);
    --accent-primary: #34D399;
    --accent-primary-text: #06281E;
  }

  @supports (color: light-dark(white, black)) {
    --bg-canvas: light-dark(#F8FAFC, #12161F);
    --bg-surface: light-dark(#FFFFFF, #1A202C);
    --text-primary: light-dark(#0F172A, #F1F5F9);
    --text-muted: light-dark(#475569, #94A3B8);
    --border-subtle: light-dark(rgba(15, 23, 42, 0.10), rgba(248, 250, 252, 0.12));
    --accent-primary: light-dark(#0F766E, #34D399);
    --accent-primary-text: light-dark(#FFFFFF, #06281E);
  }

  accent-color: var(--accent-primary);
}
```

3. **Persistence & Sync Rules:**
   - Default to `"light dark"` (System) unless explicitly overridden.
   - Store literal `"light"` or `"dark"` in `localStorage` only when diverging from system; remove the key when reverting to system. Never auto-delete the stored preference if the OS later switches to match it.
   - Listen to `window.addEventListener("storage", ...)` to keep open tabs synchronized.
   - Prefer placing the theme control inside **Settings** (tri-state: *System*, *Light*, *Dark*) or a compact header menu rather than cluttering primary navigation.

---

## 2. Business UX & Information Hierarchy

### 2.1 Above-the-Fold Hero Section
- **Headline (H1):** Plain-English statement of the core problem solved and measurable outcome (6–10 words max).
- **Subheading:** 1–2 concise sentences explaining *who it is for* and *how it helps*.
- **Action Hierarchy:** Exactly **1 Primary CTA** (high-contrast filled button, e.g., *"Start Free Account"*) + **1 Secondary CTA** (subtle outline/ghost button, e.g., *"View Live Demo"*).
- **Trust Signals:** Concrete, verifiable assurances directly beneath the CTAs (e.g., *"No credit card required • Works in Bangla & English • Daily automated backups"*).

### 2.2 Scannable Page Rhythm
1. **Hero & Trust Strip:** Outcome headline, dual CTAs, and immediate credibility markers.
2. **Value / Services Grid:** 3–4 focused cards with icon, short title, and 1–2 line benefit (no walls of text).
3. **Social Proof / Key Metrics Band:** Real customer quotes, shop counts, or verified operational metrics.
4. **How It Works (3 Steps):** Numbered sequential flow (*1. Add Products → 2. Record Sales & Baki → 3. Track Daily Profit*).
5. **Transparent Pricing / Next-Step Section:** Clear plan comparison or zero-surprise free-to-start offer with a single action button per tier.
6. **FAQ Accordion:** Native zero-JS exclusive disclosure using `<details name="faq">` and `<summary>`:
   ```html
   <details name="faq">
     <summary>Can I export my shop data anytime?</summary>
     <p>Yes. Download a complete SQL or CSV backup from Settings in one click.</p>
   </details>
   ```
7. **Clean Footer:** Brand summary, essential navigation links (Product, Support, Privacy, Terms), contact details, and copyright.

### 2.3 Customer-Friendly Microcopy & Form States
- **No Internal Jargon:** Write *"Daily Cash Balance"* instead of *"Ledger Reconciliation Row"*, *"Customer Due"* instead of *"Receivable Mutation"*.
- **Action-Oriented Labels:** Name buttons after the outcome (*"Save Expense"*, *"Complete Sale"*, *"Download Backup"*) rather than generic *"Submit"*.
- **Inline Validation & Semantics:**
  - Every input has a visible `<label for="...">` stacked above it, `autocomplete` hints, `inputmode` where helpful, and `autocorrect="off"` on email/ID fields.
  - Use native constraints (`required`, `min`, `pattern`) without `novalidate`; style errors with `:user-invalid` (never raw `:invalid`) so untouched fields never show premature red borders.
  - Mirror server errors with `aria-invalid="true"` and `aria-describedby` pointing to the inline error message.
- **Explicit Feedback States:**
  - **Loading:** Set `aria-busy="true"` and disable the clicked submit button only *after* valid submission to prevent double-posts.
  - **Success:** Render a clear banner with `role="status"` and checkmark icon.
  - **Error:** Render a clear banner with `role="alert"` and actionable recovery guidance.

---

## 3. Typography, Spacing & Responsiveness

### 3.1 Type Scale & Readability
- **Font Stack:** `'Inter', 'Hind Siliguri', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif` (clean Latin + crisp Bangla rendering); monospace (`ui-monospace, SFMono-Regular, monospace`) with `font-variant-numeric: tabular-nums` for prices, quantities, and invoice numbers.
- **Fluid Scale (`clamp()`):** Keep `max <= 2.5 * min` so browser zoom reaches 200% cleanly (WCAG 1.4.4):
  - Display / Hero H1: `clamp(1.85rem, 1.2rem + 2.5vw, 3rem)` (`line-height: 1.15`)
  - Section H2: `clamp(1.35rem, 1.1rem + 1vw, 2rem)` (`line-height: 1.25`)
  - Body: `1rem` (`16px`, `line-height: 1.6`, max reading width `65ch`)
  - Form Controls: `font-size: max(1rem, 1em)` to prevent automatic zoom on iOS Safari.

### 3.2 Spacing & Layout Architecture
- **Spacing Scale:** `0.25rem` (`4px`), `0.5rem` (`8px`), `1rem` (`16px`), `1.5rem` (`24px`), `2rem` (`32px`), `3rem` (`48px`), `4rem` (`64px`). Generous section padding (`clamp(2.5rem, 5vw, 5rem)`) creates visual breathing room.
- **Layout Primitives:**
  - CSS Grid (`grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr))`) for feature/KPI cards.
  - Flexbox for header bars, button groups, and form actions.
  - Dynamic viewport units (`min-height: 100dvh`) instead of `100vh` so mobile browser chrome never clips content.
  - `aspect-ratio` on all media/avatars/illustrations to reserve layout space (`CLS = 0`).
- **Component-Driven Container Queries (`@container`):**
  ```css
  .card-container {
    container-type: inline-size;
  }

  @container (min-width: 480px) {
    .card-layout {
      display: grid;
      grid-template-columns: 1fr auto;
      align-items: center;
    }
  }
  ```

### 3.3 Accessibility & Motion Guardrails
- **Touch Targets:** Minimum `44px × 44px` (`min-height: 44px; min-width: 44px;`) for all buttons, links, checkboxes, and menu items on touch viewports.
- **Keyboard & Focus:** Skip-to-content link at top of `<body>`, `aria-current="page"` on active navigation links, native `popover` for dropdowns (supporting `Escape` and light-dismiss), and uniform `:focus-visible { outline: 2px solid var(--accent-link); outline-offset: 2px; }`.
- **Reduced Motion:**
  ```css
  @media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
      animation-duration: 0.01ms !important;
      transition-duration: 0.01ms !important;
      scroll-behavior: auto !important;
    }
  }
  ```
