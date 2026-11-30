<?php
/**
 * Removes the plugin settings. Invoices and their data stay in the orders: they are part of the store's records.
 *
 * @package Factutronic\WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array(
	'factutronic_api_url',
	'factutronic_api_key',
	'factutronic_issuer_nif',
	'factutronic_issuer_tax',
	'factutronic_issuer',
	'factutronic_series',
	'factutronic_rectificative_series',
	'factutronic_trigger',
	'factutronic_simplified_limit',
	'factutronic_require_nif',
	'factutronic_exempt_operation',
	'factutronic_exempt_reason',
	'factutronic_refunds',
	'factutronic_webhook_secret',
	'factutronic_webhook_id',
	'factutronic_webhook_url',
	'factutronic_authorization_alert',
	'woocommerce_factutronic_customer_invoice_settings',
) as $factutronic_option ) {
	delete_option( $factutronic_option );
}
delete_transient( 'factutronic_issuers' );
delete_transient( 'factutronic_series' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'factutronic' );
}
