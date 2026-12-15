# Pricing Engine

> **Phase 1 design record.** The application has since been built. Where this page disagrees with [decisions.md](decisions.md), that page is correct.

Status: Phase 1 proposal, awaiting approval. All default numbers here are placeholders to be replaced by the owner's answers.

## 1. Purpose and principles

The engine answers: **what should this product sell for right now, and why?**

- It recommends. A person approves.
- It never recommends a price below the minimum profitable price unless an authorised person overrides it, with a reason.
- It never uses the lowest competitor price blindly. It uses verified, available, fresh competitor prices only.
- It explains every output in plain language and stores the inputs it used.
- It is a pure calculation module. It takes plain inputs and returns a result object, so it is easy to test and has no hidden state.
- All arithmetic is decimal-safe. No floats.
- Every rate and rule comes from settings or a pricing rule, never from a constant in the code.

## 2. Inputs

| Group | Inputs | Source |
|---|---|---|
| Cost | supplier purchase price, shipping, procurement, payment-related fixed cost, other fixed costs | Preferred current supplier quote (or cheapest verified, per setting) |
| Fees and settings | payment fee rate, payment fee fixed amount, delivery cost, other variable costs, VAT setting | Pricing rule, then settings |
| Targets | target margin, minimum profit amount, fixed profit amount | Pricing rule |
| Limits | price floor, price ceiling, max increase, max decrease, rounding | Pricing rule |
| Market | verified, available, fresh competitor prices after exclusions | Monitoring history |
| State | current WooCommerce price, strategy, overrides | Product and rule |

Rule resolution: product rule, then brand, then category, then global, then built-in default. A field left empty at one level falls through to the next.

## 3. Cost model

```
C = supplier_price + shipping + procurement + payment_fixed_cost + other_fixed_costs + delivery_cost
```

`C` is the total cost before any percentage-of-price fee. Which quote is used (preferred supplier, or cheapest verified) is a setting. A product with no usable cost cannot get a recommendation. It gets the status `Supplier Cost Outdated` or `Insufficient Market Data` as appropriate, never a guess.

## 4. Minimum profitable price

With a percentage fee `f` charged on the selling price `P`, an optional fixed fee `F`, and a desired profit amount `D`:

```
P_min = (C + D + F) / (1 - f)
```

For a target gross margin `M` on the selling price:

```
P_min = (C + F) / (1 - M - f)
```

The brief's formulas are these two with `F = 0`. When both a minimum profit amount and a target margin are configured, `P_min` is the larger of the two results, so both conditions hold.

### 4.1 VAT variant (pending owner answer)

The360Hub's displayed prices are VAT inclusive, while supplier cost may be VAT exclusive. If the owner confirms that, margin and profit must be measured on net revenue `R = P / (1 + v)`, with `v = 0.05`. The formulas generalise to:

```
P_min = (C + D + F) / (1/(1+v) - f)          # profit amount form
P_min = (C + F) / ((1 - M)/(1+v) - f)        # margin form
```

With `v = 0` these are identical to the formulas above. The `vat_rate` setting and a `prices_include_vat` switch select the behaviour. This is open question 6 in the requirements.

### 4.2 Validation

Reject, with a clear message, and compute nothing, when:

- any cost, fee or margin is negative,
- `f` is 1 or more, or `M` is 1 or more,
- the denominator (`1 - f`, `1 - M - f`, or the VAT forms) is not safely positive. A small minimum such as 0.05 prevents absurd prices from near-zero denominators,
- `C` is zero or missing,
- a floor is above a ceiling.

### 4.3 Rounding

- `P_min` is rounded **up** to the next 0.01 AED, so rounding never reduces profit below the target.
- Recommended prices are rounded to the configured step (for example the nearest 1 AED, or to a price ending). The result is then checked against `P_min` again. If rounding down would cross the floor, it rounds up instead.
- Fee and profit figures shown to users are rounded half up to 0.01 AED for display. Calculations carry full decimal precision until the final step.

### 4.4 Worked examples

These double as unit test cases.

**Example A, profit amount (from the brief).** Supplier cost 2,000. Other fixed costs 50. Fee 2 percent. Desired profit 200.

```
C = 2,050.00
P_min = (2,050 + 200) / 0.98 = 2,295.918...  -> 2,295.92
fee   = 2% of 2,295.92 = 45.9184 -> 45.92
profit = 2,295.92 - 2,050.00 - 45.92 = 200.00
margin = 200.00 / 2,295.92 = 8.71%
```

**Example B, target margin.** Same costs, target margin 10 percent, fee 2 percent.

```
P_min = 2,050 / (1 - 0.10 - 0.02) = 2,050 / 0.88 = 2,329.545... -> 2,329.55
fee   = 46.59
profit = 2,329.55 - 2,050.00 - 46.59 = 232.96
margin = 232.96 / 2,329.55 = 10.00%
```

**Example C, invalid.** Margin 98 percent, fee 2 percent: denominator is 0. Rejected with "Margin and fee together must be below 100 percent".

## 5. Market statistics

Competitor prices enter the market set only if all of these hold:

1. The link is enabled and its competitor is enabled and set to "include in pricing".
2. The match status is `Verified` (setting can add `High confidence`).
3. The latest successful check is within the freshness threshold.
4. The product is available (not out of stock, not unknown unless the setting allows it).
5. The price is not marked suspect.
6. It is not excluded by the user's exclusion toggles.

Which price counts: by default the **standard price** (regular price, ignoring a temporary sale), with the promotional price shown beside it. A setting lets the engine use the displayed effective price instead. Promotions are always shown separately in the comparison view.

Statistics computed on the market set: lowest, highest, average, median, count, number excluded and why. With an even count the median is the mean of the two middle prices. A minimum number of eligible competitors (default 2, placeholder) is required to use market-based strategies. Below that the status is `Insufficient Market Data` and the recommendation falls back to holding the current price at or above `P_min`.

Position: The360Hub's current price against the market (below lowest, at lowest, between, at median, above median, above highest) and the percent difference from the median.

## 6. Strategies

`T` is the target price before guardrails.

| # | Strategy | Target `T` |
|---|---|---|
| 1 | Match Lowest Competitor | market lowest, minus an optional undercut |
| 2 | Slightly Below Market Median | median minus an undercut amount or percent |
| 3 | Match Market Median | median |
| 4 | Premium Pricing | median times (1 + premium percent) |
| 5 | Fixed Profit Margin | `P_min` using the target margin |
| 6 | Fixed Profit Amount | `P_min` using the fixed profit amount |
| 7 | Custom Pricing Formula | result of a safe expression, see below |
| 8 | Manual Pricing | the value a person enters |

Strategy 7 uses a restricted expression with a whitelist of named variables (`cost`, `min_price`, `lowest`, `median`, `average`, `highest`, `current`, and rule parameters) and basic operators and functions (`min`, `max`, `round`, `ceil`). It is parsed by a safe expression evaluator, never by `eval`. It is validated and dry-run against sample data when saved, and it runs in decimal arithmetic.

## 7. Guardrails, applied in this order

1. **Floor.** `T = max(T, P_min)`. If the strategy wanted a price below `P_min`, the flag `market_below_floor` is set.
2. **Configured floor and ceiling.** Clamp to `price_floor` and `price_ceiling`. If the ceiling is below `P_min`, the result is an error to fix, because the rule contradicts itself.
3. **Rounding** as in 4.3, re-checking the floor.
4. **Hold rule when the market is below the floor.** If `market_below_floor` is set, the recommendation is `max(current, P_min)`. A person is told: "Do not reduce the price. Current market prices are below your profitable selling threshold." The engine never recommends cutting the price toward a loss.
5. **Manual override.** A user with the override permission may set a price below `P_min`. A reason is required, and the override is recorded and flagged on every later report. The engine itself still never recommends such a price.

Maximum change limits (`max_increase`, `max_decrease`) are applied as **publish-time checks**, not as changes to the recommendation. The recommendation shows the ideal target, and the publish step blocks automatic publishing, or demands extra confirmation for manual publishing, when the move is larger than the limit.

## 8. Output

A recommendation is a stored, immutable record containing:

- `recommended_price`, `minimum_profitable_price`
- `expected_profit`, `expected_margin`, `expected_fee`
- market statistics, counts and exclusions
- `market_position`, `percent_vs_median`
- the strategy and rule used
- cost used and its age
- `status`, secondary tags, warnings
- a plain-language `explanation`
- a JSON snapshot of every input, so the result can be reproduced

## 9. Status

Exactly one primary status is assigned, by the first matching rule:

| Order | Status | Condition |
|---|---|---|
| 1 | Product Match Requires Review | Links exist, none verified, and at least one is `Needs review` |
| 2 | Supplier Cost Outdated | No current cost, or the cost is older than the allowed age or past its validity |
| 3 | Insufficient Market Data | Fewer eligible competitors than the minimum, for a market-based strategy |
| 4 | Profit at Risk | Current price is below `P_min`, or the current margin is below target |
| 5 | Price Too High | Current price is above the recommended price by more than the tolerance |
| 6 | Price Too Low | Current price is below the recommended price by more than the tolerance |
| 7 | Price Competitive | Current price is within the tolerance of the recommended price |

Event tags are added beside the primary status when a recent change explains it: `Supplier Cost Increased`, `Competitor Price Dropped`, `Market Price Increased`. They come from the change events in the last configurable window.

The tolerance (for example AED 10 or 0.5 percent) is a setting.

## 10. Explanation templates

Explanations are composed from reason codes, so they stay consistent and are testable. Examples:

- "Reduce selling price to AED 4,399 to align with the market median while maintaining the configured profit threshold. Minimum profitable price is AED 4,250. Based on 3 verified competitors checked in the last 6 hours."
- "Do not reduce the price. Current market prices are below your profitable selling threshold. Market median is AED 2,100. Minimum profitable price is AED 2,250."
- "No recommendation. The supplier cost was last updated 9 days ago and is past the 3 day limit."
- "Competitor X was excluded because its product match is not verified."

Every number in an explanation is taken from the stored inputs.

## 11. Data freshness and trust

- Every competitor price shows last checked, last successful, and a freshness label: `fresh`, `aging`, `stale` (thresholds are settings).
- Stale prices are excluded from the market set by default and listed as excluded with the reason.
- Supplier cost has a validity period and an age flag.
- A recommendation older than its input data is marked stale and regenerated. Publishing always re-checks the data as it is at publish time.

## 12. Publishing safety checks

Run when a price is about to be published, manually or automatically. Any failure blocks automatic publishing, and for manual publishing it blocks the action unless the user has the override permission:

1. Global emergency stop is off.
2. Price is at or above `P_min` (current cost and fees).
3. Price is within the configured floor and ceiling.
4. Change from the current Woo price is within the max increase and decrease.
5. Supplier cost is fresh.
6. Competitor data used is fresh.
7. Product match is verified.
8. The product is not on the approval-exclusion list.
9. The current Woo price still equals the price seen when the recommendation was made, or the person confirms the difference. This avoids overwriting a manual change made in WooCommerce in the meantime.

Each check and its result is stored in `price_sync_logs`.

## 13. Test plan for the engine

- Table-driven unit tests for each formula, including Examples A, B and C above.
- Boundary tests: fee 0, margin 0, denominators near zero, large and tiny prices, even and odd market counts.
- Strategy tests: each of the eight strategies with and without market data.
- Guardrail tests: floor, ceiling, the market-below-floor hold rule, rounding crossing the floor.
- Status tests: each status and the precedence order.
- Property-style checks: expected profit is never below the target when `P >= P_min`, and no recommendation is below `P_min` without an override.
- Explanation tests: every reason code produces text and no text contains a number not found in the inputs.
