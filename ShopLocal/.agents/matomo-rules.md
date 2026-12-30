---
set: local
title: ShopLocal
applies: ["**/*.php", "templates/**", "lang/**", "plugin.json"]
---

### LOCAL-01 · Sales data is site-admin data
`release` `blocking` `locked`

Every API method, controller action, widget, report and export that reads sales, orders, costs, margins, stock or buyer data checks admin access for the requested idSite (through `Sales::period()` or `Piwik::checkUserHasAdminAccess`). Widgets that show such data also hide themselves from non-admins in `configure()`. View access is enough only for traffic data that the README documents as viewer-visible.

Check: `git diff <range> -- '*.php' | grep -nE '^\+.*checkUserHasViewAccess'`

### LOCAL-02 · Provider credentials stay server-side
`release` `blocking` `locked`

Tokens, client secrets and refresh tokens come only from server environment variables read through `Reports::config()` or `AccessToken`. They are never stored in plugin settings, the database, exports, logs, exception messages or the release ZIP.

### LOCAL-03 · Outbound requests go through Reports::send
`release` `major` `locked`

Provider calls use `Reports::send()` (Matomo `Http::sendHttpRequestBy`), so Matomo's proxy settings and host blocklist apply, redirects are not followed and error details stay out of logs. Hosts are fixed provider hosts or validated against a strict pattern before the call.

Check: `git diff <range> -- '*.php' | grep -nE '^\+.*(curl_init|file_get_contents\(.https?:|fsockopen)'`

### LOCAL-04 · Imports are idempotent per site and day
`release` `major`

Replaying the same batch, feed or provider day must leave the same rows. A failed or partial import never replaces complete data for that site and day, and every write is scoped by idsite.

### LOCAL-05 · Stable identifiers
`release` `major`

The plugin name, PHP namespace, table names, settings keys, translation keys and `shoplocal:*` console commands do not change without an update class and a release note, because installed sites depend on them.

### LOCAL-06 · Synthetic checks for every behaviour change
`process` `minor`

A behaviour change adds or updates a synthetic check under the repository's tests/ (wired into smoke.sh) or ShopLocal/tests, and the report states which checks ran. No live provider calls in tests.
