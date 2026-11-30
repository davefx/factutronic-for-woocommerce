<?php
use Factutronic\WooCommerce\Webhooks;

class WebhooksTest extends FFW_TestCase {

	private const SECRET = 'whsec_test';

	public function set_up(): void {
		parent::set_up();
		update_option( 'factutronic_webhook_secret', self::SECRET );
		do_action( 'rest_api_init' );
	}

	private function invoiced(): WC_Order {
		$order = $this->simple_order();
		$this->api->respond( 'POST /v1/invoices', 201, FakeFactutronic::invoice() );
		$order->payment_complete();
		return wc_get_order( $order->get_id() );
	}

	private function deliver( array $event, ?string $signature = null, ?int $t = null ): WP_REST_Response {
		$body = wp_json_encode( $event );
		$t    = $t ?? time();
		$req  = new WP_REST_Request( 'POST', '/factutronic/v1/webhook' );
		$req->set_body( $body );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_header( 'Factutronic-Signature', $signature ?? 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $body, self::SECRET ) );
		return rest_get_server()->dispatch( $req );
	}

	private function event( string $type, array $invoice ): array {
		return array( 'id' => wp_generate_uuid4(), 'object' => 'event', 'type' => $type, 'data' => array( 'object' => $invoice ) );
	}

	public function test_signed_event_updates_the_order(): void {
		$order = $this->invoiced();
		$res   = $this->deliver( $this->event( 'invoice.verifactu_accepted', FakeFactutronic::invoice( array( 'status' => array( 'verifactu' => 'accepted' ) ) ) ) );
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( 'accepted', wc_get_order( $order->get_id() )->get_meta( '_factutronic_invoice' )['status'] );
	}

	public function test_rejection_is_noted(): void {
		$order = $this->invoiced();
		$this->deliver(
			$this->event(
				'invoice.verifactu_rejected',
				FakeFactutronic::invoice( array( 'status' => array( 'verifactu' => 'rejected' ), 'verifactu' => array( 'error' => '1100: Valor no válido' ) ) )
			)
		);
		$this->assertStringContainsString( '1100: Valor no válido', $this->notes( $order ) );
	}

	public function test_bad_or_old_signatures_are_refused(): void {
		$order = $this->invoiced();
		$event = $this->event( 'invoice.verifactu_accepted', FakeFactutronic::invoice( array( 'status' => array( 'verifactu' => 'accepted' ) ) ) );
		$this->assertSame( 401, $this->deliver( $event, 't=' . time() . ',v1=deadbeef' )->get_status() );
		$this->assertSame( 401, $this->deliver( $event, null, time() - 600 )->get_status() );
		$this->assertSame( 401, $this->deliver( $event, '' )->get_status() );
		$this->assertSame( 'pending', wc_get_order( $order->get_id() )->get_meta( '_factutronic_invoice' )['status'] );
	}

	public function test_unknown_invoices_are_acknowledged_and_ignored(): void {
		$res = $this->deliver( $this->event( 'invoice.verifactu_accepted', FakeFactutronic::invoice( array( 'id' => '99999999-9999-4999-8999-999999999999' ) ) ) );
		$this->assertSame( 200, $res->get_status() );
	}

	public function test_ticketbai_signature_makes_the_pdf_available_and_mails_it(): void {
		$order = $this->simple_order();
		$this->api->respond(
			'POST /v1/invoices',
			201,
			FakeFactutronic::invoice(
				array(
					'status'    => array( 'verifactu' => null, 'ticketbai' => 'pending_signature' ),
					'verifactu' => null,
					'ticketbai' => array( 'hacienda' => 'araba', 'tbai_id' => null, 'qr_url' => null ),
				)
			)
		);
		$order->payment_complete();
		$sent = 0;
		add_action( 'factutronic_invoice_ready', function () use ( &$sent ) { $sent++; } );
		$this->deliver(
			$this->event(
				'invoice.ticketbai_signed',
				FakeFactutronic::invoice(
					array(
						'status'    => array( 'verifactu' => null, 'ticketbai' => 'pending' ),
						'verifactu' => null,
						'ticketbai' => array( 'hacienda' => 'araba', 'tbai_id' => 'TBAI-B12345674-301126-abc-123', 'qr_url' => 'https://batuz.example/qr' ),
					)
				)
			)
		);
		$meta = wc_get_order( $order->get_id() )->get_meta( '_factutronic_invoice' );
		$this->assertSame( 'TBAI-B12345674-301126-abc-123', $meta['tbai_id'] );
		$this->assertSame( 1, $sent );
	}

	public function test_registration_stores_the_secret(): void {
		$this->api->respond( 'POST /v1/webhooks', 201, array( 'id' => '44444444-4444-4444-8444-444444444444', 'url' => 'x', 'secret' => 'whsec_new' ) );
		$this->assertTrue( Webhooks::register( 'https://shop.example/wp-json/factutronic/v1/webhook' ) );
		$this->assertSame( 'whsec_new', get_option( 'factutronic_webhook_secret' ) );
		$this->assertSame( '44444444-4444-4444-8444-444444444444', get_option( 'factutronic_webhook_id' ) );
		$this->assertSame( 'https://shop.example/wp-json/factutronic/v1/webhook', $this->api->last( 'POST /v1/webhooks' )['body']['url'] );
	}

	public function test_registration_without_https_is_not_attempted(): void {
		$this->assertFalse( Webhooks::register( 'http://shop.example/wp-json/factutronic/v1/webhook' ) );
		$this->assertSame( 0, $this->api->count( 'POST /v1/webhooks' ) );
	}
}
