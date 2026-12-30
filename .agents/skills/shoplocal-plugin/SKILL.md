---
name: shoplocal-plugin
description: Implement, test or review ShopLocal Matomo plugin changes, data imports, schema migrations and release packages in this repository.
---

# ShopLocal plugin workflow

Read ROADMAP.md and the affected code under ShopLocal/. Resolve the upstream profile with
`(cd ShopLocal && python3 ../.agents/skills/matomo-rules/scripts/resolve_profile.py --root . Sales.php)`
using the relevant paths. Use matomo-develop for implementation and matomo-dev-review for review.

- Keep SQL scoped to the site, bind inputs, use Matomo table prefixes, and check permissions inside each widget and export. Use Twig and lang/en.json for visible text.
- For schema changes, align the clean install and a versioned Updates class. Verify an existing row survives upgrade. Check data isolation and anonymous denial.
- Validate a whole import before mutation. Test duplicates, correction, missing days and a complete day with zero rows. Treat rolling windows separately from calendar dates. Never infer sessions from aggregates.
- Run composer install followed by composer lint. Run bash start.sh and bash smoke.sh against the disposable Compose lab. Use bash package.sh and inspect the ZIP for metadata, translations, templates, license and absence of secrets. Check git diff --check.
- Review the official Matomo distribution guide before changing release metadata. Keep GitHub preview publication separate from Marketplace submission. Do not claim approval or live integration without evidence.
