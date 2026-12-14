#!/usr/bin/env bash
# Updates the two engine files (member.php, rsb_flags.php) on the bridge. No key needed. Backs up, lints, rolls back on failure. Safe to run twice.
set -e
D="$(cd "$(dirname "$0")" && pwd)"; [ -f "$D/member.php" ] && [ -f "$D/rsb_flags.php" ] || { echo "member.php and rsb_flags.php must sit next to this script"; exit 1; }
SSH(){ ssh -o ConnectTimeout=20 -o ServerAliveInterval=10 -o BatchMode=yes rsb3b "$@"; }
retry(){ local n=0; until "$@"; do n=$((n+1)); [ "$n" -ge 4 ] && return 1; echo "  (connection hiccup, retry $n)"; sleep $((n*4)); done; }
T=$(date +%Y%m%d-%H%M%S)
retry SSH "cd ~/amber-engine && mkdir -p ~/_engine-backup/$T && cp -a web/member.php web/rsb_flags.php ~/_engine-backup/$T/ && echo backup: ~/_engine-backup/$T"
retry scp -q -o ConnectTimeout=20 $D/rsb_flags.php rsb3b:amber-engine/web/rsb_flags.php.new
retry scp -q -o ConnectTimeout=20 $D/member.php rsb3b:amber-engine/web/member.php.new
retry SSH "cd ~/amber-engine/web && php -l rsb_flags.php.new && php -l member.php.new" || { retry SSH "cd ~/amber-engine/web && rm -f *.new"; echo "Lint failed; nothing changed."; exit 1; }
retry SSH "cd ~/amber-engine/web && mv rsb_flags.php.new rsb_flags.php && mv member.php.new member.php && php -l member.php" || { retry SSH "cp -a ~/_engine-backup/$T/* ~/amber-engine/web/"; echo "Rolled back."; exit 1; }
echo "DONE: Desk changes now reach Tita's page within about a minute."
