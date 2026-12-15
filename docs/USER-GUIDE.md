# How to use Price Intelligence

## The idea in one minute

1. You pick the products you want to watch (only those, never the whole store).
2. For each one you give the competitor page addresses and your supplier cost.
3. The tool checks those competitor pages on a schedule and records every price it sees.
4. It works out the **lowest price you can sell at and still make your minimum profit**, then suggests a selling price based on what competitors charge.
5. You look at the suggestion and press **Approve and publish**. Only then is WooCommerce changed.

## Checking prices on demand

The black **Check prices now** button at the top of every page checks every competitor link right away, one page per competitor at a time, with a pause between requests. A progress window shows how far it is. You can stop it at any time. Without pressing it, the tool also checks automatically in the background.

## The screens

| Screen | What it is for |
|---|---|
| **Desk** (home) | A list of the products that need a decision on the left, and the full story for the selected product on the right. Tabs above the list switch between "Needs action", "Attention" and "All". A getting-started checklist shows until the store, products, links and costs are set up. |
| **Product workspace** (right side of the Desk, or its own page from Products) | A price ladder showing every competitor against your price, the minimum safe price and the suggestion. The price box shows the profit and margin live as you change the price. Below it: competitor links, supplier cost, strategy, price history |
| **Products** | Your tracked products side by side with each competitor price and how far it is from yours |
| **Competitors** | Each competitor's health, how often it is checked, pause or resume |
| **Alerts** | Competitor price moves, products that would lose money, old supplier costs, a competitor that blocked us |
| **Search** (Ctrl K, or the magnifier on a phone) | Jump to any product or page by typing a few letters |
| **Menu** (your initial at the top right, or More on a phone) | Price updates sent, Import links from Excel, Add products, Settings, Users, Activity log, Excel and CSV downloads, Log out |

## What the statuses mean

| Status | Meaning | What to do |
|---|---|---|
| **Price Competitive** | You are close to the market and above your minimum | Nothing |
| **Price Too High** | Competitors are cheaper and you can follow them and still profit | Review and publish the suggestion |
| **Price Too Low** | Competitors charge more, so you could earn more | Review and publish the suggestion |
| **Profit at Risk** | Your current price is below your minimum safe price | Raise the price, or fix the cost if it is wrong |
| **Market Below Minimum** | Competitors are cheaper than you can afford to be | The tool keeps your price. Do not chase them into a loss |
| **Insufficient Market Data** | Not enough trustworthy competitor prices | Add or verify competitor links, or enter a price by hand |
| **Supplier Cost Outdated** | No cost, or older than the allowed days | Enter the current supplier cost |
| **Product Match Requires Review** | A competitor page might be a different model | Open the product, press **Wrong product** or leave it as correct |
| **Settings Need Attention** | The pricing rules cannot produce a safe price | Check Settings, Pricing rules |

## About matching the right product

Competitor pages are checked against your product name and model codes. If a link looks like a different model (for example a different storage size or a different laptop code), the tool marks it **Needs review** and **does not use its price** until you confirm it. Open the product, look at the competitor link, and press **Wrong product** (removes it from pricing) or leave it. Links from your Excel file start as "Needs review" until their first successful check shows a matching product.

## How the minimum safe price is worked out

From your supplier cost plus shipping and other costs, the payment fee, VAT (selling prices include VAT, supplier costs are entered without VAT) and your required profit. Two rules are calculated, a fixed minimum profit and a target margin, and **the higher result wins**. The suggestion is never below it unless an administrator overrides with a written reason.

## The safety checks before any price is sent

Every one of these must pass, or the price is not sent:

- The emergency stop is off
- WooCommerce is connected and the live price was read just now
- Your WooCommerce price has not been changed by someone else since the suggestion was made
- The supplier cost is fresh
- The price is at or above the minimum safe price and inside any floor or ceiling you set
- The change is not bigger than the allowed size (default 15% up or down)
- Enough trustworthy competitor prices exist (for market-based strategies)

An administrator can override some of these (not the emergency stop, the live-price read, or the "someone else changed it" check) by writing a reason. Overrides are recorded.

## Competitor checking, in plain words

- The tool visits only the product pages you gave it, at a gentle pace, using its own honest name, and respects each site's robots.txt.
- If a site shows a bot check or blocks us, the tool **stops asking** and reports it. After 3 blocks that competitor is paused for 6 hours. It never tries to get around a block. For a blocked competitor, use **more, then Enter price by hand** on that competitor link.
- A failed check never changes a price and never records a zero. The last good price stays, marked as old after 24 hours (then it is not used for suggestions).
- If a competitor's price jumps by more than 40% it is held until a second check agrees or you confirm it, because that is usually a page mistake.

## Roles

| Role | Can do |
|---|---|
| **Administrator** | Everything, including settings, users, overrides |
| **Pricing manager** | Add products and links, enter costs, import, approve and publish |
| **Viewer** | Look only. Supplier costs and profit numbers are hidden |
