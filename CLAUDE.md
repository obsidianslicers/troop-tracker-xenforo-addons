# Troop Tracker XenForo Add-on — Agent Reference

The XenForo add-on `ObsidianSlicers/TroopTracker` (in `TroopTracker/`) that connects a forum to
[Troop Tracker](https://github.com/obsidianslicers/trooper-tracker). `deploy/` holds the forum
deploy and release scripts, `.github/workflows/` the workflows that run them.

This is the one instruction file for every coding agent (Claude Code, Codex, Copilot, ...) and for
people. `AGENTS.md` only points here: change this file, not that one.

---

## Update the docs with every change

**Every change checks the docs, and updates them in the same pull request.** `README.md` is the
add-on's documentation: garrison admins install, set up and upgrade from it, and Troop Tracker
developers read its endpoint reference. Before calling a change done, read through it and fix
anything the change made wrong or left out. No exceptions for "small" changes.

Check in particular:

- **Version:** the `Version:` line at the top and the zip name under Installation match
  `version_string` in `TroopTracker/addon.json`.
- **File Structure:** every PHP class in `TroopTracker/` and every `_data` file the tree names,
  with a one-line description. Add new files, drop removed ones.
- **Endpoints Reference and API Scopes:** a new, changed or removed endpoint, parameter, response
  field, error, scope or key requirement (API key, super user key, `XF-Api-User`).
- **Registering Routes:** matches `_data/routes.xml`.
- **Setup and feature sections:** a new or renamed option, admin page, widget, BB code, cron entry
  or default, with the version that brought it, using the names the admin panel shows.
- **Upgrade notes:** anything an admin must do by hand after upgrading (delete a folder, clear an
  edit, rebuild styles).
- **Automatic Deploy:** a change to `deploy/` or `.github/workflows/`, including new secrets,
  variables or server setup.
- **Troop Tracker's side:** when the change needs a tracker change or a minimum tracker/plugin
  version, say so in the README, and update the tracker's own docs in
  `obsidianslicers/trooper-tracker` (`tracker-app/plugins/xenforo/README.md`, `docs/XENFORO_OAUTH.md`)
  in a matching PR.

If nothing needed updating, say so in the PR description ("Docs: checked, no changes needed").

---

## Versions and releases

- Raise `version_id` and `version_string` in `addon.json` for any change other garrisons should
  install (`php cmd.php xf-addon:bump-version ObsidianSlicers/TroopTracker`). Merging to `main`
  deploys to the forum and, on a new version, publishes the release zip (README: Automatic Deploy).
- `_data/*.xml` is XenForo's export of the add-on's data. Change it through the admin panel and
  `php cmd.php xf-dev:export --addon "ObsidianSlicers/TroopTracker"` where you can; hand edits
  must stay valid XML that XenForo imports.

---

## Git and pull requests

- Branch from `main` and open the PR against `main`; don't stack PRs.
- Commit and PR titles: `<type>: <short all lower case message>` (`feature`, `fix`, `docs`,
  `chore`, ...), as in the tracker repo. PRs are squash-merged, so the PR title becomes the commit.
