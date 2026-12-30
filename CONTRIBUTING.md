# Contributing

Start with the [roadmap](ROADMAP.md). Open an issue describing the use case, expected result and a synthetic example. For a new connector include the provider documentation, permissions, quotas, cost and offline limitations.

Use a separate branch. Run bash start.sh and bash smoke.sh against the disposable demo. Include tests and update documentation for changed behavior. For schema changes include both fresh installation and upgrade paths. Describe how to recover from a failed migration.

Never submit secrets, live customer data, real exports or database dumps. Report sensitive issues privately to the maintainers. Contributions are licensed under GPL-3.0-or-later.
