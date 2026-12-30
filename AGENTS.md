# ShopLocal development

Keep the plugin and public documentation in English. ShopLocal/ is the Matomo plugin root. The repository root contains the Docker lab, build tools and developer instructions. Never include these tools in the plugin ZIP.

Use .agents/skills/shoplocal-plugin/SKILL.md for implementation and verification. The four upstream Matomo skills are pinned under tools/matomo-agent-skills. Initialize them with git submodule update --init. Resolve the Matomo profile from ShopLocal/, using paths relative to that directory. Use the local Compose lab for this standalone repository.

Treat sales as site-admin data. Use synthetic data for tests. Keep real tokens, exports, dumps and private URLs out of source control, logs and release packages. Report which checks ran and distinguish local fixtures from live provider tests.
