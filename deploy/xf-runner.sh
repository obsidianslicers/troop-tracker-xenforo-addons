#!/bin/bash
# Troop Tracker's XenForo runner. Installed by deploy/install-runner.sh as
# /usr/local/sbin/troop-tracker-xf (root-owned), and run by the deploy user as the web server's
# user through one sudoers rule that allows only this script with these exact words:
#
#   preflight   check the web user can read the forum and write the folders XenForo rewrites
#   state       print install, upgrade or rebuild for the add-on files now in place
#   install | upgrade | rebuild
#               run that XenForo command for ObsidianSlicers/TroopTracker, nothing else
#
# The forum folder, web user and PHP binary come from /etc/troop-tracker-xf.conf, which only
# root can change, so the deploy user can't point it at anything else.
set -Eeuo pipefail
umask 002

readonly CONF="/etc/troop-tracker-xf.conf"
readonly ADDON_ID="ObsidianSlicers/TroopTracker"

fail() {
    echo "❌ $*" >&2
    exit 1
}

[ -f "$CONF" ] || fail "$CONF is missing. Run deploy/install-runner.sh as root."
[ "$(stat -c %u "$CONF")" = "0" ] || fail "$CONF must belong to root."
[ -z "$(find "$CONF" -perm /022)" ] || fail "$CONF must not be writable by anyone but root."

FORUM_DIR=""
WEB_USER=""
PHP_BIN=""
while IFS='=' read -r key value; do
    case "$key" in
        FORUM_DIR) FORUM_DIR="$value" ;;
        WEB_USER) WEB_USER="$value" ;;
        PHP_BIN) PHP_BIN="$value" ;;
        '' | '#'*) ;;
        *) fail "$CONF has an unknown setting: $key" ;;
    esac
done < "$CONF"

[ -n "$FORUM_DIR" ] && [ -n "$WEB_USER" ] && [ -n "$PHP_BIN" ] \
    || fail "$CONF needs FORUM_DIR, WEB_USER and PHP_BIN."
[ "$(id -un)" = "$WEB_USER" ] \
    || fail "Run this as $WEB_USER: sudo -n -u $WEB_USER $0 $*"
[ -x "$PHP_BIN" ] || fail "$PHP_BIN is not an executable PHP."
[ -f "$FORUM_DIR/cmd.php" ] && [ -f "$FORUM_DIR/src/XF.php" ] \
    || fail "$FORUM_DIR is not a XenForo folder (no cmd.php or src/XF.php)."

[ "$#" -eq 1 ] || fail "Usage: $0 preflight|state|install|upgrade|rebuild"
cd "$FORUM_DIR"

preflight() {
    local problems=0 dir blocked

    for dir in internal_data data; do
        if [ ! -d "$dir" ]; then
            continue
        fi
        blocked="$(find "$dir" ! -writable -print -quit 2>/dev/null || true)"
        if [ -n "$blocked" ] || [ ! -w "$dir" ]; then
            echo "❌ $WEB_USER can't write ${blocked:-$dir}, which XenForo rewrites." >&2
            problems=1
        fi
    done

    if [ -d "src/addons/$ADDON_ID" ]; then
        blocked="$(find "src/addons/$ADDON_ID" ! -readable -print -quit 2>/dev/null || true)"
        if [ -n "$blocked" ]; then
            echo "❌ $WEB_USER can't read $blocked." >&2
            problems=1
        fi
    fi

    [ "$problems" = 0 ] || fail "Fix the owner or permissions above (for example" \
        "chown -R $WEB_USER internal_data data). Nothing was changed."
    echo "✅ $WEB_USER can run XenForo's add-on commands in $FORUM_DIR."
}

state() {
    "$PHP_BIN" -d display_errors=stderr -r '
        require $argv[1] . "/src/XF.php";
        \XF::start($argv[1]);
        $app = \XF::setupApp("XF\Cli\App");
        $addon = $app->addOnManager()->getById($argv[2]);
        if (!$addon) {
            fwrite(STDERR, "XenForo cannot find the add-on $argv[2] in src/addons.\n");
            exit(1);
        }
        if (!$addon->isInstalled()) {
            echo "install";
        } elseif ($addon->canUpgrade()) {
            echo "upgrade";
        } elseif ($addon->canRebuild()) {
            echo "rebuild";
        } else {
            fwrite(STDERR, "The add-on files are older than the installed version;"
                . " bump version_id in addon.json.\n");
            exit(1);
        }
    ' "$FORUM_DIR" "$ADDON_ID"
}

case "$1" in
    preflight) preflight ;;
    state) state ;;
    install | upgrade | rebuild)
        exec "$PHP_BIN" cmd.php "xf:addon-$1" "$ADDON_ID" --no-interaction ;;
    *) fail "Usage: $0 preflight|state|install|upgrade|rebuild" ;;
esac
