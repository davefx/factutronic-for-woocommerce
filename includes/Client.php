<?php
/**
 * HTTP client for the Factutronic API.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Client {

	/**
	 * Calls the API and returns the decoded JSON body (or the raw body with $raw).
	 *
	 * @throws ApiException On network failure or any status outside 2xx.
	 */
	public static function call( string $method, string $path, array|object|null $body = null, array $headers = array(), bool $raw = false ) {
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array_merge(
				array(
					'Authorization' => 'Bearer ' . Settings::api_key(),
					'Accept'        => $raw ? 'application/pdf' : 'application/json',
					'User-Agent'    => 'factutronic-for-woocommerce/' . FACTUTRONIC_WC_VERSION,
				),
				$headers
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$res = wp_remote_request( Settings::api_url() . $path, $args );
		if ( is_wp_error( $res ) ) {
			throw new ApiException( esc_html( $res->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$text   = (string) wp_remote_retrieve_body( $res );
		if ( $status < 200 || $status >= 300 ) {
			$json  = json_decode( $text, true );
			$error = is_array( $json ) ? ( $json['error'] ?? array() ) : array();
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the status is an integer and the fields are kept as data; describe() escapes them.
			throw new ApiException(
				esc_html( (string) ( $error['message'] ?? sprintf( 'HTTP %d', $status ) ) ),
				$status,
				esc_html( (string) ( $error['code'] ?? '' ) ),
				(array) ( $error['fields'] ?? array() )
			);
			// phpcs:enable
		}
		if ( $raw ) {
			return $text;
		}
		if ( '' === $text ) {
			return array();
		}
		$json = json_decode( $text, true );
		if ( ! is_array( $json ) ) {
			throw new ApiException( 'Invalid JSON from Factutronic', (int) $status ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- integer.
		}
		return $json;
	}

	public static function get( string $path ): array {
		return self::call( 'GET', $path );
	}

	public static function post( string $path, array $body, array $headers = array() ): array {
		return self::call( 'POST', $path, $body, $headers );
	}
}
