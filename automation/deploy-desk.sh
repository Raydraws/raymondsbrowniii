#!/usr/bin/env bash
# Studio Desk plugin: MODE=inspect compares only; MODE=apply backs up files and DB tables, uploads, lints, rolls back on failure. Safe to run twice.
set -euo pipefail
MODE="${MODE:-inspect}"; D="${DESK_DIR:-automation/desk_plugin}"
S(){ ssh -o ConnectTimeout=20 -o ServerAliveInterval=10 -o BatchMode=yes dbrb "$@"; }
retry(){ for i in 1 2 3; do "$@" && return 0; sleep 4; done; return 1; }
X=$(retry S "find ~ -maxdepth 7 -path '*plugins/system/dbrbdesk/dbrbdesk.xml' 2>/dev/null | head -1")
[ -n "$X" ] || { echo "Desk plugin folder not found"; exit 1; }
P=$(dirname "$X"); echo "plugin folder: $P"
for f in "Flags.php:src/Flags.php" "Dbrbdesk.php:src/Extension/Dbrbdesk.php"; do
  l="$D/${f%%:*}"; r="$P/${f##*:}"
  a=$(sha256sum "$l" | cut -d' ' -f1); b=$(retry S "sha256sum '$r' | cut -d' ' -f1" || echo missing)
  [ "$a" = "$b" ] && echo "SAME   ${f%%:*}" || echo "DIFFERS ${f%%:*}"
done
[ "$MODE" = apply ] || { echo "inspect only: nothing changed"; exit 0; }
T=$(date +%F-%H%M)
retry S "tar czf ~/dbrb-desk-backup-$T.tgz -C '$P' . && echo files backup: ~/dbrb-desk-backup-$T.tgz"
retry S 'bash -s' <<REMOTE
set -e
R=\$(dirname "\$(dirname "\$(dirname "$P")")"); C="\$R/configuration.php"
g(){ sed -n "s/.*public \\\$\$1 = '\\(.*\\)';.*/\\1/p" "\$C" | head -1; }
PF=\$(g dbprefix)
MYSQL_PWD=\$(g password) mysqldump -h "\$(g host)" -u "\$(g user)" "\$(g db)" \${PF}dbrb_messages \${PF}dbrb_sites \${PF}dbrb_projects \${PF}dbrb_log > ~/dbrb-desk-db-$T.sql 2>/dev/null && echo "db backup: \$(wc -c < ~/dbrb-desk-db-$T.sql) bytes"
REMOTE
retry scp -q "$D/Flags.php" dbrb:"$P/src/Flags.php"
retry scp -q "$D/Dbrbdesk.php" dbrb:"$P/src/Extension/Dbrbdesk.php"
if S "php -l '$P/src/Flags.php' && php -l '$P/src/Extension/Dbrbdesk.php'"; then echo "DONE: open the Studio Desk, Sites tab, click an arrow."
else S "tar xzf ~/dbrb-desk-backup-$T.tgz -C '$P'" && echo "Lint failed, rolled back"; exit 1; fi
