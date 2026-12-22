# Security policy

## Reporting a vulnerability

Please report security problems privately, through GitHub's form:
[Report a vulnerability](https://github.com/webmultipliers/freewp-flight/security/advisories/new).
Don't open a public issue, pull request or discussion for one.

Say what an attacker can do, on which version, and how to reproduce it.
You'll hear back within a week. A fix ships as a new release, and the
advisory is published once sites have had time to update.

## Supported versions

Only the latest release gets security fixes. Flight is released often and
every release keeps stored data compatible with the one before it, so
updating is the fix. That includes the copy of Blockstudio inside
`freewp-flight-bundled.zip`, which is updated only by a Flight release.
Sites that installed 0.30.0 or later are offered it on the Plugins screen.

## What is in scope

Flight's own code in this repository, in particular what answers
visitors who aren't signed in:

- the zone block's open functions in `blocks/zone/rpc.php`: `decide` (what
  each zone shows), `count` (impressions and clicks) and `read` (sponsor
  preview links);
- what a decision answers (`inc/decisions/`), which must be the creative that
  won and never what else could show, a tier, a weight, a date or a goal;
- the tokens that let a showing be counted (`inc/tokens/`), which must be
  impossible to make up, change or count twice;
- the record types' REST routes, which must stay administrators-only
  (`inc/records/`);
- custom creatives, whose HTML must be reduced to the allowed blocks and
  tags (`inc/creative/custom/`, `cleanCopy()` in `blocks/zone/zone.view.js`);
- the abilities (`inc/abilities/`), which must check permissions and input.

Out of scope: Blockstudio and WordPress themselves (report those to their
projects; when a fixed Blockstudio is out and the bundled download still
carries an older one, do tell us), a site's own theme, and anything that needs an administrator's
account to begin with.
