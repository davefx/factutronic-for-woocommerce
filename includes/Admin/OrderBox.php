<?php
/**
 * The order screen: a box with the invoice (and rectificatives) and order actions to issue or refresh it.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce\Admin;

use Factutronic\WooCommerce\Documents;
use Factutronic\WooCommerce\Orders;
use Factutronic\WooCommerce\Refunds;

defined( 'ABSPATH' ) || exit;

final class OrderBox {

	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_filter( 'woocommerce_order_actions', array( self::class, 'actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_factutronic_issue', array( self::class, 'issue' ) );
		add_action( 'woocommerce_order_action_factutronic_refresh', array( self::class, 'refresh' ) );
	}

	public static function add(): void {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'factutronic-invoice', 'Factutronic', array( self::class, 'render' ), $screen, 'side', 'high' );
	}

	public static function status_label( string $status ): string {
		$labels = array(
			'pending'                => __( 'Waiting for the tax agency', 'factutronic-for-woocommerce' ),
			'pending_signature'      => __( 'Waiting for the signature', 'factutronic-for-woocommerce' ),
			'accepted'               => __( 'Accepted by the AEAT', 'factutronic-for-woocommerce' ),
			'accepted_with_errors'   => __( 'Accepted by the AEAT with errors', 'factutronic-for-woocommerce' ),
			'received'               => __( 'Received by the Hacienda', 'factutronic-for-woocommerce' ),
			'received_with_warnings' => __( 'Received by the Hacienda with warnings', 'factutronic-for-woocommerce' ),
			'rejected'               => __( 'Rejected', 'factutronic-for-woocommerce' ),
			'cancelled'              => __( 'Cancelled', 'factutronic-for-woocommerce' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * @param \WP_Post|\WC_Order $post_or_order
	 */
	public static function render( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$state = (string) $order->get_meta( '_factutronic_state' );
		$error = (string) $order->get_meta( '_factutronic_error' );
		$docs  = Documents::documents( $order );
		if ( ! $docs ) {
			if ( 'pending' === $state ) {
				echo '<p>' . esc_html__( 'Factutronic was not reachable; it is retried automatically.', 'factutronic-for-woocommerce' ) . '</p>';
			} elseif ( '' === $state ) {
				echo '<p>' . esc_html__( 'No invoice yet.', 'factutronic-for-woocommerce' ) . '</p>';
			}
		}
		foreach ( $docs as $d ) {
			$inv = $d['invoice'];
			echo '<p><strong>' . esc_html( $inv['num_serie'] ) . '</strong> · ' . esc_html( $inv['invoice_type'] ) . '<br>';
			echo esc_html( self::status_label( $inv['status'] ) );
			if ( '' !== $inv['tbai_id'] ) {
				echo '<br><code style="font-size:10px">' . esc_html( $inv['tbai_id'] ) . '</code>';
			}
			if ( '' !== $inv['csv'] ) {
				echo '<br>CSV: <code>' . esc_html( $inv['csv'] ) . '</code>';
			}
			if ( '' !== $inv['error'] ) {
				echo '<br><span style="color:#b32d2e">' . esc_html( $inv['error'] ) . '</span>';
			}
			if ( Orders::pdf_ready( $inv ) ) {
				echo '<br><a href="' . esc_url( Documents::url( $d['doc'] ) ) . '" target="_blank">' . esc_html__( 'PDF', 'factutronic-for-woocommerce' ) . '</a>';
			}
			echo '</p>';
		}
		$failed = false;
		foreach ( $order->get_refunds() as $refund ) {
			$refund_error = (string) $refund->get_meta( '_factutronic_error' );
			if ( 'error' === $refund->get_meta( '_factutronic_state' ) && '' !== $refund_error ) {
				/* translators: %s: error message */
				echo '<p style="color:#b32d2e">' . esc_html( sprintf( __( 'Refund without rectificative: %s', 'factutronic-for-woocommerce' ), $refund_error ) ) . '</p>';
				$failed = true;
			}
		}
		if ( $failed && 'issued' === $state ) {
			echo '<p>' . esc_html__( 'Fix it and use the order action "Refresh Factutronic invoice status": it also retries the rectificative.', 'factutronic-for-woocommerce' ) . '</p>';
		}
		if ( 'error' === $state && '' !== $error ) {
			echo '<p style="color:#b32d2e">' . esc_html( $error ) . '</p>';
			echo '<p>' . esc_html__( 'Fix it and use the order action "Issue Factutronic invoice".', 'factutronic-for-woocommerce' ) . '</p>';
		}
	}

	public static function actions( array $actions, $order = null ): array {
		if ( ! $order instanceof \WC_Order ) {
			return $actions;
		}
		if ( 'issued' !== $order->get_meta( '_factutronic_state' ) ) {
			$actions['factutronic_issue'] = __( 'Issue Factutronic invoice', 'factutronic-for-woocommerce' );
		} else {
			$actions['factutronic_refresh'] = __( 'Refresh Factutronic invoice status', 'factutronic-for-woocommerce' );
		}
		return $actions;
	}

	public static function issue( \WC_Order $order ): void {
		Orders::issue( $order->get_id() );
		foreach ( $order->get_refunds() as $refund ) {
			if ( 'issued' !== $refund->get_meta( '_factutronic_state' ) && ! $refund->get_meta( '_factutronic_review' ) ) {
				Refunds::process( $refund->get_id() );
			}
		}
	}

	/**
	 * Reads the status of the order's invoice and its rectificatives, and tries again the refunds whose
	 * rectificative failed (or was never tried). Refunds with a retry scheduled or a review open are left alone.
	 */
	public static function refresh( \WC_Order $order ): void {
		Orders::refresh( $order->get_id() );
		foreach ( $order->get_refunds() as $refund ) {
			$state = (string) $refund->get_meta( '_factutronic_state' );
			if ( in_array( $state, array( '', 'error' ), true ) && ! $refund->get_meta( '_factutronic_review' ) ) {
				Refunds::process( $refund->get_id() );
			} else {
				Orders::refresh( $refund->get_id() );
			}
		}
	}
}
