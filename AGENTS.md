# ShopLocal development

Keep the plugin and public documentation in English. ShopLocal/ is the Matomo plugin root. The repository root contains the Docker lab, build tools and developer instructions. Never include these tools in the plugin ZIP.

Use .agents/skills/shoplocal-plugin/SKILL.md for implementation and verification. The four upstream Matomo skills are pinned under tools/matomo-agent-skills. Initialize them with git submodule update --init. Resolve the Matomo profile from ShopLocal/, using paths relative to that directory. Use the local Compose lab for this standalone repository.

Treat sales as site-admin data. Use synthetic data for tests. Keep real tokens, exports, dumps and private URLs out of source control, logs and release packages. Report which checks ran and distinguish local fixtures from live provider tests.

## Working alongside other agents

Several agents may edit this checkout at the same time. CLAUDE.md imports this file and .claude/skills links to .agents/skills, so every agent reads the same rules.

- Run git status before you start and before you commit. Treat changes you did not make as someone else's work in progress.
- Re-read a file right before editing it. Make targeted edits. Do not reformat, reorder or rewrap code or documents you are not changing.
- Never run git reset, git stash, git checkout or git restore on files you did not change, and never git clean. Do not rewrite pushed history or force-push.
- Commit only your own files, staged by path rather than with git add -A. Keep each commit to one change and describe the behavior in the message, as the existing history does. Commit or push only when asked.
- Keep the plugin name ShopLocal, the namespace Piwik\Plugins\ShopLocal, table names, settings keys and console command names stable unless the task is that rename. A rename also needs an Updates class.
- Bump the version in plugin.json only as part of a release or a schema change. Coordinate it with the TODO.md checkpoint for that version.
- Record finished work, open questions and evidence in TODO.md under the current checkpoint. Do not tick an item without the check that proves it.
- The Compose lab is shared. The smoke instance uses project shoplocal on port 18766, and lab.sh uses shoplocal-synthetic on port 18767. Do not stop, recreate or wipe a stack another agent may be using. For a parallel run, use your own project and port, for example COMPOSE_PROJECT_NAME=shoplocal-yourname SHOPLOCAL_LAB_PORT=18780 bash start.sh --test.
- Do not update the tools/matomo-agent-skills or MatomoHide submodule pins or edit files inside them in passing. Make a pin update its own commit. Change MatomoHide in https://github.com/mgknetcom/matomo-hide, then bump the pin here.
