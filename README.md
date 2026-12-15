# The360Hub Price Intelligence

A competitor price intelligence and profit protection platform for [The360Hub](https://the360hub.com/), a UAE online electronics retailer on WooCommerce.

It tracks competitor prices, compares them with The360Hub's own supplier costs, and recommends a selling price that stays competitive without losing money. A person approves every price before it goes to WooCommerce.

## Status

**Phase 1 of 9: business analysis and architecture. No application code exists yet.**

The plan is waiting for owner approval. Implementation starts only after that.

## Read this first

| Document | What it covers |
|---|---|
| [docs/requirements.md](docs/requirements.md) | Business understanding, discovery findings, numbered requirements, and the questions that need the owner |
| [docs/architecture.md](docs/architecture.md) | Recommended architecture, decisions, modules, pipelines, security, risks |
| [docs/database.md](docs/database.md) | Database design |
| [docs/excel-import-analysis.md](docs/excel-import-analysis.md) | What the supplied Excel file contains, missing links, and likely mismatches |
| [docs/competitor-integration.md](docs/competitor-integration.md) | How each competitor site can (or cannot) be monitored, extraction design, product matching |
| [docs/pricing-engine.md](docs/pricing-engine.md) | Pricing formulas, strategies, guardrails, statuses, publishing safety checks |
| [docs/implementation-roadmap.md](docs/implementation-roadmap.md) | Phased plan with exit tests |
| [docs/development-log.md](docs/development-log.md) | Running log of work and decisions |

## Summary of the plan

- **Shape:** one Laravel application (modular monolith), React and TypeScript through Inertia, MySQL 8, Redis for queues. No microservices.
- **Competitors:** one adapter per site. Ecity (Shopify) and Virgin Megastore and Jumbo (structured data on product pages) look feasible. Sharaf DG sits behind a Cloudflare bot challenge, so it will not be scraped. Permission is not available, so it is fed by staff-assisted capture, with an optional paid aggregator source to trial.
- **No evasion:** the monitor identifies itself, follows robots.txt, rate-limits itself and stops when blocked.
- **Safe pricing:** minimum profitable price first, then market data. Verified matches only. Every recommendation is explained.
- **Safe publishing:** manual approval by default. Automation is off until explicitly enabled. An emergency switch stops everything.

## Findings that matter now

1. The repository was empty. Nothing existed to preserve.
2. The Excel file has 21 products and 61 competitor links out of 84 possible (Sharaf DG 18, Virgin 15, Ecity 14, Jumbo 14). Some links look mismatched, for example an A66 link on an A56 product. See [docs/excel-import-analysis.md](docs/excel-import-analysis.md).
3. Sharaf DG blocks automated access and permission is not available. The plan uses staff-assisted price capture for it, with an optional paid aggregator source to trial later.
4. Site checks were made through a desktop browser, not from the planned server. A spike from the real VPS is the first task of Phase 4.
5. Several questions need the business owner (VAT, fees, margins, supplier cost source, freshness limits). They are listed in `docs/requirements.md` section 7.

## Planned repository layout

```
app/Modules/{Catalog,Competitors,Monitoring,Suppliers,Pricing,Publishing,
             Alerts,Reporting,ImportExport,Admin}
app/Integrations/WooCommerce
database/migrations
resources/js            # React, TypeScript, shadcn/ui
tests/{Unit,Feature,Fixtures/competitors}
docs/
```

## Next step

Review the documents, answer the open questions, and approve (or change) the architecture decisions D1 to D13 in `docs/architecture.md`. Phase 2 starts after that.
