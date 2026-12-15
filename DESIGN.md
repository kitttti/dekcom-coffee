---
name: Dekcom Coffee (เด็กคอมคอฟฟี่)
description: Campus online drink ordering web app and café POS/kitchen queue system in orange-white IBM Plex Sans Thai.
colors:
  brand-coral: "#fc642d"
  brand-orange: "#cc3c0a"
  brand-orange-deep: "#992804"
  brand-tint-soft: "#fff5f0"
  brand-tint-pastel: "#ffe6dc"
  brand-border: "#fdcbb8"
  canvas-neutral: "#faf8f7"
  surface-white: "#ffffff"
  ink-primary: "#1f1a18"
  ink-secondary: "#4a413d"
  ink-muted: "#756a65"
  status-ready: "#15803d"
  thaiqr-navy: "#113566"
  thaiqr-blue: "#003d6b"
  thaiqr-cyan: "#00a6e6"
typography:
  display:
    fontFamily: "'IBM Plex Sans Thai', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1.55rem"
    fontWeight: 700
    lineHeight: 1.35
    letterSpacing: "-0.015em"
  headline:
    fontFamily: "'IBM Plex Sans Thai', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1.25rem"
    fontWeight: 700
    lineHeight: 1.44
    letterSpacing: "-0.012em"
  title:
    fontFamily: "'IBM Plex Sans Thai', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1.125rem"
    fontWeight: 700
    lineHeight: 1.42
    letterSpacing: "-0.01em"
  body:
    fontFamily: "'IBM Plex Sans Thai', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.66
    letterSpacing: "0em"
  label:
    fontFamily: "'IBM Plex Sans Thai', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1.5
    letterSpacing: "0em"
rounded:
  sm: "8px"
  md: "10px"
  lg: "14px"
  xl: "16px"
  pill: "999px"
spacing:
  xs: "6px"
  sm: "10px"
  md: "16px"
  lg: "20px"
  xl: "24px"
components:
  button-primary:
    backgroundColor: "{colors.brand-orange}"
    textColor: "{colors.surface-white}"
    rounded: "{rounded.md}"
    padding: "9px 20px"
  button-primary-hover:
    backgroundColor: "{colors.brand-orange-deep}"
    textColor: "{colors.surface-white}"
  button-outline:
    backgroundColor: "{colors.surface-white}"
    textColor: "{colors.brand-orange}"
    rounded: "{rounded.md}"
    padding: "9px 20px"
  card-surface:
    backgroundColor: "{colors.surface-white}"
    rounded: "{rounded.xl}"
    padding: "18px 20px"
  input-field:
    backgroundColor: "{colors.surface-white}"
    textColor: "{colors.ink-primary}"
    rounded: "{rounded.md}"
    padding: "10px 14px 9px"
---

# Design System: Dekcom Coffee (เด็กคอมคอฟฟี่)

## Overview

**Creative North Star: "The Fast Campus Counter"**

Dekcom Coffee is an orange-and-white Thai campus drink-ordering web application paired with a Café POS and kitchen-queue backoffice. The storefront prioritizes speed during short class breaks: compact store status, sticky category filtering, immediate 2-column menu scanning beside a persistent desktop order tray (converting to a sticky bottom bar and slide-up sheet on mobile), and instant PromptPay QR checkout.

In the Admin and Staff portals, the system shifts cleanly into task-focused operations mode with a persistent desktop navigation rail, high-contrast status KPIs, and scannable two-column POS order cards with one-click payment verification and brew progression.

**Key Characteristics:**
- Pure white cards over a warm blush-neutral canvas (`#faf8f7`) paired with `#FC642D` coral-orange brand identity and AA-safe coral shades (`#cc3c0a` / `#992804`) for primary actions and text-bearing brand chrome.
- Thai-safe `IBM Plex Sans Thai` typography with generous vertical line-heights (`1.44–1.66`) so Thai tone marks never clip, plus `tabular-nums` alignment on prices, counts, and `#DCxxxx` order codes.
- Official bank-grade **Thai QR Payment · PromptPay** card (`#113566` navy header, `#00a6e6` cyan bar, `#003d6b` PromptPay badge, 4-corner viewfinder brackets) paired with a single-viewport 2-column desktop checkout layout on `pay.php`.
- Lightweight `240×240` WebP/JPEG product photography and `128×128` WebP/JPEG brand logos with explicit dimensions and a fast non-blocking entry loader.

## Colors

The palette harmonizes around `#FC642D` (`16°` coral-orange): `#FC642D` anchors brand identity, navbar/topbar gradients, focus rings, and chart series, AA-safe companions (`#cc3c0a` and `#992804`) own white-text buttons and coral text labels, and official Thai QR navy/cyan tokens authenticate the PromptPay payment card.

### Primary
- **Brand Coral** (`#fc642d`): Signature brand color used in navbar/topbar gradient highlights, active focus rings, loader ring, Chart.js series, and decorative accents (`3.00:1` on white for UI chrome).
- **Coral Action** (`#cc3c0a`): Primary buttons, active category pills, prices, `#DCxxxx` order codes, and active backoffice sidebar links (`4.98:1` contrast with white text).
- **Deep Roasted Coral** (`#992804`): Hover/pressed fills, dark coral text on tinted surfaces, and active pill borders (`7.90:1` contrast on white).

### Secondary
- **Thai QR Navy & Cyan** (`#113566` / `#003d6b` / `#00a6e6`): Dedicated solely to the official Thai QR Payment · PromptPay card header, PromptPay badge, corner scan brackets, and downloadable QR slip PNG for institutional banking trust.
- **Success Leaf** (`#15803d`): Live open-store status label, ready-for-pickup notification banner, and completed/paid confirmation cues (`>5.0:1` on white).

### Neutral
- **Warm Blush Canvas** (`#faf8f7`): Page background across storefront and backoffice harmonized to `#fc642d`.
- **Pure Surface** (`#ffffff`): Menu cards, POS order cards, order tray, inputs, and modals.
- **Coral Blush Tint** (`#fff5f0` / `#ffe6dc`): Order tray header/footer, category pill rest background, and store status gradient highlight.
- **Coral Hairline** (`#fdcbb8`): Card borders, input strokes, and section dividers.
- **Warm Charcoal Ink** (`#1f1a18` / `#4a413d` / `#756a65`): Primary headings, body copy, and secondary metadata.

### Named Rules
**The Contrast-Safe Coral Rule.** Keep raw `#fc642d` for brand gradients, focus rings, charts, and non-text UI accents (`>= 3:1`), and pair white text or light-surface text labels with same-hue `#cc3c0a` (`4.98:1`) or `#992804` (`7.90:1`) so all interactive controls meet WCAG AA (`>= 4.5:1`).

## Typography

**Display & UI Font:** `'IBM Plex Sans Thai', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif`

**Character:** Single-family Thai-optimized sans-serif combining clear weight steps (`400`, `500`, `600`, `700`), synthetic weight suppression (`font-synthesis-weight: none`), and tabular numerals (`font-variant-numeric: tabular-nums lining-nums`) for prices and queue numbers.

### Hierarchy
- **Display / Store Headline** (`700`, `1.22rem–1.55rem`, `line-height: 1.35`, `-0.015em`): Store header title on `index.php`.
- **Headline / Section & Modal Titles** (`700`, `1.12rem–1.25rem`, `line-height: 1.44`, `-0.012em`): Category headers, backoffice topbar title, and auth headings.
- **Title / Drink & Card Titles** (`700`, `1.06rem–1.125rem`, `line-height: 1.42`, `-0.01em`): Product names on menu cards and order codes on POS cards.
- **Body** (`400`, `1rem`, `line-height: 1.66`): Page copy, descriptions (2-line clamp on menu cards), and modal text.
- **Label / Pills & Form Labels** (`600`, `0.83rem–0.875rem`, `line-height: 1.5`): Category chips, sweetness pills, and form field labels.

### Named Rules
**The Thai Vowel Clearance Rule.** Headings carry `line-height >= 1.35` with `1px` vertical padding, and truncated single-line text carries `line-height: 1.62` so Thai upper vowels and tone marks never clip.

## Layout

- **Storefront (`index.php`)**: Two-column CSS Grid workspace on desktop (`minmax(0, 1fr) 372px` at `>= 1200px`, `minmax(0, 1fr) 340px` at `992–1199px`, `24px` gap) keeping the categorized menu on the left and a sticky Order Tray (`top: 78px`) on the right. Below `992px`, the grid collapses to single-column with a sticky bottom cart bar triggering a slide-up bottom sheet (`max-height: 88vh`).
- **QR Checkout (`pay.php`)**: Single-viewport two-column desktop grid (`380px minmax(0, 1fr)` inside `max-width: 1080px` at `>= 992px`) pairing the official Thai QR Payment · PromptPay card on the left with the complete order summary, countdown timer, 3-step verification flow, itemized satang breakdown, and manual slip upload accordion on the right—requiring zero scrolling on desktop.
- **Order Tracking & Member Profile (`track.php`, `profile.php`)**: `track.php` uses a `1040px` shell with an inline header search bar and a two-column desktop grid (`minmax(0, 1.38fr) minmax(320px, 0.92fr)`) pairing live brew status with a sticky drink breakdown & ticket CTA; `profile.php` centers inside a balanced `1060px` container.
- **Backoffice (`/admin/`, `/staff/`)**: Collapsible two-column Grid shell (`272px minmax(0, 1fr)`, collapsing smoothly to `0px minmax(0, 1fr)` via the topbar Hamburger button with `localStorage` state persistence) on desktop keeping the navigation sidebar pinned (`position: sticky; top: 0; height: 100vh`) alongside the main content area (`max-width: 1360px`). Below `992px`, the same Hamburger button opens the sidebar as a blurred-backdrop drawer.
- **POS Order Grid (`orders.php`)**: Two-column card grid on wide desktop (`>= 1200px`), collapsing to single-column below `1200px`.

## Elevation & Depth

Surfaces rely primarily on `1px solid #fdcbb8` hairline borders over `#faf8f7`, reinforced by low-opacity coral ambient shadows (`0 6px 22px rgba(252, 100, 45, 0.07)`) at rest and lifted shadows (`0 12px 30px rgba(252, 100, 45, 0.16)`) on card hover. Focus states use crisp `3px–3.5px` focus rings (`rgba(252, 100, 45, 0.22–0.28)`).

## Shapes

Consistent rounded geometry scales proportionally by container size: `8px` on small tags/chips, `10px` on buttons and form inputs, `14px` on stat tiles, POS cards, and toolbars, `16px` on primary surface cards and the sticky order tray, and `999px` on status pills and action chips.

## Components

### Buttons
- **Primary (`btn-o`)**: Coral gradient (`#d6410d` → `#c43808`), `#ffffff` text, `10px` radius, `9px 20px` padding; hover shifts to `#a82d05` with `1px` lift; disabled uses `#e7e5e4` fill with `#57534e` text (`opacity: 1`).
- **Outline (`btn-outline-o`)**: `#ffffff` fill, `1.5px solid #cc3c0a` border, `#cc3c0a` text, `10px` radius; hover shifts to `#fff5f0` fill and `#992804` border.
- **Quick Add (`btn-add-circle`)**: `44×44px` tactile square (`11px` radius) ensuring mobile tap targets meet `44px` accessibility standards.

### Chips & Pills
- **Category & Sweetness Pills**: `1.5px solid #fdcbb8`, `#fff5f0` background, `#992804` text, `10px` radius; selected state uses `#cc3c0a` background with `#ffffff` text.

### Cards / Containers
- **Menu Card**: `#ffffff` background, `1.5px solid #ffe6dc` border, `16px` radius, `18px 20px` padding, `86×86px` rounded thumbnail (`12px` radius).
- **Thai QR PromptPay Card (`thaiqr-card`)**: `#ffffff` background, `1.5px solid #cbd5e1` border, `18px` radius, `#113566` official Thai QR navy header + `#00a6e6` cyan bar + `#003d6b` PromptPay badge + 4-corner viewfinder scan frame.
- **POS Order Card**: `#ffffff` background (`#f0fdf4` when `ready`, `#fffbeb` when slip `uploaded`), `1px solid #fdcbb8` border, `14px` radius, `16px` padding.

### Inputs / Fields
- `1px solid #fdcbb8`, `10px` radius, `10px 14px 9px` padding (`7px 12px 6px` for `-sm`), `#5c524e` placeholders, `#fc642d` focus border with `3px` coral ring.

### Navigation
- **Storefront Sticky Bar**: Rich coral-orange gradient (`#b83307` → `#d6410d` → `#fc642d`), `66px` min-height, white active button pill, mobile hamburger drawer + live top queue pill.
- **Backoffice Sidebar**: `272px` white rail with `#fdcbb8` right border, full-pill `#cc3c0a` active route state, compact user role footer, and persistent topbar Hamburger toggle (`40×40px`) across desktop and mobile.

### Page Entry Loader & Route Progress
- Full-viewport `#ffffff` overlay with `52×52px` brand logo inside a rotating `#fc642d` ring and smooth horizontal progress bar; dismisses on `window.load` (`~180ms` settle, `850ms` max timeout, instant under `prefers-reduced-motion`).

## Do's and Don'ts

### Do:
- **Do** keep `width`, `height`, `decoding="async"`, and WebP `<picture>` fallbacks on all product thumbnails (`86×86px`) and logos (`38×38px` / `40×40px` / `52×52px`) to prevent CLS.
- **Do** preserve `44×44px` touch targets on menu add buttons and mobile cart stepper controls.
- **Do** keep tabular numerals on all `฿` prices and `#DCxxxx` queue codes.

### Don't:
- **Don't** place bordered status cards inside bordered hero cards or add kicker labels above headings.
- **Don't** add one-sided left/top accent border stripes on cards, sidebar links, or headings.
- **Don't** use numbered step badges (`1`, `2`, `3`) on panel headings when an icon communicates the section cleanly.
