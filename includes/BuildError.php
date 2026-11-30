<?php
/**
 * An order that cannot be invoiced as it is. The message tells the shop what to fix.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class BuildError extends \RuntimeException {
}
