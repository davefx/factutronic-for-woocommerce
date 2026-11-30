<?php
/**
 * A failed call to the Factutronic API.
 *
 * @package Factutronic\WooCommerce
 */

namespace Factutronic\WooCommerce;

defined( 'ABSPATH' ) || exit;

final class ApiException extends \RuntimeException {

	public function __construct(
		string $message,
		public int $status = 0,
		public string $error_code = '',
		public array $fields = array()
	) {
		parent::__construct( $message );
	}

	/** Network failures, rate limits and server errors may work later; the rest needs someone to fix something. */
	public function retryable(): bool {
		return 0 === $this->status || 429 === $this->status || $this->status >= 500;
	}

	/** Plain text (the message was escaped when thrown): whoever shows it escapes it. */
	public function describe(): string {
		$out = $this->getMessage();
		if ( '' !== $this->error_code ) {
			$out .= ' (' . $this->error_code . ')';
		}
		foreach ( $this->fields as $f ) {
			$out .= sprintf( '; %s: %s', esc_html( (string) ( $f['field'] ?? '?' ) ), esc_html( (string) ( $f['code'] ?? '?' ) ) );
		}
		return wp_specialchars_decode( $out, ENT_QUOTES );
	}
}
