#!/usr/bin/env bash
# update_sites.sh: push the rsbsppb plugin from the bridge (~/installers) to sites.
# Update-only: never touches tokens/hashes. Safe to run twice (skips sites already current).
# Dry run by default. Real run:  APPLY=1 bash update_sites.sh
# Pick sites:                    ALIASES="rsb3 rd" bash update_sites.sh
# Also runs in GitHub Actions (.github/workflows/update-sites.yml); a failed site makes the run fail.
BR=${BR:-rsb3_bridge@bridge.raymondsbrowniii.com}
ALIASES=${ALIASES:-"rsb3 rd rj tt amber asm d25 jb yd"}
APPLY=${APPLY:-0}
case "$ALIASES" in *[!a-z0-9[:space:]]*) echo "FAILED: ALIASES may only hold lowercase letters, digits and spaces"; exit 1;; esac
T=$(mktemp -d) || exit 1
trap 'rm -rf "$T"' EXIT
sha16() { if command -v sha256sum >/dev/null 2>&1; then sha256sum "$1"; else shasum -a 256 "$1"; fi | cut -c1-16; }

echo "== fetching plugin from the bridge"
scp -q -o ConnectTimeout=15 "$BR:installers/plg_system_rsbsppb.tar.gz" "$T/plg.tgz" || { echo "FAILED: could not fetch from bridge"; exit 1; }
echo "bridge copy sha256: $(sha16 "$T/plg.tgz")"

# Runs on each site. Arg1 = APPLY(0/1). Reads the tarball on stdin.
cat > "$T/remote.sh" <<'REMOTE'
set -u
APPLY=$1
W=$(mktemp -d) || exit 10
trap 'rm -rf "$W"' EXIT
cat > "$W/p.tgz"
mkdir "$W/x" && tar xzf "$W/p.tgz" -C "$W/x" || { echo "RESULT: FAIL bad archive"; exit 11; }
XML=$(find "$W/x" -name rsbsppb.xml | head -1)
[ -n "$XML" ] || { echo "RESULT: FAIL no rsbsppb.xml in archive"; exit 12; }
SRC=$(dirname "$XML")
grep -q 'function vis' "$SRC/src/Extension/Rsbsppb.php" && grep -q 'function body' "$SRC/src/Extension/Rsbsppb.php" \
  || { echo "RESULT: FAIL archive lacks the page-reading fixes"; exit 13; }
DIRS=$(find "$HOME" -maxdepth 4 -path '*/plugins/system/rsbsppb' -type d 2>/dev/null)
N=$(printf '%s\n' "$DIRS" | grep -c .)
[ "$N" = 1 ] || { echo "RESULT: SKIP found $N plugin folders (need exactly 1): $DIRS"; exit 14; }
DST=$DIRS
if diff -rq "$SRC" "$DST" >/dev/null 2>&1; then echo "RESULT: CURRENT already up to date ($DST)"; exit 0; fi
if [ "$APPLY" != 1 ]; then echo "RESULT: WOULD-UPDATE $DST"; exit 0; fi
B="$HOME/_plugin-backup/rsbsppb-$(date +%Y%m%d-%H%M%S)"
mkdir -p "$HOME/_plugin-backup" && cp -a "$DST" "$B" || { echo "RESULT: FAIL backup"; exit 15; }
cp -a "$SRC"/. "$DST"/ || { echo "RESULT: FAIL copy (backup at $B)"; exit 16; }
echo "RESULT: UPDATED $DST (backup $B)"
REMOTE

label() { case "$1" in
  rsb3) echo "Raymond S. Brown III";; rd) echo "Raydraws";; rj) echo "Rays-n-Jays";; tt) echo "Tita's Treats";;
  amber) echo "Amber the Author";; asm) echo "A-Semble-It";; d25) echo "25 Degrees of Stability";;
  jb) echo "Jamila Brown";; yd) echo "Your Dreams to Reality";; *) echo "$1";; esac; }
RS=$(printf '%q' "$(cat "$T/remote.sh")")
JSON=""
FAILS=0
for A in $ALIASES; do
  echo "== $A"
  OUT=$(ssh -o ConnectTimeout=15 -o BatchMode=yes "$A" "bash -c $RS _ $APPLY" < "$T/plg.tgz" 2>&1 | grep -E 'RESULT' | head -1)
  [ -n "$OUT" ] || OUT="RESULT: FAIL no answer (ssh problem?)"
  if [ -n "${GITHUB_ACTIONS:-}" ]; then echo "$OUT" | sed 's#/[^[:space:])]*#<path>#g'; else echo "$OUT"; fi   # public repo: keep server paths out of CI logs
  case "$OUT" in
    *UPDATED*) ST=updated;; *CURRENT*) ST=current;; *WOULD-UPDATE*) ST=behind;; *SKIP*) ST=skip;; *) ST=fail;; esac
  [ "$ST" = fail ] && FAILS=$((FAILS+1))
  NOTE=$(echo "$OUT" | sed 's/^RESULT: *[A-Z-]* *//' | tr -d '"\\' | cut -c1-120)
  JSON="$JSON${JSON:+,}{\"site\":\"$(label "$A" | tr -d '"\\')\",\"state\":\"$ST\",\"note\":\"$NOTE\"}"
done
[ "$APPLY" = 1 ] || echo "(dry run: nothing changed. Real run: APPLY=1 bash update_sites.sh)"

# Report to the Studio Desk (optional). DESK_URL = the private "Daily summary feed" link shown on the desk's Notifications tab.
if [ -n "${DESK_URL:-}" ]; then
  SHA=$(sha16 "$T/plg.tgz")
  URL=$(echo "$DESK_URL" | sed 's/task=summary[^&]*&\(as=text&\)\{0,1\}/task=plugin_status\&/')
  KEY=$(echo "$DESK_URL" | sed -n 's/.*[?&]key=\([0-9a-f]*\).*/\1/p')
  URL=$(echo "$URL" | sed 's/&key=[0-9a-f]*//')
  R=$(curl -s -m 30 --data-urlencode "key=$KEY" --data-urlencode "report={\"sha\":\"$SHA\",\"apply\":$APPLY,\"sites\":[$JSON]}" "$URL")
  echo "desk: $R"
else
  echo "(set DESK_URL to also report to the Studio Desk)"
fi
[ "$FAILS" = 0 ] || { echo "$FAILS site(s) failed"; exit 1; }
