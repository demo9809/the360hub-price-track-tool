# Implementation Roadmap

> **Phase 1 design record.** The application has since been built. Where this page disagrees with [decisions.md](decisions.md), that page is correct.

Status: Phase 1 proposal, awaiting approval.

The phases follow the brief. Each has deliverables, an exit test (what must be true before it counts as complete), and the main risk. Effort figures are rough, for one experienced Laravel developer working with Claude, and will move once the open questions are answered. They are for planning, not commitments.

Principles:

- Nothing is marked complete until its tests pass.
- Nothing publishes to WooCommerce until Phase 7, and then only after manual approval.
- Pricing and publishing are built after data collection, so they can be tested against real history.
- A development log (`docs/development-log.md`) is updated at the end of every working session.

## Phase 0: Approval and unblockers (before any code)

Needs from the owner:

1. Approve or amend the architecture decisions D1 to D13 in `architecture.md`.
2. Review the Excel analysis (`excel-import-analysis.md`) and confirm the flagged links. The file itself has been received.
3. Confirm the Sharaf DG route. Permission is not available, so the default is staff-assisted capture, with an aggregator trial in Phase 4.
4. Answer the blocking questions in `requirements.md` section 7 (1 to 5).
5. Confirm hosting and give a read-only WooCommerce API key when Phase 3 starts.

Exit: written approval of the plan.

## Phase 1: Business analysis and architecture (this phase)

Deliverables: `README.md` and the six documents in `docs/`.

Exit: owner review comments resolved.

## Phase 2: Application foundation (about 1 to 1.5 weeks)

Build: Laravel project, Inertia with React, TypeScript, Tailwind and shadcn/ui shell with the 14-item navigation, authentication and password reset, roles and permissions, `system_settings` service, activity logging, product list and detail screens, manual product creation, CSV product import skeleton, base migrations, CI with tests and static analysis, deployment script for a staging server.

Exit test: log in as each role and see only what is allowed; settings changes are logged; CI is green; a clean install from the repository works from the README.

Risk: scope creep into UI polish. Time-box the design system.

## Phase 3: WooCommerce integration (about 1 week)

Build: store configuration with encrypted credentials, connection test, product and variation import, categories, periodic and single-product sync, missing and unpublished detection, sync history, graceful failure handling, "monitor this product" selection.

Exit test: all tests pass against recorded WooCommerce responses, then a full import from the live store with a read-only key, with the counts matching the Woo admin. A sync does not change any cost, rule or link. No write call exists in this phase.

Risk: variation data and attribute parsing vary by product. Mitigate by treating parsed attributes as suggestions.

## Phase 4: Competitor management (about 1.5 to 2 weeks)

Start with the **feasibility spike from the real VPS**: for each competitor, request a handful of real product pages with the proposed fetcher, honouring robots.txt and rate limits, and record the outcome. Update `competitor-integration.md` with the results. Any competitor that fails is moved to the manual route, and no evasion is attempted. The spike also trials a paid Google Shopping data API on the 18 Sharaf DG products to see whether it gives usable coverage.

Build: Sharaf DG quick-update screen with reminders (manual source), competitor CRUD, adapter contract, shared fetcher with robots, rate limit and block detection, validator, `shopify_json`, `json_ld`, `manual` drivers, Excel link import with preview and corrections, link management screen with "test this link", match validation and confidence levels, review queue for uncertain matches, fixtures and tests per adapter.

Exit test: every adapter passes its fixture tests, including failure fixtures. The real Excel imports with a full report of linked, missing, duplicate and mismatched rows. Each working competitor returns a correct price on a real product page, compared by eye against the live page.

Risk: layout changes and blocking. Mitigated by health status, canary checks and the manual route.

## Phase 5: Price tracking engine (about 1 to 1.5 weeks)

Build: scheduler and `dispatch-due` command, queue jobs, per-competitor rate limiting and locks, retry and backoff, append-only history, change detection, monitoring log, competitor health, failed-extraction alerts, frequency resolution (link, product, competitor, global).

Exit test: a seven-day soak against the real links at a low frequency with no missed schedules; one deliberately broken competitor does not affect the others; history is never overwritten; failed checks never write a price.

Risk: being blocked in production. Start at a few checks per day and increase only if the owner needs it.

## Phase 6: Pricing intelligence (about 1.5 to 2 weeks)

Build: supplier and cost management with import, cost freshness, pricing rules and settings, market comparison screen, pricing engine with the eight strategies, guardrails, statuses, explanations, recommendations with history.

Exit test: engine unit tests cover all formulas and the worked examples; the comparison screen matches hand calculations on at least ten real products supplied by the owner; no recommendation below the minimum price exists in the test data.

Risk: unclear business rules (VAT, fees, margins). These must be answered first, so this phase is gated on questions 6 to 13 in the requirements.

## Phase 7: WooCommerce price publishing (about 1 to 1.5 weeks)

Build: approval workflow (approve, reject, edit, bulk), manual publish, scheduled publish, variation-level updates, publish-time safety checks, audit log, emergency global switch, optional automation (off by default, hidden until enabled in settings).

Exit test: publishing tested first on a staging WooCommerce copy, then on one low-risk live product with the owner watching. Every safety check has a test that proves it blocks. The emergency switch stops all publishing within one minute.

Risk: an incorrect write to the live store. Mitigations are staged rollout, a separate read and write key created only now, and the pre-publish price check.

## Phase 8: Analytics and reporting (about 1 to 1.5 weeks)

Build: the dashboard from the brief, history charts, filters, alerts and notifications with de-duplication, Excel, CSV and PDF exports, full export of the monitoring database.

Exit test: dashboard answers the six questions in the brief from real data; alert thresholds work with no duplicates; exports open correctly in Excel.

## Phase 9: Production readiness (about 1 week)

Perform: security review (authentication, authorisation, SSRF protection, uploads, secrets), performance test at 500 products and 2,000 links, backup and restore drill, queue reliability test (kill a worker mid-job, restart the server), monitoring and alerting for the scheduler, end-to-end tests, deployment and operations runbook, user guide for a non-technical operator.

Exit test: a restore from backup onto a clean server succeeds; the checklist in the runbook is completed by someone other than the author.

## Overall timeline

Roughly 8 to 11 weeks of focused work from approval to a production-ready release, not counting waiting time for owner answers, API keys and any Sharaf DG permission. A useful early milestone is the end of Phase 5 (about 5 to 6 weeks), when the owner can see real competitor prices and history, even before recommendations exist.

## Suggested pilot

Run the first release on the 21 sample products and four competitors, in monitor-only mode, for two weeks. Compare recommendations with what the owner would have chosen. Adjust rules, then enable publishing for a small set of products.

## Risks to the schedule

| Risk | Effect | Response |
|---|---|---|
| Flagged Excel links not confirmed | Wrong matches slip into recommendations | Only verified links count, and the review queue blocks the rest |
| Sharaf DG stays blocked | One of four competitors is manual | Staff-assisted capture, optional aggregator source |
| A second competitor blocks the VPS | More manual work | Spike result drives the plan early |
| Business rules unanswered | Phase 6 slips | Collect answers during Phases 2 to 5 |
| Live store write permission delayed | Phase 7 slips | Staging copy testing proceeds first |
