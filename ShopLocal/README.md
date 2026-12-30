# ShopLocal

## Description

Import daily product snapshots from a trusted local operator, inspect coverage and export filtered sales. Site administrators can access financial reports. Optionally collect rolling Microsoft Clarity Traffic counts. Each site needs its own token in the scheduler environment. No tracking script is included.

## Collection setup

Read the [launch checklist](https://github.com/mgknetcom/matomo-shoplocal/blob/main/TODO.md) before enabling a source. Run php console shoplocal:collect 1 from the Matomo root as the scheduler user to inspect configuration without network access. The ZIP contains no credentials.

## FAQ

### Does the plugin import full Clarity recordings?

No. It stores session counts, selected numeric aggregates and collection status. The history widget remains readable offline.

### Where are the instructions?

See the [installation and import guide](https://github.com/mgknetcom/matomo-shoplocal#readme). Test upgrades on a backup before using real data.
