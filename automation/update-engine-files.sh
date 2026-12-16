#!/usr/bin/env bash
# Updates the two engine files (member.php, rsb_flags.php) on the bridge. No key needed. Backs up, lints, rolls back on failure. Safe to run twice.
# MODE=inspect (default in CI) only compares; MODE=apply changes. By hand: MODE=apply bash update-engine-files.sh (default there is apply).
# ENGINE_DIR overrides where the two files are read from (CI uses automation/engine_web).
set -e
D="${ENGINE_DIR:-$(cd "$(dirname "$0")" && pwd)}"; MODE="${MODE:-apply}"; [ -f "$D/member.php" ] && [ -f "$D/rsb_flags.php" ] || { echo "member.php and rsb_flags.php must sit next to this script"; exit 1; }
SSH(){ ssh -o ConnectTimeout=20 -o ServerAliveInterval=10 -o BatchMode=yes rsb3b "$@"; }
retry(){ local n=0; until "$@"; do n=$((n+1)); [ "$n" -ge 4 ] && return 1; echo "  (connection hiccup, retry $n)"; sleep $((n*4)); done; }
T=$(date +%Y%m%d-%H%M%S)
sha(){ if command -v sha256sum >/dev/null 2>&1; then sha256sum "$1"; else shasum -a 256 "$1"; fi | cut -c1-16; }
if [ "$MODE" != apply ]; then
  [ -f "$D/../member_boot.js" ] && { R=$(retry SSH "sha256sum ~/bridge.raymondsbrowniii.com/amber/member-boot.js | cut -c1-16" || true); L=$(sha "$D/../member_boot.js"); [ "$R" = "$L" ] && echo "member-boot.js: CURRENT" || echo "member-boot.js: DIFFERS"; }
  for f in member.php rsb_flags.php; do
    R=$(retry SSH "sha256sum ~/amber-engine/web/$f 2>/dev/null | cut -c1-16" || true); L=$(sha "$D/$f")
    [ "$R" = "$L" ] && echo "$f: CURRENT" || echo "$f: DIFFERS (bridge ${R:-missing}, repo $L)"
  done
  echo "(inspect only: nothing changed. MODE=apply to update)"; exit 0
fi
retry SSH "cd ~/amber-engine && mkdir -p ~/_engine-backup/$T && cp -a web/member.php web/rsb_flags.php ~/_engine-backup/$T/ && echo backup: ~/_engine-backup/$T"
retry scp -q -o ConnectTimeout=20 $D/rsb_flags.php rsb3b:amber-engine/web/rsb_flags.php.new
retry scp -q -o ConnectTimeout=20 $D/member.php rsb3b:amber-engine/web/member.php.new
retry SSH "cd ~/amber-engine/web && php -l rsb_flags.php.new && php -l member.php.new" || { retry SSH "cd ~/amber-engine/web && rm -f *.new"; echo "Lint failed; nothing changed."; exit 1; }
retry SSH "cd ~/amber-engine/web && mv rsb_flags.php.new rsb_flags.php && mv member.php.new member.php && php -l member.php" || { retry SSH "cp -a ~/_engine-backup/$T/* ~/amber-engine/web/"; echo "Rolled back."; exit 1; }
B="$D/../member_boot.js" # the loader every client's Member Home article uses (bridge amber/member-boot.js)
if [ -f "$B" ]; then
  BJ='bridge.raymondsbrowniii.com/amber/member-boot.js'
  retry SSH "cp -a ~/$BJ ~/_engine-backup/$T/member-boot.js"
  retry scp -q -o ConnectTimeout=20 "$B" rsb3b:$BJ.new && retry SSH "mv ~/$BJ.new ~/$BJ && echo member-boot.js updated" || { retry SSH "cp -a ~/_engine-backup/$T/member-boot.js ~/$BJ"; echo "member-boot.js upload failed; restored."; exit 1; }
fi
echo "DONE: Desk changes now reach every connected client's page within about a minute."
