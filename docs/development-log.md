# Development Log

Newest entries first. Updated at the end of every working session.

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
