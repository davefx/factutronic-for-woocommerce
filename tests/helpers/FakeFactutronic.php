<?php
/**
 * Factutronic stand-in: captures every HTTP request the plugin makes to the API and answers from a queue.
 */
class FakeFactutronic {

	/** @var array<int, array{method: string, url: string, path: string, headers: array, body: mixed}> */
	public array $requests = array();

	/** @var array<int, array{match: string, status: int, body: mixed, headers: array}> */
	private array $responses = array();

	/** @var callable|null */
	private $filter = null;

	public function install(): void {
		$this->filter = function ( $pre, $args, $url ) {
			if ( ! str_starts_with( $url, 'https://api.factutronic.test/' ) ) {
				return $pre;
			}
			$path = substr( $url, strlen( 'https://api.factutronic.test' ) );
			$body = $args['body'] ?? null;
			$this->requests[] = array(
				'method'  => $args['method'] ?? 'GET',
				'url'     => $url,
				'path'    => $path,
				'headers' => $args['headers'] ?? array(),
				'body'    => is_string( $body ) && '' !== $body ? json_decode( $body, true ) : $body,
			);
			foreach ( $this->responses as $i => $r ) {
				if ( str_starts_with( ( $args['method'] ?? 'GET' ) . ' ' . $path, $r['match'] ) ) {
					array_splice( $this->responses, $i, 1 );
					if ( $r['status'] === 0 ) {
						return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
					}
					return array(
						'headers'  => $r['headers'],
						'body'     => is_string( $r['body'] ) ? $r['body'] : wp_json_encode( $r['body'] ),
						'response' => array( 'code' => $r['status'], 'message' => '' ),
						'cookies'  => array(),
						'filename' => null,
					);
				}
			}
			throw new RuntimeException( "Unexpected request: {$path}" );
		};
		add_filter( 'pre_http_request', $this->filter, 10, 3 );
	}

	public function uninstall(): void {
		remove_filter( 'pre_http_request', $this->filter, 10 );
	}

	/**
	 * Queues an answer for the next request whose "METHOD /path" starts with $match. Status 0 = network failure.
	 */
	public function respond( string $match, int $status, $body = array(), array $headers = array() ): void {
		$this->responses[] = array( 'match' => $match, 'status' => $status, 'body' => $body, 'headers' => $headers );
	}

	public function last( string $match ): ?array {
		foreach ( array_reverse( $this->requests ) as $r ) {
			if ( str_starts_with( $r['method'] . ' ' . $r['path'], $match ) ) {
				return $r;
			}
		}
		return null;
	}

	public function count( string $match ): int {
		return count( array_filter( $this->requests, fn( $r ) => str_starts_with( $r['method'] . ' ' . $r['path'], $match ) ) );
	}

	/**
	 * An invoice as Factutronic returns it.
	 */
	public static function invoice( array $over = array() ): array {
		return array_replace_recursive(
			array(
				'id'           => '11111111-1111-4111-8111-111111111111',
				'object'       => 'invoice',
				'issuer_nif'   => 'B12345674',
				'series'       => 'web',
				'number'       => 1,
				'num_serie'    => 'W2026-0001',
				'issue_date'   => '2026-11-30',
				'invoice_type' => 'F2',
				'currency'     => 'EUR',
				'totals'       => array( 'importe_total' => '121.00', 'payable' => '121.00' ),
				'status'       => array( 'fiscal' => 'issued', 'verifactu' => 'pending', 'ticketbai' => null ),
				'verifactu'    => array( 'huella' => 'ABC', 'qr_url' => 'https://www2.agenciatributaria.gob.es/x', 'csv' => null, 'error' => null ),
				'ticketbai'    => null,
			),
			$over
		);
	}
}
