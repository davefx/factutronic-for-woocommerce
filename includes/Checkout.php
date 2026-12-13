<?php
/**
 * The customer's tax ID (NIF) at checkout, classic and block-based.
 *
 * Without it, an order up to the store limit gets a simplified invoice; above it, a full invoice needs the customer's
 * data, so the field becomes mandatory (unless the shop turns that off).
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Checkout {

	/** Block checkout field id; WooCommerce saves it as `_wc_billing/factutronic/nif`. */
	public const BLOCK_FIELD = 'factutronic/nif';

	public static function register(): void {
		add_filter( 'woocommerce_billing_fields', array( self::class, 'classic_field' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'classic_validation' ), 10, 2 );
		add_action( 'woocommerce_init', array( self::class, 'block_field' ) );
		add_action( 'woocommerce_blocks_validate_location_address_fields', array( self::class, 'block_validation' ), 10, 3 );
		add_filter( 'woocommerce_admin_billing_fields', array( self::class, 'admin_field' ), 20 );
		add_filter( 'woocommerce_order_formatted_billing_address', array( self::class, 'formatted_address' ), 10, 2 );
	}

	public static function label(): string {
		return __( 'Tax ID (NIF)', 'factutronic-for-woocommerce' );
	}

	public static function classic_field( array $fields ): array {
		$fields['billing_nif'] = array(
			'label'       => self::label(),
			'required'    => false,
			'class'       => array( 'form-row-wide' ),
			'priority'    => 35,
			'description' => __( 'Only if you need a full invoice.', 'factutronic-for-woocommerce' ),
		);
		return $fields;
	}

	public static function block_field(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_FIELD,
				'label'    => self::label(),
				'location' => 'address',
				'type'     => 'text',
				'required' => false,
			)
		);
	}

	/**
	 * Problems with the tax ID for an order of $total (tax included) to $country.
	 *
	 * @return string[]
	 */
	public static function errors( string $tax_id, string $country, float $total ): array {
		$tax_id = trim( $tax_id );
		if ( '' === $tax_id ) {
			if ( Settings::require_tax_id_above_limit() && $total > Settings::simplified_limit() ) {
				return array(
					sprintf(
						/* translators: %s: amount */
						__( 'Orders over %s need your tax ID (NIF) for the invoice.', 'factutronic-for-woocommerce' ),
						wp_strip_all_tags( wc_price( Settings::simplified_limit() ) )
					),
				);
			}
			return array();
		}
		if ( 'ES' === strtoupper( $country ) && ! Nif::is_valid_spanish( $tax_id ) ) {
			return array( __( 'The tax ID (NIF) is not valid.', 'factutronic-for-woocommerce' ) );
		}
		return array();
	}

	public static function classic_validation( array $data, \WP_Error $errors ): void {
		$total = WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0.0;
		foreach ( self::errors( (string) ( $data['billing_nif'] ?? '' ), (string) ( $data['billing_country'] ?? '' ), $total ) as $msg ) {
			$errors->add( 'billing_nif', $msg );
		}
	}

	public static function block_validation( \WP_Error $errors, $fields, $group = 'billing' ): void {
		if ( 'billing' !== $group ) {
			return;
		}
		$total = WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0.0;
		foreach ( self::errors( (string) ( $fields[ self::BLOCK_FIELD ] ?? '' ), (string) ( $fields['country'] ?? '' ), $total ) as $msg ) {
			$errors->add( 'factutronic_nif', $msg );
		}
	}

	/** The tax ID of an order, from either checkout. */
	public static function tax_id( \WC_Order $order ): string {
		$id = trim( (string) $order->get_meta( '_billing_nif' ) );
		if ( '' === $id ) {
			$id = trim( (string) $order->get_meta( '_wc_billing/' . self::BLOCK_FIELD ) );
		}
		return $id;
	}

	/**
	 * The tax ID in the order screen: editable, but not listed under the billing address, which already shows it
	 * (see formatted_address()). The block checkout's field, which WooCommerce adds itself, is hidden there too.
	 */
	public static function admin_field( array $fields ): array {
		$fields['nif'] = array( 'label' => self::label(), 'show' => false );
		foreach ( $fields as $key => $field ) {
			if ( '_wc_billing/' . self::BLOCK_FIELD === ( $field['id'] ?? '' ) ) {
				$fields[ $key ]['show'] = false;
			}
		}
		return $fields;
	}

	public static function formatted_address( $address, $order ): array {
		$address = (array) $address;
		if ( $order instanceof \WC_Order ) {
			$id = self::tax_id( $order );
			if ( '' !== $id ) {
				$address['company'] = trim( ( $address['company'] ?? '' ) . "\n" . self::label() . ': ' . $id );
			}
		}
		return $address;
	}
}
