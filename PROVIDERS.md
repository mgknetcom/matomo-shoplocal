# Acquisition reports

Site admins can open **ShopLocal — acquisition reports** for the last 60 provider rows across dates. One source account per site and provider. Use a new Matomo site when changing accounts. The table stores aggregate metrics by site, source and provider date. No user identifiers, search text or page URLs are saved. The dashboard date picker does not affect this widget.

## Offline test

Run bash smoke.sh in the demo. From the Matomo root with local copies of the sample files, import a single closed date using the provider response format.

~~~sh
php console shoplocal:report 1 ga4 2024-01-08 < tests/ga4.json
php console shoplocal:report 1 gsc 2024-01-08 < tests/gsc.json
~~~

Supply the correct date yourself for offline responses. Replaying a date replaces that source's totals. Empty or invalid responses are rejected. Failed live refreshes mark the row failed and hide previous amounts. No result is not proof of zero traffic.

## Optional read-only access

Use a secret manager to set environment variables for the CLI and scheduler. Replace suffix 1 with the numeric site ID. Use direct access tokens or [automatic access tokens](#automatic-access-tokens). The plugin does not request write permissions. Verify access, consent and quotas for the account before enabling.

| Source | ID variable | Token variable | OAuth scope |
|---|---|---|---|
| ga4 | SHOPLOCAL_GA4_ID_1 (numeric property ID) | SHOPLOCAL_GA4_TOKEN_1 | analytics.readonly |
| gsc | SHOPLOCAL_GSC_ID_1 (exact property, e.g. sc-domain:example.org) | SHOPLOCAL_GSC_TOKEN_1 | webmasters.readonly |

Run php console shoplocal:report 1 ga4 YYYY-MM-DD --api with a closed date. For daily scheduling set SHOPLOCAL_GA4_ENABLED_1 or SHOPLOCAL_GSC_ENABLED_1 to 1. Each enabled source requests one date four days behind UTC to allow processing time. Use the command to backfill or revise history. Each source retains its own calendar. Do not silently align GA4 property dates with Search Console Pacific dates.

[GA4 runReport](https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport) requests sessions and screenPageViews. Sampled or thresholded responses are rejected. [Search Console](https://developers.google.com/webmaster-tools/v3/searchanalytics/query) requests final web totals, clicks, impressions and average position. CTR is computed from counts. This preview does not reconstruct individual sessions or query/page breakdowns. Synthetic payloads have been tested. Live access and reconciliation are pending.

## Advertising costs

Use the same command with meta or googleads and a provider account total. Offline samples live in tests/meta.json and tests/googleads.json. The response date must match the requested day. The plugin keeps one account per source per Matomo site. A second account on the same site and day would replace the first if no ID is configured. Configure the ID even for offline imports to reject mismatches.

| Source | Required server configuration for site 1 |
|---|---|
| meta | SHOPLOCAL_META_ID_1 (numeric account without act_ prefix), SHOPLOCAL_META_TOKEN_1 with ads_read |
| googleads | SHOPLOCAL_GOOGLEADS_ID_1 (digits only), SHOPLOCAL_GOOGLEADS_TOKEN_1 (OAuth adwords), SHOPLOCAL_GOOGLEADS_DEVELOPER_TOKEN_1 and optionally SHOPLOCAL_GOOGLEADS_MANAGER_1 |

Enable SHOPLOCAL_META_ENABLED_1 or SHOPLOCAL_GOOGLEADS_ENABLED_1 with value 1 for the same delayed daily refresh. Use an account with read-only privileges. Respect the provider's account-level quotas. API approval and token issuance are external dependencies. No credentials are included.

[Meta Insights](https://developers.facebook.com/docs/marketing-api/insights/) uses v27.0 account totals. [Google Ads Search](https://developers.google.com/google-ads/api/docs/reporting/overview) uses v26 customer reporting. Spend is displayed in currency units to six decimal places, preserving micros without floating-point conversion. Empty, paginated and ambiguous responses fail closed. These reports do not assign purchases to campaigns, combine currencies, or calculate verified ROAS. All Shopify revenue remains unattributed until a reliable association is available.

## GA4 detail reports

Version 0.12 adds three independent daily [Data API reports](https://developers.google.com/analytics/devguides/reporting/data/v1/api-schema). Each uses the existing GA4 property ID and read-only access token. Supply a valid token to the scheduler at runtime. Optional renewal is described below. The totals switch can stay off. Replace site 1 throughout.

| Source | Enable with value 1 | Dimensions | Metrics |
|---|---|---|---|
| gaitems | SHOPLOCAL_GAITEMS_ENABLED_1 | Item ID | Units viewed, added to cart, checked out and purchased, item revenue |
| gatraffic | SHOPLOCAL_GATRAFFIC_ENABLED_1 | Session source, medium, default channel group and device category | Sessions, engaged sessions, key events and ecommerce purchases |
| gaevents | SHOPLOCAL_GAEVENTS_ENABLED_1 | Event name | Event count and key events |

Check configuration and run the approved reports from the Matomo root.

```sh
php console shoplocal:collect 1
php console shoplocal:collect 1 gaitems --run
php console shoplocal:collect 1 gatraffic --run
php console shoplocal:collect 1 gaevents --run
```

Check Sources for batch counts. Rows are in the prefixed shoplocal_observations table by site, source and property date with currency, timezone and thresholding flag. Compare with the same GA4 property, dimensions and date four days before UTC today. Use the individual BACKFILL flags in collection.env.example for up to 90 days, with at most three additional missing dates per run. Each extra page and day uses API quota.

Reports overlap. Never add key events across reports or treat them as confirmed orders. Validate itemId against the store feed before joining Shopify IDs. Collection depends on existing GA4 instrumentation. Review event names and traffic labels for sensitive data before enabling. No raw event stream, user IDs, page URLs or BigQuery setup are requested.

Each report uses ordered pages of up to 5,000 rows. Failed pages, duplicate dimensions, sampling, restricted metrics, reported other-row data loss or more than 50,000 rows reject the entire date and preserve its last successful batch. A thresholding flag means Google may suppress data. An ambiguous empty response fails closed. See [response metadata](https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/ResponseMetaData).

## Additional reports in 0.12.1

Each source below is independent and off by default. Use [the environment example](collection.env.example) in the scheduler. Reuse the parent provider's credentials. Set SHOPLOCAL_GSCQUERIES_ENABLED_1=1 for example, replacing 1 with the site ID. Inspect configuration with php console shoplocal:collect 1 and run a single approved source with php console shoplocal:collect 1 gscqueries --run. Changing a parent totals switch does not disable a detail source.

| Provider | Source keys | Daily records |
|---|---|---|
| Search Console | gscqueries, gscpages, gscpairs, gscmarkets | Separate web reports by query, page, query × page and country × device. Clicks, impressions, CTR as a ratio and average position |
| GA4 | galanding, gacampaigns | Landing path or session campaign ID and name with sessions, key events and purchases. Landing pages include engaged sessions |
| Meta | metacampaigns, metaads | Campaigns or ads with ad set IDs and names. Spend, currency, clicks, impressions, reach when present, action counts and values by type |
| Google Ads | gcampaigns, gads | Campaigns or ads with ad group IDs and names. Spend, currency, clicks, impressions, conversions and conversion value |
| Microsoft Clarity | cldevice, clbrowser, clos, clchannel, clsource, clcampaign | Separate trailing 24-hour breakdowns by device, browser, OS, channel, source or campaign. Traffic and supported numeric engagement, scroll and click diagnostics |

**Data handling.** Review search terms, paths and campaign labels for sensitive data before activation. These can contain personal information. URL parameters and fragments are stripped from displayed page values. Distinct original URLs can share a cleaned path. Limit database access, agree a retention period and back up the prefixed shoplocal_observations and shoplocal_batches tables. Turning off a source leaves its data intact. The admin Sources widget shows counts and status. Detailed rows are local JSON in the database.

**Coverage.** Calendar reports use the date label four days before UTC today. Each source's BACKFILL setting can extend the search for missing dates to 90 days with up to three extra dates per run. Sources lists missing dates in the last 14 due days since the first received date, including historical streams later disabled. It flags attempts whose last success was over 48 hours ago. Check whether today's scheduled job has finished before treating the newest date as missing.

- [Search Analytics](https://developers.google.com/webmaster-tools/v1/searchanalytics/query) returns top rows. ShopLocal requests final web data in 5,000-row pages up to 50,000 rows per breakdown. Anonymized queries and provider limits prevent full coverage. Compare Pacific dates to unsegmented totals. Never sum overlapping reports or average row percentages.
- Advertising imports follow provider cursors and reject duplicate keys, wrong dates or accounts and reports above 50,000 rows. Ad totals can differ from campaigns. Meta actions can overlap. Provider attribution and conversion windows differ. Do not book these amounts as store revenue.
- [Clarity export](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-data-export-api) allows ten requests per project per day across all consumers. The main token activates the total. Six additional switches can bring this to seven requests per site daily. Use a single site per project. Each dimension runs at most once per UTC day under normal scheduling. Compare rolling windows using capture time. No backfill, recordings or heatmap files. The API has a 1,000-row limit without pagination. A supported group reaching that cap fails the import. Smaller groups can still be incomplete.

All new streams require live staging checks. Compare provider UI totals, dates, currency, timezones and a known row before using the data for decisions.

## Automatic access tokens

Version 0.12.3 supports optional server-side renewal. The CLI configuration check only inspects the presence of variables. Network requests happen during an actual import. A nonempty direct TOKEN always takes priority. Clear that variable when using renewal. Keep credentials outside Git, the web root and the Docker demo.

- For GA4, GSC and GOOGLEADS set CLIENT_ID, CLIENT_SECRET and REFRESH_TOKEN separately under each provider prefix and site suffix in [collection.env.example](collection.env.example). Obtain an offline grant with the appropriate read permissions through [Google OAuth](https://developers.google.com/identity/protocols/oauth2/web-server#offline). Keep the property or account ID and any required developer token. Revoked grants require new authorization.
- For eligible Shopify apps installed on stores owned by the same organization, supply SHOPLOCAL_SHOPIFY_HOST_1, SHOPLOCAL_SHOPIFY_CLIENT_ID_1 and SHOPLOCAL_SHOPIFY_CLIENT_SECRET_1. Review [Shopify client credentials eligibility](https://shopify.dev/docs/apps/build/authentication-authorization/access-tokens/client-credentials-grant). Other installations still require an externally managed access token.

The in-process cache separates site, provider, endpoint and grant. It expires one minute early and disappears when the process exits. No token database or browser authorization flow is included. Meta and Clarity still need external credential management.
