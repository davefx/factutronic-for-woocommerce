#!/usr/bin/env bash
# Starts a local Factutronic (API only, no worker: nothing is sent to the AEAT) for the contract tests in
# tests/live, with its own database in the Factutronic development PostgreSQL, a test account, an issuer and
# two series. Prints the variables the tests need.
#
#   eval "$(bin/live-factutronic.sh)"   then   vendor/bin/phpunit --group live
#   bin/live-factutronic.sh stop
#
# Needs the Factutronic repository (FACTUTRONIC_REPO, default ~/proyectos/factutronic) with a release build, and
# its development PostgreSQL (container factutronic-dev-pg, see its CLAUDE.md).
set -Eeuo pipefail
REPO=${FACTUTRONIC_REPO:-$HOME/proyectos/factutronic}
BIN=$REPO/target/release/factutronic
STATE=${FFW_TEST_CACHE:-$HOME/.cache/factutronic-for-woocommerce}/live
PORT=${FFW_LIVE_PORT:-18090}
DB=factutronic_ffw_live
export DATABASE_URL="postgres://factutronic:factutronic@127.0.0.1:55433/$DB"
# Placeholder producer data: this server only answers the contract tests.
export FACTUTRONIC_PRODUCTOR_NOMBRE="Pruebas" FACTUTRONIC_PRODUCTOR_NIF=00000000T FACTUTRONIC_AEAT_ENV=test
mkdir -p "$STATE"; chmod 700 "$STATE"

if [ "${1:-}" = stop ]; then
  [ -f "$STATE/pid" ] && kill "$(cat "$STATE/pid")" 2>/dev/null || true
  rm -f "$STATE/pid"
  exit 0
fi

if [ -f "$STATE/pid" ] && kill -0 "$(cat "$STATE/pid")" 2>/dev/null; then
  kill "$(cat "$STATE/pid")"; sleep 1
fi
docker exec factutronic-dev-pg dropdb -U factutronic --if-exists "$DB" >&2
docker exec factutronic-dev-pg createdb -U factutronic "$DB" >&2
"$BIN" migrate >&2
key=$("$BIN" admin create-account --name "WooCommerce contract tests" | grep -o 'ft_test_[A-Za-z0-9_-]*' | head -1)
umask 077; printf '%s' "$key" > "$STATE/key"
FACTUTRONIC_LISTEN=127.0.0.1:$PORT RUST_LOG=warn nohup "$BIN" serve >"$STATE/serve.log" 2>&1 &
echo $! > "$STATE/pid"
for _ in $(seq 50); do curl -fsS "http://127.0.0.1:$PORT/v1/issuers" -H "Authorization: Bearer $key" >/dev/null 2>&1 && break; sleep 0.2; done
api() { curl -fsS -X "$1" "http://127.0.0.1:$PORT$2" -H "Authorization: Bearer $key" -H 'Content-Type: application/json' -d "$3" >/dev/null; }
api POST /v1/issuers '{"nif":"B12345674","name":"Tienda de Pruebas, S.L.","territory":"comun","address":"Calle Mayor 1, 28001 Madrid"}'
api POST /v1/issuers/B12345674/series '{"code":"web","prefix":"W-","kind":"ordinary","padding":4}'
api POST /v1/issuers/B12345674/series '{"code":"web-r","prefix":"WR-","kind":"rectificative","padding":4}'
echo "export FFW_LIVE_URL=http://127.0.0.1:$PORT FFW_LIVE_KEY_FILE=$STATE/key"
