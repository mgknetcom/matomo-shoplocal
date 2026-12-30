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

Use a secret manager to set environment variables for the CLI and scheduler. Replace suffix 1 with the numeric site ID. Supply valid short-lived access tokens and manage refresh outside this plugin. The plugin does not request write permissions. Verify access, consent and quotas for the account before enabling.

| Source | ID variable | Token variable | OAuth scope |
|---|---|---|---|
| ga4 | SHOPLOCAL_GA4_ID_1 (numeric property ID) | SHOPLOCAL_GA4_TOKEN_1 | analytics.readonly |
| gsc | SHOPLOCAL_GSC_ID_1 (exact property, e.g. sc-domain:example.org) | SHOPLOCAL_GSC_TOKEN_1 | webmasters.readonly |

Run php console shoplocal:report 1 ga4 YYYY-MM-DD --api with a closed date. For daily scheduling set SHOPLOCAL_GA4_ENABLED_1 or SHOPLOCAL_GSC_ENABLED_1 to 1. Each enabled source requests one date four days behind UTC to allow processing time. Use the command to backfill or revise history. Each source retains its own calendar. Do not silently align GA4 property dates with Search Console Pacific dates.

[GA4 runReport](https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport) requests sessions and screenPageViews. Sampled or thresholded responses are rejected. [Search Console](https://developers.google.com/webmaster-tools/v3/searchanalytics/query) requests final web totals, clicks, impressions and average position. CTR is computed from counts. This preview does not reconstruct individual sessions or query/page breakdowns. Synthetic payloads have been tested. Live access and reconciliation are pending.
