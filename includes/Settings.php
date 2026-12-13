<?php
/**
 * The plugin options, in one place.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const DEFAULT_API_URL = 'https://api.factutronic.com';

	public static function api_url(): string {
		return untrailingslashit( (string) get_option( 'factutronic_api_url', self::DEFAULT_API_URL ) ?: self::DEFAULT_API_URL );
	}

	public static function api_key(): string {
		return trim( (string) get_option( 'factutronic_api_key', '' ) );
	}

	public static function issuer_nif(): string {
		return trim( (string) get_option( 'factutronic_issuer_nif', '' ) );
	}

	/** The issuer's indirect tax: iva, igic (Canarias) or ipsi (Ceuta, Melilla). Cached from its territory. */
	public static function issuer_tax(): string {
		$tax = (string) get_option( 'factutronic_issuer_tax', 'iva' );
		return in_array( $tax, array( 'iva', 'igic', 'ipsi' ), true ) ? $tax : 'iva';
	}

	public static function series(): string {
		return trim( (string) get_option( 'factutronic_series', '' ) );
	}

	public static function rectificative_series(): string {
		return trim( (string) get_option( 'factutronic_rectificative_series', '' ) );
	}

	/** When invoices are issued: paid, completed or manual. */
	public static function trigger(): string {
		$t = (string) get_option( 'factutronic_trigger', 'paid' );
		return in_array( $t, array( 'paid', 'completed', 'manual' ), true ) ? $t : 'paid';
	}

	/**
	 * Up to which total (tax included) a customer without tax ID gets a simplified invoice: 400 € in general (art. 4.1.a
	 * RD 1619/2012), 3,000 € for the activities of art. 4.2 (retail sales among them). 3,000 € by default: most shops
	 * sell retail.
	 */
	public static function simplified_limit(): float {
		return '400' === (string) get_option( 'factutronic_simplified_limit', '3000' ) ? 400.0 : 3000.0;
	}

	public static function require_tax_id_above_limit(): bool {
		return 'no' !== get_option( 'factutronic_require_nif', 'yes' );
	}

	/** Operation (E1–E6, N1) and reason for untaxed domestic lines, or '' when not configured. */
	public static function exempt_operation(): string {
		$op = (string) get_option( 'factutronic_exempt_operation', '' );
		return in_array( $op, array( 'E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'N1' ), true ) ? $op : '';
	}

	public static function exempt_reason(): string {
		return trim( (string) get_option( 'factutronic_exempt_reason', '' ) );
	}

	/** What a refund does: rectify (issue the rectificative) or review (open a review in Factutronic). */
	public static function refunds(): string {
		return 'review' === get_option( 'factutronic_refunds', 'rectify' ) ? 'review' : 'rectify';
	}

	public static function configured(): bool {
		return '' !== self::api_key() && '' !== self::issuer_nif() && '' !== self::series();
	}
}
