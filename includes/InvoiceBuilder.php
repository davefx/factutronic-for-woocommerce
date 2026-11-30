<?php
/**
 * Turns a WooCommerce order into the request Factutronic expects (POST /v1/invoices).
 *
 * Factutronic recalculates every amount from the lines: what it answers is what counts. Lines go with their price
 * after coupons and without tax; the tax rate comes from the WooCommerce tax rate applied to the line.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class InvoiceBuilder {

	public const EU = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );

	/** Equivalence surcharge that goes with each VAT rate. */
	private const SURCHARGES = array( '21' => '5.2', '10' => '1.4', '4' => '0.5' );

	/**
	 * @throws BuildError When the order cannot be invoiced as it is (the message says what to fix).
	 */
	public static function for_order( \WC_Order $order ): array {
		$simplified = false;
		$recipient  = self::recipient( $order, $simplified );
		$lines      = array();
		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$line = self::line( $item, $recipient );
			if ( null !== $line ) {
				$lines[] = $line;
			}
		}
		if ( ! $lines ) {
			throw new BuildError( esc_html__( 'The order has no lines to invoice.', 'factutronic-for-woocommerce' ) );
		}
		$payload = array(
			'issuer_nif'  => Settings::issuer_nif(),
			'series'      => Settings::series(),
			/* translators: %s: order number */
			'description' => sprintf( __( 'Order %s', 'factutronic-for-woocommerce' ), $order->get_order_number() ),
			'invoice'     => array(
				'simplified' => $simplified,
				'currency'   => $order->get_currency(),
				'recipient'  => $recipient,
				'lines'      => $lines,
			),
		);
		$paid = $order->get_date_paid();
		if ( $paid && wp_date( 'Y-m-d', $paid->getTimestamp() ) < wp_date( 'Y-m-d' ) ) {
			$payload['operation_date'] = wp_date( 'Y-m-d', $paid->getTimestamp() );
		}
		return apply_filters( 'factutronic_invoice_request', $payload, $order );
	}

	/**
	 * Who the invoice is for. Without a tax ID and up to the store limit, a simplified invoice with no recipient data.
	 */
	public static function recipient( \WC_Order $order, bool &$simplified ): array {
		$tax_id  = Checkout::tax_id( $order );
		$country = strtoupper( $order->get_billing_country() ?: $order->get_shipping_country() ?: 'ES' );
		$company = trim( $order->get_billing_company() );
		$person  = trim( $order->get_formatted_billing_full_name() );
		$name    = '' !== $company ? $company : $person;
		$address = self::address( $order );

		if ( '' === $tax_id ) {
			if ( (float) $order->get_total() <= Settings::simplified_limit() ) {
				$simplified = true;
				return 'ES' === $country ? array( 'kind' => 'consumer' ) : array( 'kind' => 'consumer', 'country' => $country );
			}
			return array_filter(
				array( 'kind' => 'consumer', 'name' => $name, 'country' => $country, 'address' => $address ),
				fn( $v ) => '' !== $v
			);
		}
		if ( 'ES' === $country ) {
			$tax_id   = Nif::normalize( $tax_id );
			$business = Nif::is_legal_entity( $tax_id ) || '' !== $company;
			return array(
				'kind'    => $business ? 'business_es' : 'consumer',
				'name'    => $name,
				'tax_id'  => $tax_id,
				'country' => 'ES',
				'address' => $address,
			);
		}
		$tax_id = strtoupper( (string) preg_replace( '/\s+/', '', $tax_id ) );
		if ( in_array( $country, self::EU, true ) ) {
			$kind = 'business_eu';
		} else {
			$kind = '' !== $company ? 'business_foreign' : 'consumer';
		}
		return array( 'kind' => $kind, 'name' => $name, 'tax_id' => $tax_id, 'country' => $country, 'address' => $address );
	}

	private static function address( \WC_Order $order ): string {
		$states = WC()->countries->get_states( $order->get_billing_country() );
		$state  = $order->get_billing_state();
		$state  = $states[ $state ] ?? $state;
		$city   = trim( $order->get_billing_postcode() . ' ' . $order->get_billing_city() );
		$parts  = array( $order->get_billing_address_1(), $order->get_billing_address_2(), $city, $state );
		return implode( ', ', array_filter( array_map( 'trim', $parts ) ) );
	}

	/**
	 * One invoice line from an order (or refund) item. `null` for lines with nothing to invoice.
	 *
	 * @throws BuildError
	 */
	public static function line( \WC_Order_Item $item, array $recipient ): ?array {
		$total = (float) $item->get_total();
		$taxes = array_filter( (array) ( $item->get_taxes()['total'] ?? array() ), fn( $v ) => '' !== $v && null !== $v );
		if ( $item instanceof \WC_Order_Item_Product ) {
			$qty         = (float) $item->get_quantity();
			$description = $item->get_name();
			$product     = $item->get_product();
			$supply      = $product && ( $product->is_virtual() || $product->is_downloadable() ) ? 'services' : 'goods';
		} elseif ( $item instanceof \WC_Order_Item_Shipping ) {
			$qty = 1.0;
			/* translators: %s: shipping method */
			$description = sprintf( __( 'Shipping: %s', 'factutronic-for-woocommerce' ), $item->get_name() );
			$supply      = 'services';
		} else {
			$qty         = 1.0;
			$description = $item->get_name();
			$supply      = 'services';
		}
		if ( 0.0 === $total && ! $taxes ) {
			return null;
		}
		if ( 0.0 === $qty ) {
			$qty = 1.0;
		}
		// Factutronic takes positive prices: a negative amount is a negative quantity.
		if ( ( $total < 0 ) !== ( $qty < 0 ) && 0.0 !== $total ) {
			$qty = -$qty;
		}
		$line = array(
			'description' => $description,
			'quantity'    => self::dec( $qty ),
			'unit_price'  => self::dec( abs( $total ) / abs( $qty ) ),
			'tax'         => Settings::issuer_tax(),
		);
		return $line + self::taxation( array_keys( $taxes ), $description, $supply, $recipient ) + array( 'supply' => $supply );
	}

	/**
	 * Operation, rate and surcharge (or exemption) for a line, from the WooCommerce tax rates applied to it.
	 *
	 * @throws BuildError
	 */
	private static function taxation( array $rate_ids, string $description, string $supply, array $recipient ): array {
		$rates = array();
		foreach ( $rate_ids as $id ) {
			$rate = \WC_Tax::_get_tax_rate( (int) $id );
			if ( ! $rate ) {
				continue;
			}
			if ( '' !== $rate['tax_rate_country'] && 'ES' !== $rate['tax_rate_country'] ) {
				throw new BuildError(
					/* translators: %s: line description */
					esc_html( sprintf( __( '"%s" carries a foreign VAT rate (OSS sales). Factutronic does not issue OSS invoices yet.', 'factutronic-for-woocommerce' ), $description ) )
				);
			}
			$percent = self::dec( (float) $rate['tax_rate'] );
			if ( '0' !== $percent || 'igic' === Settings::issuer_tax() ) {
				$rates[] = $percent;
			}
		}
		rsort( $rates, SORT_NUMERIC );
		if ( 1 === count( $rates ) ) {
			return array( 'operation' => 'S1', 'rate' => $rates[0] );
		}
		if ( 2 === count( $rates ) && ( self::SURCHARGES[ $rates[0] ] ?? null ) === $rates[1] ) {
			return array( 'operation' => 'S1', 'rate' => $rates[0], 'surcharge_rate' => $rates[1] );
		}
		if ( count( $rates ) > 2 || 2 === count( $rates ) ) {
			throw new BuildError(
				/* translators: %s: line description */
				esc_html( sprintf( __( '"%s" has several tax rates that are not VAT plus its equivalence surcharge.', 'factutronic-for-woocommerce' ), $description ) )
			);
		}
		return self::exemption( $description, $supply, $recipient );
	}

	/** An untaxed line: exports and intra-Community sales are recognised; the rest needs the configured exemption. */
	private static function exemption( string $description, string $supply, array $recipient ): array {
		$country = $recipient['country'] ?? 'ES';
		if ( 'ES' !== $country ) {
			if ( 'services' === $supply ) {
				return array(
					'operation'        => 'N2',
					'exemption_reason' => __( 'Not subject to Spanish VAT: place of supply rules (arts. 69 and 70 LIVA)', 'factutronic-for-woocommerce' ),
				);
			}
			if ( ! in_array( $country, self::EU, true ) ) {
				return array(
					'operation'        => 'E2',
					'exemption_reason' => __( 'Exempt export (art. 21 LIVA)', 'factutronic-for-woocommerce' ),
				);
			}
			if ( 'business_eu' === $recipient['kind'] ) {
				return array(
					'operation'        => 'E5',
					'exemption_reason' => __( 'Exempt intra-Community supply (art. 25 LIVA)', 'factutronic-for-woocommerce' ),
				);
			}
		}
		$op     = Settings::exempt_operation();
		$reason = Settings::exempt_reason();
		if ( '' === $op || '' === $reason ) {
			throw new BuildError(
				/* translators: %s: line description */
				esc_html( sprintf( __( '"%s" has no tax. Set the exemption for untaxed lines in WooCommerce > Settings > Factutronic.', 'factutronic-for-woocommerce' ), $description ) )
			);
		}
		return array( 'operation' => $op, 'exemption_reason' => $reason );
	}

	/** A decimal as Factutronic takes it: dot, up to 8 decimals, no trailing zeros. */
	public static function dec( float $n ): string {
		$s = rtrim( rtrim( number_format( round( $n, 8 ), 8, '.', '' ), '0' ), '.' );
		return '-0' === $s ? '0' : $s;
	}
}
