# ShopLocal

A self-hosted ecommerce reporting plugin for Matomo On-Premise. Import daily sales snapshots on your own server and view them in Matomo without a new storefront tracker.

**0.12.3 preview** · [Download the plugin ZIP](https://github.com/mgknetcom/matomo-shoplocal/releases/tag/v0.12.3) · [Roadmap](ROADMAP.md) · [Contributing](CONTRIBUTING.md)

[Start here: open your first report, find the settings and understand the demo](docs/README.md)

## Automatic Docker lab

The lab also installs [MatomoHide](https://github.com/mgknetcom/matomo-hide), a separate Matomo plugin for hiding paid-feature previews. It is developed in its own repository and pinned here as the MatomoHide submodule; start.sh fetches it. Build its ZIP with `bash package.sh MatomoHide`.

From a trusted checkout run the following command with Docker Compose v2, Bash and OpenSSL. On Windows, use Git Bash with Docker Desktop running. If the checkout predates the line-ending rules, refresh the shell scripts and CSV fixtures with LF line endings.

```sh
bash lab.sh start
```

This provisions a separate `shoplocal-synthetic` Compose project with persistent MariaDB and Matomo volumes. After the database and web server are healthy, the one-time `provision` service installs Matomo on fresh volumes, copies ShopLocal from the checkout, applies migrations and activates the plugin. The collector starts after provisioning succeeds. Re-run the start command after pulling changes or to restore missing plugin files. MariaDB, Matomo and the collector restart when Docker restarts, unless they were explicitly stopped.

Open [local Matomo](http://127.0.0.1:18767/) with username `admin` and password `admin`. This public superuser login belongs to the loopback-only synthetic demo. Its Matomo configuration relaxes username and password checks to allow this fixture. Open [Sources](http://127.0.0.1:18767/index.php?module=CoreHome&action=index&idSite=1&period=day&date=yesterday#?idSite=1&period=day&date=yesterday&group=ShopLocal_Menu&category=ShopLocal_Reports&subcategory=ShopLocal_Sources). The smoke database on port 18766 is separate.

The collector runs immediately and hourly using synthetic inputs only. It invokes import code directly and records synthetic statuses. Sales and local files use yesterday in the site timezone. Calendar reports use UTC minus four days. Catalog and rolling snapshots use the capture date. Replays replace matching snapshots. No external account, actual scheduler credentials or live provider access are tested. Do not mount real credentials, production volumes or personal data in this project.

```sh
bash lab.sh status
bash lab.sh run
bash lab.sh check
bash lab.sh stop
```

The check verifies fresh statuses and selected database counts. Stop retains the volumes. The lab is repository tooling and stays outside the plugin ZIP. For non-demo collection see [access token setup](PROVIDERS.md#automatic-access-tokens).

See [scheduled local files](OPERATIONS.md#scheduled-local-files) for journeys, inventory, costs and customer mappings.

See [additional daily reports](PROVIDERS.md#additional-reports-in-0121) for Search Console, GA4, ads and Clarity.

See [optional Shopify imports](SHOPIFY.md#011-optional-daily-observations) for product URLs, collections, stock by location, abandoned checkouts, returns and refunds. All four require explicit activation.

Site administrators can filter product sales by Matomo period and product ID, export CSV and inspect import status. The report supports up to 366 days and 10,000 stored rows. Site viewers can read the latest 30 Clarity snapshots. The Clarity history and sales import status are independent of the dashboard period.

## Start collecting

Follow the [launch checklist, data inventory and roadmap](TODO.md). Run `php console shoplocal:collect 1` under the scheduler identity to check flags and missing configuration without contacting a provider. The optional `--run` switch issues network requests for enabled sources. See [configuration names](collection.env.example). Never commit actual credentials.

## Operations and customer outlook

[Dashboard, alerts and forecasting](OPERATIONS.md#operations-overview-and-automatic-alerts-092) covers the weekly comparison, stock and provider warnings, linked customer segments and a 90-day revenue and non-return forecast with temporal validation. Upgrade users must reimport trusted Shopify dates for the new coverage ledger.

## Install on a test server

Tested with Matomo 6.0.1 and MariaDB 11.4.14. Back up the database and application files before installing or upgrading. Use a staging instance with synthetic data. Upgrading from 0.3 restricts sales and CSV access to site administrators.

1. Download the release ZIP and verify its SHA-256 checksum. Extract the ShopLocal directory into the Matomo plugins directory. Keep config files and credentials outside the plugin.
2. From the Matomo root, run the commands below as the web server user. Review any pending updates before applying them. The update command also handles other pending Matomo changes.
3. Add the ShopLocal widgets from the dashboard widget picker. For updates, replace the plugin directory with the new version and run the update command again. Restore the matching files and database together if rollback is necessary.

~~~sh
php console core:update
php console plugin:activate ShopLocal
~~~

## Import snapshots

Choose the correct site ID before running the command. The example uses site 1. Only a trusted local operator should run imports.

~~~sh
echo '[["2026-12-14","X","EUR",1,2200]]' | php console shoplocal:import 1
~~~

Each row contains date in the shop timezone, product ID as a string, three-letter uppercase currency, nonnegative order count and signed net sales in integer minor units. Here 2200 means EUR 22.00. Precompute distinct orders per product, subtract discounts and refunds upstream, and keep currencies separate. Product IDs accept ASCII letters, digits, underscores and hyphens up to 64 characters.

The plugin validates the batch before writing. Reimporting a site/date/product/currency key replaces its values. The last submitted value wins, even for an older export. Omitted rows remain stored. A missing row does not establish zero sales. Data stays in the prefixed shoplocal_daily table. Plan retention and deletion separately.

## Coverage and corrections

The array format above marks affected dates partial. Older rows without a ledger are also partial. To certify a complete date, send an object containing **every product and currency for that site and day**. This atomically replaces the whole day. An empty complete list withdraws all previous rows for the day and reports zero. Never use a filtered extract as a complete day.

~~~json
{"day":"2026-12-14","status":"complete","rows":[["2026-12-14","X","EUR",1,2200]]}
~~~

For partial, failed or missing status declarations send an empty rows list. Failed and missing dates hide previous values. Partial dates may show older amounts. Product identifiers starting with a hyphen receive an apostrophe in CSV.

## Acquisition

[GA4 and Search Console setup](PROVIDERS.md) covers daily totals, GA4 item, traffic and key event reports, offline imports and optional scheduled access.

## Inventory, journeys and customer cohorts

[Inventory and product journeys](OPERATIONS.md) explains the CSV and JSON formats, replenishment estimates, basket counts, observed repeat purchases and configurable funnel transitions.

## Shopify sales

See the [Shopify setup and reconciliation guide](SHOPIFY.md) for normalized CSV, optional read-only GraphQL access and automatic refresh. Start with a dedicated staging site. No live Shopify account was used in the test suite.

## Optional Microsoft Clarity

The daily Matomo task reads SHOPLOCAL_CLARITY_TOKEN_1 for site 1 from the scheduler process environment. Replace the numeric suffix per site. Supply tokens through your scheduler secret manager. Leave unset to disable requests. The demo does not forward tokens. Ensure the Matomo scheduler runs regularly in the configured environment with PHP cURL enabled.

One request per configured site per UTC day reads the unsegmented Traffic totalSessionCount from the [Clarity API](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-data-export-api). Use one site per project and account for other clients sharing quotas. Selected single-row numeric behavior metrics are retained when present. The window ends at local request time in UTC and covers the previous 24 hours. Never sum overlapping windows. A pending attempt blocks retries until the next UTC day. Errors and possible truncation are stored without a count. Raw responses, URLs, tokens and recordings are excluded from the history. Offline tests use synthetic responses. A live project comparison is still pending.

Meta Ads and Google Ads daily totals are available in the acquisition preview. The development stack needs network access to download images. Matomo itself has independent network settings.

## Run an isolated demo

Requires Docker Compose v2 with wait support, Bash and OpenSSL. The smoke tests also need Python 3. If its command is `python`, use `PYTHON=python bash start.sh --test`. Use a trusted checkout and an unused local port 18766. The scripts provision a disposable Matomo instance and run pending migrations automatically. Never point them at production.

~~~sh
bash start.sh --test
~~~

Use `bash start.sh` for provisioning alone or `bash smoke.sh` to rerun the synthetic checks against the running smoke instance. Open [local Matomo](http://127.0.0.1:18766/) as `owner` using `ADMIN_PASSWORD` from `.env`. Open the [sales widget](http://127.0.0.1:18766/index.php?module=CoreHome&action=index&idSite=1&period=day&date=2026-12-14#?idSite=1&period=day&date=2026-12-14&group=ShopLocal_Menu&category=ShopLocal_Reports&subcategory=ShopLocal_Daily) or [import status](http://127.0.0.1:18766/index.php?module=CoreHome&action=index&idSite=1&period=day&date=2026-12-14#?idSite=1&period=day&date=2026-12-14&group=ShopLocal_Menu&category=ShopLocal_Reports&subcategory=ShopLocal_Sources). Run `docker compose stop` to stop the smoke instance while retaining its volumes. Run `bash package.sh` with Python 3, zip and unzip installed to build a ZIP under `dist/`.

## License

GNU General Public License version 3 or later (GPL-3.0-or-later). See [LICENSE](LICENSE). ShopLocal is an independent community project.

## Contribution margin preview

Site admins can select a period in Matomo and open **ShopLocal — contribution margin**. The report shows up to 500 date/product/currency groups for complete Shopify dates. Supply historical cost allocations from accounting in integer minor units with the [sample CSV header](tests/costs.csv). Use one line per order and line ID. From the Matomo root with a local copy of the sample file, run the following after importing the matching Shopify day.

~~~sh
php console shoplocal:costs 1 2024-01-08 < tests/costs.csv
~~~

Each successful file replaces that day's allocations. A currency mismatch, duplicate or unmatched line rolls back the batch. Enter explicit zeros for known zero costs. Omit lines with unknown costs. Supply historical cost of goods net of recoveries, shipping expense net of shipping income, payment fees, tax already included in the merchandise subtotal and allocated advertising expense. Only nonnegative allocations are supported. Advertising API totals are never allocated automatically.

Contribution equals merchandise net sales less those five costs. The rate divides contribution by positive merchandise net sales. In the demo EUR 22.00 less EUR 13.00 yields EUR 9.00 or 40.91%. The USD line has no costs, so the widget suppresses its result. A mismatch in product, variant, gross, discount, refund or currency invalidates a cost match. Recheck all allocations after a correction. The result excludes overhead and is not net profit.
