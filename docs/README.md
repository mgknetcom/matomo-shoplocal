# ShopLocal operator guide

## Open your first report

1. Start Docker Desktop and run `bash lab.sh start` from the repository root in Bash. The command installs Matomo and both plugins and starts the hourly synthetic collector.
2. Open [the local demo](http://127.0.0.1:18767/), sign in with username `admin` and password `admin`, and select **Pilot**. These credentials belong to the loopback-only demo.
3. Open **ShopLocal / Shop reports → ShopLocal — import status**. Look at the latest sales date and last write time, then find a source in the table. The status, last attempt and last success help distinguish a successful import from a source that has never run. Times marked UTC are UTC. [Open import status in Matomo](http://127.0.0.1:18767/index.php?module=CoreHome&action=index&idSite=1&period=day&date=yesterday#?idSite=1&period=day&date=yesterday&group=ShopLocal_Menu&category=ShopLocal_Reports&subcategory=ShopLocal_Sources)
4. Open **ShopLocal / Shop reports → ShopLocal — product sales** and select **Yesterday**. Each row shows the date, coverage, product ID, currency, orders and net sales in minor units. For EUR, 2200 means EUR 22.00. Use **Export CSV** for the selected site and period. [Open product sales in Matomo](http://127.0.0.1:18767/index.php?module=CoreHome&action=index&idSite=1&period=day&date=yesterday#?idSite=1&period=day&date=yesterday&group=ShopLocal_Menu&category=ShopLocal_Reports&subcategory=ShopLocal_Daily)

### Why did the old link look unstyled?

![Import status in the local demo with the ShopLocal menu, date selector and source table](import-status.png)

The URL containing `module=ShopLocal&action=sources` renders the HTML fragment for one widget. Matomo embeds that fragment inside its reporting application, which supplies the stylesheet, navigation, site selector and date picker. Opening the fragment by itself bypasses that surrounding page. The dedicated ShopLocal menu works on sites with imported records even before a tracker records its first visit. Bookmark the **CoreHome** report links above to get the full interface. A CSV download and the sales widget's **Filter in new tab** open separate outputs.

## Find the other reports

On the **Dashboard**, open the widget picker, find a widget whose name starts with **ShopLocal** and add it to your dashboard. Start with **import status** and **product sales**. Site administrators can also inspect contribution margin, stock, acquisition, journeys and customer reports. The figures come from imports recorded for the selected site. The plugin does not turn a Matomo page view into an order.

| Question | Report or guide |
| --- | --- |
| Which date and currency account for a sale? | **ShopLocal — product sales**. Choose a day or range. An empty complete day reports zero. Missing or failed coverage leaves amounts blank. |
| When did a source last send anything? | **ShopLocal — import status**. This shows the latest recorded attempts, recent gaps and batch counts across dates, independent of the selected reporting day. |
| Where are my products and stock? | The observed Shopify catalog shows point-in-time captures. For the demo choose **Today**. See [catalog and order setup](../SHOPIFY.md). |
| Where are costs, customer and journey reports? | Add the corresponding ShopLocal widget and choose dates covered by its input. See [operations and local file formats](../OPERATIONS.md). |
| Where are advertising, search, GA4 and Clarity results? | Add **ShopLocal — acquisition reports** or **ShopLocal — Clarity history**. Calendar imports and rolling Clarity windows use different date definitions. See [provider setup](../PROVIDERS.md). |

## Configure a site

1. Sign in as a site administrator. Open [website management](http://127.0.0.1:18767/index.php?module=SitesManager&action=index&idSite=1&period=day&date=yesterday) and edit **Pilot** to inspect its settings.
2. Look for **ShopLocal — capture Shopify catalog daily** and **ShopLocal — sync Shopify daily**. The first enables catalog snapshots and the second enables sales collection for that site. You can already explore the demo without changing either setting.
3. On a real installation, configure the provider credentials for the scheduler process and actual site ID before enabling collection. The checkboxes select the jobs. The scheduler environment supplies their credentials. Use the [variable names](../collection.env.example), [Shopify setup](../SHOPIFY.md) and [launch checklist](../TODO.md). Keep real credentials out of the public-login demo.
4. From the Matomo root in the target environment, run `php console shoplocal:collect 1` with the scheduler identity. Replace `1` with the actual site ID. This checks configuration without fetching provider data. After a scheduled run, revisit **import status** to check the source's timestamp and coverage.

## Reproduce the demo and checks

Run these commands from the repository root. Port **18767** is the persistent demo. Port **18766** is the separate smoke-test installation, with user `owner` and the generated `ADMIN_PASSWORD` in the local `.env`.

| Command | What it does |
| --- | --- |
| `bash lab.sh status` | Shows the demo containers and recent collector output. |
| `bash lab.sh run` then `bash lab.sh check` | Imports synthetic inputs again and verifies freshness and selected stored counts. Reopen the report to see the result. |
| `bash lab.sh stop` then `bash lab.sh start` | Stops and resumes the demo using its existing volumes. Start also deploys the current plugin files from the checkout. |
| `bash start.sh --test` | Provisions the isolated smoke installation and exercises imports, access controls, widgets and exports. On Windows Git Bash use `PYTHON=python bash start.sh --test` if that is the Python 3 executable. |

If sales look empty, check the selected site, date and coverage before reimporting. Demo sales use yesterday in the site timezone, calendar provider fixtures use UTC minus four days and catalog snapshots use the capture date. If the menu entry is missing, verify site-admin access and run `bash lab.sh start` to deploy the checkout to the demo. A fresh synthetic import confirms local behavior only. Testing a real provider requires a separately configured installation.

## What the second plugin does

**MatomoHide** hides paid-feature preview sections from the reporting menu and widget picker. ShopLocal supplies the sales reports and settings described above. See [MatomoHide installation, scope and removal](https://github.com/mgknetcom/matomo-hide#readme).
