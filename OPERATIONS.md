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
