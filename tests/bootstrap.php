<?php
/**
 * PHPUnit bootstrap: WordPress test scaffold, WooCommerce and the plugin under test.
 *
 * Install the environment once with bin/install-wp-tests.sh (see bin/test-local.sh).
 */

$_cache     = getenv( 'FFW_TEST_CACHE' ) ?: getenv( 'HOME' ) . '/.cache/factutronic-for-woocommerce';
$_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: $_cache . '/wordpress-tests-lib';
$_core_dir  = getenv( 'WP_CORE_DIR' ) ?: $_cache . '/wordpress/';

if ( ! file_exists( "{$_tests_dir}/includes/functions.php" ) ) {
	echo "WordPress test scaffold not found at {$_tests_dir}. Run bin/test-local.sh." . PHP_EOL;
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once "{$_tests_dir}/includes/functions.php";

tests_add_filter(
	'muplugins_loaded',
	function () use ( $_core_dir ) {
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
		require_once rtrim( $_core_dir, '/' ) . '/wp-content/plugins/woocommerce/woocommerce.php';
		// Loaded from the plugins folder, through a link, as WordPress would: plugin_basename() and the translation
		// path depend on it.
		$link = rtrim( $_core_dir, '/' ) . '/wp-content/plugins/factutronic-for-woocommerce';
		if ( ! file_exists( $link ) ) {
			symlink( dirname( __DIR__ ), $link );
		}
		wp_register_plugin_realpath( $link . '/factutronic-for-woocommerce.php' );
		require_once $link . '/factutronic-for-woocommerce.php';
	}
);

tests_add_filter(
	'setup_theme',
	function () {
		WC_Install::install();
		// FFW_HPOS=1: orders in WooCommerce's own tables (the default in new stores) instead of posts.
		if ( getenv( 'FFW_HPOS' ) ) {
			wc_get_container()->get( Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
			update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
			update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		}
		// The tests create orders through the CRUD API: they work the same with HPOS or posts.
		$GLOBALS['wp_roles'] = null;
		wp_roles();
	}
);

// The mailer registers its hooks when it is first created; created inside a test, they would be lost when the test
// framework restores the hooks afterwards.
tests_add_filter( 'init', fn() => WC()->mailer(), 100 );

require "{$_tests_dir}/includes/bootstrap.php";
require_once __DIR__ . '/helpers/FakeFactutronic.php';
require_once __DIR__ . '/helpers/TestCase.php';
