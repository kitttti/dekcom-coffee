---
version: 1
slug: "index-php"
primary_target: "index.php"
related_targets: ["admin/index.php"]
---

## Scope & Visitor Mode
- Primary routes: `index.php` (User Drink Ordering App), `includes/layout.php`, `includes/backoffice_layout.php`, `includes/modules/dashboard.php`, `includes/modules/orders.php`, `includes/modules/products.php`, `includes/modules/settings.php`, `admin/users.php`
- Mode: `operate` (task-focused online ordering storefront + café POS & kitchen backoffice)

## Audience, Job & Constraints
- Students and campus customers ordering 20–25 THB drinks during short class breaks on mobile or lab desktops, paying via Thai PromptPay QR, and picking up by `#DCxxxx` queue code.
- Baristas (`Staff`) and store managers (`Admin`) operating counter displays to verify slips/payments, advance brew queues (`waiting` → `preparing` → `ready` → `completed`), and manage stock.
- Pinned constraints from `PRODUCT.md`: orange-white `dekcomcoffee` identity, `IBM Plex Sans Thai`, direct `<img>` logos from `assets/logo/`, `0%–100%` sweetness options, strict 3-portal session isolation.

## Direction contract
THESIS: Turn `index.php` from a static stacked brochure into a 2-column instant ordering web app (categorized drink catalog on the left, persistent live order tray on the right, sticky bottom cart bar + slide-up sheet on mobile), and turn `/admin/` + `/staff/` into a persistent-rail Café POS & Kitchen Queue app with 1-click status progression.
OWN-WORLD: Warm sunlit campus café counter (`#fffaf5` ground, `#ffffff` clean surfaces, `#c2410c` high-contrast primary orange, `#9a3412` hover/dark ink, `#fed7aa` crisp hairline dividers, `IBM Plex Sans Thai` tabular numerals).
STORY: On `index.php`, a customer lands directly on open status + categorized drinks above the fold, taps any drink to pick sweetness, sees it appear immediately in the right-hand order tray (or bottom bar on mobile), enters name/phone once, and checks out to PromptPay QR in seconds. In `/admin/`, staff see a steady left navigation rail, live KPIs, and scannable POS order cards with one-click brew/slip actions.
FIRST VIEWPORT: Top 60px brand bar (`เด็กคอมคอฟฟี่`), compact 1-row store status strip + sticky search & category pills, and immediately 3+ drinks in the 2-column grid beside the sticky order tray (`#orderTrayPanel`) on desktop; on mobile `390x844`, brand bar + compact status bar + category row + first 2–3 drinks visible above the fold with `#cartFloatWrap` pinned at the bottom.
FORM: User-pinned 2-column Web App (`index.php`) + Café POS & Kitchen App (`/admin/`, `/staff/`), `seed: none (pinned)` ("แบบ Web App 2 คอลัมน์บนจอใหญ่ + แบบ Café POS & Kitchen App + คงโทนส้ม-ขาว dekcomcoffee + IBM Plex Sans Thai + โลโก้เดิม"), `seed:c8ea807d890d3bce` (degraded roll).
FINISH: "unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance"
