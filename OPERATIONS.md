# Inventory and product journeys

ShopLocal 0.9 preview adds two site-admin widgets. Use the dashboard period (up to 366 days). Run bash smoke.sh on the isolated demo for sample data. The following commands assume local copies of the fixtures in the Matomo working directory.

## Stock and replenishment

~~~sh
php console shoplocal:inventory 1 < tests/inventory.csv
~~~

Supply the [normalized CSV](tests/inventory.csv) for closed dates. Each site/date/product/variant snapshot contains currency, historical price in minor units, closing stock, actual units sold during that date, supplier lead time in days and minimum order quantity. Replaying a row updates it. Omitting a date leaves existing history intact. Units must come from a quantity-aware source. Order counts cannot substitute for units sold.

The widget shows the latest 500 matching rows. It looks back six days before the period to compute estimates for the first visible day. Seven consecutive positive closing stocks are required. Zero closing stock or a missing date suppresses both estimates. Intraday stockouts may still bias demand. Zero demand has no finite cover estimate.

Daily demand is trailing seven-day units divided by seven. Days left equals closing stock divided by daily demand. Target units equal demand over supplier lead time plus a seven-day review interval, rounded up. If the stock falls short, order the greater of the shortage and the minimum. Otherwise the suggestion is zero. This baseline does not model outstanding orders, seasonality or promotions. It never submits a purchase order. Backtest before use.

On 14 January 2024 the fixture has 10 units on hand and two daily sales. Five days of cover remain. The three-day lead and seven-day review imply 20 target units. The shortage of 10 becomes a suggestion of 12 under the supplier minimum. The missing 15 January suppresses the 16 January forecast.

## Product journey

~~~sh
php console shoplocal:shopify 1 2024-01-18 < tests/baskets.csv
php console shoplocal:journey 1 < tests/journey.json
~~~

Select 18 January 2024 and enter product X. The [JSON example](tests/journey.json) represents a full replacement for one closed date. Session IDs must be opaque, pseudonymous and unique per site day. Supply consented, ordered events only. Never include an IP address, customer name, email, token or URL. Use only a page category slug for page events. The importer stores session keys and normalized actions locally. Restrict database and backup access. An operator must define retention and removal before importing live data.

Each event contains a unique key within the session, action and value. Actions are view, cart and checkout with a product ID, page with a category slug, and order with a Shopify order ID. Exact key replays are ignored. Conflicting keys and one order linked to different sessions on a date are rejected. The preview supports sessions contained within one site date. Do not split midnight sessions or use aggregate traffic as an event stream.

The first product view starts the funnel. Adjacent identical actions collapse. A view following a distinct action counts as a return. Each of the three flags controls one transition in order (view to cart, cart to checkout, checkout to order). Use 000 to allow intervening actions or 100 to require an immediate cart and allow later checkout and purchase. The next action is the first distinct action after the starting view. A dash means no further observation. Outcomes use all subsequent observed orders regardless of strict funnel completion.

An order reference must match the site and date in local Shopify data. An unmatched reference yields an unresolved outcome unless a purchase of the product is confirmed. Orders without a linked view are counted separately. Basket counts use unique orders per product pair, even when two variants occur. Missing sessions and missing source dates are not evidence of abandonment. The widget shows observed dates, not certified tracking coverage. Narrow periods larger than 10,000 sessions or 50,000 order/product pairs.

## Observed customer cohorts (0.9.1)

Use a [two-column CSV](tests/customers.csv) with order_id and customer_key. Each key must be a stable random pseudonym represented by 64 lowercase hexadecimal characters, assigned upstream and scoped to one store. Do not derive it from an email, IP address or phone number. Only the operator can link an existing site order to a pseudonym. The importer accepts updates to listed orders and leaves other mappings untouched. Unrecognized orders reject the whole batch. No automatic deletion is implemented. Restrict database access and define an erasure process for pseudonyms and backups before any live use.

~~~sh
php console shoplocal:customers 1 < tests/customers.csv
~~~

Open **ShopLocal — observed customer cohorts** for 8–14 January 2024 after running the demo. Five of eight orders lack a link. The other three belong to two EUR buyers. One bought again the next day. Average observed net sales per linked buyer are EUR 12.00 and the repeat share is 50%. The report reads current Shopify lines, so refunds and corrections affect amounts without reimporting customer keys.

Cohorts use the first linked purchase within the selected period, grouped by month and currency. Net amounts use minor units. Intervals use calendar days between the first and second observed orders of repeat buyers. Fully refunded orders still count as orders. Unlinked orders are shown separately and excluded from buyer calculations. An incomplete history can change every estimate. These are descriptive statistics, not lifetime value or churn predictions. Select a narrower period if the report exceeds 50,000 orders.

## Operations overview and automatic alerts (0.9.2)

Add **ShopLocal — operations overview** and **ShopLocal — 90-day customer outlook** from the Ecommerce widget picker as a site administrator. Both use the selected period end, capped at yesterday in the site's timezone. For a demo select 14 January 2024. The fixture has seven verified dates, two linked EUR buyers and one repeat buyer. Missing history should prevent both the weekly comparison and predictions.

The overview shows the most recent seven closed dates against the preceding seven, by currency. Counts are distinct orders across products. Merchandise net is in minor units. The repeat ratio counts linked buyers placing multiple orders within the displayed week. Stock uses the exact end date. Provider rows show the last available status through that date. Links open individual reports. The acquisition report has its own latest-60 scope.

Matomo schedules refreshAlerts hourly. A running Matomo scheduler is required. To check the task on a test server run:

~~~sh
php console scheduled-tasks:run 'Piwik\Plugins\ShopLocal\Tasks.refreshAlerts'
~~~

The upper warnings are recalculated for the selected end date. The saved alerts section always shows the scheduler's latest active signals for yesterday, with first and last evaluation dates. A unique site and signal key prevents repeated alerts. Resolved alerts are removed on refresh. This is a local inbox without email, webhooks, assignment or permanent audit history.

- Check import coverage first. Missing or failed Shopify dates suppress the sales comparison. Old snapshots remain visible for diagnosis. Reimport trusted dates after upgrading from 0.9.1 because the previous version did not distinguish generic snapshots from Shopify coverage.
- Only certify an independently verified empty date with php console shoplocal:shopify 1 YYYY-MM-DD --empty. This command rejects populated dates. Never fill gaps automatically.
- A sales warning requires all 14 dates, at least ten preceding-week orders in that currency, positive baseline revenue and a decline of 20% or more. Check refunds, stock and traffic before attributing a cause.
- A recorded zero closing stock triggers a stock warning. Missing stock is unknown. A failed latest acquisition report triggers a provider warning. A delayed but successful report is not classified as failed.

## Customer forecast and validation

The outlook groups customers by currency, one versus multiple orders in 30 days, and most recent order within 14 days versus earlier. A buyer can occur in two currencies. Only linked customers active in each observation window are included. Estimates are segment averages. No individual customer scores leave the database.

Three observation dates are the selected cutoff minus 180 days, minus 90 days and the cutoff itself. For each date, only orders in the trailing 30 days determine segment membership. The first two cohorts have subsequent, non-overlapping 90-day outcome windows. The oldest cohort predicts the second cohort. The widget shows mean absolute error per buyer in minor units and the absolute difference in non-return rates in percentage points. The deployed estimate pools the two historical cohorts to predict the current segment.

The value forecast covers future merchandise net sales per buyer over 90 days. Non-return means no further observed order in that currency within 90 days. Neither represents lifetime profit or permanent customer loss. Refunds and historical corrections can revise earlier data. This retrospective check does not recreate past database versions.

Estimates are hidden below 210 complete Shopify days, with any unlinked order, or below 20 training and 10 validation buyer observations for a segment. Above 50,000 orders the outlook stops. These thresholds are initial safeguards. Inspect the error measures and validate on real store history before using projections for decisions.

## Scheduled local files

Version 0.12.2 can read an existing export from a trusted local producer without an extra service. Set SHOPLOCAL_FEEDS_ROOT_1 to a canonical absolute path outside the web root, for example /srv/shoplocal/feeds. Give the scheduler read-only access. Only the trusted exporter should be able to write there. Replace the site suffix and directory number together. No symlinks or trailing slash. Use a private directory for each site.

| Flag to set to 1 | Example below the root | Required content |
|---|---|---|
| SHOPLOCAL_JOURNEY_ENABLED_1 | 1/journey-2024-01-18.json | Complete consented session date in [journey format](tests/journey.json) |
| SHOPLOCAL_INVENTORY_ENABLED_1 | 1/inventory-2024-01-08.csv | Single date using [inventory columns](tests/inventory.csv) |
| SHOPLOCAL_COSTS_ENABLED_1 | 1/costs-2024-01-08.csv | Complete [cost allocation](tests/costs.csv) for a date with complete Shopify coverage |
| SHOPLOCAL_CUSTOMERS_ENABLED_1 | 1/customers-2024-01-08.csv | [Order to pseudonym mapping](tests/customers.csv) for existing orders. The date identifies the export batch |

Write a temporary file and rename it atomically when complete. Each file must be nonempty and at most 8 MiB. Keep credentials, names, email addresses and raw visitor identifiers out of exports. The producer owns retention and deletion. ShopLocal reads files in place.

Run php console shoplocal:collect 1 inventory --run to verify one source. The scheduled job replays available files for the previous three closed site dates in chronological order. Yesterday is required. Each file commits independently. A missing required file or invalid batch flags the source and leaves other dates eligible. Cost and journey files replace the date. Inventory and customer files update matching keys. Use one authoritative writer per stream. Publish after orders are available. For older corrections use the individual CLI imports. Files must be supplied by an upstream exporter. Aggregated reports cannot reconstruct individual journeys.
