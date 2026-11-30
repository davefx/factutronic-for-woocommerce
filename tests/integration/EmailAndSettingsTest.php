<?php
use Factutronic\WooCommerce\Admin\SettingsPage;

class EmailAndSettingsTest extends FFW_TestCase {

	public function test_invoice_email_carries_the_pdf(): void {
		$this->invoice_email( true );
		reset_phpmailer_instance();
		$attached = array();
		add_filter(
			'wp_mail',
			function ( $args ) use ( &$attached ) {
				foreach ( (array) $args['attachments'] as $file ) {
					$attached[ basename( $file ) ] = file_get_contents( $file );
				}
				return $args;
			}
		);
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$this->api->respond( 'GET /v1/invoices/11111111-1111-4111-8111-111111111111/pdf', 200, '%PDF-1.7 fake' );
		$order->payment_complete();

		$mailer = tests_retrieve_phpmailer_instance();
		$found  = null;
		foreach ( $mailer->mock_sent as $mail ) {
			if ( str_contains( $mail['subject'], 'W2026-0001' ) ) {
				$found = $mail;
			}
		}
		$this->assertNotNull( $found, 'invoice email not sent' );
		$this->assertSame( 'ana@example.org', $found['to'][0][0] );
		$this->assertSame( array( 'W2026-0001.pdf' => '%PDF-1.7 fake' ), $attached );
	}

	public function test_invoice_email_can_be_turned_off(): void {
		$this->invoice_email( false );
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$order->payment_complete();
		$this->assertSame( 0, $this->api->count( 'GET /v1/invoices/11111111-1111-4111-8111-111111111111/pdf' ) );
	}

	public function test_saving_reads_the_issuer_tax_and_registers_the_webhook(): void {
		add_filter( 'rest_url', fn( $url ) => str_replace( 'http://', 'https://', $url ) );
		$this->api->respond( 'GET /v1/issuers/B12345674', 200, array( 'nif' => 'B12345674', 'name' => 'Tienda', 'territory' => 'canarias', 'authorization' => array( 'verifactu' => 'authorized' ) ) );
		$this->api->respond( 'POST /v1/webhooks', 201, array( 'id' => '44444444-4444-4444-8444-444444444444', 'secret' => 'whsec_x' ) );
		SettingsPage::after_save();
		$this->assertSame( 'igic', get_option( 'factutronic_issuer_tax' ) );
		$this->assertSame( 'whsec_x', get_option( 'factutronic_webhook_secret' ) );

		// Saving again does not register it twice.
		$this->api->respond( 'GET /v1/issuers/B12345674', 200, array( 'nif' => 'B12345674', 'territory' => 'comun' ) );
		SettingsPage::after_save();
		$this->assertSame( 'iva', get_option( 'factutronic_issuer_tax' ) );
		$this->assertSame( 1, $this->api->count( 'POST /v1/webhooks' ) );
	}

	public function test_saving_keeps_the_error_when_the_issuer_is_unknown(): void {
		$this->api->respond( 'GET /v1/issuers/B12345674', 404, array( 'error' => array( 'code' => 'issuer_not_found', 'message' => 'No existe' ) ) );
		SettingsPage::after_save();
		$this->assertStringContainsString( 'issuer_not_found', get_option( 'factutronic_issuer' )['error'] );
	}
}
