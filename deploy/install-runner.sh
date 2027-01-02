#!/bin/bash
# Installs Troop Tracker's XenForo runner on the forum server, once, as root:
#
#   sudo bash deploy/install-runner.sh --forum-dir /var/www/html/boards \
#       --deploy-user admin [--web-user www-data] [--php /usr/bin/php]
#
# It puts deploy/xf-runner.sh at /usr/local/sbin/troop-tracker-xf, writes its settings to
# /etc/troop-tracker-xf.conf, and adds /etc/sudoers.d/troop-tracker-xf, which lets the deploy
# user run only that script, only as the web user, and only with its five words. Run it again
# to change a setting or pick up a new version of the runner.
set -Eeuo pipefail

readonly RUNNER="/usr/local/sbin/troop-tracker-xf"
readonly CONF="/etc/troop-tracker-xf.conf"
readonly SUDOERS="/etc/sudoers.d/troop-tracker-xf"
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/xf-runner.sh"

fail() {
    echo "❌ $*" >&2
    exit 1
}

FORUM_DIR=""
DEPLOY_USER=""
WEB_USER=""
PHP_BIN="$(command -v php || true)"

while [ "$#" -gt 0 ]; do
    case "$1" in
        --forum-dir) FORUM_DIR="${2:-}"; shift 2 ;;
        --deploy-user) DEPLOY_USER="${2:-}"; shift 2 ;;
        --web-user) WEB_USER="${2:-}"; shift 2 ;;
        --php) PHP_BIN="${2:-}"; shift 2 ;;
        *) fail "Unknown option $1" ;;
    esac
done

[ "$(id -u)" = 0 ] || fail "Run this as root (sudo bash $0 ...)."
[ -n "$FORUM_DIR" ] && [ -n "$DEPLOY_USER" ] \
    || fail "Usage: sudo bash $0 --forum-dir <XenForo folder> --deploy-user <SSH user>" \
        "[--web-user <web server user>] [--php <php binary>]"
[ -f "$FORUM_DIR/cmd.php" ] && [ -f "$FORUM_DIR/src/XF.php" ] \
    || fail "$FORUM_DIR is not a XenForo folder (no cmd.php or src/XF.php)."
FORUM_DIR="$(cd "$FORUM_DIR" && pwd)"

# The web user is whoever owns the files XenForo compiled itself, unless given.
if [ -z "$WEB_USER" ]; then
    OWNED="$(find "$FORUM_DIR/internal_data" ! -user "$DEPLOY_USER" -print -quit 2>/dev/null || true)"
    [ -n "$OWNED" ] || fail "Couldn't tell the web server's user; pass --web-user (e.g. www-data)."
    WEB_USER="$(stat -c %U "$OWNED")"
fi

id "$DEPLOY_USER" >/dev/null 2>&1 || fail "There is no user $DEPLOY_USER."
id "$WEB_USER" >/dev/null 2>&1 || fail "There is no user $WEB_USER."
[ "$WEB_USER" != root ] || fail "XenForo's files belong to root; give them to the web user."
[ "$DEPLOY_USER" != "$WEB_USER" ] \
    || fail "The deploy user is the web user, so the runner isn't needed."
[ -n "$PHP_BIN" ] && [ -x "$PHP_BIN" ] || fail "PHP not found; pass --php /path/to/php."
PHP_BIN="$(readlink -f "$PHP_BIN")"
for value in "$FORUM_DIR" "$WEB_USER" "$DEPLOY_USER" "$PHP_BIN"; do
    case "$value" in
        *[!A-Za-z0-9._/@+-]*) fail "'$value' has characters the sudoers rule can't hold." ;;
    esac
done

install -o root -g root -m 0755 "$SOURCE" "$RUNNER"

umask 022
printf 'FORUM_DIR=%s\nWEB_USER=%s\nPHP_BIN=%s\n' "$FORUM_DIR" "$WEB_USER" "$PHP_BIN" > "$CONF.new"
chown root:root "$CONF.new"
chmod 0644 "$CONF.new"
mv "$CONF.new" "$CONF"

RULE="$DEPLOY_USER ALL=($WEB_USER) NOPASSWD:"
first=1
for word in preflight state install upgrade rebuild; do
    if [ "$first" = 1 ]; then first=0; else RULE="$RULE,"; fi
    RULE="$RULE $RUNNER $word"
done
TMP="$(mktemp)"
printf '# Troop Tracker forum add-on deploys (deploy/install-runner.sh)\n%s\n' "$RULE" > "$TMP"
visudo -cf "$TMP" >/dev/null || { rm -f "$TMP"; fail "The sudoers rule didn't validate."; }
install -o root -g root -m 0440 "$TMP" "$SUDOERS"
rm -f "$TMP"

echo "✅ Installed $RUNNER for $FORUM_DIR."
echo "   $DEPLOY_USER may run it as $WEB_USER, and nothing else:"
echo "   $RULE"
echo "🔎 Checking the forum's permissions..."
sudo -n -u "$WEB_USER" "$RUNNER" preflight
