#!/usr/bin/env bash
# Pilot: turn on Desk feature switches for Tita's member home on the bridge.
# Usage:  bash pilot-titas-flags.sh <desk site number>      (copy Tita's site key in the Desk first; the script reads it from your clipboard)
# Backs up first, lints before and after, rolls back on failure. Safe to run twice.
set -e
SITE="${1:-}"; case "$SITE" in ''|*[!0-9]*) echo "Give Tita's Desk site number, e.g.  bash $0 7"; exit 1;; esac
KEY="$(pbpaste | tr -d '[:space:]')"; printf '%s' "$KEY" | grep -Eq '^[0-9a-f]{48}$' || { echo "Clipboard does not hold a 48-character site key. Copy it from the Desk first."; exit 1; }
D="$(cd "$(dirname "$0")" && pwd)"; [ -f "$D/member.php" ] && [ -f "$D/rsb_flags.php" ] || { echo "member.php and rsb_flags.php must sit next to this script"; exit 1; }
SSH(){ ssh -o ConnectTimeout=20 -o ServerAliveInterval=10 -o BatchMode=yes rsb3b "$@"; }
retry(){ local n=0; until "$@"; do n=$((n+1)); [ "$n" -ge 4 ] && return 1; echo "  (connection hiccup, retry $n)"; sleep $((n*4)); done; }
T=$(date +%Y%m%d-%H%M%S)
echo "1/4 backup"
retry SSH "cd ~/amber-engine && mkdir -p ~/_engine-backup/$T && cp -a web/member.php ~/_engine-backup/$T/member.php && { [ -f web/rsb_flags.php ] && cp -a web/rsb_flags.php ~/_engine-backup/$T/ || true; } && { [ -f clients/titas/flags.php ] && cp -a clients/titas/flags.php ~/_engine-backup/$T/ || true; } && echo ok: ~/_engine-backup/$T"
echo "2/4 upload (new names first, lint, then swap in)"
retry scp -q -o ConnectTimeout=20 $D/rsb_flags.php rsb3b:amber-engine/web/rsb_flags.php.new
retry scp -q -o ConnectTimeout=20 $D/member.php rsb3b:amber-engine/web/member.php.new
retry SSH "cd ~/amber-engine/web && php -l rsb_flags.php.new && php -l member.php.new" || { retry SSH "cd ~/amber-engine/web && rm -f *.new"; echo "Lint failed; nothing was changed."; exit 1; }
echo "3/4 Tita's keys (file is private to the bridge account)"
printf '<?php return ["flags_url"=>"https://designbyraybrown.com/index.php?option=com_ajax&plugin=dbrbdesk&group=system&format=raw","flags_site"=>%s,"flags_secret"=>"%s"];\n' "$SITE" "$KEY" \
  | SSH "umask 077; cat > ~/amber-engine/clients/titas/flags.php.new && php -l ~/amber-engine/clients/titas/flags.php.new"
retry SSH "cd ~/amber-engine && mv web/rsb_flags.php.new web/rsb_flags.php && mv web/member.php.new web/member.php && mv clients/titas/flags.php.new clients/titas/flags.php && php -l web/member.php" \
  || { retry SSH "cp -a ~/_engine-backup/$T/member.php ~/amber-engine/web/member.php; rm -f ~/amber-engine/clients/titas/flags.php"; echo "Rolled back from ~/_engine-backup/$T"; exit 1; }
echo "4/4 check: first pull from the Desk"
retry SSH "cd ~/amber-engine/clients/titas && rm -f data/flags_$SITE.json data/flags_$SITE.try; php -r 'define(\"AM_CLIENT_DIR\",getcwd()); require \"../../web/rsb_flags.php\"; function am_cfg(\$k){return null;} echo json_encode(rf_features()),\"\n\";'"
echo "(If that line says null: the Desk did not answer with a valid list, so Tita's page still shows everything. Check the site number and key.)"
echo "Done. Backup: ~/_engine-backup/$T on the bridge. Rollback: restore member.php from it and delete clients/titas/flags.php."
