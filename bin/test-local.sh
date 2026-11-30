#!/usr/bin/env bash
# The whole suite: posts and HPOS order storage, and, if a local Factutronic is running, the contract tests.
#
#   bin/test-local.sh            (first time: installs WordPress, WooCommerce and a MariaDB container for the tests)
set -Eeuo pipefail
cd "$(dirname "$0")/.."
CACHE=${FFW_TEST_CACHE:-$HOME/.cache/factutronic-for-woocommerce}
if ! docker ps --format '{{.Names}}' | grep -qx ffw-test-mariadb; then
  docker start ffw-test-mariadb >/dev/null 2>&1 || docker run -d --name ffw-test-mariadb --restart unless-stopped \
    -e MARIADB_ROOT_PASSWORD=ffw -e MARIADB_DATABASE=wp_tests -e MARIADB_USER=wp -e MARIADB_PASSWORD=wp \
    -p 127.0.0.1:33307:3306 mariadb:11 >/dev/null
  for _ in $(seq 30); do docker exec ffw-test-mariadb mariadb -uwp -pwp -e 'select 1' wp_tests >/dev/null 2>&1 && break; sleep 1; done
fi
[ -f "$CACHE/wordpress-tests-lib/wp-tests-config.php" ] || bash bin/install-wp-tests.sh wp_tests wp wp 127.0.0.1:33307 latest true
[ -d vendor ] || composer install -q
echo "── Posts"; vendor/bin/phpunit
echo "── HPOS"; FFW_HPOS=1 vendor/bin/phpunit
if [ -f "$CACHE/live/pid" ] && kill -0 "$(cat "$CACHE/live/pid")" 2>/dev/null; then
  echo "── Contract (local Factutronic)"
  FFW_LIVE_URL=http://127.0.0.1:${FFW_LIVE_PORT:-18090} FFW_LIVE_KEY_FILE=$CACHE/live/key vendor/bin/phpunit --testsuite live
else
  echo "── Contract tests skipped: start a local Factutronic with bin/live-factutronic.sh"
fi
