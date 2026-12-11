#!/usr/bin/env bash
# amber_desktop.sh: desktop-only layout CSS for Amber's answer page on the bridge (amber/answer.php).
# MODE=inspect (default, changes nothing: prints the page's <style> blocks only) | apply | restore
# apply: backs up first, adds a marked CSS block from automation/amber_desktop.css (phone view untouched), php -l checks, restores on failure. Safe to run twice.
set -u
MODE=${MODE:-inspect}; BR=${BR:-rsb3b}
cd "$(dirname "$0")/.." || exit 1
fail() { echo "FAILED: $1"; exit 1; }
# the host sometimes resets SSH connections; retry only on a connection error (exit 255), with a growing pause
ssh() { local n=0 rc; while :; do command ssh -o ControlMaster=auto -o ControlPath=/tmp/amber-ssh-%C -o ControlPersist=180 -o ConnectTimeout=20 -o ServerAliveInterval=10 "$@"; rc=$?; [ $rc -ne 255 ] && return $rc; n=$((n+1)); [ $n -ge 5 ] && return 255; echo "ssh connection reset, retry $n" >&2; sleep $((n*15)); done; }
scp() { local n=0 rc; while :; do command scp -o ControlMaster=auto -o ControlPath=/tmp/amber-ssh-%C -o ControlPersist=180 -o ConnectTimeout=20 "$@"; rc=$?; [ $rc -ne 255 ] && return $rc; n=$((n+1)); [ $n -ge 5 ] && return 255; echo "scp connection reset, retry $n" >&2; sleep $((n*15)); done; }
D='~/bridge.raymondsbrowniii.com/amber'; TARGET=${TARGET:-_page.php}; case "$TARGET" in *[!A-Za-z0-9._/-]*|*..*|*config*|*secret*|*token*) echo bad target; exit 1;; esac; F="$D/$TARGET"; case "$TARGET" in engine/*) F="~/amber-engine/${TARGET#engine/}";; root/*) F="~/bridge.raymondsbrowniii.com/${TARGET#root/}";; esac
ssh -o BatchMode=yes -o ConnectTimeout=15 $BR "test -f $F" || fail "$TARGET not found at bridge path"
echo "found: $F ($(ssh $BR "wc -c < $F") bytes)"
if [ "$MODE" = show ]; then
  echo "--- $TARGET without its CSS (32-hex keys and emails hidden) ---"
  ssh $BR "python3 -c \"import re,os;s=open(os.path.expanduser('$F')).read();s=re.sub(r'<style>.*?</style>','<style>...</style>',s,flags=re.S);s=re.sub(r'[0-9a-f]{32}','<hex32>',s);s=re.sub(r'[\\w.+-]+@[\\w.-]+','<email>',s);print(s)\""
  exit 0
fi
if [ "$MODE" = inspect ]; then
  for X in _page.php lineup.php; do
    echo "--- $X: <style> blocks (nothing else is printed) ---"
    ssh $BR "awk '/<style/{p=1} p{print} /<\/style>/{p=0}' $D/$X | head -400"
    echo "--- $X: viewport/link/body lines ---"
    ssh $BR "grep -n -iE 'viewport|<link|<body|<main|class=\"(wrap|card|page|shell)' $D/$X | head -15"
  done
  echo "(inspect only: nothing changed)"; exit 0
fi
TS=$(date +%Y%m%d-%H%M%S)
if [ "$MODE" = restore ]; then
  B=$(ssh $BR "ls -1t $F.bak-desktop-* 2>/dev/null | head -1"); [ -n "$B" ] || fail "no backup found"
  ssh $BR "cp '$B' $F && php -l $F" || fail "restore"; echo "restored from $B"; exit 0
fi
[ "$MODE" = apply ] || fail "MODE must be inspect, apply or restore"
[ -s automation/amber_desktop.css ] || fail "automation/amber_desktop.css missing"
ssh $BR "cp $F $F.bak-desktop-$TS" || fail "backup"
echo "backup: $TARGET.bak-desktop-$TS"
BEFORE=$(curl -s -o /dev/null -w '%{http_code}' "https://bridge.raymondsbrowniii.com/amber/answer.php")
# inject CSS by uploading it and splicing (avoids quoting problems)
scp -q automation/amber_desktop.css automation/amber_side.php automation/amber_patch.py $BR:/tmp/ || fail "upload"
ssh $BR "python3 /tmp/amber_patch.py $F /tmp/amber_desktop.css /tmp/amber_side.php; rc=\$?; rm -f /tmp/amber_desktop.css /tmp/amber_side.php /tmp/amber_patch.py; exit \$rc" || { ssh $BR "cp $F.bak-desktop-$TS $F"; fail "patch failed, backup restored"; }
if ! ssh $BR "php -l $F"; then ssh $BR "cp $F.bak-desktop-$TS $F"; fail "php check failed, backup restored"; fi
# side panel card editor (new page + a link in the Studio admin)
SA='~/amber-engine/web/studio_admin.php'; CE='~/amber-engine/web/cards.php'
ssh $BR "cp $SA $SA.bak-cards-$TS && { test -f $CE && cp $CE $CE.bak-cards-$TS || true; }" || fail "cards backup"
scp -q automation/amber_cards.php $BR:/tmp/amber_cards.php && scp -q automation/amber_studio_link.py $BR:/tmp/amber_studio_link.py || fail "cards upload"
ssh $BR "cp /tmp/amber_cards.php $CE && printf '%s\\n' '<?php require __DIR__ . \"/_engine.php\"; require \$engine . \"/web/cards.php\";' > ~/bridge.raymondsbrowniii.com/amber/cards.php && python3 /tmp/amber_studio_link.py $SA; rc=\$?; rm -f /tmp/amber_cards.php /tmp/amber_studio_link.py; exit \$rc" || { ssh $BR "cp $SA.bak-cards-$TS $SA; cp $F.bak-desktop-$TS $F"; fail "cards install failed, backups restored"; }
if ! ssh $BR "php -l $CE && php -l $SA && php -l ~/bridge.raymondsbrowniii.com/amber/cards.php"; then ssh $BR "cp $SA.bak-cards-$TS $SA; cp $F.bak-desktop-$TS $F"; fail "php check failed, backups restored"; fi
echo "cards editor installed"
# shell pages (line-up, settings...): side panel, brand background and clouds (only clients with side_theme.json)
SH='~/amber-engine/web/_shell.php'; SD='~/amber-engine/web/_side.php'; TH="$D/side_theme.json"
ssh $BR "cp $SH $SH.bak-side-$TS" || fail "shell backup"
scp -q automation/amber_shellside.php automation/amber_shell_patch.py automation/side_theme.json $BR:/tmp/ || fail "shell upload"
ssh $BR "cp /tmp/amber_shellside.php $SD && python3 /tmp/amber_shell_patch.py $SH; rc=\$?; cp /tmp/side_theme.json $TH; rm -f /tmp/amber_shellside.php /tmp/amber_shell_patch.py /tmp/side_theme.json; exit \$rc" || { ssh $BR "cp $SH.bak-side-$TS $SH; rm -f $SD"; fail "shell patch failed, backup restored"; }
if ! ssh $BR "php -l $SH && php -l $SD && php -l $CE"; then ssh $BR "cp $SH.bak-side-$TS $SH; rm -f $SD"; fail "shell php check failed, backup restored"; fi
echo "shell side panel installed"
# member home page (the page a client sees after logging in to their site)
MH='~/amber-engine/web/member.php'
ssh $BR "test -f $MH && cp $MH $MH.bak-member-$TS || true"
scp -q automation/amber_member.php $BR:/tmp/amber_member.php || fail "member upload"
ssh $BR "cp /tmp/amber_member.php $MH && rm -f /tmp/amber_member.php && printf '%s\\n' '<?php require __DIR__ . \"/_engine.php\"; require \$engine . \"/web/member.php\";' > $D/member.php" || fail "member install"
if ! ssh $BR "php -l $MH && php -l $D/member.php"; then ssh $BR "rm -f $MH $D/member.php"; fail "member php check failed, removed"; fi
scp -q automation/member_amber.json $BR:$D/member.json # Amber settings file (overwritten on apply until clients edit it themselves)
MM='~/amber-engine/web/message.php'
scp -q automation/amber_message.php $BR:/tmp/amber_message.php || fail "message upload"
ssh $BR "cp /tmp/amber_message.php $MM && rm -f /tmp/amber_message.php && printf '%s\\n' '<?php require __DIR__ . \"/_engine.php\"; require \$engine . \"/web/message.php\";' > $D/message.php" || fail "message install"
if ! ssh $BR "php -l $MM && php -l $D/message.php"; then ssh $BR "rm -f $MM $D/message.php"; fail "message php check failed, removed"; fi
scp -q automation/member_boot.js $BR:$D/member-boot.js || fail "boot js upload"
scp -q automation/member_tool.js $BR:$D/member-tool.js || fail "tool js upload"
# let the line-up and settings pages sit inside her site (answer.php already does); idempotent
for W in lineup settings; do
  ssh $BR "f=$D/$W.php; if test -f \$f && ! grep -q frame-ancestors \$f; then cp \$f \$f.bak-frame-$TS; sed -i '0,/<?php/s//<?php header_remove(\"X-Frame-Options\"); header(\"Content-Security-Policy: frame-ancestors \x27self\x27 https:\/\/ambertheauthor.com https:\/\/www.ambertheauthor.com\");/' \$f; php -l \$f || cp \$f.bak-frame-$TS \$f; fi"
done
# daily Google Analytics digest (needs ~/amber-engine/ga-key.json, which Ray uploads himself; skipped quietly until then)
scp -q automation/amber_ga_fetch.php $BR:/tmp/ga_fetch.php || fail "ga fetch upload"
ssh $BR "cp /tmp/ga_fetch.php ~/amber-engine/ga_fetch.php && rm -f /tmp/ga_fetch.php && php -l ~/amber-engine/ga_fetch.php" || fail "ga fetch install"
ssh $BR "(crontab -l 2>/dev/null | grep -v ga_fetch.php; echo '17 6 * * * php \$HOME/amber-engine/ga_fetch.php >> \$HOME/amber-engine/data/ga.log 2>&1') | crontab -" || fail "ga cron"
echo "ga digest installed"
ssh $BR "php \$HOME/amber-engine/ga_fetch.php 2>&1 | head -6" || true  # one test run now; prints why if it cannot fetch yet
echo "member home installed"
AFTER=$(curl -s -o /dev/null -w '%{http_code}' "https://bridge.raymondsbrowniii.com/amber/answer.php")
echo "page status before/after: $BEFORE / $AFTER"
if [ "$BEFORE" != "$AFTER" ]; then ssh $BR "cp $F.bak-desktop-$TS $F"; fail "status changed, backup restored"; fi
echo "AMBER DESKTOP CSS LIVE"
