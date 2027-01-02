#!/bin/bash
# Puts the add-on in this clone onto a XenForo forum and installs, upgrades or rebuilds it.
# Usage: deploy/deploy.sh <forum dir>     (the folder that holds XenForo's cmd.php)
# Set PHP to use a PHP binary other than the one on the PATH.
set -Eeuo pipefail
umask 002

ADDON_ID="ObsidianSlicers/TroopTracker"
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SOURCE_DIR="$REPO_DIR/TroopTracker"
FORUM_DIR="${1:-}"
PHP="${PHP:-$(command -v php || true)}"

fail() {
    echo "❌ $*"
    exit 1
}

[ -n "$FORUM_DIR" ] || fail "Usage: deploy/deploy.sh <forum dir>"
[ -n "$PHP" ] || fail "PHP isn't installed or isn't on the PATH."
[ -f "$FORUM_DIR/cmd.php" ] && [ -f "$FORUM_DIR/src/XF.php" ] \
    || fail "$FORUM_DIR is not a XenForo folder (no cmd.php or src/XF.php)."

FORUM_DIR="$(cd "$FORUM_DIR" && pwd)"
VENDOR_DIR="$FORUM_DIR/src/addons/ObsidianSlicers"
LIVE_DIR="$VENDOR_DIR/TroopTracker"
# Staging sits outside src/addons, where XenForo would list it as a broken add-on.
STAGE_DIR="$FORUM_DIR/internal_data/troop-tracker-deploy"
NEW_DIR="$STAGE_DIR/new"
OLD_DIR="$STAGE_DIR/previous"

# One deploy at a time.
exec 9>"$REPO_DIR/.deploy.lock"
flock -n 9 || fail "Another forum add-on deploy is already running."

echo "🔎 Checking the add-on before it goes live..."
"$PHP" -r 'json_decode(file_get_contents($argv[1]), false, 512, JSON_THROW_ON_ERROR);' \
    "$SOURCE_DIR/addon.json" || fail "addon.json is not valid JSON."
while IFS= read -r -d '' file; do
    "$PHP" -l "$file" >/dev/null || fail "PHP syntax error in ${file#"$REPO_DIR"/}"
done < <(find "$SOURCE_DIR" -name '*.php' -not -path '*/_output/*' -print0)

# Permissions preflight: everything the deploy will need is checked before anything changes.
# XenForo rewrites its compiled templates in internal_data/code_cache on every install, upgrade
# and rebuild, and the ones the forum compiled itself belong to the web server's user. When this
# user can't write them, XenForo's commands go through the runner (deploy/install-runner.sh),
# which root installs and which only runs the add-on's own commands as the web user.
RUNNER="/usr/local/sbin/troop-tracker-xf"
RUNNER_CONF="/etc/troop-tracker-xf.conf"
WEB_USER=""
echo "🔐 Checking permissions..."

can_write_tree() {
    [ ! -e "$1" ] || [ -z "$(find "$1" -type d ! -writable -print -quit 2>/dev/null)" ]
}
nearest_dir() {
    local dir="$1"
    while [ ! -d "$dir" ]; do dir="$(dirname "$dir")"; done
    echo "$dir"
}
for dir in "$VENDOR_DIR" "$STAGE_DIR"; do
    [ -w "$(nearest_dir "$dir")" ] || fail "$(id -un) can't write $(nearest_dir "$dir")," \
        "where the deploy puts the add-on's files. Nothing was changed."
done
can_write_tree "$LIVE_DIR" && can_write_tree "$STAGE_DIR" \
    || fail "$(id -un) can't replace the add-on folder $LIVE_DIR (or $STAGE_DIR);" \
        "give it back to $(id -un). Nothing was changed."

if [ -x "$RUNNER" ] && [ -f "$RUNNER_CONF" ]; then
    WEB_USER="$(sed -n 's/^WEB_USER=//p' "$RUNNER_CONF")"
    RUNNER_FORUM="$(sed -n 's/^FORUM_DIR=//p' "$RUNNER_CONF")"
    [ "$RUNNER_FORUM" = "$FORUM_DIR" ] || fail "The runner is set up for $RUNNER_FORUM," \
        "not $FORUM_DIR. Run deploy/install-runner.sh again. Nothing was changed."
    sudo -n -u "$WEB_USER" "$RUNNER" preflight \
        || fail "The runner's check as $WEB_USER failed (see above). If sudo asked for a" \
            "password, run deploy/install-runner.sh again. Nothing was changed."
else
    CACHE_DIR="$FORUM_DIR/internal_data/code_cache"
    BLOCKED=""
    if [ -d "$CACHE_DIR" ]; then
        BLOCKED="$(find "$CACHE_DIR" ! -writable -print -quit 2>/dev/null || true)"
    fi
    [ -z "$BLOCKED" ] || fail "$(id -un) can't write $BLOCKED, which XenForo rewrites," \
        "and it belongs to $(stat -c %U "$BLOCKED"). Install the runner once, as root:" \
        "sudo bash $REPO_DIR/deploy/install-runner.sh --forum-dir $FORUM_DIR --deploy-user $(id -un)." \
        "Nothing was changed."
    echo "✅ $(id -un) can run XenForo's add-on commands itself."
fi

# XenForo's add-on commands, through the runner when there is one.
xf() {
    if [ -n "$WEB_USER" ]; then
        sudo -n -u "$WEB_USER" "$RUNNER" "$1"
    elif [ "$1" = state ]; then
        "$PHP" "$REPO_DIR/deploy/addon-state.php" "$FORUM_DIR" "$ADDON_ID"
    else
        (cd "$FORUM_DIR" && "$PHP" cmd.php "xf:addon-$1" "$ADDON_ID" --no-interaction)
    fi
}

echo "📦 Copying the add-on into $LIVE_DIR"
mkdir -p "$VENDOR_DIR" "$STAGE_DIR"
rm -rf "$NEW_DIR" "$OLD_DIR"
cp -R "$SOURCE_DIR" "$NEW_DIR"
# Development output and release zips don't belong on a live forum.
rm -rf "$NEW_DIR/_output" "$NEW_DIR/_releases" "$NEW_DIR/_build"

# Swap folders rather than copy over the live one, so files removed from the add-on go too.
if [ -d "$LIVE_DIR" ]; then
    mv "$LIVE_DIR" "$OLD_DIR"
fi
mv "$NEW_DIR" "$LIVE_DIR"

restore_files() {
    echo "🔄 Putting the previous add-on files back."
    rm -rf "$LIVE_DIR"
    if [ -d "$OLD_DIR" ]; then
        mv "$OLD_DIR" "$LIVE_DIR"
    fi
}

if ! ACTION="$(xf state)"; then
    restore_files
    fail "Couldn't work out whether to install or upgrade the add-on. Nothing was changed."
fi

echo "⚙️ Running xf:addon-$ACTION${WEB_USER:+ as $WEB_USER}"
if ! xf "$ACTION"; then
    if [ "$ACTION" = "rebuild" ]; then
        # A rebuild changes nothing that the old files can't read, so going back is safe.
        restore_files
        fail "xf:addon-rebuild failed. The previous add-on files are back in place."
    fi
    # A half-run install or upgrade can only be finished with the new files.
    fail "xf:addon-$ACTION failed. The new files are in place; finish it in the forum's" \
        "Admin > Add-ons (Rebuild or Upgrade from its menu)."
fi

rm -rf "$OLD_DIR"

VERSION="$("$PHP" -r 'echo json_decode(file_get_contents($argv[1]))->version_string;' \
    "$LIVE_DIR/addon.json")"
echo "✅ Troop Tracker add-on $VERSION is live ($ACTION)."
