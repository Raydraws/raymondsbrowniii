#!/usr/bin/env bash
# Adds Tita's question page + tool stubs to her bridge folder. Adds files only (never touches her member.php/_engine.php/config). Safe to run twice.
# MODE=inspect lists what would change; MODE=apply backs up, uploads, lints, rolls back on failure.
set -e
D="${TOOLS_DIR:-automation/titas_tools}"; MODE="${MODE:-inspect}"; R='~/bridge.raymondsbrowniii.com/titas'
F="answer.php _page.php lineup.php settings.php animate.php member-tool.js"
SSH(){ ssh -o ConnectTimeout=20 -o ServerAliveInterval=10 -o BatchMode=yes rsb3b "$@"; }
retry(){ local n=0; until "$@"; do n=$((n+1)); [ "$n" -ge 4 ] && return 1; echo "  (retry $n)"; sleep $((n*4)); done; }
T=$(date +%Y%m%d-%H%M%S)
for f in $F; do [ -f "$D/$f" ] || { echo "missing $D/$f"; exit 1; }; done
if [ "$MODE" != apply ]; then
  retry SSH "cd $R && for f in $F; do [ -f \$f ] && echo \"\$f: exists on bridge\" || echo \"\$f: new\"; done"
  echo "(inspect only: nothing changed)"; exit 0
fi
retry SSH "mkdir -p ~/_engine-backup/titas-$T && cd $R && for f in $F; do [ -f \$f ] && cp -a \$f ~/_engine-backup/titas-$T/ || true; done; echo backup: ~/_engine-backup/titas-$T"
for f in $F; do retry scp -q -o ConnectTimeout=20 "$D/$f" "rsb3b:bridge.raymondsbrowniii.com/titas/$f.new"; done
retry SSH "cd $R && for f in answer.php _page.php lineup.php settings.php animate.php; do php -l \$f.new >/dev/null || exit 1; done" || { retry SSH "cd $R && rm -f *.new"; echo "Lint failed; nothing changed."; exit 1; }
retry SSH "cd $R && for f in $F; do mv \$f.new \$f; done; chmod 644 $F; ls -la $F"
echo "DONE: Tita's tool files are in place (not linked from her site yet)."
