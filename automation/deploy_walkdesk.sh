#!/usr/bin/env bash
# deploy_walkdesk.sh: install the Walk Desk (bridge endpoint + hub page). Dry run by default (APPLY=1 to change things).
# Safe to run twice: keeps the existing secret and password hash, backs up before overwriting. Never prints the secret.
set -u
APPLY=${APPLY:-0}; BR=${BR:-rsb3b}; HUB=${HUB:-rsb3}
cd "$(dirname "$0")/.." || exit 1
fail() { echo "FAILED: $1"; exit 1; }
php -l bridge-walkdesk/walkdesk.php >/dev/null && php -l hub-walkdesk/index.php >/dev/null && php -l hub-walkdesk/setpw.php >/dev/null || fail "php syntax check"
echo "syntax ok"
ssh -o BatchMode=yes -o ConnectTimeout=15 $BR 'test -d ~/bridge.raymondsbrowniii.com && test -d ~/downloads.raysbeats.com/previews && test -d ~/foc-bridge-private' || fail "bridge folders not as expected"
echo "bridge folders ok"
ROOT=$(ssh -o BatchMode=yes -o ConnectTimeout=15 $HUB 'for d in $(find "$HOME" -maxdepth 4 -path "*/plugins/system/rsbsppb" -type d 2>/dev/null); do echo "${d%/plugins/system/rsbsppb}"; done')
[ "$(printf '%s\n' "$ROOT" | grep -c .)" = 1 ] || fail "need exactly one hub web root, found: $(printf '%s\n' "$ROOT" | grep -c .)"
echo "hub web root found (1)"
ssh $HUB "test -f '$ROOT/walk-desk/index.php'" && echo "hub: walk-desk already installed (would update)" || echo "hub: walk-desk not installed yet (would install)"
ssh $BR 'test -f ~/bridge.raymondsbrowniii.com/walkdesk.php' && echo "bridge: endpoint already installed (would update)" || echo "bridge: endpoint not installed yet (would install)"
[ "$APPLY" = 1 ] || { echo "(dry run: nothing changed)"; exit 0; }
TS=$(date +%Y%m%d-%H%M%S)
echo "== bridge"
ssh $BR "set -e; mkdir -p ~/backups ~/foc-bridge-private/data/walkdesk; chmod 700 ~/foc-bridge-private/data/walkdesk
  [ -f ~/bridge.raymondsbrowniii.com/walkdesk.php ] && cp -a ~/bridge.raymondsbrowniii.com/walkdesk.php ~/backups/walkdesk-$TS.php || true
  [ -f ~/foc-bridge-private/data/walkdesk/state.json ] && cp -a ~/foc-bridge-private/data/walkdesk/state.json ~/backups/walkdesk-state-$TS.json || true
  [ -s ~/foc-bridge-private/data/walkdesk/secret ] || { umask 077; openssl rand -hex 32 > ~/foc-bridge-private/data/walkdesk/secret; }" || fail "bridge setup"
scp -q bridge-walkdesk/walkdesk.php $BR:bridge.raymondsbrowniii.com/walkdesk.php || fail "bridge copy"
echo "bridge updated"
echo "== hub"
ssh $HUB "set -e; mkdir -p '$ROOT/walk-desk'; [ -f '$ROOT/walk-desk/index.php' ] && cp -a '$ROOT/walk-desk/index.php' '$ROOT/walk-desk/index.php.bak-$TS' || true" || fail "hub folder"
scp -q hub-walkdesk/index.php hub-walkdesk/.htaccess hub-walkdesk/setpw.php $HUB:"$ROOT/walk-desk/" || fail "hub copy"
ssh $BR 'cat ~/foc-bridge-private/data/walkdesk/secret' | ssh $HUB "umask 077; cat > '$ROOT/walk-desk/.secret.tmp' && cd '$ROOT/walk-desk' && php -r '
\$old = is_file(\"config.php\") ? (require \"config.php\") : [];
\$c = [\"bridge_url\" => \"https://bridge.raymondsbrowniii.com/walkdesk.php\", \"secret\" => trim(file_get_contents(\".secret.tmp\")), \"pw_hash\" => \$old[\"pw_hash\"] ?? \"\"];
file_put_contents(\"config.php\", \"<?php return \" . var_export(\$c, true) . \";\n\"); chmod(\"config.php\", 0600);' && rm -f .secret.tmp" || fail "hub config"
echo "hub updated"
echo "== smoke test"
c=$(curl -s -o /dev/null -w '%{http_code}' -m 20 -d '{"action":"get"}' https://bridge.raymondsbrowniii.com/walkdesk.php); [ "$c" = 401 ] && echo "bridge refuses unsigned calls (401) ok" || fail "bridge unsigned call returned $c (want 401)"
curl -s -m 20 https://www.raymondsbrowniii.com/walk-desk/ | grep -q 'type=password' && echo "hub shows the password page ok" || fail "hub walk-desk page not showing the password form"
c=$(curl -s -o /dev/null -w '%{http_code}' -m 20 https://www.raymondsbrowniii.com/walk-desk/config.php); echo "config.php over the web: HTTP $c (body must be empty)"; [ -z "$(curl -s -m 20 https://www.raymondsbrowniii.com/walk-desk/config.php)" ] || fail "config.php returned content"
echo "DONE. Next: set the password once (setpw.php)."
