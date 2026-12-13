#!/usr/bin/env bash
# A local Factutronic for the manual's screenshots: the release binary with `serve` only (no worker, so nothing is
# ever sent to the AEAT), its own database in the Factutronic development PostgreSQL, a test account (ft_test_ key),
# the demo shop's issuer and its two series.
#
#   docs/manual/env/factutronic-api.sh start                 # creates everything the first time, then just serves
#   docs/manual/env/factutronic-api.sh reset-authorization   # the issuer back to "not authorized" (IZ860 guide)
#   docs/manual/env/factutronic-api.sh stop
#   docs/manual/env/factutronic-api.sh drop                  # stop and delete its database (next start is fresh)
#
# It listens on the Docker bridge gateway (172.17.0.1 by default), not on every interface: the wp-env containers
# reach it there. Its URL and key go to .api-url and .api-key in this folder (git ignores them), where seed.php
# reads them from inside the container.
#
# Needs the Factutronic repository (FACTUTRONIC_REPO, default ~/proyectos/factutronic) with a release build
# (cargo build --release) and its development PostgreSQL, the container factutronic-dev-pg, started.
set -Eeuo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
REPO=${FACTUTRONIC_REPO:-$HOME/proyectos/factutronic}
BIN=$REPO/target/release/factutronic
STATE=${FFW_MANUAL_STATE:-$HOME/.cache/factutronic-for-woocommerce/manual}
PORT=${FFW_MANUAL_API_PORT:-18091}
HOST=${FFW_MANUAL_API_HOST:-$(docker network inspect bridge -f '{{(index .IPAM.Config 0).Gateway}}')}
DB=factutronic_ffw_manual
NIF=B12345674
export DATABASE_URL="postgres://factutronic:factutronic@127.0.0.1:55433/$DB"
# Placeholder data for the service's own records: this server only answers the demo shop.
export FACTUTRONIC_PRODUCTOR_NOMBRE="Factutronic" FACTUTRONIC_PRODUCTOR_NIF=00000000T FACTUTRONIC_AEAT_ENV=test
mkdir -p "$STATE"; chmod 700 "$STATE"
psql() { docker exec -i factutronic-dev-pg psql -U factutronic -d "$DB" -qtA "$@"; }

stop() {
  if [ -f "$STATE/pid" ] && kill -0 "$(cat "$STATE/pid")" 2>/dev/null; then kill "$(cat "$STATE/pid")"; fi
  rm -f "$STATE/pid"
}

case "${1:-start}" in
  stop) stop; exit 0 ;;
  drop)
    stop
    docker exec factutronic-dev-pg dropdb -U factutronic --if-exists "$DB"
    rm -f "$STATE/key" "$HERE/.api-key" "$HERE/.api-url"
    exit 0 ;;
  reset-authorization)
    echo "UPDATE issuers SET verifactu_authorization = 'unknown', authorization_valid_until = NULL, authorization_declared_at = NULL WHERE nif = '$NIF';" | psql
    exit 0 ;;
  start) ;;
  *) echo "usage: $0 start|stop|reset-authorization|drop" >&2; exit 2 ;;
esac

stop
fresh=
if ! docker exec factutronic-dev-pg psql -U factutronic -lqt | cut -d'|' -f1 | grep -qw "$DB"; then
  docker exec factutronic-dev-pg createdb -U factutronic "$DB"
  fresh=1
fi
"$BIN" migrate >/dev/null
if [ -n "$fresh" ] || [ ! -s "$STATE/key" ]; then
  key=$("$BIN" admin create-account --name "Factutronic for WooCommerce manual" | grep -o 'ft_test_[A-Za-z0-9_-]*' | head -1)
  (umask 077; printf '%s' "$key" > "$STATE/key")
  fresh=1
fi
key=$(cat "$STATE/key")

FACTUTRONIC_LISTEN=$HOST:$PORT RUST_LOG=warn nohup "$BIN" serve >"$STATE/serve.log" 2>&1 &
echo $! > "$STATE/pid"
url=http://$HOST:$PORT
for _ in $(seq 50); do curl -fsS "$url/v1/issuers" -H "Authorization: Bearer $key" >/dev/null 2>&1 && break; sleep 0.2; done

if [ -n "$fresh" ]; then
  api() { curl -fsS -X "$1" "$url$2" -H "Authorization: Bearer $key" -H 'Content-Type: application/json' -d "$3" >/dev/null; }
  api POST /v1/issuers "{\"nif\":\"$NIF\",\"name\":\"Librería El Tintero, S.L.\",\"territory\":\"comun\",\"address\":\"Calle de la Imprenta 12, 46001 Valencia\"}"
  api POST /v1/issuers/$NIF/series '{"code":"web","prefix":"W-","kind":"ordinary","padding":4}'
  api POST /v1/issuers/$NIF/series '{"code":"web-r","prefix":"WR-","kind":"rectificative","padding":4}'
  # The shop's logo on the PDF: a plain wordmark.
  convert -size 520x140 xc:white -font DejaVu-Serif-Bold -pointsize 54 -fill '#6b2d1f' -gravity center \
    -annotate +0+0 'El Tintero' "$STATE/logo.png"
  curl -fsS -X PUT "$url/v1/issuers/$NIF/logo" -H "Authorization: Bearer $key" -H 'Content-Type: image/png' \
    --data-binary @"$STATE/logo.png" >/dev/null
fi

# For seed.php, inside the container (this folder is mounted with the plugin).
(umask 077; printf '%s' "$key" > "$HERE/.api-key")
chmod 644 "$HERE/.api-key" # The container's user is not the host's; the key only opens this local server.
printf '%s' "$url" > "$HERE/.api-url"
echo "Factutronic API on $url (log: $STATE/serve.log)"
