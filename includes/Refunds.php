<?php
/**
 * A refund of an invoiced order issues the rectificative invoice by differences (R5 for simplified invoices, R1 for
 * full ones), or opens a review in Factutronic when the shop prefers to decide by hand or the refund cannot be split
 * by tax rate.
 *
 * Refund meta: the same `_factutronic_*` keys as orders, plus `_factutronic_review` with the review id.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Refunds {

	public const ACTION = 'factutronic_process_refund';

	public static function register(): void {
		add_action( 'woocommerce_order_refunded', array( self::class, 'on_refunded' ), 20, 2 );
		add_action( self::ACTION, array( self::class, 'process' ) );
	}

	public static function idempotency_key( \WC_Order_Refund $refund ): string {
		return 'wc-' . Orders::site_id() . '-refund-' . $refund->get_id();
	}

	public static function on_refunded( $order_id, $refund_id ): void {
		self::process( (int) $refund_id );
	}

	public static function process( $refund_id ): void {
		$refund = wc_get_order( (int) $refund_id );
		if ( ! $refund instanceof \WC_Order_Refund || ! Settings::configured() ) {
			return;
		}
		$order    = wc_get_order( $refund->get_parent_id() );
		$original = $order ? (array) $order->get_meta( '_factutronic_invoice' ) : array();
		if ( empty( $original['id'] ) || 'issued' === $refund->get_meta( '_factutronic_state' ) || $refund->get_meta( '_factutronic_review' ) ) {
			return;
		}
		$lines = 'rectify' === Settings::refunds() ? self::lines( $refund, $order ) : null;
		if ( null === $lines ) {
			self::open_review( $refund, $order, $original );
			return;
		}
		$series = Settings::rectificative_series();
		if ( '' === $series ) {
			self::fail( $refund, $order, __( 'There is no rectificative series in the settings.', 'factutronic-for-woocommerce' ) );
			return;
		}
		$body = array(
			'series'      => $series,
			'cause'       => 'F2' === $original['invoice_type'] ? 'R5' : 'R1',
			'mode'        => 'differences',
			'lines'       => $lines,
			/* translators: %s: order number */
			'description' => sprintf( __( 'Refund of order %s', 'factutronic-for-woocommerce' ), $order->get_order_number() ),
		);
		$body = apply_filters( 'factutronic_rectification_request', $body, $refund, $order );
		try {
			$invoice = Client::post(
				'/v1/invoices/' . rawurlencode( $original['id'] ) . '/rectify',
				$body,
				array( 'Idempotency-Key' => self::idempotency_key( $refund ) )
			);
		} catch ( ApiException $e ) {
			if ( $e->retryable() ) {
				Orders::retry_later( $refund, self::ACTION, $e->describe() );
			} else {
				self::fail( $refund, $order, $e->describe() );
			}
			return;
		}
		$refund->update_meta_data( '_factutronic_state', 'issued' );
		$refund->delete_meta_data( '_factutronic_error' );
		Orders::store( $refund, $invoice );
		$refund->save();
		$order->add_order_note(
			/* translators: 1: rectificative invoice number, 2: original invoice number */
			sprintf( __( 'Factutronic: rectificative invoice %1$s issued for invoice %2$s.', 'factutronic-for-woocommerce' ), $invoice['num_serie'] ?? '', $original['num_serie'] )
		);
		if ( Orders::pdf_ready( (array) $refund->get_meta( '_factutronic_invoice' ) ) ) {
			do_action( 'factutronic_invoice_ready', $refund->get_id() );
		}
	}

	/**
	 * Lines of the rectificative: the refunded items with negative quantities. A refund of an amount without items
	 * becomes one line when the order has a single tax treatment; otherwise `null` (it needs a person).
	 */
	public static function lines( \WC_Order_Refund $refund, \WC_Order $order ): ?array {
		$simplified = false;
		$recipient  = InvoiceBuilder::recipient( $order, $simplified );
		$lines      = array();
		try {
			foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
				$line = InvoiceBuilder::line( $item, $recipient );
				if ( null !== $line ) {
					$lines[] = $line;
				}
			}
			if ( $lines ) {
				return $lines;
			}
			$profiles = array();
			foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
				$line = InvoiceBuilder::line( $item, $recipient );
				if ( null !== $line ) {
					$key              = wp_json_encode( array_diff_key( $line, array_flip( array( 'description', 'quantity', 'unit_price', 'supply' ) ) ) );
					$profiles[ $key ] = $line;
				}
			}
		} catch ( BuildError $e ) {
			return null;
		}
		if ( 1 !== count( $profiles ) ) {
			return null;
		}
		$line    = current( $profiles );
		$percent = (float) ( $line['rate'] ?? 0 ) + (float) ( $line['surcharge_rate'] ?? 0 );
		$base    = (float) $refund->get_amount() / ( 1 + $percent / 100 );
		$reason  = $refund->get_reason();
		return array(
			array_merge(
				$line,
				array(
					'description' => '' !== $reason
						/* translators: %s: refund reason */
						? sprintf( __( 'Refund: %s', 'factutronic-for-woocommerce' ), $reason )
						: __( 'Refund', 'factutronic-for-woocommerce' ),
					'quantity'    => '-1',
					'unit_price'  => InvoiceBuilder::dec( round( $base, 2 ) ),
				)
			),
		);
	}

	private static function open_review( \WC_Order_Refund $refund, \WC_Order $order, array $original ): void {
		try {
			$review = Client::post(
				'/v1/reviews',
				array(
					'invoice_id'   => $original['id'],
					'reason'       => 'refund',
					'amount'       => InvoiceBuilder::dec( (float) $refund->get_amount() ),
					'external_ref' => self::idempotency_key( $refund ),
					'note'         => $refund->get_reason(),
				)
			);
		} catch ( ApiException $e ) {
			if ( $e->retryable() ) {
				Orders::retry_later( $refund, self::ACTION, $e->describe() );
			} else {
				self::fail( $refund, $order, $e->describe() );
			}
			return;
		}
		$refund->update_meta_data( '_factutronic_review', (string) ( $review['id'] ?? '' ) );
		$refund->save();
		$order->add_order_note(
			/* translators: %s: invoice number */
			sprintf( __( 'Factutronic: the refund needs a rectificative of invoice %s. A review is open in Factutronic to issue it.', 'factutronic-for-woocommerce' ), $original['num_serie'] )
		);
	}

	private static function fail( \WC_Order_Refund $refund, \WC_Order $order, string $message ): void {
		$refund->update_meta_data( '_factutronic_state', 'error' );
		$refund->update_meta_data( '_factutronic_error', $message );
		$refund->save();
		/* translators: %s: error message */
		$order->add_order_note( sprintf( __( 'Factutronic: the rectificative invoice could not be issued. %s', 'factutronic-for-woocommerce' ), $message ) );
	}
}
