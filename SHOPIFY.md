# Shopify sales for ShopLocal 0.5

Use one dedicated Matomo site per store. Set its timezone to the store timezone. This preview imports closed order dates and rebuilds product totals. It does not install a pixel, modify the store, import customers or estimate profit.

## Try it offline

From a disposable demo checkout run bash start.sh and bash smoke.sh. The sample data covers 8–14 January 2024. Select this range and product X in ShopLocal. Expected results are seven complete dates, EUR 28.00 and USD 4.00. The demo uses a normalized file and simulated GraphQL responses. It never needs a shop token.

## Import a complete day from CSV

Prepare one UTF-8 comma-separated file using the exact [sample header](tests/shopify.csv). This is a normalized interchange format, not a native Shopify export. Include all confirmed merchandise lines from that date. Exclude test, unpaid and cancelled orders. Supply identifiers as strings, not spreadsheet numbers. Use the same numeric Shopify product and variant IDs as the API when switching methods.

~~~sh
php console shoplocal:shopify 1 2024-01-08 < tests/shopify.csv
~~~

The example assumes the Matomo root and a copy of the fixture under tests. Substitute the actual file path. Each line contains its original gross amount, total allocated discounts and cumulative merchandise refunds in integer minor units. Do not include shipping or payment fees. A reimport replaces **all Shopify lines on that date**, including any rows omitted from the new file. CSV completeness is an operator assertion. Empty CSV, duplicate lines and conflicting order currencies fail validation. Do not mix generic JSON and Shopify sales on the same dates.

## Optional read-only connection

1. Configure a Shopify app with read-only order and product access. Verify [Shopify access scopes](https://shopify.dev/docs/api/usage/access-scopes) and order access for the shop. Do not grant write permissions. Provision a valid Admin API token using the app's supported authentication flow. Manage rotation outside this plugin.
2. In the server-side CLI and scheduler environment set SHOPLOCAL_SHOPIFY_HOST_1 to the canonical store hostname such as example.myshopify.com and SHOPLOCAL_SHOPIFY_TOKEN_1 to the token. Eligible stores can instead use [automatic access tokens](PROVIDERS.md#automatic-access-tokens). Substitute the Matomo site ID in both variable names. Never enter secrets into a URL, Git, screenshots or the ZIP. The demo does not pass them into Docker.
3. On staging, choose a closed date within the previous 58 days. Run the following from the Matomo root, replacing YYYY-MM-DD. Check the command result and compare the daily CSV with an independent control export before automating.

~~~sh
php console shoplocal:shopify 1 YYYY-MM-DD --api
~~~

4. Enable **ShopLocal — sync Shopify daily** in the Matomo site settings. Ensure the Matomo scheduled tasks run under the configured environment with PHP cURL. Each run refreshes the previous three closed dates. A failed refresh stops that site's run, leaves the previous snapshot unchanged and reports the site/date to the scheduler. Check scheduler logs for failures. Reimport older dates manually for late refunds or cancellations. Disable the checkbox to stop scheduled imports.

## Accounting and boundaries

The connector queries [orders](https://shopify.dev/docs/api/admin-graphql/2026-10/queries/orders) by createdAt. Each paid, partially refunded or refunded order counts once per product and currency, including fully refunded orders. A refund adjusts the original order date. The result is a merchandise subtotal in shop currency. Tax treatment follows Shopify's subtotal. It is not a cash-flow or profit report.

Original line totals minus allocated discounts and [line refund subtotals](https://shopify.dev/docs/api/admin-graphql/2026-10/objects/RefundLineItem) must reconcile exactly to currentSubtotalPriceSet. Unallocated adjustments are not assigned to a product. Unsupported edits, deleted product references, subtotal mismatches, truncated detail pages and provider errors can block a day. Use a reviewed normalized CSV in those cases. A successful API response without qualifying orders certifies an empty day.

The preview uses Admin GraphQL 2026-10, three orders per page, at most 501 pages, 30 lines per order and 30 lines per refund. It supports EUR, USD, GBP, BGN, CAD, AUD, CHF, RON and PLN. The API lookback is limited to 59 elapsed days. Use CSV for older history. GraphQL responses are held in memory during the import. Only order, line, product and variant IDs, day, currency and amounts persist in the prefixed shoplocal_lines table. Protect backups and define retention before production use.

Live authentication, provider query cost, access approval and reconciliation against a real store remain unverified. See optional observations below for inventory and checkout coverage.

## 0.10 catalog and order quantities

Enable **ShopLocal — capture Shopify catalog daily** in Matomo site settings independently from sales. The same scheduler-side host and token apply. Use read_products and verify access to inventoryQuantity. From the Matomo root run php console shoplocal:collect 1 catalog --run. Check the observed catalog widget on today's date. This is a point-in-time observation in shop currency. It does not backdate inventory or populate certified closing stock.

API order lines now include quantity and currentQuantity. Normalized CSV supports the existing header or two additional trailing columns named quantity,current_quantity in that order. Both must be nonnegative integers and current quantity cannot exceed original quantity. An older-format replacement leaves both unknown. Confirm the [Shopify line item definitions](https://shopify.dev/docs/api/admin-graphql/latest/objects/LineItem) before deriving demand. The 210-day forecast still needs additional historical data. See [collection limits](TODO.md).

## 0.11 optional daily observations

Use the existing site-specific Shopify host and read-only token. In the scheduler environment set only the approved flags below to 1. Replace the suffix 1 with the Matomo site ID. Each defaults to off and runs independently of the catalog and sales switches.

| Source and flag | Stored locally | Access to verify |
|---|---|---|
| products · SHOPLOCAL_PRODUCTS_ENABLED_1 | Product ID, handle, storefront URL without query or fragment, collection IDs, titles and handles | [Product](https://shopify.dev/docs/api/admin-graphql/2026-10/objects/Product), read_products |
| locations · SHOPLOCAL_LOCATIONS_ENABLED_1 | Product, variant, tracking flag and quantities by location ID for available, on_hand, committed, incoming and reserved stock | [InventoryLevel](https://shopify.dev/docs/api/admin-graphql/2026-10/objects/InventoryLevel), read_products and read_inventory, verify location access |
| checkouts · SHOPLOCAL_CHECKOUTS_ENABLED_1 | Abandoned checkout ID, creation, update and completion times, shop total and currency, product and variant IDs and quantities | [Abandoned checkouts](https://shopify.dev/docs/api/admin-graphql/2026-10/queries/abandonedCheckouts), read_orders, manage_abandoned_checkouts permission and applicable protected customer data approval |
| returns · SHOPLOCAL_RETURNS_ENABLED_1 | Updated order IDs, status, cancellation, return IDs, dates, status and quantities, refund IDs, dates and shop amounts with currency | [Return](https://shopify.dev/docs/api/admin-graphql/2026-10/objects/Return), read_orders and read_returns |

Run from the Matomo root with the scheduler environment. Start with one source and compare a known record before enabling more.

```sh
php console shoplocal:collect 1
php console shoplocal:collect 1 products --run
php console shoplocal:collect 1 locations --run
php console shoplocal:collect 1 checkouts --run
php console shoplocal:collect 1 returns --run
```

Check the Sources widget for successful batch counts, including zero. Counts represent products, variants, checkouts or orders respectively. Detail lives in the Matomo database in prefixed shoplocal_observations and batch counts in shoplocal_batches. A complete rerun replaces that source and site date, including an empty result. Earlier days remain. Plan access restrictions, backups and retention before enabling collection. Disabling a flag leaves history intact.

Sources lists missing capture dates for each of the four observations over the last 14 closed days in the site's timezone, starting with that source's first successful batch. An empty successful batch covers its date. If you pause collection, the skipped dates appear as gaps.

Products and locations are point-in-time snapshots. Checkouts and returns query the previous seven days of updates within granted access. The same entity can recur across dates. Never sum snapshots across days. These observations do not adjust sales. Abandoned checkouts exclude carts that never reached checkout. The query omits contact details and recovery links. Treat identifiers as sensitive.

A nested page beyond 30 collections per product, 20 locations per variant, 30 lines per checkout or 20 returns per order fails that batch to preserve the previous snapshot. Check failures daily. After a gap longer than seven days reconcile missing changes from provider exports.
