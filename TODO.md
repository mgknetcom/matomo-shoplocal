# ShopLocal collection plan and launch checklist

**Status as of 2026-12-30 · 0.12.3 preview · Matomo On-Premise 6.0.1 and MariaDB 11.4.14**

Start recording observations that cannot be reconstructed later. Keep the existing analytics and store integrations running while ShopLocal is verified. One dedicated Matomo site per shop, one authoritative writer for each data stream. No mandatory ShopLocal subscription. Hardware, staff time, backups, provider quotas and any optional cloud export costs still count.

Checked items describe code and synthetic checks. **No production store or provider has been connected or reconciled in this project.** Installing the ZIP alone does not collect data. The demo has no provider credentials. Keep this file current when changing a source, release or readiness decision.

## 0.12.3 collection checkpoint

- [x] Add an [isolated Docker lab](README.md#automatic-docker-lab) with automatic plugin installation, activation, hourly synthetic imports and replay checks. Verify restart and missing plugin restoration locally.
- [x] Implement optional Google token refresh and eligible Shopify client credential exchange. Test with synthetic responses and invalid hosts.
- [x] Run all seven registered ShopLocal tasks through the Matomo scheduler command in the credential-free smoke lab.
- [x] Show missed capture dates for all four Shopify observations in Sources. The local smoke suite checks zero-row coverage, gaps isolated by site and source, the 14-day limit and the store-local cutoff across UTC midnight.
- [x] Measure synthetic import growth and time a full local restore. On a fresh install, one pass of `lab/collect.php` across 34 sources took the 15 ShopLocal tables from 0 to 94 rows. A same-day replay held at 94 rows. A logical dump with one INSERT per row contained 15,566 bytes of INSERT statements after each pass.
- [x] Measure allocated disk blocks for the 15 ShopLocal InnoDB table files after clean database restarts. With 256 synthetic products per complete sales day, allocation rose from 1,015,808 bytes empty to 1,167,360 after 7 dates and 1,511,424 after 28. Replaying all 28 imports retained 7,168 sales rows, 28 complete dates and the same allocation.
- [x] With the source app stopped, back up the full Matomo database (14,413 bytes with gzip) and application volume (24,212,041 bytes with gzip). Restoring into an independent Compose project with cached images took 19 seconds from starting a fresh database through app health, `lab/check.php` and a byte-for-byte comparison of the ordered ShopLocal data dumps. Backup creation is outside the timed interval.
- [ ] Verify authorized accounts, quota behavior and unattended scheduling on staging. The lab generates sample data for all 34 sources and does not establish real data coverage.

## 0.12.2 collection checkpoint

- [x] Add [scheduled local files](OPERATIONS.md#scheduled-local-files) for journeys, costs, stock and order pseudonyms. The 34 sources include four local file readers. They require a separate upstream export.
- [ ] Configure a trusted producer and read-only feed mount per site. Verify order import timing, deletions and late corrections. No live data or access tokens were used for development.

## 0.12.1 collection checkpoint

- [x] Add [16 optional imports](PROVIDERS.md#additional-reports-in-0121) for 30 scheduled sources. Search Console contributes four, GA4 two, advertising four and Clarity six.
- [x] Flag stale successes and missing calendar dates in Sources. Verify synthetic reruns, invalid accounts, URL filtering, cursor handling and zero-row coverage.
- [ ] Verify consent, retention, token rotation, API versions and quotas on staging. Reconcile each source independently. Record real coverage before replacing existing exports.
- [ ] Obtain an approved ordered event feed, inventory closing balances and accounting exports. Resolve the product ID crosswalk and attribution rules before combining sources.

## 0.12 collection checkpoint

- [x] Add [GA4 detail reports](PROVIDERS.md#ga4-detail-reports) for 14 scheduled sources in total. Test ordered pagination, fractional key events, repeated runs and incomplete responses with synthetic data.
- [ ] Verify metric compatibility on a real property, compare three closed dates, check thresholding, item IDs, currency and consent coverage. Confirm scheduled credential renewal.
- [x] Add Search Console breakdowns by query and page. Keep totals separate to measure coverage gaps.

## 0.11 collection checkpoint

- [x] Add four independently scheduled [Shopify observations](SHOPIFY.md#011-optional-daily-observations) for 11 automatic sources in total. Keep all four off by default.
- [x] Store daily product URLs and collection membership, location stock, abandoned checkouts and updated orders with returns and refunds. Preserve successful empty counts. Test replay and incomplete responses with synthetic data.
- [ ] Before enabling each stream, verify access, query cost, pagination and timezone on staging. Compare one product in multiple collections, one variant across locations, one recovered checkout and one partial refund against Shopify. Check the same IDs after a second run.
- [ ] Add nested pagination, notifications for missed capture dates, bounded historical recovery and retention controls. The Sources widget lists missed dates locally. Keep checkout recovery and pre-checkout cart tracking separate.

## P0 — Launch collection first

1. [ ] Install the [release ZIP](https://github.com/mgknetcom/matomo-shoplocal/releases) on staging. Follow [installation and rollback](README.md#install-on-a-test-server). Back up the entire database and application files, restore into a separate instance, check site isolation and test both admin and viewer permissions. Use a dedicated store site and its local timezone.
   - [x] Local rehearsal with synthetic data. Restore the Matomo files and MariaDB dump into an independent Compose project and verify ShopLocal's stored imports. The smoke suite checks that a site admin can export only their own site's sales and a viewer cannot export sales.
2. [ ] Inventory existing storefront tags, customer consent, order keys, upstream exports and earliest available dates. Confirm whether GA4 event export already exists. Preserve available history before providers expire it. Avoid adding duplicate page, cart or purchase tags.
3. [ ] Set up a reliable server-side Matomo scheduler with PHP cURL, a trusted CA store, accurate clock and the same environment as the manual check. Provision only read access. Use [collection.env.example](collection.env.example) as a list of variable names. Supply values through the scheduler secret manager, outside Git, the web root and the plugin. Change suffix 1 to the actual numeric site ID. The example is not loaded automatically. Never paste secrets into issues or test fixtures.
4. [ ] Enable the Shopify catalog checkbox first, then orders in Matomo site settings. Both use the same host and token. Enable Clarity by providing its token. Enable remaining sources individually with their ENABLED variable set to 1. Check account identity and quota before enabling backfill. Run the commands below from the Matomo root as the scheduler user.
5. [ ] Start with one source at a time. Compare a sample against its original interface. Add **ShopLocal — import status**, **observed Shopify catalog**, **Clarity history**, **acquisition reports** and **operations overview** from the widget picker. Confirm that the last successful run changes again without a manual command after the next scheduled cycle.
6. [ ] Record the first trustworthy date for each source, store timezone, last successful check, quota, account owner, token rotation method, archive location, retention and deletion owner in a private operations log. Keep account identifiers and credentials out of this public file.

~~~sh
# Check flags and missing variables locally. No network request or authentication test.
php console shoplocal:collect 1

# Explicit network reads after enabling these sources. Start with one.
php console shoplocal:collect 1 catalog --run
php console shoplocal:collect 1 clarity --run
php console shoplocal:collect 1 shopify --run

# Collect all enabled sources once. Do not schedule this alongside the same Matomo tasks.
php console shoplocal:collect 1 --run

# Example command for the regular Matomo scheduler, invoked hourly by the host.
php console scheduled-tasks:run
~~~

If Matomo already runs scheduled tasks via its archiver, give that process the environment instead of adding a second runner. The demo Compose stack is disposable and does not inject production credentials. The command checks for presence only. A real request can still fail due to permissions, expired tokens, provider schema or limits. No enabled sources returns an error on --run. A busy collector means another run holds the site/source lock.

## What is actually collected

| Priority and source | Implemented and stored locally | Remaining gap and first check |
|---|---|---|
| P0 Shopify catalog | Optional daily [productVariants](https://shopify.dev/docs/api/admin-graphql/latest/queries/productVariants) snapshot. Site date, capture UTC, product and variant IDs, titles, SKU, handle, publication status, shop currency, price, compare-at price and nullable aggregate stock. | Compare three variants including untracked stock. Verify shop and permissions. Missing past snapshots are unrecoverable without another source. See separate observations for location stock and collections. No redirects or certified closing balance yet. |
| P0 Shopify orders | Read-only GraphQL or normalized CSV. Order date, order/line/product/variant IDs, gross, allocated discount, refund and currency. API now captures quantity and currentQuantity. Product summaries count distinct confirmed orders. | Validate line refunds, taxes, edits, deleted products, test orders, cancelled and fully refunded orders. Separate snapshots cover selected checkout and order changes. Transaction fees and a complete event timeline remain open. [Shopify details](SHOPIFY.md). |
| P0 Microsoft Clarity | One trailing 24-hour attempt per enabled breakdown and total per UTC day. Traffic session count and permitted numeric fields from supported single-row groups, including scroll, engagement and click diagnostics when returned. UTC start, end and result stored. | Compare the same rolling interval. Verify actual field names, missing fields and possible truncation. No raw URLs, individual recordings or interactive maps. Do not add overlapping windows. [Export constraints](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-data-export-api). |
| P0 Ordered actions | JSON only. Session pseudonym, ordered actions, product/page slug and order reference. Exact duplicate event keys collapse on input. No storefront script is installed. | Highest missing behavioral input. Secure a consented source with sequence, time, session, product, variant and order key. Add channel, device, entry, list, visibility, position, internal search, active time and end confidence. Aggregates cannot recover paths. |
| P1 GA4 | Daily sessions and views plus opt-in item, event, channel and device reports. | Validate property timezone and scopes. Verify landing page and campaign reports. Assess existing raw event export separately. No automatic BigQuery billing. |
| P1 Search Console | Daily final web clicks, impressions, average position and calculated CTR. | Compare Pacific dates. Verify paginated query × page, device and country rows with privacy controls. Never assign a search query to an individual order. |
| P1 Meta and Google Ads | One account per source and site. Daily account ID, currency, spend with six decimals, clicks and impressions. | Match provider dates and currency. Verify campaign and ad conversions. Add creative and product detail, budgets and explicit attribution windows. Never sum provider conversions as sales. [Source guide](PROVIDERS.md). |
| P1 Inventory planning | CSV for certified closing stock, price, units sold, lead time and supplier minimum. | Catalog observations stay separate. Define a reliable stock cutoff, returns, incoming stock and stockout rules before deriving replenishment from automatic feeds. |
| P1 Finance | CSV by order and line for historical COGS, shipping, fees, tax and allocated ads. | Add accounting imports, exchange rates and cost validity. Reconcile one product through returns and changed orders. Missing costs must hide margins. |
| P1 Customers | CSV order-to-pseudonym mapping. Cohorts and forecasts are calculated from linked sales. | Define consent, erasure and upstream stable pseudonyms. No email, IP or approximate-time joins. Prove coverage before customer forecasts. |
| P2 Other providers | No active connectors for WooCommerce, Bing, TikTok, Klaviyo, Facebook/Instagram organic, YouTube or ERP. | Evaluate permissions, free quotas, data granularity, history, terms and a CSV fallback before building each adapter. |

## Storage and recovery

All table names use the Matomo prefix followed by shoplocal_. Local data survives plugin updates when the database is retained. Include these tables in backup and restore checks.

| Tables | Grain and behavior |
|---|---|
| catalog | One variant per site-local observation day. A second successful same-day read replaces that snapshot. All pages are fetched before replacement. Prices are decimal currency amounts. Null and negative stock remain distinct from zero. The first page time approximates capture time. |
| lines, daily, coverage, shopify_dates | Sales lines and product totals in integer minor units, declared daily coverage and verified Shopify dates. One complete replacement per site date. Legacy rows may need reimport. A failed API refresh invalidates verification. |
| reports, clarity | Provider totals and status by date, rolling Clarity windows separately. No raw provider payload archive. Missing or truncated data must remain unknown. |
| inventory, costs, customers, sessions | Explicit operational imports. Read [formats and assumptions](OPERATIONS.md) before importing. Keep private customer mappings and event IDs out of logs. |
| collection, alerts | Latest collector attempt and last successful completion per site/source, plus active local alerts. A collector success is not a completeness certificate. Older command-specific imports do not update this attempt ledger. |

- [x] Per-source locks, explicit no-network configuration check and manual collection. Last success survives a failed attempt. No tokens in the status table.
- [x] Shopify refreshes three closed store dates. Optional SHOPLOCAL_SHOPIFY_BACKFILL_1 extends the search up to 58 dates and selects at most three additional missing dates per run, oldest first. Use normalized CSV for older history. No automatic 210-day history is promised.
- [x] GA4, GSC, Meta and Google Ads request UTC minus four days as the provider date label. Set the corresponding BACKFILL variable up to 90 to request at most three additional missing dates per run, newest first. Respect different provider calendars. Re-run a specific date with shoplocal:report when corrections arrive.
- [x] Catalog uses up to 250 pages of 100 variants. Incomplete pages, duplicate variants, empty results or pagination failures preserve the previous snapshot. Identifier strings remain intact.
- [ ] Add persistent job history, per-page checkpoints, quota-aware retry with jitter, token renewal, a dead-letter queue and late correction tracking. A failed date currently stops that source for this run. Repeated failures can block older backfills. Clarity only attempts once per UTC day even on failure. The [provider](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-data-export-api) offers a limited rolling lookback, not arbitrary archive recovery.
- [ ] Add stale-source alerts, missed-scheduler detection, inventory count anomaly checks, per-field coverage and source-specific row counts.
- [x] Verify that marking a previously populated sales date failed leaves order and sales cells blank in the daily widget and CSV export.
- [ ] Automate retention, erasure and orphan cleanup including backups. Verify credential rotation, privacy opt-out, multi-store and restricted-role isolation. Measure growth and time recovery at representative staging volume. The 0.12.3 checkpoint records the synthetic baselines.

## Evidence required before relying on the data

- [x] Synthetic checks cover clean installation, schema upgrades in the local demo, repeated batches, two variants in one order, corrections, partial refunds, currencies, incomplete days, stock gaps, journey outcomes, buyer cohorts, forecast holdout and alert suppression. Run composer lint, bash start.sh and bash smoke.sh on a disposable checkout. See [CI](https://github.com/mgknetcom/matomo-shoplocal/actions).
- [x] Collection fixtures exercise a two-page catalog, string IDs, null and negative stock, failed second page, repeated import, quantity fields, Clarity numeric filtering, disabled credentials and bounded gap selection.
- [ ] One real product, seven closed store dates. Require 7/7 verified dates and zero unexplained differences in distinct orders, quantities, discounts, refunds and net minor units by currency. Repeat after a late adjustment and replay.
- [ ] Compare every enabled provider to its source at the same scope and time. Simulate downtime and expired credentials. Verify the last trusted data offline. Restore the complete plugin on a second staging instance.
- [ ] Run parallel reports for two closed weeks and a month-end. Inventory every old report, filter, export, definition, sample, expected result and unresolved discrepancy. Do not retire the existing workflow until every required row has evidence.

## Roadmap and decision history

| Milestone | Delivered or remaining work |
|---|---|
| 0.2–0.4 | Local ZIP, migrations, daily products, admin CSV, coverage, Clarity history. |
| 0.5–0.7 | Shopify sales and daily GA4, GSC and ad totals. Live verification remains open. |
| 0.8–0.9.2 | Contribution margin, stock, price history, seven-day replenishment, basket pairs, journeys, observed cohorts, 90-day forecasts, overview and local alerts. Several inputs remain manual. |
| 0.10 | Initial collection preview. Remaining Data Sources Manager work includes secure connect/disconnect, OAuth rotation, UI test/sync controls, schedules, history and retries. |
| 0.11 | Four optional Shopify streams delivered. Pending nested pagination, redirects, pre-checkout carts, historical order approval and gap recovery. |
| 0.12 | GA4 detail preview delivered. Search Console and Clarity previews added in 0.12.1. Prioritize event preservation and consent tests before any new tracking. |
| 0.13 | Marketing attribution, CAC, ROAS, MER, channel profit and budget comparisons with documented denominators. |
| 0.14 | Journey V2–V5. First-view paths, two-sided branching, reverse purchase analysis, visibility, alternatives and comparable control periods. |
| 0.15 | Customer and product intelligence. Retention, RFM, CLV validation, ABC/XYZ, bundles, pricing and discount analysis. |
| 0.16 | Profit, currency conversion, inbound inventory, seasonality and demand backtesting. |
| 0.17 | Full navigation, interactive charts, common filters, saved views and localization. |
| 0.18 | Alert rules, owners, deadlines, baseline, remeasurement, audit trail and opt-in notifications. |
| 0.19 | Optional local AI and MCP with scoped permissions and no mandatory external model. |
| 0.20–1.0 | Load tests, compatibility, restore and rollback, Marketplace review, parity sign-off and documented operating costs. |

[Original milestones](ROADMAP.md) · [Runbook](README.md) · [Shopify](SHOPIFY.md) · [Provider APIs](PROVIDERS.md) · [Operations](OPERATIONS.md) · [Tests](tests/)
