<?php
/**
 * The invoice PDFs: fetched from Factutronic on demand (the API key never leaves the server), for the shop and for
 * the customer who placed the order.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Documents {

	public const QUERY_VAR = 'factutronic_invoice';

	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'serve' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'my_orders_actions' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_details' ) );
	}

	/**
	 * The order and its refunds that carry an invoice, oldest first.
	 *
	 * @return array<int, array{doc: \WC_Abstract_Order, invoice: array}>
	 */
	public static function documents( \WC_Order $order ): array {
		$out = array();
		foreach ( array_merge( array( $order ), array_reverse( $order->get_refunds() ) ) as $doc ) {
			$inv = (array) $doc->get_meta( '_factutronic_invoice' );
			if ( ! empty( $inv['id'] ) ) {
				$out[] = array( 'doc' => $doc, 'invoice' => $inv );
			}
		}
		return $out;
	}

	public static function can_access( \WC_Abstract_Order $doc, int $user_id, string $order_key = '' ): bool {
		$order = $doc instanceof \WC_Order_Refund ? wc_get_order( $doc->get_parent_id() ) : $doc;
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}
		if ( $user_id && user_can( $user_id, 'edit_shop_orders' ) ) {
			return true;
		}
		if ( $user_id && (int) $order->get_customer_id() === $user_id ) {
			return true;
		}
		return '' !== $order_key && hash_equals( $order->get_order_key(), $order_key );
	}

	/**
	 * The PDF of the invoice held by an order or refund, if $user_id may see it.
	 *
	 * @return string|\WP_Error
	 */
	public static function pdf( \WC_Abstract_Order $doc, int $user_id, string $order_key = '' ) {
		if ( ! self::can_access( $doc, $user_id, $order_key ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot see this invoice.', 'factutronic-for-woocommerce' ) );
		}
		$inv = (array) $doc->get_meta( '_factutronic_invoice' );
		if ( ! Orders::pdf_ready( $inv ) ) {
			return new \WP_Error( 'not_ready', __( 'The invoice is not available yet.', 'factutronic-for-woocommerce' ) );
		}
		try {
			return Client::call( 'GET', '/v1/invoices/' . rawurlencode( $inv['id'] ) . '/pdf?lang=' . self::lang(), null, array(), true );
		} catch ( ApiException $e ) {
			return new \WP_Error( 'unavailable', $e->describe() );
		}
	}

	/** PDF labels in Spanish for the languages of Spain, English otherwise (the AEAT legend is always Spanish). */
	public static function lang(): string {
		$locale = determine_locale();
		return preg_match( '/^(es|ca|gl|eu)(_|$)/', $locale ) ? 'es' : 'en';
	}

	public static function url( \WC_Abstract_Order $doc ): string {
		$order = $doc instanceof \WC_Order_Refund ? wc_get_order( $doc->get_parent_id() ) : $doc;
		return add_query_arg(
			array(
				self::QUERY_VAR => $doc->get_id(),
				'key'           => $order ? $order->get_order_key() : '',
			),
			home_url( '/' )
		);
	}

	public static function filename( array $invoice ): string {
		return sanitize_file_name( ( $invoice['num_serie'] ?? 'invoice' ) . '.pdf' );
	}

	public static function serve(): void {
		if ( empty( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$doc = wc_get_order( absint( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$pdf = $doc ? self::pdf( $doc, get_current_user_id(), $key ) : new \WP_Error( 'not_found', '' );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ?: __( 'Invoice not found.', 'factutronic-for-woocommerce' ) ), '', array( 'response' => 'forbidden' === $pdf->get_error_code() ? 403 : 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . self::filename( (array) $doc->get_meta( '_factutronic_invoice' ) ) . '"' );
		header( 'X-Robots-Tag: noindex' );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput -- binary PDF.
		exit;
	}

	public static function my_orders_actions( array $actions, \WC_Order $order ): array {
		foreach ( self::documents( $order ) as $d ) {
			if ( Orders::pdf_ready( $d['invoice'] ) ) {
				$actions[ 'factutronic-' . $d['doc']->get_id() ] = array(
					'url'  => self::url( $d['doc'] ),
					/* translators: %s: invoice number */
					'name' => sprintf( __( 'Invoice %s', 'factutronic-for-woocommerce' ), $d['invoice']['num_serie'] ),
				);
			}
		}
		return $actions;
	}

	public static function order_details( \WC_Order $order ): void {
		$docs = array_filter( self::documents( $order ), fn( $d ) => Orders::pdf_ready( $d['invoice'] ) );
		if ( ! $docs ) {
			return;
		}
		echo '<section class="factutronic-invoices"><h2>' . esc_html__( 'Invoices', 'factutronic-for-woocommerce' ) . '</h2><ul>';
		foreach ( $docs as $d ) {
			printf( '<li><a href="%s">%s</a></li>', esc_url( self::url( $d['doc'] ) ), esc_html( $d['invoice']['num_serie'] ) );
		}
		echo '</ul></section>';
	}
}
