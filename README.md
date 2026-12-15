# The360Hub Price Intelligence

A competitor price intelligence and profit protection tool for [The360Hub](https://the360hub.com/), a UAE online electronics retailer on WooCommerce.

You pick the products to watch. It checks competitor prices for those products, compares them with your supplier cost, and suggests a selling price that stays competitive without losing money. A person approves every price before it goes to WooCommerce.

## Status

Complete and ready to install. Version 1.0.

- Connects to WooCommerce and tracks **only the products you select**.
- Monitors Ecity, Virgin Megastore and Jumbo (more can be added). Sharaf DG is not monitored.
- Works out a minimum safe price from your cost, fees, VAT and required profit, then suggests a price with the reason in plain words.
- Publishes to WooCommerce only when a person presses Approve and publish, after safety checks. Everything is logged.
- Installable on your own server with one command.

## Install

See [docs/INSTALL.md](docs/INSTALL.md). In short, on a Linux server:

```
curl -fsSL https://get.docker.com | sudo sh     # once, if Docker is not installed
unzip the360hub-price-intelligence-*.zip && cd the360hub-price-intelligence-*
sudo ./install.sh
```

On Hostinger shared hosting (no terminal), follow [docs/INSTALL-HOSTINGER.md](docs/INSTALL-HOSTINGER.md) instead.

The installer prints the web address, your login and a one-time password. Then follow "After installing" in the install guide: connect WooCommerce, pick products, add competitor links and costs.

## Documents

| Document | For |
|---|---|
| [docs/INSTALL.md](docs/INSTALL.md) | Installing on your own server, updating, backing up, troubleshooting |
| [docs/AUTO-DEPLOY.md](docs/AUTO-DEPLOY.md) | Automatic upload to Hostinger whenever a change is approved |
| [docs/INSTALL-HOSTINGER.md](docs/INSTALL-HOSTINGER.md) | Installing on Hostinger shared hosting through the browser |
| [docs/USER-GUIDE.md](docs/USER-GUIDE.md) | Using the tool day to day, statuses, safety checks |
| [docs/decisions.md](docs/decisions.md) | What changed from the Phase 1 plan and what is not yet verified |
| [docs/requirements.md](docs/requirements.md), [architecture.md](docs/architecture.md), [database.md](docs/database.md), [competitor-integration.md](docs/competitor-integration.md), [pricing-engine.md](docs/pricing-engine.md), [implementation-roadmap.md](docs/implementation-roadmap.md) | The Phase 1 design record. Where it disagrees with `decisions.md`, `decisions.md` is correct |
| [docs/excel-import-analysis.md](docs/excel-import-analysis.md) | What the supplied Excel file contains and which links look mismatched |
| [docs/development-log.md](docs/development-log.md) | Running log of work and decisions |

## How it is built

Laravel 13 (PHP 8.3 or newer), MySQL 8, server-rendered pages styled with Tailwind CSS and Alpine.js (compiled files are committed, so servers need no Node). A single container runs the website, a background worker and a scheduler; MySQL runs in a second container. No Redis, no Node.

```
app/Services/Pricing      pricing engine (minimum price, strategies, statuses) and explained recommendations
app/Services/Monitoring   fetching, extractors (Shopify JSON, structured data), matching, change detection
app/Services/Woo          WooCommerce client and product tracking
app/Services/Publishing   safety checks and the single place that writes prices
app/Services/Import       Excel and CSV import
app/Http, resources/views controllers and pages
database/migrations       tables
docker/, install.sh ...   installable package
tests/                    automated tests (81)
```

Run the tests: `composer install && vendor/bin/phpunit`.
Build the release file to upload to a server: `scripts/make-release.sh 1.0.0` (writes `releases/*.zip`).

## Safety rules that are built in

- The monitor identifies itself honestly, follows robots.txt, visits only the product pages you gave it, and slows down by itself. When blocked or challenged, it stops and reports. It never tries to get around a bot check.
- A failed check never changes a price and never stores a zero.
- Competitor price history and the price update log cannot be edited or deleted.
- WooCommerce keys are stored encrypted and never shown again.
- Competitor links that might be a different model are not used until a person confirms them.
