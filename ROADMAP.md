# ShopLocal development plan

See [TODO.md](TODO.md) for the current collection launch checklist, implementation status and outstanding milestones through 1.0.

## Objective

Give a shop owner one local Matomo interface for traffic, sales, marketing, profitability and operations. Target zero mandatory incremental subscription fees on existing hardware. Track maintenance hours, storage, backups, electricity and source fees separately. Prefer a documented CSV fallback when a provider requires a paid connector. Never enable billing automatically.

## 0.3 — Local reporting preview

- [x] Package a Matomo plugin with a local table, a migration and a batch import command.
- [x] Render per-site sales and import status widgets. Check anonymous access and authenticated access in the demo.
- [ ] Verify a second site, read-only roles, clean installation and recovery from an independently restored backup before recommending production use.

## 0.4 — Coverage and Clarity

- [x] 0.12.1 — [Search, advertising, GA4 and Clarity breakdowns](PROVIDERS.md#additional-reports-in-0121) with missing-date checks.

- [x] Add per-site scheduler settings, restricted financial access, product and period filters, CSV export and a daily coverage ledger. Treat complete, missing, partial and failed days separately. Support corrections and explicit withdrawals.
- [x] Schedule the [Clarity dashboard export](https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-data-export-api) through Matomo tasks. Keep secrets outside the ZIP. Record the UTC window, fixed unsegmented Traffic count and result status. Respect provider quotas, flag possible truncation and never sum overlapping windows.
- [ ] Compare a local metric to the same source interval, disconnect the network and confirm history remains usable. A recording link is not an offline replay. Do not promise full session or interactive heatmap archival.

## 0.5 — Shopify as the sales authority

- [x] Add [daily Shopify observations](SHOPIFY.md#011-optional-daily-observations) and local batch history. Track remaining launch checks in [TODO](TODO.md).
- [x] Deliver a [sales preview](SHOPIFY.md) with normalized CSV, read-only order queries, per-site scheduling and a synthetic seven-day reconciliation.
- [ ] Verify a live store, historical corrections, API cost and operational recovery before production rollout.

- Start with a synthetic CSV adapter, then add read-only API ingestion. Use string identifiers scoped by shop, order and line. Track variant history, partial refunds, cancellations, checkout status and currency. Separate abandoned carts from incomplete checkouts.
- Reconcile one product over seven closed days against a control export. Require 7/7 complete days and zero unexplained differences in minor units. Test duplicate imports, two variants in one order, delayed corrections and missing days.
- Keep source rows separate from Matomo visit logs. Document retention, deletion and recovery for every new table.

## 0.6–0.7 — Acquisition and advertising

- [x] 0.7 — Meta Ads and Google Ads account spend, clicks and impressions. Live checks and campaign attribution pending.

- [x] 0.6 — GA4 and Search Console daily aggregate preview with synthetic payload tests.

- Add GA4 and Search Console, then Meta Ads and Google Ads. Evaluate Bing, TikTok, Klaviyo and social sources against actual demand and cost.
- Verify permissions, quotas, historical access and export options before each integration. Keep platform conversions distinct from confirmed orders. Report unattributed sales and reconcile spend by account, day and currency.

## 0.8 — Profit and operations

- [x] Deliver a first contribution preview with historical line allocations, currency checks and suppression on incomplete or changed inputs. Further operational and forecasting work remains open.

- Model historical costs, shipping, fees, tax, exchange rates and discounts. Suppress incomplete margins. Add channel profitability, CAC, ROAS and budgets with documented denominators.
- Capture inventory and price history before forecasting demand, lead times and reorder quantities. Backtest forecasts against later periods.

## 0.9 — Journeys and customers

- [x] 0.9.2 — Operations overview, hourly local alerts, 30-day segments and 90-day net sales and non-return baselines. Synthetic temporal holdout checks passed. Live validation remains open.

- [x] 0.9.1 — Pseudonymous order links, observed cohort sales, repeat share, days to second order and count of unmapped orders. Full lifetime and permanent churn models remain open.

- [x] Preview inventory snapshots, historical pricing, seven-day replenishment, basket counts, ordered session imports and independent transition rules. See [examples](OPERATIONS.md). Live ingestion and forecast backtesting remain open.

- Deliver basket analysis, repeat purchase intervals, cohorts, retention, CLV and churn estimates. Compare predictions against held-out periods.
- Require ordered consented events for session paths and funnels. Count the first product view once, preserve returns, distinguish immediate and later steps, and isolate unknown outcomes. Validate purchases of other products and orders without observed views.
- Never infer individual routes from aggregate reports. Require observed visibility for impressions. Suppress anomaly alerts during ingestion failures. Evaluate local recording and experiments separately if existing exports fall short.

## 1.0 — Release criteria

Maintain a report-by-report parity checklist with definitions, examples and acceptance tests. Include saved segments, alerts, assignments, follow-up measurements, exports, audit history and access controls. Validate upgrades, restore, rollback, quota exhaustion and interrupted imports. Compare two closed weeks and a month-end before retiring any existing workflow. Publish compatibility, unresolved gaps and operating costs. Keep optional local AI and MCP access behind explicit permissions.
