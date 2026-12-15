# Architecture

> **Phase 1 design record.** The application has since been built. Where this page disagrees with [decisions.md](decisions.md), that page is correct.

Status: Phase 1 proposal, awaiting approval.

## 1. Recommendation in one paragraph

Build one Laravel application (a modular monolith) with a React and TypeScript admin interface served through Inertia, one MySQL 8 database, and Redis for queues, cache and rate limiting. Competitor price collection runs as queued jobs, each competitor behind its own adapter, with one shared polite fetcher. A pure PHP pricing engine turns costs, fees and verified market data into an explained recommendation. WooCommerce is reached only through a single integration module. Nothing is published to the store without a person approving it.

No microservices, no second database, no Kubernetes, no headless browser in the first release.

## 2. Decisions

Each decision names the simplest option that works, and what was rejected.

| # | Decision | Why | Rejected |
|---|---|---|---|
| D1 | Modular monolith in one Laravel app | One deploy, one database, easy to run for a small team | Microservices, separate scraper service |
| D2 | Laravel (latest stable at kickoff) on PHP 8.4 | Matches the brief and the owner's stack | Other frameworks |
| D3 | Inertia with React, TypeScript, Tailwind and shadcn/ui | One codebase and one deploy, no separate API to version, gives the premium SaaS UI the brief asks for | A separate SPA plus public API, which doubles the surface to secure |
| D4 | MySQL 8 | Required by the brief | Adding Postgres or Elasticsearch |
| D5 | Redis for queue, cache and rate limiting | Per-competitor throttling and reliable queues with retries. Cheap to run | Database queue only. It works for a trial but throttling is harder |
| D6 | Supervisor-run queue workers plus Laravel Scheduler | Standard, stable | Horizon, until needed (optional later) |
| D7 | Money as `DECIMAL(12,2)` and a decimal library in PHP | No floating point for money | Floats, integer fils (also valid but less readable in reports) |
| D8 | Competitor adapters selected by driver and database configuration | New competitor needs a row, not a release | Per-competitor code scattered in the app |
| D9 | Append-only price history | Required for trust and analysis | Updating a "current price" in place |
| D10 | No headless browser or bot-evasion tooling | Respect for access controls, and low maintenance | Playwright or Puppeteer farms, proxy rotation |
| D11 | Non-scraped price sources are first-class: manual (staff-assisted), aggregator and external feed | Lets a blocked competitor like Sharaf DG still take part, with its source and age visible | Dropping blocked competitors, bypassing the block |
| D12 | Manual approval is the default and automation is opt-in | Protects margin and the store | Auto-publish |
| D13 | Spatie Laravel Permission for roles and permissions | Mature, configurable roles with little code | Hand-rolled RBAC |

The REST requirement in the brief is met by a thin JSON API for integrations and webhooks (WooCommerce callbacks, health, exports). The admin UI itself uses Inertia, so it does not need a public API.

## 3. System context

```
                +-------------------+
   Staff  ----> |  Admin UI (React) |
                +---------+---------+
                          |  Inertia
                +---------v-----------------------------+
                |           Laravel application          |
                |  Catalog | Competitors | Monitoring    |
                |  Suppliers | Pricing | Publishing      |
                |  Alerts | Reporting | Import/Export    |
                |  Integrations\WooCommerce | Admin/IAM  |
                +----+------------+------------+--------+
                     |            |            |
              +------v--+   +-----v----+  +----v-----------------+
              | MySQL 8 |   |  Redis   |  | Queue workers        |
              +---------+   +----------+  | (Supervisor)         |
                                          +----+------------+----+
                                               |            |
                                   +-----------v--+   +-----v----------+
                                   | WooCommerce  |   | Competitor     |
                                   | REST (wc/v3) |   | websites       |
                                   +--------------+   | (public pages) |
                                                      +----------------+
```

## 4. Modules and boundaries

The code is organised by business module under `app/Modules`. A module owns its models, services, jobs, policies and tests. Modules talk through service classes and events, not by reaching into each other's tables.

| Module | Responsibility | Depends on |
|---|---|---|
| Catalog | Products, variations, categories, attributes, monitored flag | none |
| Integrations/WooCommerce | API client, import, sync, publish, sync logs | Catalog |
| Competitors | Competitors, links, adapter registry, match validation | Catalog |
| Monitoring | Scheduler, jobs, fetcher, extraction, history, change detection, logs | Competitors |
| Suppliers | Suppliers, quotes, cost freshness | Catalog |
| Pricing | Settings resolution, formulas, market statistics, strategies, recommendations | Catalog, Monitoring, Suppliers |
| Publishing | Approvals, scheduled updates, safety checks, audit, kill switch | Pricing, WooCommerce |
| Alerts | Rules, thresholds, de-duplication, notifications, email | all (via events) |
| Reporting | Dashboard queries, analytics, Excel, CSV and PDF exports | read access |
| ImportExport | Excel import wizard, preview, validation, export | Catalog, Competitors |
| Admin | Users, roles, settings, activity log | none |

Rules:

- The Pricing module is pure logic with no HTTP and no database writes inside the calculation classes. It takes plain inputs and returns a result object. This makes it simple to test.
- Only Integrations/WooCommerce talks to WooCommerce. Only the Monitoring fetcher talks to competitors.
- All writes that change prices or links record who did it.

## 5. Monitoring pipeline

1. The Scheduler runs `monitoring:dispatch-due` every minute.
2. It finds active links whose `next_check_at` is due, for enabled competitors with monitoring on, and dispatches one `CheckCompetitorLink` job per link to the `monitoring` queue.
3. A job takes a per-competitor lock and rate-limit slot, so one competitor is never hit in parallel and never faster than its configured interval.
4. The job loads the competitor's adapter and calls `check()`. The shared fetcher handles robots.txt, rate limits, timeouts, retries and block detection.
5. The extraction result is validated. Valid results append a row to `competitor_price_history` and update the link's "current" fields. Invalid or failed results write only a monitoring log row and update status and failure counters. The last good price stays.
6. A change detector compares the new price with the previous successful one and emits an event such as `CompetitorPriceDecreased`.
7. Listeners recompute the market statistics and recommendation for the affected product and let the Alerts module decide whether to notify.
8. The job sets `next_check_at` using the resolved frequency, with a little random jitter.

Frequency is resolved in this order: link, product, competitor, global. The 15-minute option exists, but the default should be a few hours. Faster checks add load and risk of being blocked without helping much, because a price recommendation reviewed by a person is not decided in minutes.

Failure isolation: each job is independent. Repeated failures open a circuit for that link or competitor with a cool-down, raise one alert, and leave everything else running.

## 6. Pricing and publishing pipeline

```
 supplier cost -----+
 fees and settings -+--> Cost + minimum price --+
 verified market ---+--> Market statistics -----+--> Strategy --> Guardrails --> Recommendation
 freshness rules ---+                                                           (price, status, explanation)
                                                                                      |
                                                           person approves or edits --+
                                                                                      v
                                                 Safety checks --> WooCommerce update --> Audit log
```

Details are in `pricing-engine.md`. Two points matter architecturally:

- A recommendation is a stored, immutable record with its inputs, so it can be explained and audited later. A new calculation creates a new record and marks the older one as superseded.
- Publishing re-runs the safety checks at the moment of publish, using the data as it is then, not the data from when the recommendation was made. A stale approval cannot slip through.

## 7. WooCommerce integration

- Client: Laravel HTTP client against `wc/v3` over HTTPS with the consumer key and secret as basic auth. No extra package is needed.
- Import: `GET /products` with `per_page=100` and paging, then `GET /products/{id}/variations` for variable products. Categories from `GET /products/categories`.
- Write: `PUT /products/{id}` for simple products and `PUT /products/{id}/variations/{variation_id}` for variations. Batch endpoints can be used for bulk approvals, with per-item result handling.
- Credentials: stored in the database with Laravel's encrypted casting and only decrypted inside the integration module. Never rendered into pages or sent to the browser. Recommended: create a read-only key first, and add a separate read and write key only when publishing is switched on.
- Sync: a scheduled import updates only the Woo-owned fields (name, SKU, prices, stock, categories, status). Fields owned by this app (costs, links, rules, notes) are never touched by sync.
- Deletions: products missing from Woo are marked `missing_in_woo` or `unpublished`, not deleted, so history stays intact.
- Errors: timeouts, 4xx and 5xx are recorded in `woo_sync_logs` and retried with backoff. A failing Woo API never blocks monitoring.
- Optional later: Woo webhooks for `product.updated`, to avoid waiting for the next scheduled sync.
- Price field mapping (regular versus sale) is an open question.

## 8. Security

- Authentication: Laravel's built-in starter authentication, with strong password rules, rate-limited login and password reset, and optional two-factor sign-in for Super Administrator and Administrator.
- Authorisation: roles and permissions through Spatie. Policies on every module. Supplier cost fields are guarded by a dedicated permission and are omitted from responses for roles without it.
- Secrets: WooCommerce keys and any provider tokens encrypted at rest. `.env` is outside the web root and not committed.
- Web protections: CSRF, validation, output escaping through React, security headers, rate limits on login, imports and test-URL actions.
- URL safety: the "test this link" and link-add features take user-supplied URLs, so the fetcher refuses private and internal network addresses and non-HTTP schemes, to prevent server-side request forgery (SSRF). Competitor links must belong to the competitor's configured host.
- Uploads: Excel files are validated by type and size, parsed without executing macros, and stored privately.
- Audit: an activity log records who changed prices, costs, links, settings and roles.
- Backups: nightly MySQL dump, kept off the server, with a documented and tested restore.

## 9. Infrastructure

- One Linux VPS: Nginx, PHP-FPM 8.4, MySQL 8, Redis, Supervisor, cron for the Scheduler.
- Environments: local, staging (optional) and production, with migrations and deploy steps scripted.
- Monitoring: application logs, queue health page in the app, failed-job table, an uptime ping, and an alert when the scheduler or workers stop.
- Region: if a retailer filters by country, a server located in the UAE may behave better than one abroad. This is checked in the Phase 4 spike.

## 10. Proposed package list

Kept short on purpose. Anything not listed needs a reason.

| Purpose | Package |
|---|---|
| Roles and permissions | spatie/laravel-permission |
| Decimal-safe money | brick/money (or brick/math with a small Money value object) |
| HTML and CSS selectors for fallback extraction | symfony/dom-crawler and symfony/css-selector |
| Excel and CSV import and export | a streaming library such as openspout or maatwebsite/excel |
| PDF reports | barryvdh/laravel-dompdf |
| Tests | Pest |
| Frontend | React, TypeScript, Tailwind, shadcn/ui, Recharts for charts |

Explicitly not included: a headless browser, proxy services, challenge solvers, GraphQL, an event-sourcing framework.

## 11. Testing approach

- Unit tests for the pricing engine and decimal handling, driven by tables of cases including the worked examples in the brief.
- Adapter tests against saved fixtures per competitor, including failure fixtures (blocked page, missing price, changed layout).
- Feature tests for the import wizard, approval workflow, publish safety checks, roles and permissions, and the failed-job paths.
- WooCommerce client tests against recorded HTTP responses with the HTTP client faked.
- No automated test calls a live competitor or the live store.

## 12. Risks and how the design handles them

| Risk | Impact | Mitigation |
|---|---|---|
| A competitor blocks automated access (Sharaf DG already does) | Missing market data | Block detection with no evasion, staff-assisted capture, optional aggregator source |
| VPS IP treated differently from a desktop browser | Competitors that worked in the spike fail in production | Run the Phase 4 spike from the VPS first, treat results as the truth |
| A site changes its layout | Adapter breaks silently | Validation, canary checks, per-competitor health status, fixtures to repair against |
| Wrong product matched | Bad recommendation, lost margin | Verified-only default, hard conflict rules, human review queue |
| Stale supplier cost | Price below real cost | Cost age check blocks recommendations and publishing |
| Wrong price pushed to the store | Revenue loss or loss-making sales | Manual approval default, safety checks at publish, change caps, kill switch, audit |
| Terms of service or legal objection | Forced shutdown of monitoring | Owner review, conservative rates, honest user agent, easy per-competitor off switch |
| Currency, VAT or rounding mistakes | Wrong margins | Decimal arithmetic, explicit VAT setting, worked example tests |
| Scope creep into an analytics product | Delay | Phases with exit criteria, "recommend, do not decide" principle |

## 13. What is deliberately not designed yet

- Multi-store WooCommerce (the schema keeps a `store_id` so it can be added).
- Real-time updates and push notifications beyond email.
- Machine-learning price prediction.
- A browser-automation tier. It would be added only for a specific permitted need.
