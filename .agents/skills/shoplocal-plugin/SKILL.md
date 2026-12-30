---
name: shoplocal-plugin
description: Implement, test or review ShopLocal Matomo plugin changes, data imports, schema migrations and release packages in this repository.
---

# ShopLocal plugin workflow

Read AGENTS.md, ROADMAP.md, the current TODO.md checkpoint and the affected code under ShopLocal/. Resolve the upstream profile with
`(cd ShopLocal && python3 ../.agents/skills/matomo-rules/scripts/resolve_profile.py --root . Sales.php)`
using the relevant paths, or `--worktree` for uncommitted changes. Use matomo-develop for implementation and matomo-dev-review for review.

- Keep SQL scoped to the site, bind inputs, use Matomo table prefixes, and check permissions inside each widget and export. Use Twig and lang/en.json for visible text.
- For schema changes, align the clean install and a versioned Updates class. Verify an existing row survives upgrade. Check data isolation and anonymous denial.
- Validate a whole import before mutation. Test duplicates, correction, missing days and a complete day with zero rows. Treat rolling windows separately from calendar dates. Never infer sessions from aggregates.
- Review the official Matomo distribution guide before changing release metadata. Keep GitHub preview publication separate from Marketplace submission. Do not claim approval or live integration without evidence.

## Verification

Run these from the repository root. CI (.github/workflows/checks.yml) runs the whitespace check, lint, both package builds (uploaded as the plugin-zips artifact), `bash start.sh --test` and the synthetic lab on every push and pull request.

| Step | Command | Notes |
| --- | --- | --- |
| Coding standard | `composer install` then `composer lint` | phpcs with the Matomo standard over ShopLocal and the MatomoHide submodule |
| PHPUnit | `./console tests:run ShopLocal` from a Matomo 6 git checkout (not the Docker image, which has no tests/) with `composer install`, `[database_tests]` in config/config.ini.php and ShopLocal/ linked into plugins/ | Unit and integration tests in ShopLocal/tests. CI (.github/workflows/matomo-tests.yml) runs them with matomo-org/github-action-tests against 6.0.1 and 6.x-dev on PHP 8.1 and 8.5. Unit tests cover pure parsing and validation; integration tests cover install() and site-admin access to sales. |
| Smoke instance | `bash start.sh --test` | Provisions Matomo 6.0.1 and MariaDB on 127.0.0.1:18766, copies ShopLocal/ into the container, runs migrations, then runs smoke.sh. Needs Docker Compose v2, OpenSSL and Python 3 (`PYTHON=python` if needed). |
| Rerun checks | `bash smoke.sh` | Only against the running smoke instance. Rerun start.sh first after editing ShopLocal/, because the container holds a copy of the plugin. |
| Synthetic lab | `bash lab.sh start`, `bash lab.sh run`, `bash lab.sh check` | Separate project shoplocal-synthetic on port 18767 with the hourly collector. `status` and `stop` are also available. |
| Package | `bash package.sh` | Writes dist/ShopLocal-<version>.zip from plugin.json, tests the archive and fails if tests, agent files, .env, CSV, SQL or anything outside the plugin folder got in. `bash package.sh MatomoHide` builds the submodule plugin. |
| Whitespace | `git diff --check` | |

Smoke checks are PHP scripts in tests/ piped into the container, plus check_widget.py for anonymous denial. Add a new check as a tests/*.php script and call it from smoke.sh. Put pure logic tests in ShopLocal/tests/Unit/*Test.php (PHPUnit TestCase) and database or access tests in ShopLocal/tests/Integration/*Test.php (IntegrationTestCase with FakeAccess), both with `@group ShopLocal`. Start from `./console generate:test`. Keep fixtures synthetic and the tests offline.

After packaging, inspect the ZIP with `unzip -l dist/ShopLocal-<version>.zip`. It must contain plugin.json, LICENSE, README.md, lang/, templates/ and PHP sources only, and no .env, tokens, exports or lab files. Do not stop or recreate a Compose stack that another agent may be using. See AGENTS.md for a separate project name and port.

Report each command you ran with its result, any you skipped, and whether provider behavior was checked only against local fixtures.

## Matomo references

- Security: https://developer.matomo.org/guides/security-in-piwik
- PHP tests (`./console generate:test`, `./console tests:run ShopLocal`): https://developer.matomo.org/guides/tests-php
- Tests as a GitHub Action (`./console generate:test-action`): https://developer.matomo.org/guides/tests-github
- Marketplace requirements: https://developer.matomo.org/guides/distributing-your-plugin

Outbound provider requests go through `Reports::send()` (Matomo `Http`), never raw curl. The plugin-local Matomo rules (LOCAL-01..06) and risk areas live in ShopLocal/AGENTS.md and ShopLocal/.agents/.
