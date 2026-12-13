<?php
/**
 * Plugin Name:       Factutronic for WooCommerce
 * Plugin URI:        https://factutronic.com/
 * Description:       Issues your WooCommerce invoices through Factutronic: VERI*FACTU records sent to the AEAT, TicketBAI in Álava and Gipuzkoa, the PDF with its QR code, and rectificative invoices for refunds.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            DaveFX
 * Author URI:        https://davefx.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       factutronic-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.9
 * WC tested up to:   11.3
 *
 * @package Factutronic\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'FACTUTRONIC_WC_VERSION', '1.0.1' );
define( 'FACTUTRONIC_WC_FILE', __FILE__ );
define( 'FACTUTRONIC_WC_DIR', __DIR__ );

require_once __DIR__ . '/libraries/dfx-plugin-showcase/load.php';

spl_autoload_register(
	function ( $class ) {
		$prefix = 'Factutronic\\WooCommerce\\';
		if ( ! str_starts_with( $class, $prefix ) ) {
			return;
		}
		$file = FACTUTRONIC_WC_DIR . '/includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FACTUTRONIC_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FACTUTRONIC_WC_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( \Factutronic\WooCommerce\Plugin::class, 'init' ) );
