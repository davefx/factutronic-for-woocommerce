<?php
/**
 * Wires every part of the plugin once WooCommerce is loaded.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'init', array( self::class, 'load_textdomain' ) );
		Orders::register();
		Refunds::register();
		Webhooks::register_hooks();
		Checkout::register();
		Documents::register();
		Emails::register();
		if ( is_admin() ) {
			Admin\SettingsPage::register();
			Admin\OrderBox::register();
		}
	}

	public static function load_textdomain(): void {
		load_plugin_textdomain( 'factutronic-for-woocommerce', false, dirname( plugin_basename( FACTUTRONIC_WC_FILE ) ) . '/languages' );
	}
}
