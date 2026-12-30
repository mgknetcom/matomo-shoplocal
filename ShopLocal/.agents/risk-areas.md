# ShopLocal risk areas

### Sales access

Signals: `Sales.php`, `Controller.php`, `Widgets/**`, `Categories/**`, `API.php`

Who can see sales, margin, stock and buyer data, per site.

| Level | When | Expected tests and evidence |
| --- | --- | --- |
| high | An access check, widget visibility or export changes | `tests/site-access.php` passes; viewer and other-site admin are denied |

### Provider imports

Signals: `Reports.php`, `AccessToken.php`, `Ads.php`, `Clarity.php`, `Shopify*.php`, `GaDetails.php`, `SearchDetails.php`, `Collection.php`, `Commands/**`

Outbound calls, token exchange and the idempotent day-by-day import of provider data.

| Level | When | Expected tests and evidence |
| --- | --- | --- |
| high | Token handling or request code changes | `tests/token.php` and the provider fixtures in smoke.sh pass; no secret in output |
| medium | Parsing or import bookkeeping changes | `bash start.sh --test` passes, including replay checks |
