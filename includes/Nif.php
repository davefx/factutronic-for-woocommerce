<?php
/**
 * Spanish tax identifiers: DNI, NIE and CIF (NIF of legal entities).
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class Nif {

	private const LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';

	public static function normalize( string $id ): string {
		return strtoupper( (string) preg_replace( '/[^0-9A-Za-z]/', '', $id ) );
	}

	public static function is_valid_spanish( string $id ): bool {
		$id = self::normalize( $id );
		if ( preg_match( '/^(\d{8})([A-Z])$/', $id, $m ) ) {
			return self::LETTERS[ (int) $m[1] % 23 ] === $m[2];
		}
		if ( preg_match( '/^([XYZ])(\d{7})([A-Z])$/', $id, $m ) ) {
			$n = (int) ( strpos( 'XYZ', $m[1] ) . $m[2] );
			return self::LETTERS[ $n % 23 ] === $m[3];
		}
		if ( preg_match( '/^([ABCDEFGHJNPQRSUVW])(\d{7})([0-9A-J])$/', $id, $m ) ) {
			$sum = 0;
			foreach ( str_split( $m[2] ) as $i => $d ) {
				if ( 0 === $i % 2 ) {
					$x    = 2 * (int) $d;
					$sum += intdiv( $x, 10 ) + $x % 10;
				} else {
					$sum += (int) $d;
				}
			}
			$control = ( 10 - $sum % 10 ) % 10;
			return $m[3] === (string) $control || $m[3] === 'JABCDEFGHI'[ $control ];
		}
		// Spanish NIFs of people without DNI or NIE (K, L, M).
		if ( preg_match( '/^([KLM])(\d{7})([A-Z])$/', $id, $m ) ) {
			return self::LETTERS[ (int) $m[2] % 23 ] === $m[3];
		}
		return false;
	}

	/** CIF: companies and other legal entities. */
	public static function is_legal_entity( string $id ): bool {
		return (bool) preg_match( '/^[ABCDEFGHJNPQRSUVW]\d{7}[0-9A-J]$/', self::normalize( $id ) );
	}
}
