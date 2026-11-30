<?php
/**
 * Issues the invoice of each order when it is paid (or completed) and keeps its fiscal status.
 *
 * Order meta:
 * - `_factutronic_state`: '' (never tried), `pending` (retry scheduled), `issued` or `error`.
 * - `_factutronic_invoice`: summary of the invoice (see summary()); `_factutronic_invoice_id` repeats its id for lookups.
 * - `_factutronic_error`: what went wrong, for the shop to fix.
 * - `_factutronic_open`: '1' while the invoice waits for the AEAT or the Hacienda (refreshed by a scheduled job).
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Orders {

	public const ISSUE_ACTION   = 'factutronic_issue_invoice';
	public const REFRESH_ACTION = 'factutronic_refresh_invoices';
	public const GROUP          = 'factutronic';

	/** Seconds before each retry after a network or server failure. */
	public const RETRIES = array( 60, 300, 900, 1800, 3600, 10800, 21600, 43200 );

	/** Fiscal statuses that may still change. */
	private const OPEN = array( 'pending', 'pending_signature' );

	public static function register(): void {
		add_action( 'woocommerce_order_status_processing', array( self::class, 'on_paid' ), 20 );
		add_action( 'woocommerce_payment_complete', array( self::class, 'on_paid' ), 20 );
		add_action( 'woocommerce_order_status_completed', array( self::class, 'on_completed' ), 20 );
		add_action( 'woocommerce_order_status_cancelled', array( self::class, 'on_cancelled' ), 20 );
		add_action( self::ISSUE_ACTION, array( self::class, 'issue' ) );
		add_action( self::REFRESH_ACTION, array( self::class, 'refresh_open' ) );
		add_action( 'init', array( self::class, 'schedule_refresh' ) );
	}

	public static function on_paid( $order_id ): void {
		if ( 'paid' === Settings::trigger() ) {
			self::maybe_issue( (int) $order_id );
		}
	}

	public static function on_completed( $order_id ): void {
		if ( 'manual' !== Settings::trigger() ) {
			self::maybe_issue( (int) $order_id );
		}
	}

	/** Automatic issuing: only orders never tried. Retries go through the scheduler; errors wait for the shop. */
	private static function maybe_issue( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order && '' === (string) $order->get_meta( '_factutronic_state' ) ) {
			self::issue( $order_id );
		}
	}

	public static function idempotency_key( \WC_Order $order ): string {
		return 'wc-' . self::site_id() . '-order-' . $order->get_id();
	}

	public static function site_id(): string {
		return substr( md5( (string) get_option( 'siteurl' ) ), 0, 12 );
	}

	/** Issues the invoice now. Safe to call again: the idempotency key makes Factutronic answer with the same one. */
	public static function issue( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || ! Settings::configured() ) {
			return;
		}
		if ( 'issued' === $order->get_meta( '_factutronic_state' ) ) {
			return;
		}
		if ( (float) $order->get_total() <= 0 ) {
			return;
		}
		try {
			$payload = InvoiceBuilder::for_order( $order );
		} catch ( BuildError $e ) {
			self::fail( $order, wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ) );
			return;
		}
		try {
			$invoice = Client::post( '/v1/invoices', $payload, array( 'Idempotency-Key' => self::idempotency_key( $order ) ) );
		} catch ( ApiException $e ) {
			if ( $e->retryable() ) {
				self::retry_later( $order, self::ISSUE_ACTION, $e->describe() );
			} else {
				self::fail( $order, $e->describe() );
			}
			return;
		}
		$order->update_meta_data( '_factutronic_state', 'issued' );
		$order->delete_meta_data( '_factutronic_error' );
		$order->delete_meta_data( '_factutronic_attempts' );
		self::store( $order, $invoice );
		$order->add_order_note(
			/* translators: %s: invoice number */
			sprintf( __( 'Factutronic: invoice %s issued.', 'factutronic-for-woocommerce' ), $invoice['num_serie'] ?? '' )
		);
		$order->save();
		self::announce_if_ready( $order, array() );
	}

	private static function fail( \WC_Order $order, string $message ): void {
		$order->update_meta_data( '_factutronic_state', 'error' );
		$order->update_meta_data( '_factutronic_error', $message );
		/* translators: %s: error message */
		$order->add_order_note( sprintf( __( 'Factutronic: the invoice could not be issued. %s', 'factutronic-for-woocommerce' ), $message ) );
		$order->save();
	}

	/** Schedules another attempt after a temporary failure (the order or refund keeps state `pending`). */
	public static function retry_later( \WC_Abstract_Order $doc, string $action, string $message ): void {
		$attempts = (int) $doc->get_meta( '_factutronic_attempts' );
		$doc->update_meta_data( '_factutronic_attempts', $attempts + 1 );
		$doc->update_meta_data( '_factutronic_error', $message );
		if ( $attempts >= count( self::RETRIES ) ) {
			$doc->update_meta_data( '_factutronic_state', 'error' );
		} else {
			$doc->update_meta_data( '_factutronic_state', 'pending' );
			as_schedule_single_action( time() + self::RETRIES[ $attempts ], $action, array( $doc->get_id() ), self::GROUP );
		}
		if ( 0 === $attempts ) {
			$target = $doc instanceof \WC_Order_Refund ? wc_get_order( $doc->get_parent_id() ) : $doc;
			if ( $target ) {
				/* translators: %s: error message */
				$target->add_order_note( sprintf( __( 'Factutronic is not reachable; it will be retried automatically. %s', 'factutronic-for-woocommerce' ), $message ) );
			}
		}
		$doc->save();
	}

	/** What the shop keeps of an invoice. */
	public static function summary( array $invoice ): array {
		$tbai   = is_array( $invoice['ticketbai'] ?? null ) ? $invoice['ticketbai'] : null;
		$vf     = is_array( $invoice['verifactu'] ?? null ) ? $invoice['verifactu'] : array();
		$status = $tbai ? ( $invoice['status']['ticketbai'] ?? '' ) : ( $invoice['status']['verifactu'] ?? '' );
		if ( 'cancelled' === ( $invoice['status']['fiscal'] ?? '' ) ) {
			$status = 'cancelled';
		}
		return array(
			'id'           => (string) ( $invoice['id'] ?? '' ),
			'num_serie'    => (string) ( $invoice['num_serie'] ?? '' ),
			'invoice_type' => (string) ( $invoice['invoice_type'] ?? '' ),
			'issue_date'   => (string) ( $invoice['issue_date'] ?? '' ),
			'system'       => $tbai ? 'ticketbai' : 'verifactu',
			'status'       => (string) $status,
			'csv'          => (string) ( ( $tbai ? $tbai['csv'] ?? '' : $vf['csv'] ?? '' ) ?? '' ),
			'qr_url'       => (string) ( ( $tbai ? $tbai['qr_url'] ?? '' : $vf['qr_url'] ?? '' ) ?? '' ),
			'tbai_id'      => (string) ( ( $tbai['tbai_id'] ?? '' ) ?? '' ),
			'error'        => (string) ( ( $tbai ? $tbai['error'] ?? '' : $vf['error'] ?? '' ) ?? '' ),
			'total'        => (string) ( $invoice['totals']['importe_total'] ?? '' ),
			'currency'     => (string) ( $invoice['currency'] ?? '' ),
		);
	}

	/** Saves the invoice summary on an order or refund (without save()). */
	public static function store( \WC_Abstract_Order $doc, array $invoice ): array {
		$summary = self::summary( $invoice );
		$doc->update_meta_data( '_factutronic_invoice', $summary );
		$doc->update_meta_data( '_factutronic_invoice_id', $summary['id'] );
		if ( in_array( $summary['status'], self::OPEN, true ) ) {
			$doc->update_meta_data( '_factutronic_open', '1' );
		} else {
			$doc->delete_meta_data( '_factutronic_open' );
		}
		return $summary;
	}

	/** True when the PDF can be downloaded: a TicketBAI invoice needs its signature first. */
	public static function pdf_ready( array $summary ): bool {
		if ( empty( $summary['id'] ) ) {
			return false;
		}
		return 'ticketbai' !== ( $summary['system'] ?? '' ) || '' !== ( $summary['tbai_id'] ?? '' );
	}

	/**
	 * Applies a fresh copy of the invoice (from a webhook or a refresh) to the order or refund that holds it.
	 */
	public static function apply( \WC_Abstract_Order $doc, array $invoice ): void {
		$before  = (array) $doc->get_meta( '_factutronic_invoice' );
		$summary = self::store( $doc, $invoice );
		$target  = $doc instanceof \WC_Order_Refund ? wc_get_order( $doc->get_parent_id() ) : $doc;
		if ( ( $before['status'] ?? '' ) !== $summary['status'] && in_array( $summary['status'], array( 'rejected' ), true ) && $target ) {
			$target->add_order_note(
				/* translators: 1: invoice number, 2: error */
				sprintf( __( 'Factutronic: invoice %1$s was rejected. %2$s', 'factutronic-for-woocommerce' ), $summary['num_serie'], $summary['error'] )
			);
		}
		$doc->save();
		self::announce_if_ready( $doc, $before );
	}

	/** Fires `factutronic_invoice_ready` the first time the PDF becomes available. */
	private static function announce_if_ready( \WC_Abstract_Order $doc, array $before ): void {
		$now = (array) $doc->get_meta( '_factutronic_invoice' );
		if ( self::pdf_ready( $now ) && ! self::pdf_ready( $before ) ) {
			do_action( 'factutronic_invoice_ready', $doc->get_id() );
		}
	}

	/** Asks Factutronic for the current status of one invoice (order or refund id). */
	public static function refresh( $doc_id ): void {
		$doc     = wc_get_order( (int) $doc_id );
		$summary = $doc ? (array) $doc->get_meta( '_factutronic_invoice' ) : array();
		if ( empty( $summary['id'] ) ) {
			return;
		}
		try {
			self::apply( $doc, Client::get( '/v1/invoices/' . rawurlencode( $summary['id'] ) ) );
		} catch ( ApiException $e ) {
			// Next round.
			unset( $e );
		}
	}

	public static function schedule_refresh(): void {
		if ( Settings::configured() && function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::REFRESH_ACTION, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 900, 900, self::REFRESH_ACTION, array(), self::GROUP );
		}
	}

	/** Scheduled job: refreshes invoices still waiting for the AEAT or the Hacienda (the webhook may not reach us). */
	public static function refresh_open(): void {
		foreach ( self::ids_by_meta( '_factutronic_open', '1', 50 ) as $id ) {
			self::refresh( $id );
		}
	}

	public static function on_cancelled( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( $order && 'issued' === $order->get_meta( '_factutronic_state' ) ) {
			$order->add_order_note(
				__( 'Factutronic: this order already has an invoice, which stays valid. If the money is returned, make a refund: it issues the rectificative invoice.', 'factutronic-for-woocommerce' )
			);
		}
	}

	/** The order or refund holding a Factutronic invoice id. */
	public static function find_by_invoice( string $invoice_id ): ?\WC_Abstract_Order {
		$ids = self::ids_by_meta( '_factutronic_invoice_id', $invoice_id, 1 );
		$doc = $ids ? wc_get_order( $ids[0] ) : null;
		return $doc ?: null;
	}

	/**
	 * Orders and refunds with a meta value, with HPOS or with the posts table.
	 *
	 * @return int[]
	 */
	public static function ids_by_meta( string $key, string $value, int $limit ): array {
		if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return array_map(
				'intval',
				wc_get_orders(
					array(
						'type'       => array( 'shop_order', 'shop_order_refund' ),
						'status'     => 'any',
						'limit'      => $limit,
						'return'     => 'ids',
						'meta_query' => array( array( 'key' => $key, 'value' => $value ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				)
			);
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => array( 'shop_order', 'shop_order_refund' ),
					'post_status'    => 'any',
					'posts_per_page' => $limit,
					'fields'         => 'ids',
					'meta_key'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => $value, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			)
		);
	}
}
