# Competitor Integration and Extraction Feasibility

> **Phase 1 design record.** The application has since been built. Where this page disagrees with [decisions.md](decisions.md), that page is correct.

Status: Phase 1 draft, for review.
Assessment date: 2026-12-15.

## 1. How this assessment was done, and its limits

Read this section first, because it limits how far the findings can be trusted.

- The cloud environment that produced this plan cannot reach any of the five websites. All outbound requests were refused by its network policy.
- The checks below were therefore made through the browser on the owner's own computer, as a normal visitor: one robots.txt read, one home page and one product page per site.
- The browser was a normal desktop browser on a normal home or office connection. The production system will run on a VPS with a datacenter IP address and no browser session. Retailers often treat these two very differently. Every "works" below means "works for a desktop browser". It does not yet mean "works from the VPS".
- Only one product page per site was inspected. That is enough to identify the technology, not enough to promise that every product page behaves the same way.
- The Excel file was uploaded after these checks were made, so the real competitor product links in it were not tested. Product pages were picked from each site's own home page. The file itself is analysed in `excel-import-analysis.md`.
- Terms of service were not read or assessed. See section 8.
- No attempt was made to get around any block. Where a block appeared, the test stopped.

A short feasibility spike from the real VPS is therefore the first task of Phase 4 (see the roadmap). It decides what each competitor really supports.

## 2. Summary

| Competitor | Platform (observed) | Best extraction source | Result for a desktop browser | Verdict |
|---|---|---|---|---|
| Ecity | Shopify | `/products/<handle>.js` JSON, with JSON-LD as backup | Worked. Clean price, compare-at price, availability, SKU and barcode. | Easiest and most reliable. |
| Virgin Megastore | Custom storefront with server-rendered pages | JSON-LD `Product` block | Worked. Price, currency, availability, SKU, brand. | Good. Regular versus sale price needs an HTML fallback. |
| Jumbo | Custom storefront behind openresty | JSON-LD `Product` block | Worked. Price, currency, availability, SKU, brand. | Good. Needs a custom User-Agent (see below). |
| Sharaf DG | WordPress behind Cloudflare | None permitted. Staff-assisted capture, optional aggregator feed | Scripted request to a product page got a Cloudflare "Just a moment" managed challenge with HTTP 403. | Blocked for automation. Permission was declined by the owner, so use the staff-assisted route (section 3.4). |

The360Hub itself is WooCommerce (WordPress, Woodmart theme). Its pages carry a JSON-LD `Product` with a VAT-inclusive price, and the `wc/v3` REST API is present. The store's own prices will come from the WooCommerce API, not from scraping.

## 3. Findings per competitor

### 3.1 Ecity (https://ecityuae.ae)

- robots.txt: only `/admin/` and `/cart/` are disallowed. `/products/` and `/collections/` are explicitly allowed.
- The site is a Shopify store behind Cloudflare. A product page loaded normally. `GET /products/<handle>.js` returned HTTP 200 JSON.
- Fields seen in the JSON: `title`, `price`, `compare_at_price`, `available`, and per variant `sku`, `barcode`, `price`, `compare_at_price`, `available`.
- Prices in the Shopify JSON are integers in fils, so `509900` means AED 5,099.00. The adapter must divide by 100 using decimal-safe arithmetic.
- The `barcode` field looked like a real GTIN. This is valuable for product matching, because a GTIN match is far stronger than a title match.
- In the one product checked, `compare_at_price` equalled `price`, meaning no promotion was running. A real promotion would normally show `compare_at_price` greater than `price`. This is expected Shopify behaviour but was not observed.
- Product pages are listed in the Shopify sitemap, which can help discover products.

Plan: `ShopifyJsonAdapter`. Primary source `.js`, fallback JSON-LD. Variant selection by `?variant=` in the stored URL.

### 3.2 Virgin Megastore (https://www.virginmegastore.ae)

- robots.txt: the cart, checkout, account and search paths are disallowed, as are some query strings (`q=`, `sort=`, `reco=`, `text=`). Product pages under `/<category>/.../p/<id>` are not disallowed.
- Product pages are server-rendered and about 1 MB each. A scripted same-origin request returned HTTP 200.
- The page carries JSON-LD with `Product` (name, brand, sku) and an `offers` object containing `availability` and a `priceSpecification` with `price` and `priceCurrency`.
- The JSON-LD showed one price only. It does not separate regular price from sale price. If The360Hub needs "was price versus now price", the adapter must read the visible strike-through price from the HTML as a second step. This is not yet verified.
- URLs end with a numeric product id (for example `/p/1139872`), which is stable and a good identifier.

Plan: `JsonLdAdapter` with a Virgin-specific profile. HTML fallback for the regular price, added only if the JSON-LD proves insufficient.

### 3.3 Jumbo (https://www.jumbo.ae)

- robots.txt has a long list of blocked bots. Among them is the User-Agent `GuzzleHttp`. Laravel's HTTP client is built on Guzzle and sends that identifier by default. The monitor must therefore send its own honest, descriptive User-Agent, not leave the default. This is a compliance point, not an evasion trick: the file addresses that name, and the monitor will be a different, identified client.
- Disallowed paths include `/catalog/`, `/catalogsearch/`, `/checkout/`, `/customer/` and several search query patterns. Product pages are plain `.html` URLs at the site root and are not disallowed.
- Product pages returned HTTP 200 with JSON-LD `Product` and an `offers` object with `price`, `priceCurrency`, `availability` (it showed `OutOfStock` for the item checked) and `sku`.
- Out-of-stock handling matters here. An out-of-stock page still shows a price. The adapter must record availability and the pricing engine must not treat an out-of-stock price as an available market offer.

Plan: `JsonLdAdapter` with a Jumbo profile and a custom User-Agent.

### 3.4 Sharaf DG (https://uae.sharafdg.com)

- robots.txt does not disallow `/product/` pages. It disallows admin, checkout and search paths.
- A normal browser visit to the home page worked and showed product links.
- A scripted request to a product page, made from inside that same browser session, returned HTTP 403 with a Cloudflare "Just a moment... Enable JavaScript and cookies" managed challenge page.
- That response means the site actively filters non-interactive clients. Passing it would require solving or evading the challenge, for example with a stealth headless browser, challenge-solving services or rotating residential proxies. Those are exactly the practices this project will not use.

Plan: do not scrape Sharaf DG, and do not use any technique that defeats the challenge. The owner has said Sharaf DG will not give permission, so the options below are the ones that do not need it. They are ordered by how simple and safe they are, and they can be combined.

**Why Sharaf DG matters here.** In the supplied Excel file, Sharaf DG has the most links (18 of 21 products). It is the only competitor link for two products (iPad Air M4 and Apple Watch Series 12), and 14 of 21 products have at least two other competitors without it. So it is useful but not fatal if it is slower or less fresh than the others.

**Option 1 (recommended to start): staff-assisted capture.** There are 18 Sharaf DG links. A person opening 18 pages and typing prices takes minutes, not hours.

- A "Quick update" screen lists every Sharaf DG link as a row: product, link that opens the page in a new tab, last price and its age, and fields for price, sale price and availability.
- Entries are saved as source `manual`, with the staff name and time, into the same append-only history as automated prices. Staff can also paste a CSV.
- Freshness rules apply as usual. A price entered three days ago is "aging" or "stale" exactly like an automated one, and the pricing engine decides whether to use it.
- The app can remind the team at a set time ("Sharaf DG prices are 26 hours old").
- Optional later: a small browser extension or bookmarklet that the staff member clicks while looking at a Sharaf DG page they opened themselves. It reads the price already shown on screen and pre-fills the quick-update form. It works one page at a time, only on a click by a person, from that person's own browser. It must never open pages by itself, loop through links, or run on a schedule, because that would turn a person-driven helper into automated access. Whether even this is acceptable under Sharaf DG's terms is for the owner to decide.

**Option 2: an aggregator source, trialled before committing.** Google Shopping and UAE price-comparison sites show retailer prices that the retailer publishes in product feeds. Paid data services return those results through an API, for example DataForSEO or SerpApi for Google Shopping. If Sharaf DG's products appear in the UAE results, a `google_shopping` driver could supply a price and a seller name for each product, flagged `aggregator` and treated as lower trust. Caveats, none of which are verified yet:

- Whether Sharaf DG's products for these 21 items actually appear in the UAE results is unknown.
- Aggregator prices can lag the retailer's own page and may match the wrong variant.
- It adds a recurring cost per query.
- The provider does the collecting, so its terms and methods are the owner's to accept.

A small paid trial on the 18 Sharaf DG products would show whether this is worth keeping. This is a Phase 4 spike.

**Option 3: a managed data vendor.** Services such as Actowiz advertise Sharaf DG datasets and price feeds. The app can import their output through a generic `external_feed` driver (CSV or API). This moves the collecting work to a vendor. It does not remove the terms-of-service question, and the vendor's methods are not visible to us. Cost and quality need a quote and a sample. I can't vouch for any vendor from this research.

**Option 4: leave Sharaf DG out.** Run on Virgin, Ecity and Jumbo. Simple, but weaker for the two products with only a Sharaf DG link.

**Not an option: bypassing the challenge.** Stealth headless browsers, residential or rotating proxies, challenge-solving services and spoofed browser fingerprints are all out of scope. If the owner wants them, that is a separate decision with its own legal and operational risk, and not something this plan builds.

Data model support: price history `source` can be `auto`, `manual`, `aggregator` or `feed`. Sources are shown with their label in the comparison table, and a setting controls which sources count as "verified" market data (default: `auto` and `manual`).

## 4. Extraction architecture

### 4.1 Adapter contract

Every competitor has a configured adapter. An adapter is a small class implementing one interface:

```
interface CompetitorAdapter
{
    public function check(CompetitorLink $link): ExtractionResult;
}
```

`ExtractionResult` is an immutable value object:

- `status`: `ok`, `parse_failed`, `not_found`, `blocked`, `timeout`, `http_error`, `validation_failed`
- `title`, `modelNumber`, `sku`, `gtin`, `brand`
- `regularPrice`, `salePrice`, `effectivePrice` (decimal strings, never floats)
- `currency`
- `availability`: `in_stock`, `out_of_stock`, `preorder`, `unknown`
- `promotionText`
- `rawEvidence`: a trimmed snippet of the source (the JSON-LD block or JSON body) kept for debugging
- `fetchedAt`, `httpStatus`, `durationMs`

Competitor settings choose a driver. Drivers shipped at launch:

| Driver | Used by | Source |
|---|---|---|
| `shopify_json` | Ecity | `/products/<handle>.js` |
| `json_ld` | Virgin, Jumbo, generic fallback | `application/ld+json` Product or ProductGroup |
| `html_selectors` | Fallback for a site without usable JSON-LD | CSS selectors stored in competitor config |
| `manual` | Sharaf DG, or any blocked site | Staff quick-update screen or CSV |
| `google_shopping` (optional, trial first) | Sharaf DG, if coverage is good | Paid Google Shopping data API, labelled `aggregator` |
| `external_feed` (optional) | Any vendor-supplied data | CSV or API from a data vendor |

Adding a new competitor then normally means a database row plus a driver choice. Code is needed only for a genuinely new site structure.

### 4.2 Fetcher and politeness

One shared fetcher performs all HTTP requests. It is the single place that enforces these rules:

- Honest identification. A descriptive User-Agent such as `The360HubPriceMonitor/1.0 (+contact URL)`. No browser impersonation.
- robots.txt compliance. robots.txt is fetched per competitor, cached for 24 hours, and any URL it disallows for our agent is not requested. The link is marked `blocked_by_robots`.
- Rate limiting per host. Default one request every few seconds per competitor, set per competitor in the database. Queue concurrency per competitor is one.
- Timeouts and retries. A request timeout, a limited number of retries and exponential backoff with jitter.
- Block detection. HTTP 403 or 429, a Cloudflare challenge marker, a CAPTCHA marker, or a login redirect makes the result `blocked`. The link is paused for a cool-down period, an alert is raised, and nothing retries aggressively. The fetcher never tries a different fingerprint, proxy or solver.
- A kill switch per competitor and a global kill switch.

### 4.3 Extraction validation

A successful HTTP response is not a successful extraction. Before a result is stored as `ok`, the validator checks:

- The price is a positive decimal with at most two decimal places.
- The currency is AED, or conversion data exists.
- The page title or SKU still resembles the product it was matched to. A big change flags `Needs review` and stops the price from being used.
- The price is within a sanity band of the previous successful price, for example a change of more than 40 percent holds the record as `suspect` and asks for a human check. The threshold is a setting.
- A missing price is never stored as zero. The failed check is logged, the last good price stays as the current price, and its age is shown.

### 4.4 Test fixtures

Each adapter ships with saved page fixtures (HTML or JSON bodies captured for testing) and tests that run against them. The test suite never calls a live competitor. A scheduled "canary" check can run each adapter against one known live product and flag the adapter as unhealthy if it fails, which gives an early warning that a site has changed.

### 4.5 Health status

Each competitor shows a health state calculated from recent results: `healthy`, `degraded`, `blocked`, `disabled`. Repeated failures raise an alert and pause the competitor, so one failing site never stops the others.

## 5. Product matching

Matching is semi-automatic. The system proposes, a human confirms.

Signals, strongest first:

1. GTIN or EAN match (Ecity exposes barcodes).
2. Manufacturer model number or part number found in the page.
3. Parsed attributes from the title: brand, product line, generation, storage, RAM, colour, region or version, connectivity (Wi-Fi or cellular), size.
4. Fuzzy title similarity, used only as a weak supporting signal.

Hard conflict rules make a match `Mismatched` no matter how similar the titles look: different storage, different RAM, different colour, different generation, different screen or case size, Wi-Fi versus cellular, different region or version class, and different SIM type.

Confidence levels follow the prompt: `Verified` (a human confirmed), `High confidence` (GTIN or model number agrees and no conflicts), `Needs review`, `Mismatched`. Only `Verified` links enter automatic pricing recommendations by default. A setting can allow `High confidence` too, but that is the owner's choice.

Wording differs across the sites and must be mapped explicitly. The Phase 1 review found these variants: "eSIM Version" on The360Hub, "UAE Version" on Ecity, "Middle East Version" on Sharaf DG and The360Hub's Samsung listings. These are not interchangeable by default. The version mapping is a business decision (see requirements, open questions).

## 6. Product pairs that look risky

The real Excel file has now been read. Its flagged rows (for example row 7 where the Jumbo link says A66 for an A56 product, and row 12 where the Virgin link is a different ASUS model code) are listed in `excel-import-analysis.md` section 4. Those were found from the URLs only and still need a page-level check in the import review.

## 7. Price semantics to settle

- VAT. The360Hub's JSON-LD shows prices flagged as VAT inclusive. Competitor sites in the UAE normally display VAT-inclusive prices too, but this was not verified for each. The comparison must be on the same basis.
- Promotions. The comparison screen shows regular and promotional prices separately. The pricing engine can exclude promotional prices from the "standard market price".
- Bank or card offers, bundles and trade-in prices are not part of the displayed price and are ignored unless a page states them as the price.

## 8. Legal and ethical items for the owner

- Most retail sites' terms of service restrict automated access. The plan limits itself to publicly visible product pages, honest identification, robots.txt compliance and low request rates. That is still not legal advice. The owner should have the terms of each site checked before the monitor goes live, and decide whether to proceed for each competitor.
- Prices on public product pages are facts the retailer shows to every visitor, but the legal position on collecting them in bulk varies. The system's rules, such as honouring a block, make it easy to comply with a competitor's request to stop.
- If a competitor blocks the monitor, the system reports the limitation and switches that competitor to a manual or authorised route. It never works around the block.

## 9. Recommended simplest approach

1. Build the shared fetcher, validator and adapter contract.
2. Implement `shopify_json` for Ecity and `json_ld` for Virgin and Jumbo. These need no browser automation.
3. Support `manual` for Sharaf DG from day one, with the quick-update screen, and trial an aggregator source in the Phase 4 spike.
4. Do not build a headless-browser path in the first release. Add one only if a specific, permitted need appears.
5. Run the VPS feasibility spike before committing to the schedule for each competitor.
