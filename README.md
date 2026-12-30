# ShopLocal

A self-hosted ecommerce reporting plugin for Matomo On-Premise. Import daily sales snapshots on your own server and view them in Matomo without a new storefront tracker.

**0.3.0 preview** · [Download the plugin ZIP](https://github.com/mgknetcom/shoplocal/releases/tag/v0.3.0) · [Roadmap](ROADMAP.md) · [Contributing](CONTRIBUTING.md)

Two dashboard widgets show the latest 30 product rows and import status for the current site. Both use Matomo view permissions. The status includes the latest sales date, last write time in UTC and number of distinct dates. Neither widget applies the dashboard date filter yet.

## Install on a test server

Tested with Matomo 6.0.1 and MariaDB 11.4.14. Back up the database and application files before installing or upgrading. Use a staging instance with synthetic data. Anyone with view access to the site can see its imported sales.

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

There are no live Shopify, Clarity or advertising connectors in this preview. The plugin makes no external API calls. The development stack needs network access to download images. Matomo itself has independent network settings.

## Run an isolated demo

Requires Docker Compose v2 with wait support, Bash, curl with retry-all-errors support, OpenSSL, Python 3, zip and unzip. Use a fresh clone and an unused local port 18766. The scripts provision a disposable Matomo instance and run pending migrations automatically. Never point them at production.

~~~sh
bash start.sh
bash smoke.sh
~~~

Open [local Matomo](http://127.0.0.1:18766/) as owner using ADMIN_PASSWORD from the generated local .env. Open the [sales widget](http://127.0.0.1:18766/index.php?module=ShopLocal&action=daily&idSite=1&period=day&date=today) or [import status](http://127.0.0.1:18766/index.php?module=ShopLocal&action=sources&idSite=1&period=day&date=today). Run docker compose stop to stop the demo while retaining its volumes. Run bash package.sh to build a ZIP under dist/.

## License

GNU General Public License version 3 or later (GPL-3.0-or-later). See [LICENSE](LICENSE). ShopLocal is an independent community project.
