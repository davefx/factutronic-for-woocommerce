#!/usr/bin/env bash
# Install the WordPress test scaffold + a WP install for PHPUnit integration tests.
# Standard pattern from `wp scaffold plugin-tests`.

set -euo pipefail

if [ "$#" -lt 3 ]; then
    echo "Usage: $0 <db-name> <db-user> <db-pass> [db-host] [wp-version] [skip-db-create]"
    exit 1
fi

DB_NAME="$1"
DB_USER="$2"
DB_PASS="$3"
DB_HOST="${4:-localhost}"
WP_VERSION="${5:-latest}"
SKIP_DB_CREATE="${6:-false}"

# Its own directories (not /tmp/wordpress): other plugins on this machine rebuild that one when they test.
CACHE_DIR="${FFW_TEST_CACHE:-$HOME/.cache/factutronic-for-woocommerce}"
WP_TESTS_DIR="${WP_TESTS_DIR:-$CACHE_DIR/wordpress-tests-lib}"
WP_CORE_DIR="${WP_CORE_DIR:-$CACHE_DIR/wordpress/}"
mkdir -p "$CACHE_DIR"

download() {
    if command -v curl >/dev/null 2>&1; then
        curl -fsSL -o "$2" "$1"
    elif command -v wget >/dev/null 2>&1; then
        wget -q -O "$2" "$1"
    else
        echo "Neither curl nor wget available"
        exit 1
    fi
}

if [ "$WP_VERSION" = "latest" ]; then
    download https://api.wordpress.org/core/version-check/1.7/ "$CACHE_DIR/wp-latest.json"
    WP_VERSION=$(grep -oP '"current":"\K[0-9.]+' "$CACHE_DIR/wp-latest.json" | head -1)
    echo "Latest WordPress: $WP_VERSION"
fi

# WordPress core
if [ ! -d "$WP_CORE_DIR" ]; then
    mkdir -p "$WP_CORE_DIR"
    download "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" "$CACHE_DIR/wordpress.tar.gz"
    tar --strip-components=1 -zxmf "$CACHE_DIR/wordpress.tar.gz" -C "$WP_CORE_DIR"
fi

# WP test library
if [ ! -d "$WP_TESTS_DIR" ]; then
    mkdir -p "$WP_TESTS_DIR"
    svn co --quiet "https://develop.svn.wordpress.org/tags/${WP_VERSION}/tests/phpunit/includes/" "$WP_TESTS_DIR/includes"
    svn co --quiet "https://develop.svn.wordpress.org/tags/${WP_VERSION}/tests/phpunit/data/" "$WP_TESTS_DIR/data"
fi

if [ ! -f "$WP_TESTS_DIR/wp-tests-config.php" ]; then
    download https://develop.svn.wordpress.org/trunk/wp-tests-config-sample.php "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s:dirname( __FILE__ ) . '/src/':'${WP_CORE_DIR}':" "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s/youremptytestdbnamehere/${DB_NAME}/" "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s/yourusernamehere/${DB_USER}/" "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s/yourpasswordhere/${DB_PASS}/" "$WP_TESTS_DIR/wp-tests-config.php"
    sed -i "s|localhost|${DB_HOST}|" "$WP_TESTS_DIR/wp-tests-config.php"
fi

if [ "$SKIP_DB_CREATE" != "true" ]; then
    # Parse host[:port|:socket]
    EXTRA=""
    if [[ "$DB_HOST" =~ ^(.+):([^:]+)$ ]]; then
        DB_HOSTNAME="${BASH_REMATCH[1]}"
        DB_SOCK_OR_PORT="${BASH_REMATCH[2]}"
        if [[ "$DB_SOCK_OR_PORT" =~ ^[0-9]+$ ]]; then
            EXTRA="--host=${DB_HOSTNAME} --port=${DB_SOCK_OR_PORT} --protocol=tcp"
        elif [ -n "$DB_SOCK_OR_PORT" ]; then
            EXTRA="--socket=${DB_SOCK_OR_PORT}"
        fi
    else
        EXTRA="--host=${DB_HOST} --protocol=tcp"
    fi
    mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS" $EXTRA 2>/dev/null || echo "Database may already exist"
fi

WP_PLUGINS_DIR="${WP_CORE_DIR}wp-content/plugins"
mkdir -p "$WP_PLUGINS_DIR"

install_wporg_plugin() {
    local slug="$1"
    local version="${2:-latest}"
    if [ ! -d "${WP_PLUGINS_DIR}/${slug}" ]; then
        echo "Installing ${slug} (${version})..."
        if [ "$version" = "latest" ]; then
            local url="https://downloads.wordpress.org/plugin/${slug}.zip"
        else
            local url="https://downloads.wordpress.org/plugin/${slug}.${version}.zip"
        fi
        download "$url" "$CACHE_DIR/${slug}.zip"
        unzip -q "$CACHE_DIR/${slug}.zip" -d "${WP_PLUGINS_DIR}/"
    fi
}

WC_VERSION="${WC_VERSION:-latest}"
install_wporg_plugin woocommerce "$WC_VERSION"

echo "WordPress test environment ready at:"
echo "  WP_CORE_DIR=${WP_CORE_DIR}"
echo "  WP_TESTS_DIR=${WP_TESTS_DIR}"
echo "  WP_PLUGINS_DIR=${WP_PLUGINS_DIR}"
