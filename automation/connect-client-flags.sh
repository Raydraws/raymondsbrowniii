#!/usr/bin/env bash
# Connect a client's member home to the Studio Desk feature switches.
# Usage:  bash connect-client-flags.sh <client folder name, e.g. amber> <desk site number>
# Copy the client's site key in the Desk first (the script reads it from your clipboard, never prints it).
# It FIRST fetches the client's current list and shows it to you, and only switches the client on after you type yes.
# Safe to run twice. Disconnect any time by deleting <bridge>/amber-engine/clients/<client>/flags.php.
set -e
CL="${1:-}"; SITE="${2:-}"
case "$CL" in ''|*[!a-z0-9_-]*) echo "Usage: bash $0 <client folder, e.g. amber> <desk site number>"; exit 1;; esac
case "$SITE" in ''|*[!0-9]*) echo "Usage: bash $0 <client folder, e.g. amber> <desk site number>"; exit 1;; esac
KEY="$(pbpaste | tr -d '[:space:]')"; printf '%s' "$KEY" | grep -Eq '^[0-9a-f]{48}$' || { echo "Clipboard does not hold a 48-character site key. Copy it from the Desk first."; exit 1; }
DESK="${DESK_URL:-https://designbyraybrown.com/index.php?option=com_ajax&plugin=dbrbdesk&group=system&format=raw}"
CD="~/amber-engine/clients/$CL"; [ "$CL" = amber ] && CD="~/amber-engine" # Amber is the engine root itself, not a clients/ folder
SSH(){ ssh -o ConnectTimeout=20 -o ServerAliveInterval=10 -o BatchMode=yes rsb3b "$@"; }
retry(){ local n=0; until "$@"; do n=$((n+1)); [ "$n" -ge 4 ] && return 1; echo "  (connection hiccup, retry $n)"; sleep $((n*4)); done; }
SSH "test -d $CD" || { echo "No client folder $CD on the bridge. (Checked: it must exist before it can be connected.)"; exit 1; }
SSH "test -f ~/amber-engine/web/rsb_flags.php && grep -q rsb_flags ~/amber-engine/web/member.php" || { echo "The bridge does not have the switch-aware member page yet. Run the Engine files workflow (apply) first."; exit 1; }
T=$(date +%Y%m%d-%H%M%S)
echo "1/3 fetching $CL's current list from the Desk (nothing is switched on yet)"
printf '<?php return ["flags_url"=>"%s","flags_site"=>%s,"flags_secret"=>"%s"];\n' "$DESK" "$SITE" "$KEY" \
  | SSH "umask 077; rm -rf ~/.flagtest-$T && mkdir -p ~/.flagtest-$T/data && cat > ~/.flagtest-$T/flags.php && php -l ~/.flagtest-$T/flags.php >/dev/null"
LIST=$(retry SSH "cd ~/.flagtest-$T && php -r 'define(\"AM_CLIENT_DIR\",getcwd()); require \"\$_SERVER[HOME]/amber-engine/web/rsb_flags.php\"; \$f=rf_features(); if(\$f===null){echo \"NULL\";exit;} foreach(\$f as \$k=>\$v) echo \$k,\": \",(\$v?\"ON\":\"off\"),\"\\n\";'")
SSH "rm -rf ~/.flagtest-$T" || true
if [ "$LIST" = "NULL" ] || [ -z "$LIST" ]; then echo "The Desk did not return a valid list (check the site number and key). Nothing was changed."; exit 1; fi
echo "$LIST" | sed 's/^/   /'
echo
echo "This is what $CL's member page would show. OFF items disappear from her page within about a minute."
printf "Type yes to connect %s, anything else to stop: " "$CL"; read -r A < "${CONFIRM_FROM:-/dev/tty}"
[ "$A" = yes ] || { echo "Stopped. Nothing was changed."; exit 0; }
echo "2/3 connecting"
printf '<?php return ["flags_url"=>"%s","flags_site"=>%s,"flags_secret"=>"%s"];\n' "$DESK" "$SITE" "$KEY" \
  | SSH "umask 077; cd $CD && { [ -f flags.php ] && cp -a flags.php ~/_engine-backup-flags-$CL-$T.php || true; } && cat > flags.php.new && php -l flags.php.new >/dev/null && mv flags.php.new flags.php && rm -f data/flags_$SITE.json data/flags_$SITE.try && echo connected"
echo "3/3 done. Disconnect any time:  ssh rsb3b 'rm $CD/flags.php'"
