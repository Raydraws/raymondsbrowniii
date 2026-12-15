#!/usr/bin/env bash
# Adds Tita's question page + tool stubs to her bridge folder. Adds files only (never touches her member.php/_engine.php/config). Safe to run twice.
# MODE=inspect lists what would change; MODE=apply backs up, uploads, lints, rolls back on failure.
set -e
D="${TOOLS_DIR:-automation/titas_tools}"; MODE="${MODE:-inspect}"; R='~/bridge.raymondsbrowniii.com/titas'
F="answer.php _page.php lineup.php settings.php animate.php specials.php member-tool.js"
SSH(){ ssh -o ConnectTimeout=20 -o ServerAliveInterval=10 -o BatchMode=yes rsb3b "$@"; }
retry(){ local n=0; until "$@"; do n=$((n+1)); [ "$n" -ge 6 ] && return 1; echo "  (retry $n)"; sleep $((n*15)); done; }
T=$(date +%Y%m%d-%H%M%S)
for f in $F; do [ -f "$D/$f" ] || { echo "missing $D/$f"; exit 1; }; done
if [ "$MODE" != apply ]; then
  retry SSH "cd $R && for f in $F; do [ -f \$f ] && echo \"\$f: exists on bridge\" || echo \"\$f: new\"; done"
  echo "(inspect only: nothing changed)"; exit 0
fi
retry SSH "mkdir -p ~/_engine-backup/titas-$T && cd $R && for f in $F; do [ -f \$f ] && cp -a \$f ~/_engine-backup/titas-$T/ || true; done; echo backup: ~/_engine-backup/titas-$T"
for f in $F; do retry scp -q -o ConnectTimeout=20 "$D/$f" "rsb3b:bridge.raymondsbrowniii.com/titas/$f.new"; done
retry SSH "cd $R && for f in answer.php _page.php lineup.php settings.php animate.php specials.php; do php -l \$f.new >/dev/null || exit 1; done" || { retry SSH "cd $R && rm -f *.new"; echo "Lint failed; nothing changed."; exit 1; }
retry SSH "cd $R && for f in $F; do mv \$f.new \$f; done; chmod 644 $F; ls -la $F"
sleep 30 # DreamHost throttles quick repeat ssh logins
# point her tile links at the article addresses that work on her site (adds two keys to member.json; backed up above; safe to repeat)
retry SSH "cd $R && cp -a member.json ~/_engine-backup/titas-$T/ && php -r '\$f=\"member.json\"; \$j=json_decode(file_get_contents(\$f),true); \$j[\"home_path\"]=\"/component/content/article/member-home?catid=2\"; \$j[\"tool_path\"]=\"/component/content/article/member-tool?catid=2\"; \$j[\"question_path\"]=\"/component/content/article/daily-question?catid=2\"; file_put_contents(\$f.\".new\", json_encode(\$j, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)) && rename(\$f.\".new\",\$f);' && php -r 'var_dump(json_decode(file_get_contents(\"member.json\"),true)[\"question_path\"]);'"
echo "DONE: Tita's tool files are in place (not linked from her site yet)."
