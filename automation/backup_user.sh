#!/usr/bin/env bash
# backup_user.sh: make sure Ray's backup login exists on each Joomla site (groups: Registered + Administrator).
# Who the account is (login name, display name, email) lives in a private file on the bridge, never in this repo:
#   ~/installers/backup_user.conf   with three lines:  BU_USER=...  BU_NAME=...  BU_EMAIL=...
# The password is a long random string made on the site, used once to create the account and never printed or stored.
# Ray then sets his own password with "Forgot your password?" on the site's log-in page.
# Safe to run twice (a site that already has the login name or the email is left alone).
# Dry run by default (reads only). Real run:  APPLY=1 bash backup_user.sh      Pick sites:  ALIASES="yd jb" bash backup_user.sh
BR=${BR:-rsb3_bridge@bridge.raymondsbrowniii.com}
ALIASES=${ALIASES:-"rsb3 rd rj tt amber asm d25 jb yd bg ab rb tlc dbrb"}
APPLY=${APPLY:-0}
case "$ALIASES" in *[!a-z0-9[:space:]]*) echo "FAILED: ALIASES may only hold lowercase letters, digits and spaces"; exit 1;; esac
T=$(mktemp -d) || exit 1
trap 'rm -rf "$T"' EXIT

echo "== fetching the account details from the bridge"
scp -q -o ConnectTimeout=15 "$BR:installers/backup_user.conf" "$T/bu.conf" || { echo "FAILED: could not fetch backup_user.conf from the bridge"; exit 1; }
val() { sed -n "s/^$1=//p" "$T/bu.conf" | head -1 | tr -d '\r'; }
BU_USER=$(val BU_USER); BU_NAME=$(val BU_NAME); BU_EMAIL=$(val BU_EMAIL)
case "$BU_USER" in ''|*[!a-z0-9._-]*) echo "FAILED: BU_USER must be lowercase letters, digits, dot, dash or underscore"; exit 1;; esac
case "$BU_EMAIL" in *[!A-Za-z0-9@._+-]*|'') echo "FAILED: BU_EMAIL looks wrong"; exit 1;; *@*.*) ;; *) echo "FAILED: BU_EMAIL looks wrong"; exit 1;; esac
case "$BU_NAME" in ''|*[!A-Za-z0-9\ ._\(\)-]*) echo "FAILED: BU_NAME may only hold letters, digits, spaces, dots, dashes and brackets"; exit 1;; esac
echo "account details read (not shown here)"

# Runs on each site. Args: APPLY(0/1), login name, display name, email.
cat > "$T/remote.sh" <<'REMOTE'
set -u
APPLY=$1; U=$2; N=$3; E=$4
DIRS=$(find "$HOME" -maxdepth 4 -path '*/plugins/system/rsbsppb' -type d 2>/dev/null)
C=$(printf '%s\n' "$DIRS" | grep -c .)
[ "$C" = 1 ] || { echo "RESULT: SKIP found $C Joomla sites in this account (need exactly 1)"; exit 14; }
ROOT=$(cd "$DIRS/../../.." && pwd) || { echo "RESULT: FAIL no site folder"; exit 15; }
[ -f "$ROOT/cli/joomla.php" ] || { echo "RESULT: FAIL no cli/joomla.php"; exit 16; }
PHP=""
for p in php-8.4 php-8.3 php-8.2 php-8.1 php; do
  x=$(command -v "$p" 2>/dev/null) || continue
  "$x" -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' 2>/dev/null && { PHP=$x; break; }
done
[ -n "$PHP" ] || { echo "RESULT: FAIL no PHP 8.1+ on the command line"; exit 17; }
cd "$ROOT" || exit 18
LIST=$("$PHP" cli/joomla.php user:list --no-interaction 2>&1) || { echo "RESULT: FAIL could not list users"; exit 19; }
if printf '%s\n' "$LIST" | grep -qiwF -- "$U"; then echo "RESULT: CURRENT login name already exists"; exit 0; fi
if printf '%s\n' "$LIST" | grep -qiF -- "$E"; then echo "RESULT: CURRENT that email is already used by an account here (left alone)"; exit 0; fi
if [ "$APPLY" != 1 ]; then echo "RESULT: WOULD-CREATE"; exit 0; fi
PW="$(head -c 48 /dev/urandom | base64 | tr -d '/+=\n' | cut -c1-40)aA9!"
OUT=$("$PHP" cli/joomla.php user:add --username="$U" --name="$N" --password="$PW" --email="$E" --usergroup="Registered,Administrator" --no-interaction 2>&1)
RC=$?
PW=""
AFTER=$("$PHP" cli/joomla.php user:list --no-interaction 2>&1)
if printf '%s\n' "$AFTER" | grep -qiF -- "$E"; then
  G=$(printf '%s\n' "$AFTER" | grep -iF -- "$E" | head -1)
  case "$G" in *Administrator*Registered*|*Registered*Administrator*) echo "RESULT: CREATED groups Registered + Administrator";;
    *) echo "RESULT: CREATED-CHECK-GROUPS account made, groups not confirmed";; esac
  exit 0
fi
echo "RESULT: FAIL user:add exit $RC: $(printf '%s' "$OUT" | tr '\n' ' ' | sed "s/$U/<login>/g; s/$E/<email>/g" | cut -c1-160)"
exit 20
REMOTE

RS=$(printf '%q' "$(cat "$T/remote.sh")")
QU=$(printf '%q' "$BU_USER"); QN=$(printf '%q' "$BU_NAME"); QE=$(printf '%q' "$BU_EMAIL")
FAILS=0
for A in $ALIASES; do
  echo "== $A"
  OUT=$(ssh -o ConnectTimeout=15 -o BatchMode=yes "$A" "bash -c $RS _ $APPLY $QU $QN $QE" </dev/null 2>&1 | grep -E '^RESULT' | head -1)
  [ -n "$OUT" ] || OUT="RESULT: FAIL no answer (ssh problem?)"
  echo "$OUT" | sed 's#/[^[:space:])]*#<path>#g'
  case "$OUT" in *"RESULT: FAIL"*) FAILS=$((FAILS+1));; esac
done
[ "$APPLY" = 1 ] || echo "(dry run: nothing changed. Real run: APPLY=1 bash backup_user.sh)"
[ "$FAILS" = 0 ] || { echo "$FAILS site(s) failed"; exit 1; }
