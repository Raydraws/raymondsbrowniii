#!/usr/bin/env bash
# deploy_walkmedia.sh: copy one walk entry's photos/video from automation/walkmedia/<ENTRY>/ to the hub at images/journal/walk/<ENTRY>/.
# Dry run by default (APPLY=1 to copy). Safe to run twice. Backs up any existing folder first. Never deletes site files.
set -u
ENTRY=${ENTRY:?set ENTRY, e.g. 013}; APPLY=${APPLY:-0}; HUB=${HUB:-rsb3}
cd "$(dirname "$0")/.." || exit 1
fail() { echo "FAILED: $1"; exit 1; }
retry() { local n=1; while :; do "$@"; local rc=$?; [ $rc -ne 255 ] && return $rc; [ $n -ge 3 ] && return $rc; echo "connection failed (attempt $n of 3), retrying in 10s" >&2; n=$((n+1)); sleep 10; done; }  # retries only ssh/scp connection errors (exit 255)
[[ "$ENTRY" =~ ^[0-9]{3}$ ]] || fail "ENTRY must be 3 digits"
SRC="automation/walkmedia/$ENTRY"; [ -d "$SRC" ] || fail "no folder $SRC"
N=$(find "$SRC" -type f \( -name '*.jpg' -o -name '*.mp4' -o -name '*.png' \) | wc -l); [ "$N" -gt 0 ] || fail "no media files in $SRC"
echo "files to copy: $N ($(du -sh "$SRC" | cut -f1))"
ROOT=$(retry ssh -o BatchMode=yes -o ConnectTimeout=15 $HUB 'for d in $(find "$HOME" -maxdepth 4 -path "*/plugins/system/rsbsppb" -type d 2>/dev/null); do echo "${d%/plugins/system/rsbsppb}"; done')
[ "$(printf '%s\n' "$ROOT" | grep -c .)" = 1 ] || fail "need exactly one hub web root"
echo "hub web root found (1)"
DEST="$ROOT/images/journal/walk/$ENTRY"
ssh $HUB "test -d '$DEST'" && echo "hub: folder exists (would back up, then update)" || echo "hub: folder not there yet (would create)"
[ "$APPLY" = 1 ] || { echo "(dry run: nothing changed)"; exit 0; }
TS=$(date +%Y%m%d-%H%M%S)
ssh $HUB "set -e; mkdir -p ~/backups; if [ -d '$DEST' ] && [ -n \"\$(ls -A '$DEST')\" ]; then tar czf ~/backups/walkmedia-$ENTRY-$TS.tgz -C '$DEST' .; fi; mkdir -p '$DEST'" || fail "hub folder/backup"
retry scp -q "$SRC"/* $HUB:"$DEST/" || fail "copy"
echo "copied"
FIRST=$(ls "$SRC" | grep -m1 wide.jpg || ls "$SRC" | head -1)
CODE=$(curl -s -o /dev/null -w '%{http_code}' -A 'Mozilla/5.0' "https://www.raymondsbrowniii.com/images/journal/walk/$ENTRY/$FIRST")
echo "smoke test: https://www.raymondsbrowniii.com/images/journal/walk/$ENTRY/$FIRST -> $CODE"
[ "$CODE" = 200 ] || fail "file not reachable on site (HTTP $CODE)"
echo "WALK $ENTRY MEDIA LIVE"
