#!/usr/bin/env bash
# amber_desktop.sh: desktop-only layout CSS for Amber's answer page on the bridge (amber/answer.php).
# MODE=inspect (default, changes nothing: prints the page's <style> blocks only) | apply | restore
# apply: backs up first, adds a marked CSS block from automation/amber_desktop.css (phone view untouched), php -l checks, restores on failure. Safe to run twice.
set -u
MODE=${MODE:-inspect}; BR=${BR:-rsb3b}
cd "$(dirname "$0")/.." || exit 1
fail() { echo "FAILED: $1"; exit 1; }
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
AFTER=$(curl -s -o /dev/null -w '%{http_code}' "https://bridge.raymondsbrowniii.com/amber/answer.php")
echo "page status before/after: $BEFORE / $AFTER"
if [ "$BEFORE" != "$AFTER" ]; then ssh $BR "cp $F.bak-desktop-$TS $F"; fail "status changed, backup restored"; fi
echo "AMBER DESKTOP CSS LIVE"
