# Changelog

Each version says what changed for the site, why, how it was checked, and
the commands to run after it deploys.

## 0.1.0

The foundation: Flight installs cleanly and does nothing a visitor can see.
Nothing is stored except the data version, and no page changes.

- **Dependency notices.** Without Blockstudio 7.7.15 or later, or without
  Meta Box, Flight runs nothing and tells administrators which is missing.
- **Upgrade routine.** Flight records the version its stored data was
  brought up to and runs any upgrade steps once, in order, under a lock,
  from the post-deploy command or an administrator's wp-admin visit, never
  from activation (a deploy doesn't activate) and never on a visitor's
  request. This version has no steps yet.
- **Post-deploy command.** `wp flight deploy` runs the upgrade, prints the
  status line and fails when a dependency is missing. `wp flight status`
  prints the status line.
- **Status line.** Flight > Overview in wp-admin shows the version, stored
  data, Blockstudio, Meta Box, whether Flight is running, the environment
  (only production will count) and whether an object cache is in use.
- **Standards and checks.** PHPCS (WordPress VIP plus Human Made), PHPStan
  at level max, PHPUnit, a repository check, browser checks on a small test
  theme inside this repository, CI for all of them, and a release workflow
  that tags each new version with an installable zip.
- **Docs.** `AGENTS.md`, the README and a copy of the spec.

Checked with `composer check` (23 unit tests) and the browser checks on
WordPress 7.1.5 with Blockstudio 7.7.15 and Meta Box 5.15.7: the deploy
command, the status screen, the missing Meta Box notice, the screen closed
to signed-out visitors, and an identical front page with Flight on and off.
The PHP log stayed empty.

After deploy:

```sh
wp plugin activate freewp-flight   # first time only
wp flight deploy
```
