#!/usr/bin/env bash
# Builds factutronic-for-woocommerce.zip with what WordPress.org gets (everything but .distignore).
set -Eeuo pipefail
cd "$(dirname "$0")/.."
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
rsync -a --exclude-from=.distignore ./ "$tmp/factutronic-for-woocommerce/"
rm -f factutronic-for-woocommerce.zip
(cd "$tmp" && zip -qr - factutronic-for-woocommerce) > factutronic-for-woocommerce.zip
unzip -l factutronic-for-woocommerce.zip | tail -1
