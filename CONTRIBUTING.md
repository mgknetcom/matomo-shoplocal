# Contributing

Start with the [roadmap](ROADMAP.md). Open an issue describing the use case, expected result and a synthetic example. For a new connector include the provider documentation, permissions, quotas, cost and offline limitations.

Use a separate branch. Run bash start.sh and bash smoke.sh against the disposable demo. Include tests and update documentation for changed behavior. For schema changes include both fresh installation and upgrade paths. Describe how to recover from a failed migration.

Never submit secrets, live customer data, real exports or database dumps. Report sensitive issues privately to the maintainers. Contributions are licensed under GPL-3.0-or-later.

## Matomo conventions and agent skills

Run git submodule update --init to fetch the pinned [Matomo agent skills](https://github.com/matomo-org/matomo-agent-skills). The links under .agents/skills expose matomo-develop, matomo-rules, matomo-dev-review and matomo-ci-review. The repository also contains a [ShopLocal workflow](.agents/skills/shoplocal-plugin/SKILL.md). These development aids are optional and excluded from the plugin ZIP.

Run composer install and composer lint to use the official Matomo PHP coding standard. Run bash start.sh and bash smoke.sh in an isolated checkout. The plugin root is ShopLocal/. Review [Matomo distribution requirements](https://developer.matomo.org/guides/distributing-your-plugin) before proposing a release.
