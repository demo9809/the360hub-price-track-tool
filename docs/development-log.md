# Development Log

## 2026-12-15 (redesign): new interface, version 1.2.0

The owner found the first modern look to be only a recolor. The layout and flow were rebuilt.

- Tailwind CSS 4 (compiled to `public/css/app.css`, committed) and Alpine.js (`public/js/alpine.min.js`). Fonts are IBM Plex, served from `public/fonts`. Servers still need no Node.
- Top bar with tabs instead of a sidebar. Phone gets a bottom tab bar.
- The Desk replaces Overview and Recommendations: a queue of products on the left, the product workspace on the right. `/recommendations` redirects to the Desk.
- Price ladder, live profit check beside the price field (same formula as the server), Ctrl K search (`GET /search`).
- To change styles: `npm install` then `npm run build` (developers only).

## 2026-12-15 (final): built and packaged version 1.0

- Owner instruction: drop Sharaf DG, track only selected WooCommerce products, take the recommended option everywhere, deliver something installable on their own server.
- Built the application (Laravel, MySQL, server-rendered pages): pricing engine, competitor monitoring for Ecity, Virgin Megastore and Jumbo, manual price entry, WooCommerce connection with selective tracking, safe manual publishing with an immutable log, Excel and CSV import, alerts, roles, exports.
- Decisions that differ from the Phase 1 plan are in `docs/decisions.md`.
- 81 automated tests pass (pricing worked examples, extractors, matching, monitoring and blocks, publishing safety, import of the real Excel file, roles and every page opening).
- Packaged for installation: Dockerfile, docker-compose, install, update, backup and restore scripts, a release builder, install and user guides, and automatic checks on GitHub that build and start the package.
- Not verified here: the Docker build (no Docker engine on this machine; covered by the GitHub checks), live competitor pages from the owner's server, and a real WooCommerce store.

Newest entries first. Updated at the end of every working session.

## 2026-12-15 (later): Excel file received, Sharaf DG route

- Read `PRODUCT - Competitor Links.xlsx`: 21 products, 61 of 84 competitor links, 23 `Not found`, no duplicate links. Wrote `docs/excel-import-analysis.md` with missing links and URL-level mismatch flags (rows 6, 7, 10, 12, 13 and others). Nothing was checked against live pages.
- Owner said Sharaf DG will not give permission. Replaced the permission option with staff-assisted capture (recommended), an aggregator trial and a vendor feed. No bypass of the Cloudflare challenge. Aggregator and vendor coverage of Sharaf DG is not verified.
- Updated requirements, architecture D11, database source values, roadmap and README.

## 2026-12-15: Phase 1 discovery and architecture

Done:

- Inspected the repository: empty, no history.
- Looked for `PRODUCT - Competitor Links.xlsx`: not in the repository and not uploaded. Not guessed.
- Counted products from the brief's reference table: 21. Competitor links unknown.
- Checked robots.txt, one home page and one product page for The360Hub and the four competitors, through a desktop browser (the cloud environment could not reach these hosts).
- Wrote README and the six Phase 1 documents.

Findings:

- The360Hub: WooCommerce with `wc/v3`. Prices VAT inclusive in structured data.
- Ecity: Shopify, clean JSON per product.
- Virgin Megastore and Jumbo: JSON-LD `Product` with price and availability. Jumbo's robots.txt blocks the `GuzzleHttp` user agent, so a custom user agent is required.
- Sharaf DG: Cloudflare managed challenge (HTTP 403) on a scripted product request. Not to be scraped. No evasion attempted.

Decisions proposed (not yet approved): D1 to D13 in `architecture.md`.

Open: owner approval, the Excel file, Sharaf DG route, business-rule questions.

Next: wait for approval. No implementation before it.
