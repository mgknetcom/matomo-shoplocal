# ShopLocal plugin

This directory is the Matomo plugin root. Follow the repository instructions in ../AGENTS.md and
../.agents/skills/shoplocal-plugin/SKILL.md. This file only declares the plugin profile that the
Matomo skills (matomo-develop, matomo-dev-review, matomo-ci-review) read. It does not ship in the
release ZIP.

## Agent skill profile

The PHP and Matomo envelope comes from plugin.json.

```matomo-skills
rules:
  - .agents/matomo-rules.md

risk_areas:
  - .agents/risk-areas.md
```
