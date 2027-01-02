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

# Runs a command as XF_USER when it is set, otherwise as this user.
run_as_xf() {
    if [ -n "${XF_USER:-}" ]; then
        sudo -n -u "$XF_USER" "$@"
    else
        "$@"
    fi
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

# XenForo compiles templates into internal_data/code_cache. Files the forum compiled itself
# belong to the web server's user, and a rebuild or upgrade has to overwrite them, so XenForo's
# commands run as that user. FORUM_WEB_USER names it; otherwise it's the owner of the first
# cache file this user can't write.
CACHE_DIR="$FORUM_DIR/internal_data/code_cache"
XF_USER="${FORUM_WEB_USER:-}"
if [ -z "$XF_USER" ] && [ -d "$CACHE_DIR" ]; then
    BLOCKED="$(find "$CACHE_DIR" ! -writable -print -quit)"
    if [ -n "$BLOCKED" ]; then
        XF_USER="$(stat -c %U "$BLOCKED")"
    fi
fi
if [ "$XF_USER" = "$(id -un)" ]; then
    XF_USER=""
fi
if [ -n "$XF_USER" ]; then
    sudo -n -u "$XF_USER" true 2>/dev/null \
        || fail "XenForo's cache files belong to $XF_USER, and $(id -un) can't run commands as" \
            "$XF_USER with sudo. Allow it (sudo without a password), or make" \
            "$CACHE_DIR writable by $(id -un). Nothing was changed."
    echo "👤 Running XenForo's commands as $XF_USER, who owns its cache files."
fi
if [ -d "$CACHE_DIR" ]; then
    BLOCKED="$(run_as_xf find "$CACHE_DIR" ! -writable -print -quit)"
    [ -z "$BLOCKED" ] || fail "${XF_USER:-$(id -un)} can't write $BLOCKED, which XenForo" \
        "rewrites when it rebuilds the add-on. Fix its owner or permissions. Nothing was changed."
fi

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

if ! ACTION="$("$PHP" "$REPO_DIR/deploy/addon-state.php" "$FORUM_DIR" "$ADDON_ID")"; then
    restore_files
    fail "Couldn't work out whether to install or upgrade the add-on. Nothing was changed."
fi

echo "⚙️ Running xf:addon-$ACTION"
cd "$FORUM_DIR"
if ! run_as_xf "$PHP" cmd.php "xf:addon-$ACTION" "$ADDON_ID" --no-interaction; then
    if [ "$ACTION" = "rebuild" ]; then
        # A rebuild changes nothing that the old files can't read, so going back is safe.
        restore_files
        fail "xf:addon-rebuild failed. The previous add-on files are back in place."
    fi
    # A half-run install or upgrade can only be finished with the new files.
    fail "xf:addon-$ACTION failed. The new files are in place; finish it in the forum's" \
        "Admin > Add-ons, or run: php cmd.php xf:addon-$ACTION $ADDON_ID"
fi

rm -rf "$OLD_DIR"

VERSION="$("$PHP" -r 'echo json_decode(file_get_contents($argv[1]))->version_string;' \
    "$LIVE_DIR/addon.json")"
echo "✅ Troop Tracker add-on $VERSION is live ($ACTION)."
