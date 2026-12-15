# Analysis of `PRODUCT - Competitor Links.xlsx`

Status: Phase 1 discovery result. Based on the file as uploaded on 2026-12-15. Nothing in this document was checked against the live competitor pages. It is a reading of the spreadsheet and its URLs only, so every flag below is a "check this" and not a verdict.

## 1. Structure

- One sheet, `Competitor Links`, range A1:H22. A header row and 21 product rows.
- Columns: `#`, `Category`, `Product Name`, `Product Link (the360hub)`, `SHARAF DG`, `VIRGIN`, `ECITY`, `JUMBO`.
- Cells hold plain URL text, with no hidden hyperlinks or extra sheets.
- Missing links are the text `Not found`. The import treats that as "no link" and never creates a URL.
- Product names in the file differ slightly from the brief's reference table (for example `(eSIM)` in names). As the brief says, the file is authoritative, and the original names and categories are preserved on import.

## 2. Counts

| Item | Count |
|---|---|
| Products | 21 |
| The360Hub product links | 21, all distinct |
| Competitor cells | 84 (21 products times 4 competitors) |
| Competitor links present | 61 |
| `Not found` cells | 23 |
| Duplicate competitor links | 0 (all 61 are distinct) |

Links per competitor:

| Competitor | Links | Missing |
|---|---:|---:|
| Sharaf DG | 18 | 3 |
| Virgin Megastore | 15 | 6 |
| Ecity | 14 | 7 |
| Jumbo | 14 | 7 |

Links per product:

| Competitor links | Products | Rows |
|---:|---:|---|
| 4 | 12 | 2 to 8, 10 to 13, 16 |
| 3 | 2 | 1, 17 |
| 2 | 2 | 15, 18 |
| 1 | 3 | 9, 14, 21 |
| 0 | 2 | 19, 20 |

Categories: iPhone 4, Android Phone 3, iPad 2, Console 4, Laptop 2, Wearable 6.

## 3. Missing links

- Rows 19 (WHOOP SportFlex) and 20 (Oura Ring 5) have no competitor links at all. They cannot be compared until links are found, or until the owner confirms that no competitor sells them.
- Rows 9 (iPad Air M4) and 14 (Apple Watch Series 12) have **Sharaf DG as their only link**.
- Row 21 (Garmin Venu 4) has only a Virgin link.
- Rows 15 and 18 have two links each, and both include Sharaf DG.

Why this matters: the median-based strategies need several verified, fresh competitors (the proposed default is 2). Without Sharaf DG data, only products with at least two other links qualify. That is 14 of 21 products (rows 1 to 8, 10 to 13, 16 and 17). Sharaf DG is therefore worth solving, which is covered in `competitor-integration.md` section 3.4.

## 4. Likely mismatches to review

These come from reading the URLs only. The import preview shows them as warnings and the product starts as `Needs review`. Nothing is silently corrected or removed.

| Row | Product | Concern |
|---|---|---|
| 6 | Galaxy S26+ | The360Hub, Sharaf DG, Virgin and Ecity slugs read `galaxy-s26-5g` with no "plus", while only the Jumbo slug says `s26-plus`. Either the product is a plain S26 or three links point to the plain S26. The Sharaf DG link also carries the same `-2` suffix as the The360Hub link, which is unusual. Verify the real model on each page. |
| 7 | Galaxy A56 | The Jumbo slug is `samsung-a66-5g-...`. A66 versus A56 looks like a different model. Likely mismatch. |
| 12 | ASUS TUF A15 | The360Hub is `FA506NCG-HN330AR`, Ryzen 7 8845HS, No OS. Virgin is `FA506NCR-HN044W` with a Ryzen 7 7435HS, which is a different CPU and model code. Likely mismatch. Sharaf DG, Ecity and Jumbo use `FA506NCG-HN16GW` with Windows 11, so same model family but different part number and operating system. Review. |
| 13 | ASUS Vivobook 15 | The360Hub is `X1504VA`, Quiet Blue, No OS. Sharaf DG, Virgin and Ecity point to Cool Silver or Silver with Windows 11. Virgin and Jumbo use `X1504VAP-BQ715WL` (a `VAP` code, not `VA`). Colour differs for three links. Review. |
| 10 | PS5 Pro Digital | The360Hub slug says `1tb`. The Virgin link says `2tb`. Storage differs on paper. Confirm which is correct. |
| 11 | Switch 2 Mario Kart | The Sharaf DG listing says `international-version`. Others do not state a version. Review. |
| 16 | PS5 Slim Disc | The Ecity slug ends `-copy`, which suggests a duplicated listing. Confirm it is the live, correct page. |
| 17 | PS5 Slim Digital | The Sharaf DG listing says `international-version`, while other links say UAE or a specific D-chassis model. Review. |
| 15 | Galaxy Watch9 | The360Hub says Black. Sharaf DG and Jumbo say Graphite. Possibly the same colour under another name, not certain. |
| 9 | iPad Air M4 | The Sharaf DG slug ends `pre-order`. A pre-order price and availability must not be treated as a normal in-stock offer. |
| 14, 18 | Apple Watch Series 12 and Ultra 4 | Sharaf DG (and Virgin for row 18) link a specific band size `M/L`. The The360Hub names do not state a band size. |
| 1 to 4 | iPhones | The360Hub names are `eSIM`. Sharaf DG links say `middle-east-version`, Ecity says `uae-version` or nothing, Virgin says `esim-version`, Jumbo states nothing in the slug. Whether these are the same product is the owner's decision (open question 10). |
| 5 | Galaxy S26 Ultra | The360Hub says `middle-east-version`. Virgin says `dual-sim-dual-esim`, Ecity `dual-sim`. Version wording differs. |
| 19, 20, 21 | WHOOP, Oura, Garmin | Few or no competitors. Variant details (ring size 8, band colour) matter if links are found later. |

Summary: 2 likely wrong models (rows 7 and 12 via Virgin), 1 unresolved model identity (row 6), and a number of version, colour, edition and band differences. Many of the 61 links will start as `Needs review`, and the owner confirms them in the review queue. Exact numbers will come from the import preview, not from this reading.

## 5. What the import wizard must do with this file

1. Read every row. Keep the original name, category and each original URL.
2. Treat `Not found` as no link. Never fill in a guess.
3. Normalise each URL for duplicate detection (strip tracking parameters and trailing slashes) and also keep the original.
4. Check each competitor URL belongs to that competitor's host. A link in the wrong column becomes an error.
5. Parse brand, model, storage, colour, version and size from each name and slug, compare against The360Hub's parsed values, and set `match_status` to `needs_review` when anything differs or cannot be parsed. Hard conflicts such as `A56` against `A66` set `mismatched`.
6. Show a preview with per-row warnings and let the user correct, skip or approve each link before committing.
7. Store the uploaded file unchanged as the reference copy.

## 6. Use as test data

This file becomes the main fixture for the import tests, and rows 6, 7 and 12 become explicit test cases for the matcher.
