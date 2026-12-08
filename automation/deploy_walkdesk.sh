#!/usr/bin/env bash
# deploy_walkdesk.sh: install the Walk Desk (bridge endpoint + hub page). Dry run by default (APPLY=1 to change things).
# Safe to run twice: keeps the existing secret and password hash, backs up before overwriting. Never prints the secret.
set -u
APPLY=${APPLY:-0}; BR=${BR:-rsb3b}; HUB=${HUB:-rsb3}
cd "$(dirname "$0")/.." || exit 1
fail() { echo "FAILED: $1"; exit 1; }
for f in bridge-walkdesk/*.php hub-walkdesk/*.php; do php -l "$f" >/dev/null || fail "php syntax check: $f"; done
echo "syntax ok"
ssh -o BatchMode=yes -o ConnectTimeout=15 $BR 'test -d ~/bridge.raymondsbrowniii.com && test -d ~/downloads.raysbeats.com/previews && test -d ~/foc-bridge-private' || fail "bridge folders not as expected"
echo "bridge folders ok"
ROOT=$(ssh -o BatchMode=yes -o ConnectTimeout=15 $HUB 'for d in $(find "$HOME" -maxdepth 4 -path "*/plugins/system/rsbsppb" -type d 2>/dev/null); do echo "${d%/plugins/system/rsbsppb}"; done')
[ "$(printf '%s\n' "$ROOT" | grep -c .)" = 1 ] || fail "need exactly one hub web root, found: $(printf '%s\n' "$ROOT" | grep -c .)"
echo "hub web root found (1)"
echo "hub: login/profile menu items (read-only)"
ssh $HUB "cd '$ROOT' && php -r 'require \"configuration.php\"; \$j=new JConfig(); \$d=new PDO(\"mysql:host=\".\$j->host.\";dbname=\".\$j->db.\";charset=utf8mb4\",\$j->user,\$j->password); foreach(\$d->query(\"SELECT id,title,alias,link,published,params FROM \".\$j->dbprefix.\"menu WHERE client_id=0 AND link LIKE \\\"%com_users%\\\"\") as \$r){\$p=json_decode(\$r[\"params\"],true)?:[]; echo \$r[\"id\"].\" | \".\$r[\"title\"].\" | /\".\$r[\"alias\"].\" | \".\$r[\"link\"].\" | pub=\".\$r[\"published\"].\" | login_redirect=\".(\$p[\"login_redirect_url\"]??\"\").\"/\".(\$p[\"login_redirect_menuitem\"]??\"\").\"\\n\";}'" 2>&1 | head -20
ssh $HUB "test -f '$ROOT/walk-desk/index.php'" && echo "hub: walk-desk already installed (would update)" || echo "hub: walk-desk not installed yet (would install)"
ssh $BR 'test -f ~/bridge.raymondsbrowniii.com/walkdesk.php' && echo "bridge: endpoint already installed (would update)" || echo "bridge: endpoint not installed yet (would install)"
[ "$APPLY" = 1 ] || { echo "(dry run: nothing changed)"; exit 0; }
TS=$(date +%Y%m%d-%H%M%S)
echo "== bridge"
ssh $BR "set -e; mkdir -p ~/backups ~/foc-bridge-private/data/walkdesk; chmod 700 ~/foc-bridge-private/data/walkdesk
  [ -f ~/bridge.raymondsbrowniii.com/walkdesk.php ] && cp -a ~/bridge.raymondsbrowniii.com/walkdesk.php ~/backups/walkdesk-$TS.php || true
  [ -f ~/foc-bridge-private/data/walkdesk/state.json ] && cp -a ~/foc-bridge-private/data/walkdesk/state.json ~/backups/walkdesk-state-$TS.json || true
  [ -s ~/foc-bridge-private/data/walkdesk/secret ] || { umask 077; openssl rand -hex 32 > ~/foc-bridge-private/data/walkdesk/secret; }" || fail "bridge setup"
scp -q bridge-walkdesk/walkdesk.php bridge-walkdesk/walklib.json $BR:bridge.raymondsbrowniii.com/ || fail "bridge copy"
echo "bridge updated"
echo "== hub"
ssh $HUB "set -e; mkdir -p '$ROOT/walk-desk'; [ -f '$ROOT/walk-desk/index.php' ] && cp -a '$ROOT/walk-desk/index.php' '$ROOT/walk-desk/index.php.bak-$TS' || true" || fail "hub folder"
scp -q hub-walkdesk/*.php hub-walkdesk/.htaccess $HUB:"$ROOT/walk-desk/" || fail "hub copy"
ssh $BR 'cat ~/foc-bridge-private/data/walkdesk/secret' | ssh $HUB "umask 077; cat > '$ROOT/walk-desk/.secret.tmp' && cd '$ROOT/walk-desk' && php -r '
\$old = is_file(\"config.php\") ? (require \"config.php\") : [];
\$c = [\"bridge_url\" => \"https://bridge.raymondsbrowniii.com/walkdesk.php\", \"secret\" => trim(file_get_contents(\".secret.tmp\")), \"pw_hash\" => \$old[\"pw_hash\"] ?? \"\"];
file_put_contents(\"config.php\", \"<?php return \" . var_export(\$c, true) . \";\n\"); chmod(\"config.php\", 0600);' && rm -f .secret.tmp" || fail "hub config"
echo "hub updated"
echo "== smoke test"
c=$(curl -s -o /dev/null -w '%{http_code}' -m 20 -d '{"action":"get"}' https://bridge.raymondsbrowniii.com/walkdesk.php); [ "$c" = 401 ] && echo "bridge refuses unsigned calls (401) ok" || fail "bridge unsigned call returned $c (want 401)"
c=$(curl -s -o /tmp/wd-gate.html -w '%{http_code}' -m 20 https://www.raymondsbrowniii.com/walk-desk/); { [ "$c" = 403 ] && grep -q 'Super Users' /tmp/wd-gate.html; } && echo "hub gate shows the Super Users page (403) ok" || fail "hub walk-desk page returned $c, not the Super Users gate"
curl -s -m 20 "https://www.raymondsbrowniii.com/walk-desk/?pw=1" | grep -q 'type=password' && echo "back-door password page ok" || fail "?pw=1 password page missing"
B=$(curl -s -m 20 https://www.raymondsbrowniii.com/walk-desk/config.php); case "$B" in *bridge_url*|*pw_hash*|*\$2y\$*) fail "config.php is readable over the web";; *) echo "config.php is not readable over the web ok";; esac
echo "DONE. Next: set the password once (setpw.php)."
