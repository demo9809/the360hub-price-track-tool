# Requirements

> **Phase 1 design record.** The application has since been built. Where this page disagrees with [decisions.md](decisions.md), that page is correct.

Status: Phase 1 draft, for review.

This document turns the master brief into a numbered requirement list, records what was found during discovery, and lists the questions that only the business owner can answer.

## 1. Business understanding

The360Hub is a UAE online electronics retailer on WooCommerce. It holds no stock. When a customer orders, staff buy the item from a supplier or the local market and ship it on. Its selling price is only safe if it stays above the real cost of buying that item that day.

Competitors have shops, stock and supplier relationships, and they change online prices often. The360Hub currently cannot see, in one place:

- the latest competitor prices and whether they have stock,
- whether a competitor price is a temporary promotion,
- whether its own price still earns a profit at today's supplier cost,
- when to raise or lower a price.

The system exists to answer one question per product: **what should we charge today, and why?** It recommends, explains, and lets a person approve. It does not chase the lowest price blindly, and it never recommends a price that loses money without a deliberate override.

Constraints that shape the design:

- Supplier cost is not public. Staff must enter it. Without a fresh cost, a safe recommendation is impossible, so cost freshness is a first-class concept.
- Competitor data is public but sometimes hard to collect. The design must tolerate gaps and blocked sites.
- The scale is small (21 sample products, 4 competitors, so roughly 84 links). Simplicity beats scalability.
- The operator is not technical.

## 2. What was found during discovery

| Check | Result |
|---|---|
| Repository | Empty. No code, no history, no files. The work starts from scratch on branch `claude/project-thread-a1a8gl`. |
| Excel file `PRODUCT - Competitor Links.xlsx` | Provided after the first draft. 21 products, 61 competitor links out of 84 possible, 23 `Not found`, no duplicate links. Full analysis in `excel-import-analysis.md`. |
| Products | 21 across iPhone, Android Phone, iPad, Console, Laptop and Wearable. |
| Competitor URLs | Sharaf DG 18, Virgin 15, Ecity 14, Jumbo 14. Two products have no links and three have one. Some links look mismatched (for example an A66 link for an A56). |
| The360Hub store | WooCommerce on WordPress with the Woodmart theme. REST namespaces `wc/v3`, `wc/store/v1` and others are exposed. Product pages carry JSON-LD with a VAT-inclusive AED price and a structured SKU such as `APL-IP17PM-256GB-DBL`. The REST index also lists a `wc-profit` namespace and custom `t360` namespaces. What these hold is not known. |
| Competitor feasibility | See `competitor-integration.md`. Three of four look feasible; Sharaf DG sits behind a bot challenge and will not be scraped. The owner has said Sharaf DG will not give permission, so the staff-assisted route applies. |

The first import task is to run the Excel file through the import preview and have the owner confirm or correct each flagged link.

## 3. Scope

In scope: everything in the 15 modules of the brief. Out of scope for the first release: automatic publishing by default, competitor monitoring by browser automation, multi-store WooCommerce (designed for, not built), and WhatsApp alerts (optional, needs a provider).

## 4. Functional requirements

IDs are stable so tests and the roadmap can refer to them. Priority: M = must for first release, S = should, C = could.

### 4.1 WooCommerce integration (WC)

| ID | Requirement | Pri |
|---|---|---|
| WC-1 | Configure store URL, consumer key and secret. Credentials stored encrypted, never sent to the browser. | M |
| WC-2 | Test connection and report a clear success or error. | M |
| WC-3 | Import all products with SKU, name, regular price, sale price, stock status and categories. | M |
| WC-4 | Import variations for variable products as separate priceable items. | M |
| WC-5 | Periodic sync and manual sync of one product. Detect new, deleted and unpublished products. | M |
| WC-6 | Sync history with success and failure details. API failures never crash the app and are retried. | M |
| WC-7 | A sync never overwrites internal supplier costs, pricing rules or competitor links. | M |
| WC-8 | The administrator chooses which products are monitored. Nothing is monitored by default. | M |
| WC-9 | No WooCommerce price is written at setup. | M |

### 4.2 Products (PR)

| ID | Requirement | Pri |
|---|---|---|
| PR-1 | Product record with the attributes listed in the brief (brand, model number, GTIN, storage, RAM, colour, region/version and so on). | M |
| PR-2 | Manual product creation for items not in WooCommerce. | S |
| PR-3 | Bulk import and export through Excel and CSV. | M |
| PR-4 | Filters: category, brand, monitoring status, missing competitor links, alerts, needs attention. | M |
| PR-5 | Parse attributes from the product title and SKU as suggestions the user can correct. | S |

### 4.3 Competitors and links (CP)

| ID | Requirement | Pri |
|---|---|---|
| CP-1 | Competitor CRUD with name, URL, logo, currency, frequency, extraction driver, rate limit and an "include in pricing" flag. | M |
| CP-2 | Adapter-based extraction. No competitor logic outside its adapter. | M |
| CP-3 | Several links per product, one or more per competitor. Add, edit, remove, enable and disable. | M |
| CP-4 | "Test this link" shows the extracted name, model, price, availability, status and error. | M |
| CP-5 | Match confidence per link: Verified, High confidence, Needs review, Mismatched. Unverified matches are excluded from recommendations. | M |
| CP-6 | Hard conflicts (storage, colour, region and so on) force `Mismatched`. | M |
| CP-7 | A competitor that cannot be monitored automatically can be fed by a quick-update screen or CSV, stored with source `manual`, who entered it and when. A reminder shows when manual data is aging. | M |
| CP-8 | Optional aggregator and external-feed sources, labelled in the UI and excluded from "verified" data unless a setting allows them. | C |

### 4.4 Price tracking (PT)

| ID | Requirement | Pri |
|---|---|---|
| PT-1 | Scheduled checks with frequency resolved link, then product, then competitor, then global. Options from 15 minutes to daily, plus manual. | M |
| PT-2 | Queue-based, rate-limited per competitor, with retry, exponential backoff, timeout and duplicate-job protection. | M |
| PT-3 | Append-only history of every successful check. Nothing is updated or deleted. | M |
| PT-4 | Failed checks never store a price and never replace the last good one. A failure is logged. | M |
| PT-5 | Change detection: increase, decrease, new promotion, promotion ended, unavailable, back in stock, unchanged, failed. | M |
| PT-6 | Every price shows last checked, last successful and a freshness status. | M |
| PT-7 | Monitoring log and a health status per competitor. One failure never stops the rest. | M |

### 4.5 Comparison (CM)

| ID | Requirement | Pri |
|---|---|---|
| CM-1 | Per-product comparison table of The360Hub and each competitor with price and availability. | M |
| CM-2 | Statistics: lowest, highest, average, median, difference, position, percent from median, verified count, unavailable count, last checked. | M |
| CM-3 | Exclusion switches: unavailable, unverified, stale, promotional and specific competitors. | M |
| CM-4 | Promotional prices shown separately. Unavailable items never count as market offers. | M |
| CM-5 | A clear visual such as a price ladder or bar. | S |

### 4.6 Supplier costs (SC)

| ID | Requirement | Pri |
|---|---|---|
| SC-1 | Suppliers and per-product quotes: price, currency, shipping, procurement, payment and other costs, availability, validity period, notes. | M |
| SC-2 | Several suppliers per product, with latest and previous quote, cheapest verified quote and preferred supplier. | M |
| SC-3 | Show the age of the latest cost and flag outdated costs. | M |
| SC-4 | Costs are entered or imported by staff only, never derived from competitor prices. | M |
| SC-5 | Cost visibility restricted by role. | M |

### 4.7 Pricing and recommendations (PE, RC)

| ID | Requirement | Pri |
|---|---|---|
| PE-1 | Decimal-safe calculation of minimum profitable price, recommended price, expected profit, margin and fees. See `pricing-engine.md`. | M |
| PE-2 | Eight strategies as in the brief, selectable globally, per category and per product. | M |
| PE-3 | Validation rejects impossible margin and fee combinations. | M |
| PE-4 | Never recommend below the minimum profitable price without an authorised override. | M |
| PE-5 | Every recommendation carries a plain-language explanation and the inputs used. | M |
| RC-1 | A status per product from the list in the brief (Price Competitive, Too High, Too Low, Profit at Risk and so on). | M |
| RC-2 | Recommendations are regenerated when relevant data changes and kept as history. | M |

### 4.8 Publishing (PB)

| ID | Requirement | Pri |
|---|---|---|
| PB-1 | Default mode is manual approval. Nothing auto-publishes at launch. | M |
| PB-2 | Approve, reject, edit, publish now, schedule, bulk approve. | M |
| PB-3 | Variable products are updated at variation level. | M |
| PB-4 | Safety checks before any publish: minimum profit, max change, cost freshness, competitor freshness, match confidence, floor and ceiling. A failed check blocks the publish. | M |
| PB-5 | Full audit trail: old price, new price, user, time, reason, inputs, WooCommerce response, status. | M |
| PB-6 | Global emergency switch that stops all automatic price updates immediately. | M |
| PB-7 | Optional automatic publishing, off by default, only after explicit enablement. | C |

### 4.9 Alerts (AL)

| ID | Requirement | Pri |
|---|---|---|
| AL-1 | In-app alerts for the events in the brief with configurable thresholds such as "more than AED 50 or 2 percent". | M |
| AL-2 | Email delivery. | M |
| AL-3 | De-duplication and frequency control so the same issue does not repeat. | M |
| AL-4 | WhatsApp through an authorised provider. | C |

### 4.10 Analytics, import and export (AN, IE)

| ID | Requirement | Pri |
|---|---|---|
| AN-1 | Dashboard that answers the six questions in the brief: needs attention, competitor changes, overpriced, profit at risk, stale costs, recommendations awaiting approval. | M |
| AN-2 | History charts and filters by date, category, brand, competitor, product and status. | S |
| AN-3 | Export to Excel, CSV and PDF. A full product-level comparison report. | M for Excel and CSV, S for PDF |
| IE-1 | Import `PRODUCT - Competitor Links.xlsx` with preview, per-row editing, duplicate detection, URL validation and a result report. "Not found" means no link. No link is ever invented. | M |
| IE-2 | Keep the original uploaded file and original product names and categories. | M |
| IE-3 | Export the current monitoring database to Excel. | M |

### 4.11 Settings, users and security (ST, US)

| ID | Requirement | Pri |
|---|---|---|
| ST-1 | All business rules are settings, not code constants. | M |
| ST-2 | Roles: Super Administrator, Administrator, Pricing Manager, Analyst, Read-only Viewer, with configurable permissions. | M |
| US-1 | Secure login, password reset, session management, activity log. | M |
| US-2 | CSRF protection, validation, rate limiting, safe error handling, encrypted credentials. | M |
| US-3 | Supplier-sensitive data hidden from unauthorised roles. | M |
| US-4 | Automated database backups with a tested restore. | M |

## 5. Non-functional requirements

- Reliability: a failing competitor, job or sync never affects others.
- Accuracy: money is decimal (`DECIMAL(12,2)` in the database, a decimal library in PHP). No floats.
- Time: timestamps stored in UTC and shown in Asia/Dubai.
- Auditability: price changes and publishes are traceable end to end.
- Simplicity: one deployable Laravel application, one MySQL database, Redis for queues and caching.
- Usability: a non-technical administrator can operate it. Plain-language errors and explanations.
- Performance targets for the first release: 500 products and 2,000 links without redesign. Do not optimise beyond that.
- Testing: automated tests for the areas listed in the brief, using fixtures, not live sites.

## 6. Assumptions

These are written down so they can be corrected. Each one is also a question below if it matters.

1. Currency is AED. Other currencies are stored with their original value and a conversion note, but no conversion engine is built at launch.
2. The360Hub prices and competitor prices are compared on the same VAT basis (display prices, VAT inclusive).
3. One WooCommerce store at launch, with the schema allowing more.
4. One operator team of fewer than ten users.
5. The VPS can run PHP 8.4, MySQL 8 and Redis.

## 7. Questions that need the business owner (section H of the brief)

Blocking, needed before or during Phase 2:

1. **The Excel file.** Received. Questions arising from it: for the flagged rows in `excel-import-analysis.md` (6, 7, 10, 12, 13 and others), which listing is the correct match? Should products 19 and 20 (WHOOP, Oura) simply have no competitors?
2. **Sharaf DG.** Permission is not available. Is the owner happy to start with staff-assisted capture of the 18 Sharaf DG prices (a few minutes per refresh), and to trial a paid aggregator source later? How often must Sharaf DG be refreshed (daily is suggested)?
3. **Where does supplier cost come from today?** A spreadsheet, WhatsApp messages, a supplier portal, the `wc-profit` plugin visible on the store, or memory? This sets the cost import format. How often does it change, and who updates it?
4. **WooCommerce access.** Can a read-only API key be created first for import, and a separate read and write key later only when publishing is enabled?
5. **Which Woo price field is "the price".** When a recommendation is published, should it set `regular_price`, `sale_price`, or both? Does The360Hub itself run sales?

Important, needed before Phase 6:

6. **VAT.** Are all margin and price figures VAT inclusive or exclusive? UAE VAT is 5 percent. The formula changes with the answer.
7. **Payment fees.** The actual gateway fee: percentage only, or percentage plus a fixed amount? Are there different rates per method (card, Tabby, Tamara, cash on delivery)?
8. **Delivery cost.** Fixed per order, per category, or varying? Is shipping charged to the customer?
9. **Margin policy.** Default target margin or minimum profit per category? Is "margin" on price (gross margin) or on cost (markup)? The brief's formulas use margin on price.
10. **Version equivalence.** Is an "eSIM Version" The360Hub iPhone comparable to a "UAE Version" or "Middle East Version" listing at a competitor? Which pairs count as the same product?
11. **Freshness limits.** After how many hours is a competitor price too old to use, and after how many days is a supplier cost too old?
12. **Price points.** Should recommendations round to endings like 99 or to the nearest 5 or 10 AED?
13. **Safety limits.** Maximum price move per update (percent and AED), and any global floors or ceilings.
14. **Who may approve and who may see supplier costs?** This maps to the role permissions.
15. **Notifications.** Which email addresses, and is WhatsApp wanted at launch? If so, which provider account exists?
16. **Hosting.** Is a VPS already chosen, and where (a UAE-located server might matter for retailers that filter by region)?
17. **Legal.** Has anyone checked the competitors' terms of service for automated monitoring?
18. **Product scope.** Is the 21-product sample the whole first release, or a pilot of a larger catalogue?
