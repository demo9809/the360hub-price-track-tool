# What changed from the Phase 1 plan

Phase 1 (the other documents in this folder) was a plan written before anything was built. While building the installable version these decisions were made. **Where an older document disagrees with this page, this page is correct.**

| # | Phase 1 plan | What was built | Why |
|---|---|---|---|
| 1 | React with Inertia | Server-rendered pages (Laravel Blade) and one CSS file | No Node build is needed on your server, so installing and upgrading are much simpler |
| 2 | Redis for queues | MySQL for queues, cache and sessions | One fewer thing to install and keep running. Plenty for a catalogue of hundreds of tracked products |
| 3 | Five roles | Three roles: Administrator, Pricing manager, Viewer | Matches a small team |
| 4 | Suppliers table | Supplier name is text on each cost entry | Simpler. A suppliers table can be added later |
| 5 | Optional automatic publishing | None. Publishing is always a person pressing Approve and publish | Safest for profit protection. Can be added later behind the same safety checks |
| 6 | Custom pricing formula strategy | Not built | Seven ready strategies cover the need (below median, match lowest, fixed profit and others) |
| 7 | Compare regular price | Default compares the price a customer actually pays (including a competitor's sale). Setting available | What matters for winning the sale |
| 8 | VAT as an open question | Default: your selling prices include 5% VAT and supplier costs are entered without VAT | Matches how The360Hub shows prices. It raises the minimum safe price, which is the cautious choice. Switch it off in Settings if your costs already include VAT you cannot reclaim |
| 9 | Status order | Profit at Risk is checked before Insufficient Market Data. Two statuses added: Market Below Minimum, Settings Need Attention | A product that loses money must always be flagged, even with few competitor prices |
| 10 | Sharaf DG by staff capture or an aggregator | Sharaf DG is **not monitored at all**. Its column in the Excel file is ignored | Owner decision. It sits behind a bot check and permission is not available. Nothing tries to get past it |
| 11 | Import all WooCommerce products | Only products you choose are imported and refreshed | Owner decision |
| 12 | Install method not decided | Docker package (website, background worker and scheduler in one container, MySQL in another), with a plain Ubuntu route documented | Simple, repeatable install and upgrade on any Linux server |

## Monitoring adapters that exist

| Adapter | Used for | Method |
|---|---|---|
| `shopify_json` | Ecity | The product's own `.js` data. Prices in fils are divided by 100. Falls back to structured data on the page |
| `json_ld` | Virgin Megastore, Jumbo | Schema.org Product data on the product page |
| `manual` | Any competitor, including a blocked one | A person enters the price and it is recorded as manual |

You can add more competitors in **Competitors** and choose one of these three methods for them.

## Not verified yet

- The Docker package builds and starts in the automatic checks on GitHub (see the Checks tab on the pull request). It was not built on the machine used to write the code, because that machine has no Docker engine.
- The competitor adapters are tested against sample pages built from what was observed on the live sites. They have not been run from your server. The first scheduled check on your server is the real test. If a site changed its pages or blocks the server's address, that competitor shows an error or "blocked", and manual price entry covers it.
- The WooCommerce connection is tested against a simulated store, not against the360hub.com.
