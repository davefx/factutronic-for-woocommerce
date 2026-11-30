<?php
/**
 * Receives Factutronic's signed events (status of each invoice) and registers this shop as their destination.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Webhooks {

	public const ROUTE_NAMESPACE = 'factutronic/v1';
	public const ROUTE           = '/webhook';

	/** Signatures older than this are refused, like Factutronic recommends. */
	private const TOLERANCE = 300;

	public const EVENTS = array(
		'invoice.verifactu_accepted',
		'invoice.verifactu_rejected',
		'invoice.ticketbai_signed',
		'invoice.ticketbai_received',
		'invoice.ticketbai_rejected',
		'invoice.cancelled',
		'issuer.authorization_missing',
		'issuer.authorization_expiring',
	);

	public static function register_hooks(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function url(): string {
		return rest_url( self::ROUTE_NAMESPACE . self::ROUTE );
	}

	public static function routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'receive' ),
				// The request is authenticated by its HMAC signature, checked in the callback.
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function verify( string $body, string $header, string $secret, ?int $now = null ): bool {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$parts = array();
		foreach ( explode( ',', $header ) as $kv ) {
			[ $k, $v ]           = array_pad( explode( '=', trim( $kv ), 2 ), 2, '' );
			$parts[ $k ][]       = $v;
		}
		$t = (int) ( $parts['t'][0] ?? 0 );
		if ( abs( ( $now ?? time() ) - $t ) > self::TOLERANCE ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $t . '.' . $body, $secret );
		foreach ( $parts['v1'] ?? array() as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	public static function receive( \WP_REST_Request $request ): \WP_REST_Response {
		$body = (string) $request->get_body();
		if ( ! self::verify( $body, (string) $request->get_header( 'Factutronic-Signature' ), (string) get_option( 'factutronic_webhook_secret', '' ) ) ) {
			return new \WP_REST_Response( array( 'error' => 'invalid_signature' ), 401 );
		}
		$event = json_decode( $body, true );
		$type  = is_array( $event ) ? (string) ( $event['type'] ?? '' ) : '';
		$obj   = is_array( $event ) ? ( $event['data']['object'] ?? null ) : null;
		if ( str_starts_with( $type, 'invoice.' ) && is_array( $obj ) && ! empty( $obj['id'] ) ) {
			$doc = Orders::find_by_invoice( (string) $obj['id'] );
			if ( $doc ) {
				Orders::apply( $doc, $obj );
			}
		} elseif ( str_starts_with( $type, 'issuer.authorization_' ) ) {
			update_option( 'factutronic_authorization_alert', array( 'type' => $type, 'at' => time() ), false );
		}
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	/** Registers $url in Factutronic (https only) and keeps the secret. Replaces a previous registration. */
	public static function register( string $url ): bool {
		if ( ! str_starts_with( $url, 'https://' ) ) {
			return false;
		}
		$old = (string) get_option( 'factutronic_webhook_id', '' );
		try {
			$created = Client::post( '/v1/webhooks', array( 'url' => $url, 'events' => self::EVENTS ) );
		} catch ( ApiException $e ) {
			return false;
		}
		if ( empty( $created['secret'] ) ) {
			return false;
		}
		update_option( 'factutronic_webhook_secret', $created['secret'], false );
		update_option( 'factutronic_webhook_id', (string) ( $created['id'] ?? '' ), false );
		update_option( 'factutronic_webhook_url', $url, false );
		if ( '' !== $old && $old !== $created['id'] ) {
			try {
				Client::call( 'DELETE', '/v1/webhooks/' . rawurlencode( $old ) );
			} catch ( ApiException $e ) {
				// It stops mattering: its secret is gone.
				unset( $e );
			}
		}
		return true;
	}
}
