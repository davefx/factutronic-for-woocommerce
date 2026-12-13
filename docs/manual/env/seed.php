<?php
/**
 * Seeds the screenshot environment with a small, believable shop: Librería El Tintero, a bookshop and stationer in
 * Valencia that invoices through the local Factutronic started by factutronic-api.sh. Run inside wp-env:
 *
 *   npx @wordpress/env run cli wp eval-file wp-content/plugins/factutronic-for-woocommerce/docs/manual/env/seed.php es
 *
 * Takes the manual's language (en or es): products and orders are in that language, so their invoices are too.
 * Idempotent: products, pages and users are found by slug or login, and each language's orders are created once
 * (and again if the Factutronic account changes, since their invoices live there). Prints the ids capture.js
 * needs as JSON on the last line.
 *
 * Every person, company and tax ID here is fictional; the tax IDs only have valid check digits.
 */

use Factutronic\WooCommerce\Admin\SettingsPage;
use Factutronic\WooCommerce\Orders;

if ( ! defined( 'WP_CLI' ) ) {
	exit( 'Run through WP-CLI.' );
}

$lang = isset( $args[0] ) && 'es' === $args[0] ? 'es' : 'en';

// wp-env sends no mail: let every email count as sent, so the orders don't fill up with "failed to send" notes.
add_filter( 'pre_wp_mail', '__return_true' );
$GLOBALS['ffw_manual_lang'] = $lang; // eval-file runs inside a function: make it reachable.

/** The shop's own content in the manual's language. Slugs never change, so a re-run renames in place. */
function ffw_manual_t( $key ) {
	static $t = array(
		'shop'          => array( 'Shop', 'Tienda' ),
		'classic'       => array( 'Checkout (classic)', 'Finalizar compra (clásico)' ),
		'novel'         => array( 'The Garden of Words (novel)', 'El jardín de las palabras (novela)' ),
		'novel_desc'    => array( 'A family saga between Valencia and Buenos Aires. Paperback, 412 pages.', 'Una saga familiar entre Valencia y Buenos Aires. Rústica, 412 páginas.' ),
		'ebook'         => array( 'Calligraphy Handbook (ebook)', 'Manual de caligrafía (libro electrónico)' ),
		'ebook_desc'    => array( 'Download it in EPUB and PDF.', 'Descárgalo en EPUB y PDF.' ),
		'pen'           => array( 'Tintero fountain pen', 'Pluma estilográfica Tintero' ),
		'pen_desc'      => array( 'Steel nib, blue ink cartridge included.', 'Plumín de acero, con cartucho de tinta azul.' ),
		'notebook'      => array( 'A5 hardcover notebook', 'Cuaderno de tapa dura A5' ),
		'notebook_desc' => array( '192 dotted pages, 100 g paper.', '192 páginas punteadas, papel de 100 g.' ),
		'collector'     => array( 'Collector\'s fountain pen, limited edition', 'Pluma de colección, edición limitada' ),
		'collector_desc'=> array( 'Hand-turned ebonite, 18k gold nib. Numbered, 1 of 150.', 'Ebonita torneada a mano, plumín de oro de 18 quilates. Numerada, 1 de 150.' ),
		'workshop'      => array( 'Calligraphy workshop (Saturday morning)', 'Taller de caligrafía (sábado por la mañana)' ),
		'workshop_desc' => array( 'Three hours in the shop, materials included.', 'Tres horas en la tienda, con el material incluido.' ),
		'reason'        => array( 'Damaged in transit', 'Llegó dañada en el transporte' ),
		'zone'          => array( 'Spain', 'España' ),
		'flat'          => array( 'Standard shipping', 'Envío estándar' ),
	);
	return $t[ $key ][ 'es' === $GLOBALS['ffw_manual_lang'] ? 1 : 0 ];
}

/* ------------------------------------------------------------------ the shop -- */

update_option( 'blogname', 'Librería El Tintero' );
update_option( 'blogdescription', '' );
wp_update_post( array( 'ID' => wc_get_page_id( 'shop' ), 'post_title' => ffw_manual_t( 'shop' ) ) );

$wc_options = array(
	'woocommerce_coming_soon'                   => 'no',
	'woocommerce_store_pages_only'              => 'no',
	'woocommerce_onboarding_profile'            => array( 'skipped' => true ),
	'woocommerce_task_list_hidden'              => 'yes',
	'woocommerce_task_list_complete'            => 'yes',
	'woocommerce_show_marketplace_suggestions'  => 'no',
	'woocommerce_allow_tracking'                => 'no',
	'woocommerce_default_country'               => 'ES:V',
	'woocommerce_store_address'                 => 'Calle de la Imprenta 12',
	'woocommerce_store_city'                    => 'Valencia',
	'woocommerce_store_postcode'                => '46001',
	'woocommerce_currency'                      => 'EUR',
	'woocommerce_currency_pos'                  => 'right_space',
	'woocommerce_price_decimal_sep'             => ',',
	'woocommerce_price_thousand_sep'            => '.',
	'woocommerce_calc_taxes'                    => 'yes',
	'woocommerce_prices_include_tax'            => 'yes',
	'woocommerce_tax_based_on'                  => 'billing',
	'woocommerce_tax_display_shop'              => 'incl',
	'woocommerce_tax_display_cart'              => 'incl',
	'woocommerce_tax_total_display'             => 'itemized',
	'woocommerce_shipping_tax_class'            => '', // Shipping always at the standard rate.
	'woocommerce_ship_to_countries'             => '',
	'woocommerce_specific_allowed_countries'    => array(),
	'woocommerce_enable_guest_checkout'         => 'yes',
	'woocommerce_enable_checkout_login_reminder'=> 'no',
);
foreach ( $wc_options as $name => $value ) {
	update_option( $name, $value );
}

foreach ( array( 'bacs', 'cod' ) as $gateway ) {
	$settings            = get_option( "woocommerce_{$gateway}_settings", array() );
	$settings['enabled'] = 'yes';
	update_option( "woocommerce_{$gateway}_settings", $settings );
}

/* --------------------------------------------------------------------- taxes -- */

// Books at 4 %, everything else at 21 %, and a class for retailers under the equivalence surcharge (VAT plus its
// surcharge as a second rate). Rates are created once and never deleted: issued orders keep their ids.
foreach ( array( 'Superreducido' => 'superreducido', 'Recargo de equivalencia' => 'recargo-de-equivalencia' ) as $name => $slug ) {
	if ( ! in_array( $slug, WC_Tax::get_tax_class_slugs(), true ) ) {
		WC_Tax::create_tax_class( $name, $slug );
	}
}

function ffw_manual_rate( $class, $rate, $name, $priority ) {
	global $wpdb;
	$id = $wpdb->get_var( $wpdb->prepare(
		"SELECT tax_rate_id FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate_country = 'ES' AND tax_rate_class = %s AND tax_rate_priority = %d",
		$class,
		$priority
	) );
	$data = array(
		'tax_rate_country'  => 'ES',
		'tax_rate'          => $rate,
		'tax_rate_name'     => $name,
		'tax_rate_priority' => $priority,
		'tax_rate_compound' => 0,
		'tax_rate_shipping' => '' === $class ? 1 : 0,
		'tax_rate_class'    => $class,
	);
	return $id ? (int) $id : WC_Tax::_insert_tax_rate( $data );
}

ffw_manual_rate( '', '21.0000', 'IVA', 1 );
ffw_manual_rate( 'superreducido', '4.0000', 'IVA', 1 );
ffw_manual_rate( 'recargo-de-equivalencia', '21.0000', 'IVA', 1 );
ffw_manual_rate( 'recargo-de-equivalencia', '5.2000', 'RE', 2 );

/* ------------------------------------------------------------------ shipping -- */

$zone = null;
foreach ( WC_Shipping_Zones::get_zones() as $z ) {
	if ( in_array( $z['zone_name'], array( 'Spain', 'España' ), true ) ) {
		$zone = new WC_Shipping_Zone( $z['id'] );
	}
}
if ( ! $zone ) {
	$zone = new WC_Shipping_Zone();
	$zone->add_location( 'ES', 'country' );
	$zone->save();
	$instance = $zone->add_shipping_method( 'flat_rate' );
	update_option( "woocommerce_flat_rate_{$instance}_settings", array( 'title' => ffw_manual_t( 'flat' ), 'tax_status' => 'taxable', 'cost' => '4.05' ) );
}
$zone->set_zone_name( ffw_manual_t( 'zone' ) );
$zone->save();
foreach ( $zone->get_shipping_methods() as $method ) {
	$s          = get_option( $method->get_instance_option_key(), array() );
	$s['title'] = ffw_manual_t( 'flat' );
	update_option( $method->get_instance_option_key(), $s );
}

/* ---------------------------------------------------------------- the plugin -- */

$env = WP_CONTENT_DIR . '/plugins/factutronic-for-woocommerce/docs/manual/env';
$key = is_readable( "$env/.api-key" ) ? trim( (string) file_get_contents( "$env/.api-key" ) ) : '';
$url = is_readable( "$env/.api-url" ) ? trim( (string) file_get_contents( "$env/.api-url" ) ) : '';
if ( '' === $key || '' === $url || ! str_starts_with( $key, 'ft_test_' ) ) {
	WP_CLI::error( 'Start the local Factutronic first: docs/manual/env/factutronic-api.sh start' );
}

update_option( 'factutronic_api_url', $url );
update_option( 'factutronic_api_key', $key );
update_option( 'factutronic_issuer_nif', 'B12345674' );
update_option( 'factutronic_series', 'web' );
update_option( 'factutronic_rectificative_series', 'web-r' );
update_option( 'factutronic_trigger', 'paid' );
update_option( 'factutronic_simplified_limit', '3000' );
update_option( 'factutronic_require_nif', 'yes' );
update_option( 'factutronic_exempt_operation', '' );
update_option( 'factutronic_exempt_reason', '' );
update_option( 'factutronic_refunds', 'rectify' );
delete_option( 'factutronic_authorization_alert' );
delete_transient( 'factutronic_issuers' );
delete_transient( 'factutronic_series' );
SettingsPage::after_save(); // Reads the issuer, as saving the settings does.

// A new Factutronic account (factutronic-api.sh drop) knows none of the old invoices: start the orders again.
$account = substr( hash( 'sha256', $key ), 0, 16 );
if ( get_option( 'ffw_manual_account' ) !== $account ) {
	foreach ( wc_get_orders( array( 'limit' => -1, 'meta_key' => '_ffw_manual', 'return' => 'ids' ) ) as $old ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		wc_get_order( $old )->delete( true );
	}
	global $wpdb;
	// delete_option, not a DELETE query: the options cache would keep the old ids, and update_option would then
	// try to update rows that are gone.
	foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'ffw\\_manual\\_order\\_%'" ) as $name ) {
		delete_option( $name );
	}
	update_option( 'ffw_manual_account', $account );
}

/* ----------------------------------------------------------------- products -- */

function ffw_manual_product( $slug, $key, $price, $args = array() ) {
	$existing = get_page_by_path( $slug, OBJECT, 'product' );
	$product  = $existing ? wc_get_product( $existing->ID ) : new WC_Product_Simple();
	$product->set_name( ffw_manual_t( $key ) );
	$product->set_slug( $slug );
	$product->set_status( 'publish' );
	$product->set_short_description( ffw_manual_t( $key . '_desc' ) );
	$product->set_regular_price( $price );
	$product->set_tax_class( $args['class'] ?? '' );
	$product->set_tax_status( $args['tax_status'] ?? 'taxable' );
	$product->set_virtual( ! empty( $args['virtual'] ) );
	$product->set_downloadable( ! empty( $args['downloadable'] ) );
	$product->save();
	return $product;
}

$novel     = ffw_manual_product( 'el-jardin-de-las-palabras', 'novel', '18.90', array( 'class' => 'superreducido' ) );
$ebook     = ffw_manual_product( 'manual-de-caligrafia', 'ebook', '9.90', array( 'class' => 'superreducido', 'virtual' => true, 'downloadable' => true ) );
$pen       = ffw_manual_product( 'pluma-tintero', 'pen', '34.90' );
$notebook  = ffw_manual_product( 'cuaderno-a5', 'notebook', '12.50' );
$collector = ffw_manual_product( 'pluma-de-coleccion', 'collector', '3450' );
// The shop marked the workshop as untaxed (education) but has not set the exemption yet: the error case.
$workshop  = ffw_manual_product( 'taller-de-caligrafia', 'workshop', '45', array( 'tax_status' => 'none', 'virtual' => true ) );

/* --------------------------------------------------------- pages and users -- */

$classic = get_page_by_path( 'checkout-classic' );
$classic_id = $classic ? $classic->ID : wp_insert_post( array(
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_name'    => 'checkout-classic',
	'post_content' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->',
) );
wp_update_post( array( 'ID' => $classic_id, 'post_title' => ffw_manual_t( 'classic' ) ) );

$lucia = get_user_by( 'login', 'lucia.navarro' );
if ( ! $lucia ) {
	$lucia = get_user_by( 'id', wp_insert_user( array(
		'user_login' => 'lucia.navarro',
		'user_email' => 'lucia.navarro@example.test',
		'first_name' => 'Lucía',
		'last_name'  => 'Navarro',
		'role'       => 'customer',
	) ) );
}
wp_set_password( 'demo-password', $lucia->ID ); // A local demo account, for the My Account screenshots.
update_user_meta( $lucia->ID, 'locale', 'es' === $lang ? 'es_ES' : 'en_US' );

/* ------------------------------------------------------------------- orders -- */

/**
 * One demo order per key and language, created and paid once (paying it issues the invoice, as in a real shop).
 * $spec: billing (array), items (list of [product, qty, tax class or null]), shipping (bool), nif, customer.
 */
function ffw_manual_order( $key, $spec, $after = null ) {
	$option = "ffw_manual_order_{$key}_{$GLOBALS['ffw_manual_lang']}";
	$id     = (int) get_option( $option );
	if ( $id && wc_get_order( $id ) ) {
		return $id;
	}
	$order = wc_create_order( array( 'customer_id' => $spec['customer'] ?? 0 ) );
	foreach ( $spec['items'] as $line ) {
		$order->add_product( $line[0], $line[1], empty( $line[2] ) ? array() : array( 'tax_class' => $line[2] ) );
	}
	$billing = $spec['billing'] + array( 'email' => sanitize_user( strtolower( remove_accents( $spec['billing']['first_name'] . '.' . $spec['billing']['last_name'] ) ), true ) . '@example.test' );
	foreach ( $billing as $field => $value ) {
		$order->{"set_billing_{$field}"}( $value );
		if ( 'email' !== $field && 'phone' !== $field ) {
			$order->{"set_shipping_{$field}"}( $value );
		}
	}
	if ( ! empty( $spec['shipping'] ) ) {
		$ship = new WC_Order_Item_Shipping();
		$ship->set_method_title( ffw_manual_t( 'flat' ) );
		$ship->set_method_id( 'flat_rate' );
		$ship->set_total( '4.05' );
		$order->add_item( $ship );
	}
	if ( ! empty( $spec['nif'] ) ) {
		$order->update_meta_data( '_billing_nif', $spec['nif'] );
	}
	$order->update_meta_data( '_ffw_manual', $key );
	$order->set_payment_method( 'bacs' );
	$order->set_payment_method_title( 'es' === $GLOBALS['ffw_manual_lang'] ? 'Transferencia bancaria directa' : 'Direct bank transfer' );
	$order->set_created_via( 'checkout' );
	$order->calculate_totals();
	$order->save();
	if ( $after ) {
		$after( $order );
	} else {
		$order->payment_complete(); // The plugin issues the invoice here ("When the order is paid").
	}
	update_option( $option, $order->get_id() );
	return $order->get_id();
}

$valencia = array( 'country' => 'ES', 'state' => 'V', 'city' => 'Valencia' );

// 1. A simplified invoice: a customer without tax ID.
$o_simplified = ffw_manual_order( 'simplified', array(
	'customer' => $lucia->ID,
	'billing'  => array( 'first_name' => 'Lucía', 'last_name' => 'Navarro', 'address_1' => 'Calle de Cirilo Amorós 30', 'postcode' => '46004', 'email' => 'lucia.navarro@example.test', 'phone' => '600000001' ) + $valencia,
	'items'    => array( array( $novel, 1 ), array( $notebook, 2 ) ),
	'shipping' => true,
) );

// 2. A full invoice for a person who gave a tax ID, over the 3,000 € limit.
$o_full = ffw_manual_order( 'full', array(
	'billing' => array( 'first_name' => 'Javier', 'last_name' => 'Ortega', 'address_1' => 'Calle de Atocha 81', 'postcode' => '28012', 'city' => 'Madrid', 'state' => 'M', 'country' => 'ES', 'phone' => '600000002' ),
	'items'   => array( array( $collector, 1 ) ),
	'nif'     => '12345678Z',
) );

// 3. A retailer under the equivalence surcharge: VAT plus surcharge on each line.
$o_surcharge = ffw_manual_order( 'surcharge', array(
	'billing' => array( 'first_name' => 'Andrés', 'last_name' => 'Prieto', 'company' => 'Papelería Arcoíris, S.L.', 'address_1' => 'Avenida del Puerto 140', 'postcode' => '46023', 'phone' => '600000003' ) + $valencia,
	'items'   => array( array( $pen, 10, 'recargo-de-equivalencia' ), array( $notebook, 20, 'recargo-de-equivalencia' ) ),
	'nif'     => 'B98765431',
) );

// 4. An intra-Community sale to a French bookshop with a VAT number: no Spanish VAT (E5).
$o_eu = ffw_manual_order( 'intra_eu', array(
	'billing' => array( 'first_name' => 'Camille', 'last_name' => 'Martin', 'company' => 'Librairie du Canal SARL', 'address_1' => '12 quai de Jemmapes', 'postcode' => '75010', 'city' => 'Paris', 'country' => 'FR', 'phone' => '600000004' ),
	'items'   => array( array( $novel, 15 ) ),
	'nif'     => 'FR12345678901',
) );

// 5. An export: books sent to a customer in Switzerland (E2), still a simplified invoice.
$o_export = ffw_manual_order( 'export', array(
	'billing' => array( 'first_name' => 'Emma', 'last_name' => 'Keller', 'address_1' => 'Seefeldstrasse 15', 'postcode' => '8008', 'city' => 'Zürich', 'country' => 'CH', 'phone' => '600000005' ),
	'items'   => array( array( $novel, 2 ), array( $notebook, 1 ) ),
) );

// 6. A refund: Lucía's pen arrived damaged; the refund issues a rectificative invoice (R5).
$o_refund = ffw_manual_order( 'refund', array(
	'customer' => $lucia->ID,
	'billing'  => array( 'first_name' => 'Lucía', 'last_name' => 'Navarro', 'address_1' => 'Calle de Cirilo Amorós 30', 'postcode' => '46004', 'email' => 'lucia.navarro@example.test', 'phone' => '600000001' ) + $valencia,
	'items'    => array( array( $pen, 1 ), array( $novel, 1 ) ),
	'shipping' => true,
) );
$refund_order = wc_get_order( $o_refund );
if ( ! $refund_order->get_refunds() ) {
	$line_items = array();
	foreach ( $refund_order->get_items() as $item_id => $item ) {
		if ( $item->get_product_id() === $pen->get_id() ) {
			$line_items[ $item_id ] = array(
				'qty'          => 1,
				'refund_total' => $item->get_total(),
				'refund_tax'   => $item->get_taxes()['total'],
			);
		}
	}
	wc_create_refund( array(
		'order_id'   => $o_refund,
		'amount'     => '34.90',
		'reason'     => ffw_manual_t( 'reason' ),
		'line_items' => $line_items,
	) );
}

// 7. An error: the workshop is untaxed and the shop has not set the exemption for untaxed lines.
$o_error = ffw_manual_order( 'error', array(
	'billing' => array( 'first_name' => 'Pablo', 'last_name' => 'Serrano', 'address_1' => 'Calle de Colón 8', 'postcode' => '46004', 'phone' => '600000007' ) + $valencia,
	'items'   => array( array( $workshop, 1 ) ),
) );

// 8. Factutronic not reachable when the order was paid: the plugin keeps it pending and retries. The demo points
// the plugin at a closed port for that one payment and then drops the scheduled retries, so the order stays as it
// was left.
$o_pending = ffw_manual_order( 'pending', array(
	'billing' => array( 'first_name' => 'Irene', 'last_name' => 'Castro', 'address_1' => 'Calle Mayor 5', 'postcode' => '12001', 'city' => 'Castellón de la Plana', 'state' => 'CS', 'country' => 'ES', 'phone' => '600000008' ),
	'items'   => array( array( $ebook, 1 ) ),
), function ( $order ) use ( $url ) {
	update_option( 'factutronic_api_url', preg_replace( '/:\d+$/', ':1', $url ) );
	$order->payment_complete();
	update_option( 'factutronic_api_url', $url );
	as_unschedule_all_actions( Orders::ISSUE_ACTION, array( $order->get_id() ), Orders::GROUP );
} );

// Lucía places orders in both languages; My Account shows only the ones in the language being captured (the
// others become guest orders, which changes nothing in their invoices).
foreach ( array( 'simplified', 'refund' ) as $key ) {
	foreach ( array( 'en', 'es' ) as $l ) {
		$o = wc_get_order( (int) get_option( "ffw_manual_order_{$key}_{$l}" ) );
		if ( $o ) {
			$o->set_customer_id( $l === $lang ? $lucia->ID : 0 );
			$o->save();
		}
	}
}

/* ------------------------------------------------------- the customer email -- */

// The email the customer gets with the invoice, rendered to a page for its screenshot (wp-env sends no mail).
$order  = wc_get_order( $o_simplified );
$mailer = WC()->mailer();
$email  = $mailer->emails['Factutronic_Customer_Invoice'];
$inv    = (array) $order->get_meta( '_factutronic_invoice' );
$email->object   = $order;
$email->document = $order;
$email->placeholders['{order_number}']   = $order->get_order_number();
$email->placeholders['{invoice_number}'] = $inv['num_serie'] ?? '';
$dir = wp_upload_dir()['basedir'] . '/ffw-manual';
wp_mkdir_p( $dir );
file_put_contents( "$dir/email-$lang.html", $email->style_inline( $email->get_content_html() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
file_put_contents( "$dir/email-$lang-subject.txt", $email->get_subject() ); // phpcs:ignore WordPress.WP.AlternativeFunctions

$admin = get_user_by( 'login', 'admin' );
update_user_meta( $admin->ID, 'show_welcome_panel', 0 );

WP_CLI::log( wp_json_encode( array(
	'lang'       => $lang,
	'simplified' => $o_simplified,
	'full'       => $o_full,
	'surcharge'  => $o_surcharge,
	'intra_eu'   => $o_eu,
	'export'     => $o_export,
	'refund'     => $o_refund,
	'error'      => $o_error,
	'pending'    => $o_pending,
	'collector'  => $collector->get_id(),
	'novel'      => $novel->get_id(),
	'classic'    => $classic_id,
	'hpos'       => \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(),
) ) );
